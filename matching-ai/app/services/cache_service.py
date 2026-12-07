from collections import OrderedDict
from threading import Lock

import numpy as np

CacheKey = tuple[str, str, str, str, str, str, str]


class EmbeddingCache:
    def __init__(self, capacity: int) -> None:
        self.capacity = capacity
        self.entries: OrderedDict[CacheKey, np.ndarray] = OrderedDict()
        self.lock = Lock()

    def get(self, key: CacheKey) -> np.ndarray | None:
        with self.lock:
            vector = self.entries.get(key)
            if vector is not None:
                self.entries.move_to_end(key)
            return vector

    def put(self, key: CacheKey, vector: np.ndarray) -> None:
        if self.capacity == 0:
            return
        with self.lock:
            self.entries[key] = vector
            self.entries.move_to_end(key)
            if len(self.entries) > self.capacity:
                self.entries.popitem(last=False)
