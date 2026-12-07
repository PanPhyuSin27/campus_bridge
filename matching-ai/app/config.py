from dataclasses import dataclass, field
from ipaddress import ip_address
import os
from pathlib import Path

from dotenv import load_dotenv

SERVICE_ROOT = Path(__file__).resolve().parents[1]


def integer(name: str, default: int, low: int, high: int) -> int:
    try:
        value = int(os.getenv(f"MATCHING_AI_{name}", str(default)))
    except ValueError:
        value = low - 1
    if not low <= value <= high:
        raise ValueError(f"MATCHING_AI_{name} must be an integer between {low} and {high}.")
    return value


@dataclass(frozen=True)
class Settings:
    host: str = "127.0.0.1"
    port: int = 8001
    api_token: str = field(default="", repr=False)
    threads: int = 2
    concurrency: int = 1
    max_batch: int = 32
    max_text_chars: int = 180
    max_body_bytes: int = 65_536
    cache_entries: int = 2048

    @classmethod
    def from_env(cls) -> "Settings":
        load_dotenv(SERVICE_ROOT / ".env")
        host = os.getenv("MATCHING_AI_HOST", cls.host)
        token = os.getenv("MATCHING_AI_API_TOKEN", "")
        try:
            is_loopback = ip_address(host).is_loopback
        except ValueError:
            raise ValueError("MATCHING_AI_HOST must be an IP address.") from None
        if not is_loopback and not token:
            raise ValueError("MATCHING_AI_API_TOKEN is required for a non-loopback bind.")
        if token and (not token.isascii() or any(not 33 <= ord(char) <= 126 for char in token)):
            raise ValueError("MATCHING_AI_API_TOKEN must contain visible ASCII characters only.")
        return cls(
            host=host,
            port=integer("PORT", cls.port, 1, 65_535),
            api_token=token,
            threads=integer("THREADS", cls.threads, 1, 8),
            concurrency=integer("CONCURRENCY", cls.concurrency, 1, 4),
            max_batch=integer("MAX_BATCH", cls.max_batch, 1, 128),
            max_text_chars=integer("MAX_TEXT_CHARS", cls.max_text_chars, 1, 512),
            max_body_bytes=integer("MAX_BODY_BYTES", cls.max_body_bytes, 256, 262_144),
            cache_entries=integer("CACHE_ENTRIES", cls.cache_entries, 0, 16_384),
        )
