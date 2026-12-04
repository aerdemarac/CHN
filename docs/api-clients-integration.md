# API Clients & Tokens Integration

Admin-only management page for registering external/government API requesters, issuing scoped Bearer tokens, revoking tokens, and reviewing recent API call audit logs.

## Access & Navigation
- **Role:** `admin` only (`requireRole(['admin'], false)` on the page; `requireRole(['admin'], true)` on the JSON backend).
- **Sidebar entry:** `api_clients` in `include/sidebar-menu-manager.php` under the Admin `management` group (`nav.api_clients` in `lang/{en,tr,ru}.php`).

## Files
- **UI:** `pages/api-clients.php`, `css/api-clients.css`, `js/api-clients.js`
- **Backend:** `backend/manage_api_clients.php`
- **Translations:** `lang/en/api_clients.php`, `lang/tr/api_clients.php`, `lang/ru/api_clients.php`
- **Database schema:** `db/schema.sql` (`requester`, `api_auth_token`, `api_call_log`)

## Backend Actions (`backend/manage_api_clients.php`)
All requests require an authenticated `admin` session and JSON `POST` body with `action`:
- `create_requester` / `update_requester`: Validates `requester_name` (required, max 200), optional `organization_name` (max 200), optional `contact_email` (`chnIsValidEmail`), and optional `allowed_ip` (`FILTER_VALIDATE_IP`; `NULL` allows flexible token-only access).
- `toggle_requester`: Flips `requester.is_active` (`1` / `0`).
- `create_token`:
  - Validates `requester_id`, at least one permission from the 8-item `SET` (`patients:read`, `patients:write`, `cases:read`, `appointments:read`, `emergencies:read`, `hospitals:read`, `doctors:read`, `stats:read`), `expires_days` (`365`, `90`, or `0` for no expiration), and optional `rate_limit_per_minute` (`1..10000`, `NULL` defaults to `60` on the gateway).
  - Generates `chn_live_<64-hex>` (`bin2hex(random_bytes(32))`), stores only `hash('sha256', $rawToken)` in `api_auth_token.token` with `created_by_admin_id`, and returns `raw_token` once for the reveal modal.
- `revoke_token`: Sets `is_active = 0`, `revoked_at = NOW()`, `revoked_by_admin_id`, and `updated_by_admin_id`.

## Audit Log Visibility
- `pages/api-clients.php` displays the latest 40 rows from `api_call_log` (`requested_at`, `requester_name`, `request_method`, `endpoint`, `http_status`, `auth_result`, `client_ip`).
- Raw tokens, authorization headers, medical payloads, and PII query parameters are never stored or displayed.
