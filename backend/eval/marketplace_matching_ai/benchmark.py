#!/usr/bin/env python3
"""Offline Marketplace CPU benchmark using the production PHP pair scorer."""

from __future__ import annotations

import argparse
import hashlib
import importlib.metadata
import json
import math
import platform
import statistics
import subprocess
import sys
import time
from pathlib import Path

import numpy as np

ROOT = Path(__file__).resolve().parent
sys.path.insert(0, str(ROOT.parents[2] / "matching-ai"))
from app.services.encoder import TextEncoder, onnx_forward

RULE_DIR = ROOT.parent / "marketplace_matching"
DATASET = RULE_DIR / "dataset.json"
RESULTS = ROOT / "results"
MODELS = {
    "intfloat/multilingual-e5-small": ("614241f622f53c4eeff9890bdc4f31cfecc418b3", 512),
    "intfloat/multilingual-e5-base": ("d128750597153bb5987e10b1c3493a34e5a4502a", 512),
    "sentence-transformers/paraphrase-multilingual-MiniLM-L12-v2": (
        "e8f8c211226b894fcb81acc59f3b34ba3efd5f42", 128
    ),
}
SPLITS = ("calibration", "heldout", "diagnostic")
FORMATS = ("title", "title_description")
COUNTS = ("n", "tp", "fp", "tn", "fn", "positive", "negative")


def pair_text(pair, side, variant):
    title = (pair[side].get("title") or "").strip()
    description = (pair[side].get("description") or "").strip()
    return f"{title}. {description}".strip(" .") if description and variant != "title" else title


def load_rule_scores():
    scores = {}
    for direction in ("A", "B"):
        result = subprocess.run(
            ["php", str(RULE_DIR / "run_rule_based.php"), "--json", "--direction=" + direction],
            cwd=ROOT.parents[1], capture_output=True, encoding="utf-8", check=True,
        )
        scores[direction] = {
            row["id"]: row for split in json.loads(result.stdout)["splits"].values()
            for row in split["rows"]
        }
    return scores


class SemanticScorer(TextEncoder):
    def __init__(self, snapshot, model_name, max_length, threads, onnx):
        if onnx:
            forward = onnx_forward(onnx, threads)
        else:
            import torch
            from transformers import AutoModel

            torch.set_num_threads(threads)
            torch.set_num_interop_threads(1)
            model = AutoModel.from_pretrained(
                snapshot, use_safetensors=True, local_files_only=True,
            ).eval()

            def forward(inputs):
                with torch.inference_mode():
                    return model(**{
                        key: torch.from_numpy(array) for key, array in inputs.items()
                    }).last_hidden_state.numpy()

        prefix = "query: " if model_name.startswith("intfloat/") else ""
        super().__init__(snapshot / "tokenizer.json", forward, max_length, prefix)


def metrics(labels, predictions):
    tp = int(np.count_nonzero(labels & predictions))
    fp = int(np.count_nonzero(~labels & predictions))
    tn = int(np.count_nonzero(~labels & ~predictions))
    fn = int(np.count_nonzero(labels & ~predictions))

    def rate(numerator, denominator):
        return round(numerator / denominator, 4) if denominator else None

    return dict(
        n=len(labels), tp=tp, fp=fp, tn=tn, fn=fn, positive=tp + fn, negative=tn + fp,
        precision=rate(tp, tp + fp), recall=rate(tp, tp + fn),
        f1=rate(2 * tp, 2 * tp + fp + fn), accuracy=rate(tp + tn, len(labels)),
    )


def summarize(rows, predicted, use_relevance):
    labels = np.array([r["relevance" if use_relevance else "label"] for r in rows], dtype=bool)
    aggregate = metrics(labels, predicted)
    report = {"aggregate": aggregate, "rows": [
        dict(row, expected=bool(label), predicted=bool(pred))
        for row, label, pred in zip(rows, labels, predicted, strict=True)
    ]}
    for key in ("direction", "language", "subgroup"):
        buckets = {}
        for group in sorted({row[key] for row in rows}):
            mask = np.array([r[key] == group for r in rows])
            buckets[group] = metrics(labels[mask], predicted[mask])
        for count in COUNTS:
            assert sum(bucket[count] for bucket in buckets.values()) == aggregate[count], (key, count)
        report[f"by_{key}"] = buckets
    return report


def legacy_cosines(path, model, pairs, forward, scorer, batch_size):
    if path is None:
        return {}
    payload = json.loads(path.read_text(encoding="utf-8"))
    assert payload["model"] == model and "schema_version" not in payload
    saved = {
        row["id"]: row for split in ("calibration", "heldout")
        for row in payload["scorers"]["semantic"][split]["rows"]
    }
    shared = [pair for pair in pairs if pair["id"] in saved]
    for pair in shared:
        old, new = saved[pair["id"]], forward[pair["id"]]
        assert (old["split"], old["subgroup"]) == (pair["split"], pair["subgroup"])
        assert all(old[key] == new[key] for key in ("language", "label", "same_category"))
        assert old["rule"] == new["score"]
        assert math.isfinite(old["cosine"]) and abs(old["cosine"]) <= 1.0001

    # Legacy JSON has no dataset fingerprint. Spot-check each type of input with the pinned weights.
    with_descriptions = [
        p for p in shared if any(p[side]["description"] for side in ("source", "candidate"))
    ]
    probes = [shared[0], shared[len(shared) // 2], shared[-1], *with_descriptions]
    vectors = scorer.encode(
        [pair_text(p, s, "title_description") for p in probes for s in ("source", "candidate")],
        batch_size,
    )
    for index, pair in enumerate(probes):
        measured = float(vectors[2 * index] @ vectors[2 * index + 1])
        assert abs(measured - saved[pair["id"]]["cosine"]) < 0.0001, pair["id"]
    return {p["id"]: saved[p["id"]]["cosine"] for p in shared}


def measure(scorer, texts, batch_size, batch_counts):
    def timed(batch):
        wall, cpu = time.perf_counter(), time.process_time()
        output = scorer.encode(batch, batch_size)
        return output, time.perf_counter() - wall, time.process_time() - cpu

    first, cold_wall, cold_cpu = timed(texts[:1])
    warm = [timed([text]) for text in texts[:30]]
    warm_ms = sorted(wall * 1000 for _, wall, _ in warm)
    batches = {}
    for size in batch_counts:
        batch = [texts[index % len(texts)] for index in range(size)]
        _, wall, cpu = timed(batch)
        batches[size] = dict(
            wall_ms=round(wall * 1000, 2), cpu_s=round(cpu, 4),
            cpu_percent_one_core=round(100 * cpu / wall, 1), texts_per_s=round(size / wall, 2),
        )
    return dict(
        embedding_dimensions=first.shape[1], cold_one_ms=round(cold_wall * 1000, 2),
        cold_one_cpu_ms=round(cold_cpu * 1000, 2),
        warm_one_median_ms=round(statistics.median(warm_ms), 2),
        warm_one_p95_ms=round(warm_ms[math.ceil(len(warm_ms) * 0.95) - 1], 2),
        warm_one_samples=len(warm_ms),
        warm_cpu_percent_one_core=round(100 * sum(cpu for _, _, cpu in warm)
                                         / sum(wall for _, wall, _ in warm), 1),
        request_batch_sizes=batches, inference_chunk_size=batch_size,
    )


def peak_rss_mib():
    try:
        import resource
    except ImportError:
        return None
    units = 1024 ** 2 if platform.system() == "Darwin" else 1024
    return round(resource.getrusage(resource.RUSAGE_SELF).ru_maxrss / units, 2)


def evaluate_variant(pairs, rule_scores, scorer, variant, legacy, batch_size):
    reused = {
        p["id"]: legacy[p["id"]] for p in pairs
        if p["id"] in legacy and (
            variant == "title_description" or all(not p[s]["description"] for s in ("source", "candidate"))
        )
    }
    missing = [p for p in pairs if p["id"] not in reused]
    texts = list(dict.fromkeys(pair_text(p, s, variant) for p in missing for s in ("source", "candidate")))
    embeddings = dict(zip(texts, scorer.encode(texts, batch_size), strict=True)) if texts else {}
    cosines = dict(reused)
    for pair in missing:
        a, b = (embeddings[pair_text(pair, side, variant)] for side in ("source", "candidate"))
        cosines[pair["id"]] = float(a @ b)

    all_rows = {
        split: [
            dict(rule_scores[direction][p["id"]], direction=direction, cosine=cosines[p["id"]])
            for p in pairs if p["split"] == split for direction in ("A", "B")
        ] for split in SPLITS
    }

    def signals(rows):
        return {
            "semantic": np.array([r["cosine"] for r in rows]),
            "rule": np.array([r["score"] / 100 for r in rows]),
            "title": np.array([r["title_score"] for r in rows]),
            "category": np.array([r["category_score"] for r in rows]),
            "description": np.array([r["description_score"] for r in rows]),
            "gate": np.array([r["same_category"] and r["incompatibility"] is None for r in rows]),
            "fallback": np.array([r["predicted"] for r in rows]),
        }

    def fit(score, gate):
        labels = np.array([r["label"] for r in all_rows["calibration"]])
        # Check every operating point. Prefer precision at equal F1, then a stricter cutoff.
        def objective(cutoff):
            m = metrics(labels, (score >= cutoff) & gate)
            return m["f1"] or 0, m["precision"] or 0, cutoff

        candidates = np.append(np.unique(score), np.nextafter(score.max(), np.inf))
        return float(max(candidates, key=objective))

    def proposed(s):
        return 0.40 * s["semantic"] + 0.35 * s["title"] + 0.15 * s["category"] + 0.10 * s["description"]

    cal = signals(all_rows["calibration"])
    cutoff_raw = fit(cal["semantic"], np.ones(len(cal["gate"]), dtype=bool))
    cutoff_gated = fit(cal["semantic"], cal["gate"])
    cutoff_proposed = fit(proposed(cal), cal["gate"])

    # Compare actual blends. The purely lexical and semantic endpoints are reported separately.
    labels = np.array([r["label"] for r in all_rows["calibration"]])
    best = (-1, -1, 0, 0)
    for weight in (0.25, 0.40, 0.55, 0.70, 0.85):
        blended = weight * cal["semantic"] + (1 - weight) * cal["rule"]
        cutoff = fit(blended, cal["gate"])
        m = metrics(labels, (blended >= cutoff) & cal["gate"])
        best = max(best, (m["f1"] or 0, m["precision"] or 0, -weight, cutoff))
    weight, cutoff_blend = -best[2], best[3]

    approaches = {
        "rule": ({"threshold": 60}, lambda s: s["fallback"]),
        "semantic_raw": ({"threshold": cutoff_raw}, lambda s: s["semantic"] >= cutoff_raw),
        "semantic_gated": ({"threshold": cutoff_gated}, lambda s: s["gate"] & (s["semantic"] >= cutoff_gated)),
        "hybrid_proposed": ({"threshold": cutoff_proposed, "weights": [0.4, 0.35, 0.15, 0.1]},
                            lambda s: s["gate"] & (proposed(s) >= cutoff_proposed)),
        "hybrid_blend": ({"threshold": cutoff_blend, "semantic_weight": weight},
                         lambda s: s["gate"] & (weight * s["semantic"] + (1 - weight) * s["rule"] >= cutoff_blend)),
        "hybrid_rescue": ({"semantic_threshold": cutoff_gated},
                          lambda s: s["gate"] & (s["fallback"] | (s["semantic"] >= cutoff_gated))),
    }
    return {
        "reused_pairs": len(reused), "new_input_texts": len(texts),
        "scorers": {
            name: dict(parameters=params, **{
                split: summarize(rows, decide(signals(rows)), name == "semantic_raw")
                for split, rows in all_rows.items()
            }) for name, (params, decide) in approaches.items()
        },
    }


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("--model", required=True, choices=MODELS)
    parser.add_argument("--threads", type=int, default=4)
    parser.add_argument("--batch-size", type=int, default=32)
    parser.add_argument("--request-batches", type=int, nargs="+", default=[1, 10, 50, 100, 300])
    parser.add_argument("--onnx", type=Path, help="Local ONNX graph under the pinned model snapshot")
    parser.add_argument("--reuse-legacy", type=Path, help="Recovered v1 PyTorch result JSON")
    args = parser.parse_args()
    if min(args.threads, args.batch_size, *args.request_batches) < 1:
        parser.error("threads and batch sizes must be positive")
    if args.onnx and args.reuse_legacy:
        parser.error("ONNX scores must be computed with the ONNX graph")

    from huggingface_hub import hf_hub_download

    revision, max_length = MODELS[args.model]
    # Locate the partial snapshot by its config. Only the chosen weights and
    # tokenizer are required, even if the repository lists other formats.
    snapshot = Path(hf_hub_download(
        args.model, "config.json", revision=revision, local_files_only=True,
    )).parent
    onnx = (snapshot / args.onnx) if args.onnx else None
    if onnx and (not onnx.is_relative_to(snapshot) or ".." in onnx.parts):
        parser.error("--onnx must point inside the pinned model snapshot")
    artifact = onnx or snapshot / "model.safetensors"

    dataset = DATASET.read_bytes()
    pairs = json.loads(dataset)["pairs"]
    rules = load_rule_scores()
    texts = list(dict.fromkeys(
        pair_text(pair, side, "title_description")
        for pair in pairs if pair["split"] != "diagnostic" for side in ("source", "candidate")
    ))
    print(f"[load] {args.model} @ {revision} ({'ONNX' if onnx else 'PyTorch CPU'})", flush=True)
    start = time.perf_counter()
    scorer = SemanticScorer(snapshot, args.model, max_length, args.threads, onnx)
    load_seconds = time.perf_counter() - start
    result = dict(
        schema_version=2, model=args.model, revision=revision, max_length=max_length,
        runtime="onnxruntime" if onnx else "torch", artifact=artifact.name,
        dataset_sha256=hashlib.sha256(dataset).hexdigest(),
        legacy_file=args.reuse_legacy.name if args.reuse_legacy else None,
        platform=platform.platform(), threads=args.threads, python=platform.python_version(),
        packages={name: importlib.metadata.version(name) for name in
                  ("numpy", "tokenizers", "huggingface-hub", "onnxruntime" if onnx else "torch")},
        weight_bytes=artifact.stat().st_size, tokenizer_bytes=(snapshot / "tokenizer.json").stat().st_size,
        model_load_seconds=round(load_seconds, 3),
    )

    result["performance"] = measure(scorer, texts, args.batch_size, args.request_batches)
    print(f"[performance] {result['performance']}", flush=True)
    legacy = legacy_cosines(args.reuse_legacy, args.model, pairs, rules["A"], scorer, args.batch_size)
    result["inputs"] = {}
    for variant in FORMATS:
        value = evaluate_variant(pairs, rules, scorer, variant, legacy, args.batch_size)
        result["inputs"][variant] = value
        print(f"[{variant}] reused {value['reused_pairs']} pairs, encoded {value['new_input_texts']} texts", flush=True)
        for name, scores in value["scorers"].items():
            print(f"  {name}: {scores['heldout']['by_direction']['A']}", flush=True)

    result["performance"]["peak_process_rss_mib"] = peak_rss_mib()
    RESULTS.mkdir(exist_ok=True)
    suffix = "-" + onnx.stem if onnx else "-torch"
    out = RESULTS / (args.model.replace("/", "__") + suffix + "-v2.json")
    pending = out.with_suffix(".tmp.json")
    pending.write_text(json.dumps(result, indent=2, ensure_ascii=False) + "\n", encoding="utf-8")
    pending.replace(out)
    print(f"[saved] {out}", flush=True)


if __name__ == "__main__":
    main()
