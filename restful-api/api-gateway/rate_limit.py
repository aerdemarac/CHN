from __future__ import annotations

import time
from collections import deque
from threading import Lock


class SlidingWindowRateLimiter:
    """Lightweight in-memory sliding-window rate limiter suited for Pi Zero W."""

    def __init__(self, window_seconds: int = 60, max_buckets: int = 2048) -> None:
        self._window = window_seconds
        self._max_buckets = max_buckets
        self._buckets: dict[str, deque[float]] = {}
        self._lock = Lock()

    def allow(self, key: str, limit: int) -> tuple[bool, int]:
        now = time.monotonic()
        cutoff = now - self._window

        with self._lock:
            if key not in self._buckets and len(self._buckets) >= self._max_buckets:
                stale_keys = [k for k, q in self._buckets.items() if not q or q[-1] <= cutoff]
                for k in stale_keys:
                    del self._buckets[k]
                if len(self._buckets) >= self._max_buckets:
                    oldest_key = next(iter(self._buckets))
                    del self._buckets[oldest_key]

            q = self._buckets.setdefault(key, deque())
            while q and q[0] <= cutoff:
                q.popleft()

            if len(q) >= limit:
                retry_after = max(1, int(self._window - (now - q[0])))
                return False, retry_after

            q.append(now)
            return True, 0
