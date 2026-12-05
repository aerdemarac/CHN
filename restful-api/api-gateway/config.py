from __future__ import annotations

import os
from dataclasses import dataclass
from pathlib import Path
from dotenv import load_dotenv

load_dotenv(Path(__file__).resolve().parent / ".env")


@dataclass(frozen=True)
class Settings:
    chn_base_url: str
    internal_api_key: str
    internal_hmac_secret: str
    default_rate_limit_per_minute: int
    request_timeout_seconds: float


def get_settings() -> Settings:
    return Settings(
        chn_base_url=os.getenv("CHN_BASE_URL", "http://127.0.0.1/CHN/restful-api/v1").rstrip("/"),
        internal_api_key=os.getenv("INTERNAL_API_KEY", ""),
        internal_hmac_secret=os.getenv("INTERNAL_HMAC_SECRET", ""),
        default_rate_limit_per_minute=max(1, int(os.getenv("DEFAULT_RATE_LIMIT_PER_MINUTE", "60"))),
        request_timeout_seconds=max(1.0, float(os.getenv("REQUEST_TIMEOUT_SECONDS", "10"))),
    )
