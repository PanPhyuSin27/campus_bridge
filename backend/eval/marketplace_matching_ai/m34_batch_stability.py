"""Replay fresh M3.4 pairs with the pinned encoder under different batch layouts."""

import json
import sys
from collections.abc import Sequence
from itertools import batched
from pathlib import Path

import numpy as np

ROOT = Path(__file__).resolve().parent
RESULTS = ROOT / "results"
sys.path.insert(0, str(ROOT.parents[2] / "matching-ai"))

from app.services.cache_service import EmbeddingCache
from app.services.embedding_service import EmbeddingService
from app.services.model_loader import MODEL, load_model


def compare():
    cases = json.loads((ROOT.parent / "marketplace_matching" / "m34_pairs.json").read_text())
    evaluation = {
        "calibration": json.loads((RESULTS / "m34-calibrate.json").read_text()),
        "heldout": json.loads((RESULTS / "m34-evaluate.json").read_text()),
    }
    cutoff = evaluation["calibration"]["threshold"]
    margin = evaluation["calibration"]["margin"]
    assert evaluation["heldout"]["threshold"] == cutoff
    wanted = [row["wanted"] for row in cases]
    offered = [row["offered"] for row in cases]
    titles = list(dict.fromkeys(wanted + offered))
    base = {
        (row["id"], row["direction"]): row
        for result in evaluation.values() for row in result["methods"]["improved"]["rows"]
    }

    encoder = load_model(2)
    singleton = dict(zip(titles, encoder.encode(titles, 1), strict=True))

    def similarity(a: Sequence[float], b: Sequence[float]) -> float:
        return float(np.asarray(a) @ np.asarray(b) / (np.linalg.norm(a) * np.linalg.norm(b)))

    separate_wanted = encoder.encode(wanted, 32)
    separate_offered = encoder.encode(offered, 32)
    cache = EmbeddingService(encoder, MODEL, EmbeddingCache(2048))
    for chunk in batched(titles, 32):
        cache.embed(list(chunk))

    rows = []
    for index, pair in enumerate(cases):
        a, b = pair["wanted"], pair["offered"]
        same = encoder.encode([a, b])
        cached = cache.embed([a, b])
        assert cached == list(reversed(cache.embed([b, a])))
        scores = {
            "singleton": similarity(singleton[a], singleton[b]),
            "same_batch": similarity(same[0], same[1]),
            "different_batches": similarity(separate_wanted[index], separate_offered[index]),
            "cache_hit": similarity(*cached),
        }
        rows.append({
            "id": pair["id"], "split": pair["split"], "language": pair["language"],
            "label": pair["label"], "scores": scores, "score_range": max(scores.values()) - min(scores.values()),
            "possible_rescue": any(not base[(pair["id"], d)]["predicted"]
                                   and base[(pair["id"], d)]["incompatibility"] is None for d in ("A", "B")),
        })

    def disagreements(threshold, split):
        return [
            row["id"] for row in rows if row["split"] == split and row["possible_rescue"]
            and min(row["scores"].values()) < threshold <= max(row["scores"].values())
        ]

    report = {
        "model_revision": MODEL.revision, "artifact": MODEL.artifact, "pairs": len(rows), "unique_titles": len(titles),
        "max_pair_range": max(row["score_range"] for row in rows),
        "mean_pair_range": sum(row["score_range"] for row in rows) / len(rows),
        "cache_repeat_agreement": True,
        "base_cutoff": cutoff, "guarded_cutoff": cutoff + margin,
        "unguarded_rescue_disagreement": {s: disagreements(cutoff, s) for s in evaluation},
        "guarded_rescue_disagreement": {s: disagreements(cutoff + margin, s) for s in evaluation},
        "nearest_guarded_cutoff": sorted(
            (row for row in rows if row["possible_rescue"]),
            key=lambda row: abs(row["scores"]["singleton"] - (cutoff + margin)),
        )[:5],
        "rows": rows,
    }
    (RESULTS / "m34-batch-stability.json").write_text(json.dumps(report, indent=2) + "\n")
    print(json.dumps({key: value for key, value in report.items() if key != "rows"}, indent=2))


if __name__ == "__main__":
    compare()
