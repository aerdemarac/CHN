from __future__ import annotations

import hashlib
import hmac
import sys
from pathlib import Path

from fastapi.testclient import TestClient

sys.path.insert(0, str(Path(__file__).resolve().parents[1]))

import main as gw  # noqa: E402
from rate_limit import SlidingWindowRateLimiter  # noqa: E402
from signing import build_internal_headers  # noqa: E402


def test_build_internal_headers_matches_php_canonical():
    headers = build_internal_headers(
        method="POST",
        route_path="/patients/lookup",
        raw_body=b'{"national_id":"12345678901"}',
        client_ip="203.0.113.10",
        internal_api_key="my-key",
        hmac_secret="my-secret",
        timestamp=1700000000,
    )
    canonical = 'POST\n/patients/lookup\n1700000000\n203.0.113.10\n{"national_id":"12345678901"}'
    expected_sig = hmac.new(b"my-secret", canonical.encode("utf-8"), hashlib.sha256).hexdigest()

    assert headers["X-Internal-Key"] == "my-key"
    assert headers["X-Timestamp"] == "1700000000"
    assert headers["X-Client-IP"] == "203.0.113.10"
    assert headers["X-Signature"] == expected_sig


def test_missing_bearer_token_returns_401():
    with TestClient(gw.app) as client:
        res = client.get("/api/v1/hospitals")
        assert res.status_code == 401
        body = res.json()
        assert body["ok"] is False
        assert body["error"] == "MISSING_TOKEN"


def test_lookup_requires_national_id_or_email():
    with TestClient(gw.app) as client:
        res = client.post(
            "/api/v1/patients/lookup",
            headers={"Authorization": "Bearer chn_live_test"},
            json={},
        )
        assert res.status_code == 422


def test_rate_limiter_blocks_over_limit():
    limiter = SlidingWindowRateLimiter(window_seconds=60)
    assert limiter.allow("tok1", 2)[0] is True
    assert limiter.allow("tok1", 2)[0] is True
    allowed, retry_after = limiter.allow("tok1", 2)
    assert allowed is False


def test_create_department_requires_bearer_token():
    with TestClient(gw.app) as client:
        res = client.post(
            "/api/v1/departments",
            json={"hospital_id": 1, "department_key": "cardiology"},
        )
        assert res.status_code == 401
        assert res.json()["error"] == "MISSING_TOKEN"


def test_create_department_validates_payload():
    with TestClient(gw.app) as client:
        res = client.post(
            "/api/v1/departments",
            headers={"Authorization": "Bearer chn_live_test"},
            json={"hospital_id": 0, "department_key": ""},
        )
        assert res.status_code == 422
    assert retry_after >= 1
