"""Tokenization and pooling shared by the service and the benchmark."""

from collections.abc import Callable, Sequence
from pathlib import Path

import numpy as np
from tokenizers import Tokenizer


class TextEncoder:
    def __init__(
        self, tokenizer_path: Path, forward: Callable, max_tokens: int, prefix: str = "",
        max_forward_batch: int | None = None,
    ) -> None:
        self.tokenizer = Tokenizer.from_file(str(tokenizer_path))
        self.tokenizer.enable_truncation(max_length=max_tokens)
        pad_id = self.tokenizer.token_to_id("<pad>")
        if pad_id is None:
            raise ValueError("The tokenizer must define a padding token.")
        self.tokenizer.enable_padding(pad_id=pad_id, pad_token="<pad>")
        self.forward = forward
        self.prefix = prefix
        self.max_forward_batch = max_forward_batch

    def encode(self, texts: Sequence[str], batch_size: int = 32) -> np.ndarray:
        if self.max_forward_batch is not None:
            batch_size = min(batch_size, self.max_forward_batch)
        vectors = []
        for start in range(0, len(texts), batch_size):
            batch = self.tokenizer.encode_batch([
                self.prefix + text for text in texts[start : start + batch_size]
            ])
            inputs = {
                key: np.asarray([getattr(item, field) for item in batch], dtype=np.int64)
                for key, field in (
                    ("input_ids", "ids"), ("attention_mask", "attention_mask"),
                    ("token_type_ids", "type_ids"),
                )
            }
            hidden = self.forward(inputs)
            mask = inputs["attention_mask"][..., None]
            pooled = (hidden * mask.astype(hidden.dtype)).sum(axis=1) / mask.sum(axis=1)
            vectors.append(pooled / np.linalg.norm(pooled, axis=1, keepdims=True))
        return np.vstack(vectors)


def onnx_forward(graph: Path, threads: int) -> Callable:
    import onnxruntime as ort

    options = ort.SessionOptions()
    options.intra_op_num_threads = threads
    options.inter_op_num_threads = 1
    session = ort.InferenceSession(str(graph), sess_options=options, providers=["CPUExecutionProvider"])
    input_names = [entry.name for entry in session.get_inputs()]
    output_name = next(entry.name for entry in session.get_outputs() if len(entry.shape) == 3)

    def forward(inputs: dict[str, np.ndarray]) -> np.ndarray:
        return session.run([output_name], {name: inputs[name] for name in input_names})[0]

    return forward
