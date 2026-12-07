"""Exercise the real local service with a cached model and record HTTP costs."""

import argparse
from collections import Counter
from concurrent.futures import ThreadPoolExecutor
import json
import math
import os
from pathlib import Path
import signal
import statistics
import subprocess
import sys
from threading import Barrier
import time
from urllib.error import HTTPError, URLError
from urllib.request import ProxyHandler, Request, build_opener

from app.config import SERVICE_ROOT
from app.services.model_loader import MODEL


def call(base, endpoint, titles=None):
    data = None if titles is None else json.dumps({"texts": titles}, ensure_ascii=False).encode("utf-8")
    request = Request(base + endpoint, data=data, headers={"Content-Type": "application/json"})
    start = time.perf_counter()
    opener = build_opener(ProxyHandler({}))
    try:
        with opener.open(request, timeout=10) as response:
            status, payload = response.status, response.read()
    except HTTPError as exc:
        with exc:
            status, payload = exc.code, exc.read()
    elapsed = (time.perf_counter() - start) * 1000
    return status, json.loads(payload), elapsed


def wait_until(base, path, process, started):
    deadline = started + 30
    while time.perf_counter() < deadline:
        if process.poll() is not None:
            raise RuntimeError(f"Service exited early with code {process.returncode}. See http-service.log.")
        try:
            status, payload, _ = call(base, path)
            if status == 200:
                return round(time.perf_counter() - started, 3), payload
            if payload.get("status") == "unavailable":
                raise RuntimeError("The model could not load. See http-service.log.")
        except URLError:
            pass
        time.sleep(0.02)
    raise TimeoutError(f"{path} did not reach 200. See http-service.log.")


def check_vectors(payload, count):
    for key, value in MODEL.metadata().items():
        assert payload[key] == value, key
    vectors = payload["embeddings"]
    assert len(vectors) == count
    for vector in vectors:
        assert len(vector) == MODEL.dimensions and all(math.isfinite(value) for value in vector)
        assert abs(math.sqrt(sum(value * value for value in vector)) - 1) < 1e-5


def summary(samples):
    values = sorted(samples)
    return dict(n=len(values), p50_ms=round(statistics.median(values), 2),
                p95_ms=round(values[math.ceil(0.95 * len(values)) - 1], 2))


def rss_peak_mib(pid):
    status = Path(f"/proc/{pid}/status")
    if status.is_file():
        for line in status.read_text().splitlines():
            if line.startswith("VmHWM:"):
                return round(int(line.split()[1]) / 1024, 2)
    return None


def environment_mib():
    venv = Path(sys.prefix)
    assert sys.prefix != sys.base_prefix, "Use the service virtual environment"
    return round(sum(
        path.stat().st_size for path in venv.rglob("*") if path.is_file() and not path.is_symlink()
    ) / 1024**2, 2)


def measure(base):
    endpoint = "/v1/embeddings"
    smoke_titles = ["Laptop", "Notebook Computer", "ဂဏန်းတွက်စက်", "Laptop အိတ်"]
    status, batch, _ = call(base, endpoint, smoke_titles + [smoke_titles[0]])
    assert status == 200
    check_vectors(batch, 5)
    assert batch["embeddings"][0] == batch["embeddings"][4]
    for title, vector in zip(smoke_titles, batch["embeddings"], strict=False):
        status, one, _ = call(base, endpoint, [title])
        assert status == 200 and one["embeddings"][0] == vector

    def sample(make_texts, count):
        timings = []
        for index in range(count):
            texts = make_texts(index)
            status, payload, elapsed = call(base, endpoint, texts)
            assert status == 200, status
            check_vectors(payload, len(texts))
            timings.append(elapsed)
        return summary(timings)

    representative = ["Notebook Computer", "Scientific calculator", "ဂဏန်းတွက်စက်", "Laptop အိတ်",
                      "Physics Textbook", "USB-C cable", "ကွန်ပျူတာ", "Office desk"]
    timings = {
        "single_miss": sample(lambda i: [f"{representative[i % 8]} listing {i}"], 40),
        "batch_32_miss": sample(lambda i: [
            f"{representative[j % 8]} campus batch {i} listing {j}" for j in range(32)
        ], 20),
        "single_hit": sample(lambda i: [smoke_titles[i % 4]], 40),
        "batch_32_hit": sample(lambda _: [f"{representative[j % 8]} campus batch 0 listing {j}"
                                         for j in range(32)], 20),
    }

    barrier = Barrier(8, timeout=5)

    def burst(index):
        texts = [f"Marketplace Burmese ဖုန်းအိတ် listing {index} item {j}" for j in range(32)]
        barrier.wait()
        return call(base, endpoint, texts)

    with ThreadPoolExecutor(max_workers=8) as pool:
        burst_results = list(pool.map(burst, range(8)))
    statuses = Counter(status for status, _, _ in burst_results)
    assert statuses[200] >= 1 and statuses[429] >= 1 and sum(statuses.values()) == statuses[200] + statuses[429]
    status, payload, _ = call(base, endpoint, ["Post-burst Laptop"])
    assert status == 200
    check_vectors(payload, 1)
    return dict(latencies=timings, burst_http_statuses=dict(statuses), post_burst_status=status)


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("--port", type=int, default=8001)
    parser.add_argument("--launcher", type=Path, help="Optional setup-verified service start script to invoke")
    args = parser.parse_args()

    results = SERVICE_ROOT / "results"
    results.mkdir(exist_ok=True)
    log_path = results / "http-service.log"
    env = dict(
        os.environ,
        MATCHING_AI_HOST="127.0.0.1", MATCHING_AI_PORT=str(args.port), MATCHING_AI_API_TOKEN="",
        MATCHING_AI_THREADS="2", MATCHING_AI_CONCURRENCY="1", MATCHING_AI_CACHE_ENTRIES="2048",
        MATCHING_AI_MAX_BATCH="32", MATCHING_AI_MAX_TEXT_CHARS="180", MATCHING_AI_MAX_BODY_BYTES="65536",
        HF_HUB_OFFLINE="1", TOKENIZERS_PARALLELISM="false",
    )
    launch = [str(args.launcher.resolve())] if args.launcher else [sys.executable, "-m", "app"]
    process_options = {"creationflags": subprocess.CREATE_NEW_PROCESS_GROUP} if os.name == "nt" else {}
    started = time.perf_counter()
    base = f"http://127.0.0.1:{args.port}"
    with log_path.open("w", encoding="utf-8") as log:
        process = subprocess.Popen(launch, cwd=SERVICE_ROOT, env=env, stdout=log, stderr=log, **process_options)
        try:
            live_s, _ = wait_until(base, "/health/live", process, started)
            ready_s, metadata = wait_until(base, "/health/ready", process, started)
            report = measure(base)
            report.update(
                startup_live_seconds=live_s, model_ready_seconds=ready_s, metadata=metadata,
                peak_rss_mib=rss_peak_mib(process.pid), environment_file_mib=environment_mib(),
            )
        finally:
            if process.poll() is None:
                process.send_signal(signal.CTRL_BREAK_EVENT if os.name == "nt" else signal.SIGTERM)
            try:
                exit_code = process.wait(timeout=10)
            except subprocess.TimeoutExpired:
                process.kill()
                process.wait()
                raise RuntimeError("The service did not shut down gracefully.") from None

    if exit_code != 0:
        log = log_path.read_text(encoding="utf-8")
        if exit_code != -signal.SIGTERM or "Finished server process" not in log:
            raise RuntimeError(f"Service exited with {exit_code}. See {log_path.name}.")
    report["server_exit_code"] = exit_code
    path = results / "m33-http.json"
    path.write_text(json.dumps(report, indent=2) + "\n", encoding="utf-8")
    print(json.dumps(report, indent=2))


if __name__ == "__main__":
    main()
