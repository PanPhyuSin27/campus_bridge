from concurrent.futures import ThreadPoolExecutor
from dataclasses import replace
from hashlib import sha256
from pathlib import Path
from tempfile import TemporaryDirectory
from threading import Event
import time
import unittest
from unittest.mock import patch

from fastapi.testclient import TestClient
import numpy as np

from app.config import Settings
from app.main import create_app
from app.services.cache_service import EmbeddingCache
from app.services.embedding_service import EmbeddingService
from app.services.model_loader import MODEL, ModelFilesError, verified_file


class StubEncoder:
    def __init__(self):
        self.calls = []

    def encode(self, texts):
        texts = list(texts)
        self.calls.append(texts)
        vectors = np.zeros((len(texts), 384))
        for row, title in zip(vectors, texts, strict=True):
            row[int.from_bytes(sha256(title.encode()).digest()[:4]) % 384] = 1
        return vectors


def wait_for_ready(client):
    deadline = time.monotonic() + 3
    while time.monotonic() < deadline:
        response = client.get("/health/ready")
        if response.status_code == 200:
            return response
        time.sleep(0.01)
    raise AssertionError("Mock model did not become ready")


class ApiTests(unittest.TestCase):
    def setUp(self):
        self.encoder = StubEncoder()
        self.client = self.enterContext(TestClient(create_app(Settings(), lambda _: self.encoder)))
        self.ready = wait_for_ready(self.client)

    def test_liveness_and_model_metadata(self):
        self.assertEqual(self.client.get("/health/live").json(), {"status": "live"})
        self.assertEqual(self.ready.json(), {"status": "ready", **MODEL.metadata()})

    def test_single_english_burmese_and_mixed_title(self):
        for title in ["Laptop", "ဂဏန်းတွက်စက်", "Laptop အိတ်"]:
            with self.subTest(title=title):
                response = self.client.post("/v1/embeddings", json={"texts": [title]})
                self.assertEqual(response.status_code, 200)
                payload = response.json()
                for key, value in MODEL.metadata().items():
                    self.assertEqual(payload[key], value)
                vectors = np.asarray(payload["embeddings"])
                self.assertEqual(vectors.shape, (1, 384))
                self.assertTrue(np.isfinite(vectors).all())
                np.testing.assert_allclose(np.linalg.norm(vectors, axis=1), [1])

    def test_valid_batch_preserves_order_and_deduplicates(self):
        titles = ["Laptop", "Laptop အိတ်", "ဂဏန်းတွက်စက်", " Laptop "]
        response = self.client.post("/v1/embeddings", json={"texts": titles})
        self.assertEqual(response.status_code, 200)
        self.assertEqual(self.encoder.calls, [["Laptop", "Laptop အိတ်", "ဂဏန်းတွက်စက်"]])
        vectors = response.json()["embeddings"]
        self.assertEqual(vectors[0], vectors[3])
        for index, title in enumerate(titles):
            payload = self.client.post("/v1/embeddings", json={"texts": [title]}).json()
            self.assertEqual(vectors[index], payload["embeddings"][0])
        self.assertEqual(len(self.encoder.calls), 1)

    def test_validation_rejects_empty_invalid_and_oversized_input(self):
        for payload in ({}, {"texts": []}, {"texts": [42]}, {"texts": [True]},
                        {"texts": "Laptop"}, {"texts": [" "]}, {"texts": ["x" * 181]},
                        {"texts": [None]}, {"texts": ["Pinned title"], "extra": True}):
            with self.subTest(payload=payload):
                response = self.client.post("/v1/embeddings", json=payload)
                self.assertEqual(response.status_code, 422)
                self.assertEqual(response.json()["detail"]["code"], "invalid_texts")
                self.assertNotIn("Pinned title", response.text)
        response = self.client.post("/v1/embeddings", json={"texts": ["Laptop"] * 33})
        self.assertEqual(response.status_code, 413)
        response = self.client.post("/v1/embeddings", json={"texts": ["x" * 66_000]})
        self.assertEqual(response.status_code, 413)
        response = self.client.post(
            "/v1/embeddings", content=(b"x" * 33_000 for _ in range(2)),
            headers={"content-type": "application/json"},
        )
        self.assertEqual(response.status_code, 413)
        response = self.client.post("/v1/embeddings", content=b"{", headers={"content-type": "application/json"})
        self.assertEqual(response.status_code, 422)
        self.assertEqual(self.client.post("/v1/embeddings", content=b"plain").status_code, 415)
        self.assertEqual(self.encoder.calls, [])

    def test_non_unit_or_non_finite_inference_fails_without_cache_pollution(self):
        for vectors in (np.full((1, 384), np.nan), np.zeros((1, 384)), np.zeros((1, 383))):
            with self.subTest(shape=vectors.shape):
                with patch.object(self.encoder, "encode", return_value=vectors):
                    response = self.client.post("/v1/embeddings", json={"texts": ["Laptop"]})
                self.assertEqual(response.status_code, 503)
                self.assertEqual(response.json()["detail"]["code"], "inference_failed")
        response = self.client.post("/v1/embeddings", json={"texts": ["Laptop"]})
        self.assertEqual(response.status_code, 200)
        self.assertEqual(self.encoder.calls, [["Laptop"]])

    def test_inference_exception_has_safe_response(self):
        with patch.object(self.encoder, "encode", side_effect=RuntimeError("private-model-path")):
            response = self.client.post("/v1/embeddings", json={"texts": ["Sensitive listing"]})
        self.assertEqual(response.status_code, 503)
        self.assertNotIn("private-model-path", response.text)
        self.assertNotIn("Sensitive listing", response.text)

    def test_configured_internal_token(self):
        app = create_app(Settings(api_token="service-test-token"), lambda _: self.encoder)
        with TestClient(app) as client:
            wait_for_ready(client)
            body = {"texts": ["Laptop"]}
            self.assertEqual(client.post("/v1/embeddings", json=body).status_code, 401)
            headers = {"Authorization": "Bearer wrong"}
            self.assertEqual(client.post("/v1/embeddings", json=body, headers=headers).status_code, 401)
            headers = {"Authorization": "Bearer service-test-token"}
            self.assertEqual(client.post("/v1/embeddings", json=body, headers=headers).status_code, 200)


class LifecycleTests(unittest.TestCase):
    def test_ready_returns_unavailable_while_the_model_loads(self):
        release = Event()

        def factory(_):
            if not release.wait(timeout=3):
                raise TimeoutError()
            return StubEncoder()

        with TestClient(create_app(Settings(), factory)) as client:
            try:
                self.assertEqual(client.get("/health/live").status_code, 200)
                response = client.get("/health/ready")
                self.assertEqual(response.status_code, 503)
                self.assertEqual(response.json()["status"], "loading")
                response = client.post("/v1/embeddings", json={"texts": ["Laptop"]})
                self.assertEqual(response.status_code, 503)
                self.assertEqual(response.json()["detail"]["code"], "model_not_ready")
            finally:
                release.set()
            wait_for_ready(client)

    def test_live_process_can_report_a_missing_model(self):
        attempted = Event()

        def factory(_):
            attempted.set()
            raise ModelFilesError("Missing pinned artifact; run setup.")

        with TestClient(create_app(Settings(), factory)) as client:
            self.assertTrue(attempted.wait(timeout=3))
            deadline = time.monotonic() + 3
            while time.monotonic() < deadline:
                response = client.get("/health/ready")
                if response.json()["status"] == "unavailable":
                    break
                time.sleep(0.01)
            self.assertEqual(response.status_code, 503)
            self.assertEqual(response.json()["status"], "unavailable")
            self.assertEqual(client.get("/health/live").status_code, 200)

    def test_concurrent_overload_is_rejected_and_slot_is_released(self):
        busy = Event()
        release = Event()
        encoder = StubEncoder()
        original_encode = encoder.encode

        def blocking_encode(titles):
            busy.set()
            if not release.wait(timeout=3):
                raise TimeoutError()
            return original_encode(titles)

        encoder.encode = blocking_encode
        with TestClient(create_app(Settings(), lambda _: encoder)) as client, ThreadPoolExecutor() as pool:
            wait_for_ready(client)
            first = pool.submit(client.post, "/v1/embeddings", json={"texts": ["First"]})
            try:
                self.assertTrue(busy.wait(timeout=3))
                response = client.post("/v1/embeddings", json={"texts": ["Second"]})
                self.assertEqual(response.status_code, 429)
                self.assertEqual(response.headers["Retry-After"], "1")
                self.assertEqual(client.get("/health/live").status_code, 200)
            finally:
                release.set()
            self.assertEqual(first.result(timeout=3).status_code, 200)
            self.assertEqual(client.post("/v1/embeddings", json={"texts": ["Second"]}).status_code, 200)
            self.assertEqual(encoder.calls, [["First"], ["Second"]])


class CacheTests(unittest.TestCase):
    def test_lru_evicts_oldest_entry_and_reuses_hits(self):
        encoder = StubEncoder()
        service = EmbeddingService(encoder, MODEL, EmbeddingCache(2))
        for text in ["a", "b", "a", "c", "a", "b"]:
            service.embed([text])
        self.assertEqual(encoder.calls, [["a"], ["b"], ["c"], ["b"]])

    def test_shared_cache_isolated_by_model_revision_format_runtime_and_artifact(self):
        cache = EmbeddingCache(16)
        encoder = StubEncoder()
        for spec in (MODEL, replace(MODEL, model="different"), replace(MODEL, revision="next"),
                     replace(MODEL, input_format="next"), replace(MODEL, runtime="different"),
                     replace(MODEL, runtime_version="next"), replace(MODEL, artifact_sha256="different"),
                     replace(MODEL, layout="dynamic")):
            service = EmbeddingService(encoder, spec, cache)
            service.embed(["Laptop", "Laptop"])
            service.embed(["Laptop"])
        self.assertEqual(encoder.calls, [["Laptop"]] * 8)

    def test_zero_capacity_disables_reuse(self):
        encoder = StubEncoder()
        service = EmbeddingService(encoder, MODEL, EmbeddingCache(0))
        service.embed(["Laptop"])
        service.embed(["Laptop"])
        self.assertEqual(encoder.calls, [["Laptop"]] * 2)


class IntegrityTests(unittest.TestCase):
    def test_local_cache_verifies_digest_without_downloading(self):
        with TemporaryDirectory() as directory:
            artifact = Path(directory) / "model.onnx"
            artifact.write_bytes(b"test artifact")
            digest = sha256(b"test artifact").hexdigest()
            with patch("huggingface_hub.try_to_load_from_cache", return_value=str(artifact)), \
                    patch("huggingface_hub.hf_hub_download") as download:
                self.assertEqual(verified_file("model.onnx", digest, download=False), artifact)
                artifact.write_bytes(b"corrupted")
                with self.assertRaises(ModelFilesError):
                    verified_file("model.onnx", digest, download=False)
                download.assert_not_called()

    def test_non_loopback_requires_internal_token(self):
        with patch.dict("os.environ", {"MATCHING_AI_HOST": "0.0.0.0", "MATCHING_AI_API_TOKEN": ""}):
            with self.assertRaisesRegex(ValueError, "API_TOKEN"):
                Settings.from_env()
