# RESTful API & Raspberry Pi Gateway Integration

Complete architecture, end-to-end operation cycle, security verification chain, and file reference for CHN's external/government integration API.

---

## 1. System Topology

```text
[External Agency / TRNC Demo Portals (restful-api/demo-portals/)]
        │  HTTPS + Authorization: Bearer chn_live_<64-hex>
        ▼
[ngrok Static Tunnel (HTTPS)]
        │  Forwards to localhost:8000 + X-Forwarded-For (agency public IP)
        ▼
[Raspberry Pi Zero W — FastAPI Gateway (restful-api/api-gateway/)]
        │  1. Bearer presence check & Pydantic schema validation
        │  2. In-memory sliding-window rate limit (60 req/min default)
        │  3. Extracts real client IP -> X-Client-IP
        │  4. Signs request with X-Internal-Key + X-Timestamp + HMAC-SHA256
        │
        │  Local Network (LAN) -> http://<CHN_HOST_LAN_IP>/CHN/restful-api/v1
        ▼
[CHN Host — Apache / PHP Internal API (restful-api/v1/)]
        │  5. Gateway IP check (ALLOWED_GATEWAY_IP)
        │  6. Internal key, ±30s timestamp replay & HMAC-SHA256 verification
        │  7. SHA-256 Bearer token lookup, MySQL NOW() validity & active flags
        │  8. Optional requester.allowed_ip check & SET permission enforcement
        │  9. Executes scoped query + logs accepted/rejected call to api_call_log
        ▼
[CHN MySQL DB (chn_db)]
```

---

## 2. End-to-End Request Operation Cycle

1. **Consumer Request:** An authorized agency backend (or `restful-api/demo-portals/proxy.php`) sends an HTTPS request to `https://<ngrok-domain>/api/v1/...` with `Authorization: Bearer chn_live_<64-hex>`.
2. **Tunnel Delivery:** `ngrok` terminates TLS, preserves the caller's public IP in `X-Forwarded-For`, and forwards the HTTP request to `uvicorn` on port `8000` of the Raspberry Pi Zero W.
3. **Gateway Pre-Flight (`api-gateway/main.py`):**
   - Validates path/query/body types with **Pydantic** (`422` on malformed input).
   - Checks for `Bearer` token presence (`401 MISSING_TOKEN` on protected routes).
   - Applies the **in-memory sliding-window rate limiter** keyed by token hash (`429 RATE_LIMITED` + `Retry-After` if exceeded).
   - Builds signed internal headers (`signing.py`) and forwards the request over LAN via `httpx.AsyncClient` (`502 UPSTREAM_UNAVAILABLE` if CHN Host is unreachable).
4. **Internal Gateway Verification (`restful-api/v1/bootstrap.php`):**
   - Apache `.htaccess` passes `HTTP_AUTHORIZATION` and routes `/api/v1/*` to `index.php`.
   - `chnApiVerifyGateway()` verifies the Pi's LAN IP, `X-Internal-Key`, `X-Timestamp`, and `X-Signature`.
5. **Token, IP & Scope Authorization (`chnApiAuthenticate()`):**
   - Hashes the raw Bearer token with `SHA-256` and queries `api_auth_token` joined with `requester`.
   - Evaluates validity directly on the MySQL clock (`valid_from <= NOW()`, `expires_at IS NULL OR expires_at > NOW()`), plus `is_active = 1` and `revoked_at IS NULL`.
   - Checks `requester.allowed_ip` (if non-NULL) against the signed `X-Client-IP`.
   - Checks the required permission inside `api_auth_token.permissions` (`SET`).
6. **Data Execution & Audit Logging:**
   - The endpoint handler runs a parameterized PDO query, strips excluded/sensitive columns, and writes an audit row to `api_call_log` (`accepted` or `rejected`, without raw tokens or PII).
   - Returns the standardized JSON envelope (`ok`, `data`, optional `meta`, `timestamp`) back through the Pi and `ngrok` to the caller.

---

## 3. Security Gate Order (Exact Check Sequence)

Every protected request must pass all gates in order:

| Layer | Where | Check | Failure Response |
| :--- | :--- | :--- | :--- |
| **1. TLS Transport** | `ngrok` | External traffic encrypted via HTTPS | Connection refused |
| **2. Schema & Types** | Pi (`FastAPI` / `Pydantic`) | Valid path IDs, dates, pagination (`limit <= 50`), JSON body | `422` Validation Error |
| **3. Rate Limit** | Pi (`rate_limit.py`) | Sliding-window counter (default `60` req/min) | `429 RATE_LIMITED` |
| **4. Gateway LAN IP** | CHN (`bootstrap.php`) | `REMOTE_ADDR === ALLOWED_GATEWAY_IP` (if set) | `403 FORBIDDEN_GATEWAY` |
| **5. Internal Key & Replay** | CHN (`bootstrap.php`) | `X-Internal-Key` (`hash_equals`) + `abs(time() - X-Timestamp) <= 30s` | `401 INVALID_GATEWAY_KEY` / `EXPIRED_TIMESTAMP` |
| **6. HMAC-SHA256** | CHN (`bootstrap.php`) | `HMAC(METHOD\nROUTE\nTIMESTAMP\nCLIENT_IP\nBODY)` | `401 INVALID_SIGNATURE` |
| **7. Token & Expiry** | CHN (`bootstrap.php`) | `SHA-256(token)` match, active, not revoked, `NOW()` in window | `401 INVALID_TOKEN` *(logged)* |
| **8. Requester IP & Scope** | CHN (`bootstrap.php`) | `requester.allowed_ip` match (if set) + `SET` permission check | `403 IP_NOT_ALLOWED` / `INSUFFICIENT_PERMISSION` *(logged)* |

---

## 4. Folder Structure

```text
CHN/
├── restful-api/
│   ├── v1/                         # CHN Host internal PHP endpoints
│   │   ├── .htaccess               # Clean REST routing & Authorization pass-through
│   │   ├── index.php               # Route dispatcher
│   │   ├── bootstrap.php           # Security gates, auth, pagination, audit log, JSON helpers
│   │   ├── health.php              # GET /health
│   │   ├── patients.php            # GET /{id}, POST /lookup, PATCH /{id}
│   │   ├── cases.php               # GET /patients/{id}/cases, GET /cases/{id}
│   │   ├── appointments.php        # GET /patients/{id}/appointments
│   │   ├── emergencies.php         # GET /emergencies
│   │   ├── hospitals.php           # GET /hospitals
│   │   ├── doctors.php             # GET /doctors
│   │   └── stats.php               # GET /stats/overview
│   ├── api-gateway/                # Raspberry Pi Zero W (Python FastAPI)
│   │   ├── main.py                 # FastAPI app, routes, / -> /docs Swagger UI
│   │   ├── config.py               # .env settings loader
│   │   ├── signing.py              # HMAC-SHA256 canonical header builder
│   │   ├── rate_limit.py           # In-memory sliding-window limiter
│   │   ├── schemas.py              # Pydantic request models
│   │   ├── requirements.txt
│   │   ├── .env.example
│   │   ├── README.md
│   │   └── tests/test_gateway.py
│   └── demo-portals/               # External TRNC ministry demo frontends
│       ├── index.html              # Portal launcher
│       ├── health-ministry.html    # TRNC Ministry of Health dashboard
│       ├── population-registry.html# TRNC Civil Registry (sync + 403 boundary check)
│       ├── proxy.php               # Server-to-server cURL forwarder to ngrok
│       ├── demo.css
│       └── demo.js
├── pages/api-clients.php           # Admin UI (requesters, scoped tokens, audit logs)
├── backend/manage_api_clients.php  # Admin JSON backend
├── js/api-clients.js
├── css/api-clients.css
└── lang/{en,tr,ru}/api_clients.php
```

---

## 5. Endpoints, Permissions & Privacy Rules

| Endpoint | Method | Permission (`SET`) | Privacy / Scope Rules |
| :--- | :--- | :--- | :--- |
| `/api/v1/health` | `GET` | *(none)* | Gateway + CHN DB health check |
| `/api/v1/patients/{patient_id}` | `GET` | `patients:read` | Excludes password, `verify_token`, lockout/ban fields |
| `/api/v1/patients/lookup` | `POST` | `patients:read` | `national_id` or `email` in JSON body (never in URL) |
| `/api/v1/patients/{patient_id}` | `PATCH` | `patients:write` | Whitelisted demographic/address fields only |
| `/api/v1/patients/{patient_id}/cases` | `GET` | `cases:read` | Paginated (`limit=20`, `max=50`), `state`/`tier` filters |
| `/api/v1/cases/{case_id}` | `GET` | `cases:read` | Case + linked `diagnoses` and `treatments` |
| `/api/v1/patients/{patient_id}/appointments` | `GET` | `appointments:read` | Paginated (`limit=20`, `max=50`) |
| `/api/v1/emergencies` | `GET` | `emergencies:read` | Paginated; excludes `emergency_log.ip_address` |
| `/api/v1/hospitals` | `GET` | `hospitals:read` | Paginated public hospitals & departments |
| `/api/v1/doctors` | `GET` | `doctors:read` | Paginated roster; excludes personal `email`, `phone`, `national_id` |
| `/api/v1/stats/overview` | `GET` | `stats:read` | Aggregated `COUNT(*) ... GROUP BY` statistics |

---

## 6. Environment Configuration

- **CHN Host (`config/.env`):** `INTERNAL_API_KEY`, `INTERNAL_HMAC_SECRET`, `ALLOWED_GATEWAY_IP`, `INTERNAL_HMAC_TOLERANCE_SECONDS=30`.
- **Raspberry Pi (`restful-api/api-gateway/.env`):** `CHN_BASE_URL`, matching `INTERNAL_API_KEY` and `INTERNAL_HMAC_SECRET`, `DEFAULT_RATE_LIMIT_PER_MINUTE=60`, `REQUEST_TIMEOUT_SECONDS=10`.
