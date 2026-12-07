import unittest
from pathlib import Path
from types import SimpleNamespace
from unittest.mock import patch

import numpy as np

from app.services.encoder import TextEncoder
from app.services.model_loader import MODEL


class EncoderLayoutTests(unittest.TestCase):
    def test_singleton_cap_is_independent_of_neighbors_and_request_order(self):
        batch_counts = []

        def mock_tokenizer(texts):
            return [
                SimpleNamespace(ids=[len(title)], attention_mask=[1], type_ids=[0])
                for title in texts
            ]

        def peer_dependent_forward(inputs):
            ids = inputs["input_ids"]
            batch_counts.append(len(ids))
            return np.stack((ids.astype(float), np.full(ids.shape, ids.max(), dtype=float)), axis=-1)

        with patch("app.services.encoder.Tokenizer.from_file") as tokenizer:
            tokenizer.return_value.encode_batch.side_effect = mock_tokenizer
            encoder = TextEncoder(Path("fake.json"), peer_dependent_forward, MODEL.max_tokens, max_forward_batch=1)
            first = encoder.encode(["Laptop"])[0]
            second = encoder.encode(["A completely unrelated long title", "Laptop"])[1]
            third = encoder.encode(["Laptop", "Chair"])[0]

        np.testing.assert_array_equal(first, second)
        np.testing.assert_array_equal(first, third)
        self.assertEqual(batch_counts, [1] * 5)
        self.assertTrue(MODEL.artifact_version.endswith(";layout=int8-singleton-v1"))


if __name__ == "__main__":
    unittest.main()
