"""Compare repeatability across batch layouts using the already cached MiniLM graphs."""

import argparse
import hashlib
import json
import random
import statistics
import subprocess
import sys
import time
from pathlib import Path

import numpy as np
from huggingface_hub import hf_hub_download

ROOT = Path(__file__).resolve().parent
RESULTS = ROOT / "results"
sys.path.insert(0, str(ROOT.parents[2] / "matching-ai"))

from app.services.encoder import TextEncoder, onnx_forward

MODEL_ID = "sentence-transformers/paraphrase-multilingual-MiniLM-L12-v2"
REVISION = "e8f8c211226b894fcb81acc59f3b34ba3efd5f42"
GRAPHS = {
    "int8": ("onnx/model_quint8_avx2.onnx", "98a01d88b7de996cdea58c32ca71208c09968d143798814b2ea09d3439dc334f"),
    "fp32": ("onnx/model.onnx", "10f7a088420252b26caf819236ca2c9d2987afd0fc06fec7553b542a5655a05a"),
}
MODES = {
    "int8-dynamic": ("int8", False, None),
    "int8-fixed-length": ("int8", True, None),
    "int8-fixed-shape": ("int8", True, 4),
    "int8-singleton": ("int8", False, 1),
    "fp32-dynamic": ("fp32", False, None),
}


def peak_rss_mib():
    try:
        import resource
    except ImportError:
        return None
    peak = resource.getrusage(resource.RUSAGE_SELF).ru_maxrss
    return peak / (1024**2 if sys.platform == "darwin" else 1024)


def load(mode):
    graph_type, fixed_length, group_size = MODES[mode]
    name, checksum = GRAPHS[graph_type]
    start = time.perf_counter()
    graph_path = Path(hf_hub_download(MODEL_ID, name, revision=REVISION, local_files_only=True))
    tokenizer_path = Path(hf_hub_download(MODEL_ID, "tokenizer.json", revision=REVISION, local_files_only=True))
    with graph_path.open("rb") as graph:
        assert hashlib.file_digest(graph, "sha256").hexdigest() == checksum
    encoder = TextEncoder(tokenizer_path, onnx_forward(graph_path, 2), 128)
    if fixed_length:
        encoder.tokenizer.enable_padding(length=128, pad_id=encoder.tokenizer.token_to_id("<pad>"), pad_token="<pad>")

    def embed(titles):
        if group_size is None:
            return encoder.encode(titles)
        if group_size == 1:
            return encoder.encode(titles, batch_size=1)
        pad = (-len(titles)) % group_size
        return encoder.encode([*titles, *([" "] * pad)], batch_size=group_size)[:len(titles)]

    return embed, time.perf_counter() - start, graph_path.stat().st_size


def worker(mode, pairs):
    embed, load_time, weight_bytes = load(mode)
    titles = list(dict.fromkeys(title for pair in pairs for title in (pair["wanted"], pair["offered"])))
    index = {title: pos for pos, title in enumerate(titles)}
    left = [index[p["wanted"]] for p in pairs]
    right = [index[p["offered"]] for p in pairs]
    rng = random.Random(35)
    shuffled = titles.copy()
    rng.shuffle(shuffled)
    indices = {title: pos for pos, title in enumerate(shuffled)}
    # Run repetitions of each layout so peers and padding change independently.
    singleton = np.vstack([embed([title])[0] for title in titles])
    batch = embed(titles)
    other = embed(shuffled)[[indices[t] for t in titles]]
    paired = np.vstack([embed([row["wanted"], row["offered"]]) for row in pairs])
    partner_alignment = np.vstack([singleton[[a, b]] for a, b in zip(left, right, strict=True)])
    cosine = np.stack([
        np.sum(singleton[left] * singleton[right], axis=1),
        np.sum(batch[left] * batch[right], axis=1),
        np.sum(other[left] * other[right], axis=1),
        np.sum(paired[0::2] * paired[1::2], axis=1),
    ])
    ranges = np.ptp(cosine, axis=0)
    switches = int(np.count_nonzero((cosine.min(axis=0) < 0.75) & (cosine.max(axis=0) >= 0.75)))
    aligned = np.concatenate(((batch * singleton).sum(1), (other * singleton).sum(1),
                              (paired * partner_alignment).sum(1)))
    max_component = max(np.abs(batch - singleton).max(), np.abs(other - singleton).max(),
                        np.abs(paired - partner_alignment).max())

    def latency(sample):
        elapsed = []
        for _ in range(3):
            start = time.perf_counter()
            embed(sample)
            elapsed.append(time.perf_counter() - start)
        return statistics.median(elapsed)

    one = latency([titles[0]])
    batch_seconds = latency(titles[:32])
    return dict(
        inputs=len(titles), pairs=len(pairs), weight_bytes=weight_bytes,
        cached_load_s=load_time, singleton_ms=one * 1000, batch_32_ms=batch_seconds * 1000,
        texts_per_s=32 / batch_seconds, peak_rss_mib=peak_rss_mib(),
        embedding_cosine_mean=float(np.mean(aligned)), embedding_cosine_min=float(np.min(aligned)),
        max_component_change=float(max_component), mean_pair_range=float(np.mean(ranges)),
        max_pair_range=float(np.max(ranges)), decision_flips_at_075=switches,
        singleton_pair_scores=cosine[0].tolist(),
    )


def main():
    cli = argparse.ArgumentParser(description=__doc__)
    cli.add_argument("--mode", choices=MODES)
    opts = cli.parse_args()
    pairs = json.loads((ROOT.parent / "marketplace_matching" / "m34_pairs.json").read_text(encoding="utf-8"))
    # Shape regression only. Use the M3.4 cases, including its borderline pairs,
    # without optimizing or evaluating model relevance on this already used set.
    sample = pairs
    if opts.mode:
        print(json.dumps(worker(opts.mode, sample)))
        return
    results = {}
    for mode in MODES:
        completed = subprocess.run([sys.executable, __file__, "--mode", mode], check=True, stdout=subprocess.PIPE, text=True)
        results[mode] = json.loads(completed.stdout)
        print(mode, json.dumps({k: v for k, v in results[mode].items() if k != "singleton_pair_scores"}), flush=True)
    reference = np.array(results["fp32-dynamic"]["singleton_pair_scores"])
    for result in results.values():
        scores = np.array(result["singleton_pair_scores"])
        result["singleton_pair_cosine_mae_from_fp32"] = float(np.abs(scores - reference).mean())
    (RESULTS / "m35-inference-layouts.json").write_text(json.dumps(results, indent=2) + "\n", encoding="utf-8")


if __name__ == "__main__":
    main()
