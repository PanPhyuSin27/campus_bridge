# CampusBridge matching inference

An internal FastAPI service for normalized Marketplace title embeddings. It runs
one MiniLM model in one CPU process. Laravel calls it when local hybrid matching
is enabled. See the [main setup guide](../README.md) for the full application launcher.

## Developer setup

Once the checkpoint is available in your team branch, pull the latest changes
in your local checkout and open a terminal at the repository root.

Use native 64-bit Python 3.12 and an x86-64 CPU with AVX2 for the selected graph.
On Windows, install the Python launcher and the x64 Microsoft Visual C++ runtime
required by ONNX Runtime. Use a disk-backed Hugging Face cache with space for the
118 MB graph and 9 MB tokenizer, plus the environment. The setup scripts install
locked CPU wheels into `.venv`, reuse the cache, verify SHA-256, and exercise
English and Burmese inference. Rerun setup to resume an interrupted download or
repair an invalid cached file.

From the repository root on Ubuntu:

```sh
./scripts/setup-ai.sh
./scripts/start-ai.sh
```

From the repository root on Windows Command Prompt:

```bat
scripts\setup-ai.bat
scripts\start-ai.bat
```

Startup uses `127.0.0.1:8001` by default. Each script resolves the service directory
from its own path and uses the environment's Python directly. Copy
`matching-ai/.env.example` to `matching-ai/.env` to override defaults, or export
settings before startup. An optional `HF_HOME` points to a local disk cache.
Installations need network access initially. With the environment and pinned files
in place, startup and inference work offline.

Open `http://127.0.0.1:8001/health/ready` to check that the model is ready. If
readiness stays at `unavailable`, check the terminal that started the service
and rerun the setup script. Press Ctrl+C in that terminal to stop the service.

Allow roughly 1 GiB of available RAM and at least 1 GiB of working disk for
one local service process, its isolated environment, and model downloads.
Reserve resources for Laravel and MySQL separately. Native Ubuntu setup and
inference were verified. The Windows x64 dependency lock resolved to wheels,
and the native scripts still need to be run on Windows.

## Model and cache

| Item | Selected value |
| --- | --- |
| Model | `sentence-transformers/paraphrase-multilingual-MiniLM-L12-v2` |
| Revision | `e8f8c211226b894fcb81acc59f3b34ba3efd5f42` |
| Runtime | ONNX Runtime CPU `1.24.4` |
| Artifact | `onnx/model_quint8_avx2.onnx` |
| Artifact SHA-256 | `98a01d88b7de996cdea58c32ca71208c09968d143798814b2ea09d3439dc334f` |
| Tokenizer SHA-256 | `2c3387be76557bd40970cec13153b3bbf80407865484b209e655e5e4729076b8` |
| Embedding layout | `int8-singleton-v1`, one title per ONNX forward pass with that title's own token length |
| Input format | `title-v1`, surrounding whitespace trimmed, original Unicode and casing retained |
| Output | 384 finite floats, L2 normalization, 128-token truncation |

The graph and tokenizer are verified at startup before a CPU session is created.
The service validates a warm-up batch before reporting ready. Missing or invalid
files leave the process live and readiness unavailable, with a setup hint in
the server log. Downloads happen through setup or the explicit command
`python -m scripts.download_model` from this directory using the environment.

The service uses the same tokenization and attention-mask-aware mean pooling
implementation as the benchmark. Laravel still sends grouped HTTP requests.
Within a request, each cache miss uses its own INT8 quantization ranges so that
unrelated titles cannot change its embedding. Its thread-safe LRU defaults to 2,048
embeddings. At capacity it evicts the least recently used entry. The key includes
a hash of the trimmed title, model ID, revision,
input format, runtime version, and graph plus layout identity. Repeated titles in a batch
share inference and receive separate responses in their original order. Setting
`MATCHING_AI_CACHE_ENTRIES=0` disables reuse. The cache lives in memory and
starts empty on each process start.

## Internal HTTP contract

| Endpoint | Response |
| --- | --- |
| `GET /health/live` | `200` with `{"status":"live"}` once the process accepts HTTP |
| `GET /health/ready` | `200` with `status: ready` and model metadata, or `503` with `status: loading` or `unavailable` |
| `POST /v1/embeddings` | Accepts JSON `{"texts":["Laptop","ဂဏန်းတွက်စက်","Laptop အိတ်"]}` and returns model metadata and `embeddings`, one 384-element numeric array per input, in order |

Metadata fields are `model`, `revision`, `runtime`, `runtime_version`,
`artifact_version` (graph path, SHA-256, and layout), `dimensions`, and `input_format`.
The launcher and Laravel both require this exact identity:

~~~text
onnx/model_quint8_avx2.onnx@sha256:98a01d88b7de996cdea58c32ca71208c09968d143798814b2ea09d3439dc334f;layout=int8-singleton-v1
~~~

The new layout changes both cache namespaces and reuses the same disk weights.
Restart an older service and remove any stale `MATCHING_AI_ARTIFACT` override.
The default limits are 32 texts per request, 180 characters per text, and a
65,536-byte body. Titles must be non-blank strings. The service accepts one
embedding request at a time by default, including body reading and inference,
with a five-second body read limit.

Errors use `{"detail":{"code":"…","message":"…"}}`. The embeddings endpoint
returns `401` for missing or invalid authentication, `408` for a slow body,
`413` for oversized bodies or batches, `415` for other content types, `422`
for invalid JSON or texts, `429` with `Retry-After: 1` when busy, and `503`
when the model or inference is unavailable. Send
`Authorization: Bearer <secret>` when `MATCHING_AI_API_TOKEN` is configured.
The launcher requires a token for non-loopback addresses. On a separate host,
use a private network and TLS. Keep tokens and listing text out of logs.
Uvicorn may also respond with its own 503 after reaching its connection limit.

For a default local service, Windows PowerShell can exercise inference with:

~~~powershell
$body = @{ texts = @('Laptop', 'Laptop') } | ConvertTo-Json
$result = Invoke-RestMethod http://127.0.0.1:8001/v1/embeddings -Method Post -ContentType 'application/json' -Body $body
$result.embeddings[0].Count
($result.embeddings[0] -join ',') -eq ($result.embeddings[1] -join ',')
~~~

Expect `384` and `True`. Add the bearer header if you configured local auth.

## Tests and measurements

From this directory, run the following using `.venv/bin/python` on Ubuntu
or `.venv\Scripts\python.exe` on Windows:

```text
<python> -m unittest discover -s tests -v
<python> -m scripts.download_model --offline
<python> -m scripts.measure_http
```

The HTTP probe starts and stops its own loopback process with
`HF_HUB_OFFLINE=1`, validates returned vectors, and records startup,
readiness, cache misses, cache hits, and burst responses in
`results/m33-http.json`. Release port 8001 first or use `--port` to choose an
available local port. On Linux it also records the server's peak RSS.
The separate benchmark comparison is documented in
[the benchmark guide](../backend/eval/marketplace_matching_ai/README.md).
The M3.5 layout benchmark on Ubuntu measured a 266 ms median for 32 uncached
titles and 477 MiB peak process RSS for INT8 singleton inference. The Ubuntu
launcher and Laravel integration also ran end to end. These measurements use
two inference threads and one request slot.

## Laravel integration and M4 contract

Laravel owns authentication, authorization, listing ownership and availability,
opposite listing types, category and request restrictions, product compatibility,
final matching decisions, ranking, and transactions. Only eligible listing titles
go to the embedding service. The Vue frontend should call Laravel.

Apply Hybrid Rescue Matching in Laravel:

```text
eligible pair AND no explicit incompatibility AND (rule-based relevance OR semantic relevance)
```

Use that decision rule instead of the experimental 40/35/15/10 weighted formula,
which performed poorly on held-out data. Use a short HTTP timeout and
fall back to the production rule engine when the service is slow, busy, not
ready, or gives invalid results. Check metadata, vector count, dimensions, and
finiteness before using a batch. Normalize comparisons or dot the unit vectors.

Laravel caches by the canonical title content hash, model ID and revision,
input format, runtime version, and graph plus layout identity. A title edit or
identity change produces a miss. Other edits reuse the vector for unchanged
titles. Laravel computes eligibility, compatibility, and ranking for each
request using current listing and transaction state.

Laravel uses its configured cache store, which defaults to `database`, with
a 24-hour embedding TTL by default. Laravel's database cache normally removes
expired entries when they are read. The daily
`marketplace:prune-expired-embeddings` command removes expired Marketplace
embeddings even if an earlier title or artifact identity is never read again.
It preserves fresh entries and entries belonging to other features. If the
scheduler is idle for an extended development run, run the command from
`backend` against the approved cache database. For other persistent cache
drivers, configure expiry or cleanup for that driver, or set
`MATCHING_AI_CACHE_SECONDS=0` to disable new Laravel cache writes. The Python
LRU remains bounded independently. Model downloads are separate disk
artifacts. Retain the pinned snapshot for offline startup and remove obsolete
snapshots through your Hugging Face cache management procedure as disk space
requires.

The internal recommendation row's `score` is lexical rule points on the
existing 0–100 scale. A semantic rescue can have a low rule score. `evidence`
is `lexical`, `semantic`, or `both`. `semantic_status` reports `disabled`,
`evaluated`, or `rule_fallback` for that pair. Eligibility and compatibility
are hard checks before either evidence type can qualify. Cosine is an internal
similarity measure. It orders semantic-only results within their own tier,
after rule-backed results. Both tiers break ties by recency and listing ID.

Calibrate the relevance threshold for the pinned ONNX graph on calibration data,
then validate on fresh pairs. The M3.2 MiniLM cutoff of `0.67089` was an experiment.
The old INT8 batch layout changed scores with batch composition. The M3.5
singleton layout returned identical vectors across the tested arrangements.
Keep the experimental default threshold of 0.71 plus a 0.04 rescue margin
and AI disabled by default pending
fresh community validation. Native Windows execution and Burmese label review
are still outstanding.
Keep regression coverage for Apple model variants, equivalent mixed-language
camera bags, accessory-only descriptions, and explicitly distinct stationery.
Burmese–English vocabulary coverage is still limited. A strong cosine score
must leave all hard compatibility rules in force.

## Local M9.5.2 review

The manual review set contained 22 synthetic pairs, exercised in both
Marketplace directions. Rules classified 10 pairs correctly. Hybrid
classified 14 correctly, with three false positives and five false negatives.
English paraphrases such as “Laptop” and “Notebook computer” benefited.
Burmese accessory terms and school stationery exposed vocabulary and threshold
gaps. Mixed-language exact model codes helped, while equivalent adapter
wording could still fail a compatibility check. Burmese–English chair matching
worked in one case, while cross-language calculator and backpack pairs were
missed. The false positives came from lexical matches, including workbook
versus dictionary, a generic calculator for an exact-model requirement, and
notebook computer for desktop display. This small review set measures fixture
outcomes only.

The local isolated API fixtures measured about 76 ms for the rules request,
60 ms with a cold four-title batch, 16 ms warm, and 28 ms after a title edit
that fetched one new vector. With two unique titles, the local AI HTTP probe
took 43 ms cold and 6 ms warm. The injected timeout returned rule-backed
results in about 3.02 seconds. The runs used a local CPU, small fixtures, and a
single inference slot. Production throughput and tail latency remain unmeasured.
