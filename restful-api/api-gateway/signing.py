from __future__ import annotations

import hashlib
import hmac
import time


def build_internal_headers(
    *,
    method: str,
    route_path: str,
    raw_body: bytes,
    client_ip: str,
    internal_api_key: str,
    hmac_secret: str,
    timestamp: int | None = None,
) -> dict[str, str]:
    """Build signed internal gateway headers matching restful-api/v1/bootstrap.php."""
    ts = str(int(time.time()) if timestamp is None else timestamp)
    body_text = raw_body.decode("utf-8") if raw_body else ""
    canonical = f"{method.upper()}\n{route_path}\n{ts}\n{client_ip}\n{body_text}"
    signature = hmac.new(
        hmac_secret.encode("utf-8"),
        canonical.encode("utf-8"),
        hashlib.sha256,
    ).hexdigest()

    return {
        "X-Internal-Key": internal_api_key,
        "X-Timestamp": ts,
        "X-Client-IP": client_ip,
        "X-Signature": signature,
    }
