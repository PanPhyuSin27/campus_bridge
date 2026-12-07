"""Compare pinned MiniLM artifacts with the existing calibration cutoffs."""

import argparse
import hashlib
import json
import subprocess
import sys
import time
from pathlib import Path

import numpy as np
from huggingface_hub import hf_hub_download

from benchmark import (
    DATASET, MODELS, RESULTS, SPLITS, SemanticScorer, load_rule_scores,
    measure, pair_text, peak_rss_mib, summarize,
)

MODEL = "sentence-transformers/paraphrase-multilingual-MiniLM-L12-v2"
ARTIFACTS = {
    "torch": "model.safetensors",
    "fp32": "onnx/model.onnx",
    "int8": "onnx/model_quint8_avx2.onnx",
}


def title_texts(pairs):
    return list(dict.fromkeys(
        pair_text(pair, side, "title") for pair in pairs for side in ("source", "candidate")
    ))


def collect(runtime, pairs):
    revision, length = MODELS[MODEL]
    artifact = Path(hf_hub_download(MODEL, ARTIFACTS[runtime], revision=revision, local_files_only=True))
    snapshot = artifact.parent if runtime == "torch" else artifact.parent.parent
    start = time.perf_counter()
    scorer = SemanticScorer(snapshot, MODEL, length, 4, None if runtime == "torch" else artifact)
    load_s = time.perf_counter() - start
    performance = None
    if runtime != "torch":
        # Same input mix and four-thread settings as the recovered PyTorch performance run.
        texts = list(dict.fromkeys(
            pair_text(pair, side, "title_description")
            for pair in pairs if pair["split"] != "diagnostic" for side in ("source", "candidate")
        ))
        performance = measure(scorer, texts, 32, [1, 10, 50, 100, 300])
    vectors = scorer.encode(title_texts(pairs), 32)
    if performance is not None:
        performance["peak_process_rss_mib"] = peak_rss_mib()
    with artifact.open("rb") as stream:
        digest = hashlib.file_digest(stream, "sha256").hexdigest()
    return dict(
        vectors=vectors.tolist(), artifact=ARTIFACTS[runtime], sha256=digest,
        weight_bytes=artifact.stat().st_size, model_load_seconds=load_s, performance=performance,
    )


def batch_stability(pairs, revision, cutoff, runtimes):
    """Check the embedding of a cached title when its batch neighbors change."""
    texts = title_texts(pairs)
    index = {text: position for position, text in enumerate(texts)}
    source = [index[pair_text(p, "source", "title")] for p in pairs]
    candidate = [index[pair_text(p, "candidate", "title")] for p in pairs]
    result = {}
    for runtime in runtimes:
        graph = Path(hf_hub_download(MODEL, ARTIFACTS[runtime], revision=revision, local_files_only=True))
        scorer = SemanticScorer(graph.parent.parent, MODEL, MODELS[MODEL][1], 2, graph)
        batched = scorer.encode(texts, 32)
        single = scorer.encode(texts, 1)
        embedding_cosine = (batched * single).sum(axis=1)
        batched_scores, single_scores = (
            (vectors[source] * vectors[candidate]).sum(axis=1) for vectors in (batched, single)
        )
        changed = (batched_scores >= cutoff) != (single_scores >= cutoff)
        result[runtime] = dict(
            texts=len(texts), threads=2, cutoff=cutoff,
            embedding_cosine_min=float(embedding_cosine.min()),
            embedding_cosine_mean=float(embedding_cosine.mean()),
            pair_cosine_abs_max=float(np.abs(batched_scores - single_scores).max()),
            changed_ids={split: [p["id"] for p, change in zip(pairs, changed, strict=True)
                                 if p["split"] == split and change] for split in SPLITS},
        )
        del scorer
    output = RESULTS / "minilm-batch-stability-m33.json"
    output.write_text(json.dumps(result, indent=2) + "\n", encoding="utf-8")
    print(json.dumps(result, indent=2))


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("--collect", choices=ARTIFACTS, help=argparse.SUPPRESS)
    parser.add_argument("--onnx", choices=["fp32", "int8"], nargs="+", default=["fp32", "int8"])
    parser.add_argument("--batch-stability", action="store_true", help="Compare singleton and batched embeddings")
    args = parser.parse_args()
    raw = DATASET.read_bytes()
    pairs = json.loads(raw)["pairs"]
    if args.collect:
        print(json.dumps(collect(args.collect, pairs)))
        return

    reference_path = RESULTS / (MODEL.replace("/", "__") + "-torch-v2.json")
    reference = json.loads(reference_path.read_text(encoding="utf-8"))
    fingerprint = hashlib.sha256(raw).hexdigest()
    if reference["dataset_sha256"] != fingerprint or reference["revision"] != MODELS[MODEL][0]:
        raise ValueError("The recovered reference must match the dataset and pinned model revision.")

    scorer_reports = reference["inputs"]["title"]["scorers"]
    cutoffs = {
        "semantic_raw": scorer_reports["semantic_raw"]["parameters"]["threshold"],
        "hybrid_rescue": scorer_reports["hybrid_rescue"]["parameters"]["semantic_threshold"],
    }
    if args.batch_stability:
        batch_stability(pairs, reference["revision"], cutoffs["semantic_raw"], args.onnx)
        return

    rules = load_rule_scores()
    index = {text: i for i, text in enumerate(title_texts(pairs))}
    source = [index[pair_text(p, "source", "title")] for p in pairs]
    candidate = [index[pair_text(p, "candidate", "title")] for p in pairs]
    result = dict(model=MODEL, revision=reference["revision"], dataset_sha256=fingerprint,
                  thresholds=cutoffs, runs={})
    reference_vectors = None
    reference_decisions = {}
    for runtime in ["torch", *args.onnx]:
        print(f"Collecting {runtime}", flush=True)
        worker = subprocess.run(
            [sys.executable, __file__, "--collect", runtime],
            check=True, stdout=subprocess.PIPE, text=True,
        )
        run = json.loads(worker.stdout)
        vectors = np.asarray(run.pop("vectors"))
        if runtime == "torch":
            reference_vectors = vectors
            run.update(performance=reference["performance"], model_load_seconds=reference["model_load_seconds"])
        agreement = (vectors * reference_vectors).sum(axis=1)
        cosines = (vectors[source] * vectors[candidate]).sum(axis=1)
        reference_cosines = (reference_vectors[source] * reference_vectors[candidate]).sum(axis=1)
        deltas = np.abs(cosines - reference_cosines)
        run["agreement"] = dict(
            texts=len(vectors), embedding_cosine_min=float(agreement.min()),
            embedding_cosine_mean=float(agreement.mean()),
            embedding_component_abs_max=float(np.abs(vectors - reference_vectors).max()),
            pair_cosine_mae=float(deltas.mean()), pair_cosine_abs_max=float(deltas.max()),
        )
        run["scorers"] = {}
        for name, cutoff in cutoffs.items():
            run["scorers"][name] = {}
            for split in SPLITS:
                rows = [
                    dict(rules[direction][pair["id"]], direction=direction, cosine=float(cosine))
                    for pair, cosine in zip(pairs, cosines, strict=True) if pair["split"] == split
                    for direction in ("A", "B")
                ]
                is_raw = name == "semantic_raw"
                decisions = np.array([
                    row["cosine"] >= cutoff if is_raw else
                    row["same_category"] and row["incompatibility"] is None and
                    (row["predicted"] or row["cosine"] >= cutoff)
                    for row in rows
                ])
                report = summarize(rows, decisions, is_raw)
                key = (name, split)
                if runtime == "torch":
                    saved = np.array([r["predicted"] for r in scorer_reports[name][split]["rows"]])
                    if not np.array_equal(saved, decisions):
                        # The fitted threshold is a training point. Preserve the recorded decision
                        # for that exact point when rounding differs at floating-point precision.
                        differing = np.flatnonzero(saved != decisions)
                        assert all(abs(rows[index]["cosine"] - cutoff) < 0.000001 for index in differing)
                    reference_decisions[key] = saved
                    report = summarize(rows, saved, is_raw)
                    decisions = saved
                mismatches = np.flatnonzero(decisions != reference_decisions[key])
                report["decision_agreement"] = float(1 - len(mismatches) / len(decisions))
                report["changed_ids"] = sorted({rows[index]["id"] for index in mismatches})
                run["scorers"][name][split] = report
        result["runs"][runtime] = run
        print(runtime, run["agreement"], run["scorers"]["hybrid_rescue"]["heldout"]["by_direction"]["A"], flush=True)

    output = RESULTS / "minilm-runtime-comparison-m33.json"
    output.write_text(json.dumps(result, indent=2, ensure_ascii=False) + "\n", encoding="utf-8")
    print(output)


if __name__ == "__main__":
    main()
