from __future__ import annotations

import hashlib
import json
from contextlib import asynccontextmanager
from datetime import date, datetime, timezone
from typing import Any, Literal

import httpx
from fastapi import Depends, FastAPI, Path, Query, Request, Response
from fastapi.responses import JSONResponse, RedirectResponse
from fastapi.security import HTTPAuthorizationCredentials, HTTPBearer

from config import Settings, get_settings
from rate_limit import SlidingWindowRateLimiter
from schemas import DepartmentCreateRequest, PatientLookupRequest, PatientPatchRequest
from signing import build_internal_headers

bearer_scheme = HTTPBearer(auto_error=False)
rate_limiter = SlidingWindowRateLimiter()


def _utc_timestamp() -> str:
    return datetime.now(timezone.utc).strftime("%Y-%m-%dT%H:%M:%SZ")


def _error_response(status_code: int, error: str, message: str, headers: dict[str, str] | None = None) -> JSONResponse:
    return JSONResponse(
        status_code=status_code,
        content={
            "ok": False,
            "error": error,
            "message": message,
            "timestamp": _utc_timestamp(),
        },
        headers=headers or {},
    )


def _extract_client_ip(request: Request) -> str:
    xff = request.headers.get("x-forwarded-for", "").strip()
    if xff:
        first = xff.split(",")[0].strip()
        if first:
            return first
    if request.client and request.client.host:
        return request.client.host
    return ""


@asynccontextmanager
async def lifespan(app: FastAPI):
    settings = get_settings()
    app.state.settings = settings
    app.state.http = httpx.AsyncClient(timeout=settings.request_timeout_seconds)
    try:
        yield
    finally:
        await app.state.http.aclose()


API_DESCRIPTION = """
RESTful API Gateway for authorized external & government systems integrating with **Cyprus Health-Care Network (CHN)**.

### Authentication
1. Obtain a scoped `chn_live_...` Bearer token from a CHN Administrator (**API Clients & Tokens**).
2. Click **Authorize** (top right) and paste your token.
3. Requests are verified against the token's `SHA-256` hash, optional `requester.allowed_ip`, and required permission scope.

### Permissions (`SET`)
- `patients:read` — Read patient profiles & lookup by `national_id` or `email`
- `patients:write` — Sync whitelisted demographic & address fields (`PATCH /api/v1/patients/{patient_id}`)
- `cases:read` — Read medical cases, diagnoses, and treatments
- `appointments:read` — Read patient appointment history
- `emergencies:read` — Read emergency logs (`ip_address` excluded)
- `hospitals:read` — Read public hospitals & departments
- `departments:write` — Add standardized clinical departments (`POST /api/v1/departments`)
- `doctors:read` — Read public doctor roster (no personal contacts)
- `stats:read` — Read anonymized aggregate health statistics

### Pagination & Limits
- List endpoints default to `limit=20` and allow at most `limit=50`.
- Default rate limit is **60 requests/minute** per token (`429 Too Many Requests` when exceeded).
"""

app = FastAPI(
    title="CHN Government Integration API",
    description=API_DESCRIPTION,
    version="1.0.0",
    docs_url="/docs",
    redoc_url="/redoc",
    openapi_url="/openapi.json",
    swagger_ui_parameters={"persistAuthorization": True},
    lifespan=lifespan,
)


@app.get("/", include_in_schema=False)
async def root_redirect() -> RedirectResponse:
    return RedirectResponse(url="/docs")


def _require_bearer(
    credentials: HTTPAuthorizationCredentials | None = Depends(bearer_scheme),
) -> str | JSONResponse:
    if credentials is None or credentials.scheme.lower() != "bearer" or not credentials.credentials:
        return _error_response(401, "MISSING_TOKEN", "Authorization Bearer token is required.")
    return credentials.credentials


async def _forward_to_chn(
    request: Request,
    route_path: str,
    *,
    token: str | None = None,
    params: dict[str, Any] | None = None,
    json_body: dict[str, Any] | None = None,
) -> Response:
    settings: Settings = request.app.state.settings
    client_ip = _extract_client_ip(request)

    if token is not None:
        bucket_key = hashlib.sha256(token.encode("utf-8")).hexdigest()[:16]
        allowed, retry_after = rate_limiter.allow(bucket_key, settings.default_rate_limit_per_minute)
        if not allowed:
            return _error_response(
                429,
                "RATE_LIMITED",
                "Rate limit exceeded. Please retry shortly.",
                headers={"Retry-After": str(retry_after)},
            )

    raw_body = b""
    if json_body is not None:
        raw_body = json.dumps(json_body, separators=(",", ":"), ensure_ascii=False).encode("utf-8")

    signed_headers = build_internal_headers(
        method=request.method,
        route_path=route_path,
        raw_body=raw_body,
        client_ip=client_ip,
        internal_api_key=settings.internal_api_key,
        hmac_secret=settings.internal_hmac_secret,
    )
    if token is not None:
        signed_headers["Authorization"] = f"Bearer {token}"
    if json_body is not None:
        signed_headers["Content-Type"] = "application/json"

    clean_params = {k: v for k, v in (params or {}).items() if v is not None}
    target_url = f"{settings.chn_base_url}{route_path}"

    try:
        upstream = await request.app.state.http.request(
            method=request.method,
            url=target_url,
            params=clean_params,
            content=raw_body if json_body is not None else None,
            headers=signed_headers,
        )
    except httpx.RequestError:
        return _error_response(502, "UPSTREAM_UNAVAILABLE", "CHN backend is currently unreachable.")

    return Response(
        content=upstream.content,
        status_code=upstream.status_code,
        media_type=upstream.headers.get("content-type", "application/json"),
    )


@app.get("/api/v1/health", tags=["System"], summary="Gateway & CHN Backend health check")
async def health(request: Request) -> Response:
    return await _forward_to_chn(request, "/health")


@app.get(
    "/api/v1/patients/{patient_id}",
    tags=["Patients"],
    summary="Get patient profile by ID",
    description="Required permission: `patients:read`. Returns patient identity and contact details (excludes password/security fields).",
)
async def get_patient(
    request: Request,
    patient_id: int = Path(..., ge=1),
    auth: str | JSONResponse = Depends(_require_bearer),
) -> Response:
    if isinstance(auth, JSONResponse):
        return auth
    return await _forward_to_chn(request, f"/patients/{patient_id}", token=auth)


@app.post(
    "/api/v1/patients/lookup",
    tags=["Patients"],
    summary="Lookup patient by national_id or email",
    description="Required permission: `patients:read`. Uses POST body so PII is never placed in URL query strings or access logs.",
)
async def lookup_patient(
    request: Request,
    payload: PatientLookupRequest,
    auth: str | JSONResponse = Depends(_require_bearer),
) -> Response:
    if isinstance(auth, JSONResponse):
        return auth
    return await _forward_to_chn(
        request,
        "/patients/lookup",
        token=auth,
        json_body=payload.model_dump(exclude_none=True),
    )


@app.patch(
    "/api/v1/patients/{patient_id}",
    tags=["Patients"],
    summary="Sync patient demographic/address fields",
    description="Required permission: `patients:write`. Updates whitelisted demographic/address fields only; medical records and security fields are forbidden.",
)
async def patch_patient(
    request: Request,
    payload: PatientPatchRequest,
    patient_id: int = Path(..., ge=1),
    auth: str | JSONResponse = Depends(_require_bearer),
) -> Response:
    if isinstance(auth, JSONResponse):
        return auth
    return await _forward_to_chn(
        request,
        f"/patients/{patient_id}",
        token=auth,
        json_body=payload.model_dump(mode="json", exclude_none=True),
    )


@app.get(
    "/api/v1/patients/{patient_id}/cases",
    tags=["Medical Cases"],
    summary="List patient medical cases",
    description="Required permission: `cases:read`. Supports `state` (`open`/`closed`), `tier` (`orange`/`yellow`/`green`), and pagination (`max limit=50`).",
)
async def get_patient_cases(
    request: Request,
    patient_id: int = Path(..., ge=1),
    state: Literal["open", "closed"] | None = Query(default=None),
    tier: Literal["orange", "yellow", "green"] | None = Query(default=None),
    page: int = Query(default=1, ge=1),
    limit: int = Query(default=20, ge=1, le=50),
    auth: str | JSONResponse = Depends(_require_bearer),
) -> Response:
    if isinstance(auth, JSONResponse):
        return auth
    return await _forward_to_chn(
        request,
        f"/patients/{patient_id}/cases",
        token=auth,
        params={"state": state, "tier": tier, "page": page, "limit": limit},
    )


@app.get(
    "/api/v1/cases/{case_id}",
    tags=["Medical Cases"],
    summary="Get medical case details with diagnoses & treatments",
    description="Required permission: `cases:read`. Returns case metadata plus linked `diagnoses` and `treatments`.",
)
async def get_case(
    request: Request,
    case_id: int = Path(..., ge=1),
    auth: str | JSONResponse = Depends(_require_bearer),
) -> Response:
    if isinstance(auth, JSONResponse):
        return auth
    return await _forward_to_chn(request, f"/cases/{case_id}", token=auth)


@app.get(
    "/api/v1/patients/{patient_id}/appointments",
    tags=["Appointments"],
    summary="List patient appointments",
    description="Required permission: `appointments:read`. Paginated (`max limit=50`).",
)
async def get_patient_appointments(
    request: Request,
    patient_id: int = Path(..., ge=1),
    page: int = Query(default=1, ge=1),
    limit: int = Query(default=20, ge=1, le=50),
    auth: str | JSONResponse = Depends(_require_bearer),
) -> Response:
    if isinstance(auth, JSONResponse):
        return auth
    return await _forward_to_chn(
        request,
        f"/patients/{patient_id}/appointments",
        token=auth,
        params={"page": page, "limit": limit},
    )


@app.get(
    "/api/v1/emergencies",
    tags=["Emergencies"],
    summary="List emergency logs (excluding IP addresses)",
    description="Required permission: `emergencies:read`. Filterable by `status`, `hospital_id`, and `from`/`to` dates (`YYYY-MM-DD`).",
)
async def get_emergencies(
    request: Request,
    status: Literal["pending", "in_progress", "resolved", "fraud"] | None = Query(default=None),
    hospital_id: int | None = Query(default=None, ge=1),
    from_date: date | None = Query(default=None, alias="from"),
    to_date: date | None = Query(default=None, alias="to"),
    page: int = Query(default=1, ge=1),
    limit: int = Query(default=20, ge=1, le=50),
    auth: str | JSONResponse = Depends(_require_bearer),
) -> Response:
    if isinstance(auth, JSONResponse):
        return auth
    return await _forward_to_chn(
        request,
        "/emergencies",
        token=auth,
        params={
            "status": status,
            "hospital_id": hospital_id,
            "from": from_date.isoformat() if from_date else None,
            "to": to_date.isoformat() if to_date else None,
            "page": page,
            "limit": limit,
        },
    )


@app.get(
    "/api/v1/hospitals",
    tags=["Directory"],
    summary="List public hospitals and departments",
    description="Required permission: `hospitals:read`. Paginated (`max limit=50`).",
)
async def get_hospitals(
    request: Request,
    page: int = Query(default=1, ge=1),
    limit: int = Query(default=20, ge=1, le=50),
    auth: str | JSONResponse = Depends(_require_bearer),
) -> Response:
    if isinstance(auth, JSONResponse):
        return auth
    return await _forward_to_chn(
        request,
        "/hospitals",
        token=auth,
        params={"page": page, "limit": limit},
    )


@app.post(
    "/api/v1/departments",
    tags=["Directory"],
    summary="Add a standardized clinical department to a public hospital",
    description="Required permission: `departments:write`. Accepts one of the 23 standardized `department_key` values.",
    status_code=201,
)
async def create_department(
    request: Request,
    payload: DepartmentCreateRequest,
    auth: str | JSONResponse = Depends(_require_bearer),
) -> Response:
    if isinstance(auth, JSONResponse):
        return auth
    return await _forward_to_chn(
        request,
        "/departments",
        token=auth,
        json_body=payload.model_dump(),
    )


@app.get(
    "/api/v1/doctors",
    tags=["Directory"],
    summary="List public hospital doctors and departments",
    description="Required permission: `doctors:read`. Excludes personal email, phone, and national ID.",
)
async def get_doctors(
    request: Request,
    hospital_id: int | None = Query(default=None, ge=1),
    department_id: int | None = Query(default=None, ge=1),
    page: int = Query(default=1, ge=1),
    limit: int = Query(default=20, ge=1, le=50),
    auth: str | JSONResponse = Depends(_require_bearer),
) -> Response:
    if isinstance(auth, JSONResponse):
        return auth
    return await _forward_to_chn(
        request,
        "/doctors",
        token=auth,
        params={
            "hospital_id": hospital_id,
            "department_id": department_id,
            "page": page,
            "limit": limit,
        },
    )


@app.get(
    "/api/v1/stats/overview",
    tags=["Statistics"],
    summary="Get anonymized public health statistics",
    description="Required permission: `stats:read`. Returns aggregated counts for cases, emergencies, appointments, and top ICD-10 codes.",
)
async def get_stats_overview(
    request: Request,
    from_date: date | None = Query(default=None, alias="from"),
    to_date: date | None = Query(default=None, alias="to"),
    hospital_id: int | None = Query(default=None, ge=1),
    auth: str | JSONResponse = Depends(_require_bearer),
) -> Response:
    if isinstance(auth, JSONResponse):
        return auth
    return await _forward_to_chn(
        request,
        "/stats/overview",
        token=auth,
        params={
            "from": from_date.isoformat() if from_date else None,
            "to": to_date.isoformat() if to_date else None,
            "hospital_id": hospital_id,
        },
    )
