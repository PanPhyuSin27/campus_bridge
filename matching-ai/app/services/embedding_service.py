from collections.abc import Sequence
from hashlib import sha256
from typing import Protocol

import numpy as np

from .cache_service import CacheKey, EmbeddingCache
from .model_loader import ModelSpec, checked_embeddings


class Encoder(Protocol):
    def encode(self, texts: Sequence[str]) -> np.ndarray: ...


class EmbeddingService:
    def __init__(self, encoder: Encoder, spec: ModelSpec, cache: EmbeddingCache) -> None:
        self.encoder = encoder
        self.spec = spec
        self.cache = cache

    def key(self, title: str) -> CacheKey:
        return (
            self.spec.model, self.spec.revision, self.spec.input_format, self.spec.runtime, self.spec.runtime_version,
            self.spec.artifact_version, sha256(title.encode("utf-8")).hexdigest(),
        )

    def embed(self, titles: list[str]) -> list[list[float]]:
        # The benchmark trims surrounding whitespace as well. Preserve casing and Unicode.
        titles = [title.strip() for title in titles]
        keys_by_title = {title: self.key(title) for title in dict.fromkeys(titles)}
        vectors = {}
        misses = []
        for title, key in keys_by_title.items():
            cached = self.cache.get(key)
            if cached is None:
                misses.append(title)
            else:
                vectors[title] = cached
        if misses:
            encoded = checked_embeddings(self.encoder.encode(misses), len(misses), self.spec.dimensions)
            for title, vector in zip(misses, encoded, strict=True):
                stored = vector.astype(np.float32, copy=True)
                stored.flags.writeable = False
                vectors[title] = stored
                self.cache.put(keys_by_title[title], stored)
        return [vectors[title].tolist() for title in titles]
