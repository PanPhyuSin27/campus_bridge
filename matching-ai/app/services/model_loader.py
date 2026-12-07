from dataclasses import dataclass
import hashlib
import os
from pathlib import Path

import numpy as np

from .encoder import TextEncoder, onnx_forward


@dataclass(frozen=True)
class ModelSpec:
    model: str
    revision: str
    runtime: str
    artifact: str
    artifact_sha256: str
    tokenizer_sha256: str
    runtime_version: str = "1.24.4"
    dimensions: int = 384
    max_tokens: int = 128
    input_format: str = "title-v1"
    layout: str = "int8-singleton-v1"

    @property
    def artifact_version(self) -> str:
        return f"{self.artifact}@sha256:{self.artifact_sha256};layout={self.layout}"

    def metadata(self) -> dict:
        return dict(
            model=self.model, revision=self.revision, runtime=self.runtime,
            runtime_version=self.runtime_version, artifact_version=self.artifact_version,
            dimensions=self.dimensions,
            input_format=self.input_format,
        )


MODEL = ModelSpec(
    model="sentence-transformers/paraphrase-multilingual-MiniLM-L12-v2",
    revision="e8f8c211226b894fcb81acc59f3b34ba3efd5f42",
    runtime="onnxruntime-cpu",
    artifact="onnx/model_quint8_avx2.onnx",
    artifact_sha256="98a01d88b7de996cdea58c32ca71208c09968d143798814b2ea09d3439dc334f",
    tokenizer_sha256="2c3387be76557bd40970cec13153b3bbf80407865484b209e655e5e4729076b8",
)


class ModelFilesError(RuntimeError):
    """The pinned model or its runtime could not be loaded."""


def sha256(path: Path) -> str:
    with path.open("rb") as stream:
        return hashlib.file_digest(stream, "sha256").hexdigest()


def verified_file(filename: str, expected_sha: str, *, download: bool) -> Path:
    try:
        from huggingface_hub import hf_hub_download, try_to_load_from_cache
    except ImportError:
        raise ModelFilesError("Hugging Face Hub could not be loaded. Run the AI setup script.") from None

    cached = try_to_load_from_cache(MODEL.model, filename, revision=MODEL.revision)
    if isinstance(cached, str):
        try:
            path = Path(cached)
            if sha256(path) == expected_sha:
                return path
        except OSError:
            pass

    if not download:
        raise ModelFilesError(
            f"Missing or invalid pinned artifact {filename}. Run the AI setup script to repair the cache."
        )

    try:
        path = Path(hf_hub_download(
            MODEL.model, filename, revision=MODEL.revision, token=False,
            force_download=isinstance(cached, str),
        ))
        if sha256(path) == expected_sha:
            return path
    except Exception as exc:
        raise ModelFilesError(
            f"Could not download or verify {filename} ({type(exc).__name__}). Check disk space and network access."
        ) from None
    raise ModelFilesError(f"SHA-256 mismatch for {filename}. The model was not loaded.")


def checked_embeddings(vectors: np.ndarray, count: int, dimensions: int) -> np.ndarray:
    if vectors.shape != (count, dimensions) or not np.isfinite(vectors).all():
        raise ValueError("The encoder returned invalid embeddings.")
    if not np.allclose(np.linalg.norm(vectors, axis=1), 1.0, atol=1e-5, rtol=0):
        raise ValueError("The encoder returned non-unit embeddings.")
    return vectors


def load_model(threads: int, *, download: bool = False) -> TextEncoder:
    from importlib.metadata import PackageNotFoundError, version

    try:
        runtime_version = version("onnxruntime")
    except PackageNotFoundError:
        raise ModelFilesError("ONNX Runtime is missing. Run the AI setup script.") from None
    if runtime_version != MODEL.runtime_version:
        raise ModelFilesError("CPU inference runtime version differs from the lock. Run the AI setup script.")
    os.environ.setdefault("TOKENIZERS_PARALLELISM", "false")
    graph = verified_file(MODEL.artifact, MODEL.artifact_sha256, download=download)
    tokenizer = verified_file("tokenizer.json", MODEL.tokenizer_sha256, download=download)
    try:
        forward = onnx_forward(graph, threads)
    except ImportError:
        raise ModelFilesError(
            "ONNX Runtime could not be loaded. Run the AI setup script. "
            "On Windows, check the x64 Visual C++ runtime."
        ) from None
    # INT8 activation ranges otherwise depend on the neighboring rows in the batch.
    encoder = TextEncoder(tokenizer, forward, MODEL.max_tokens, max_forward_batch=1)
    checked_embeddings(encoder.encode(["Laptop", "ဂဏန်းတွက်စက်"]), 2, MODEL.dimensions)
    return encoder
