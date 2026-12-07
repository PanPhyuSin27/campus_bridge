# Marketplace matching AI benchmark (M3.2)

This offline benchmark compares the production PHP pair scorer, semantic cosine
similarity, and hybrid decisions on synthetic listings. It produces reports in
the ignored `results/` directory. The future Laravel and Python integration has
its own implementation checkpoint.

## Setup

Use PHP with the backend Composer dependencies and an isolated Python 3.12
environment. Run these commands from this directory. Reuse the existing
`.venv` if one is available.

| Platform | Create the environment | Python executable |
| --- | --- | --- |
| Ubuntu | `python3.12 -m venv .venv` | `.venv/bin/python` |
| Windows | `py -3.12 -m venv .venv` | `.venv\Scripts\python.exe` |

Replace `<python>` with the executable above. The commands below pin the
benchmark's direct dependencies. For a distributed setup, lock transitive
dependencies per platform as well.

```text
<python> -m pip install --index-url https://download.pytorch.org/whl/cpu torch==2.15.0+cpu
<python> -m pip install transformers==5.25.1 numpy==2.5.5 tokenizers==0.23.3 huggingface-hub==2.5.0 safetensors==0.8.0 sentencepiece==0.2.3
<python> -m pip install onnxruntime==1.24.4 flatbuffers==25.12.19 protobuf==7.36.2
```

The last command is only needed for the ONNX experiment. An ONNX-only
environment can use NumPy, Tokenizers, Hugging Face Hub and ONNX Runtime without
installing PyTorch or Transformers.

## Model cache

The runner loads pinned revisions from the Hugging Face cache. Set `HF_HOME`
to a disk-backed directory if the default cache is unsuitable. A first-time
download needs internet access. For example, prepare the MiniLM artifacts with:

```text
<python> -c "from benchmark import MODELS; from huggingface_hub import hf_hub_download; m = 'sentence-transformers/paraphrase-multilingual-MiniLM-L12-v2'; [hf_hub_download(m, f, revision=MODELS[m][0]) for f in ('config.json', 'tokenizer.json', 'model.safetensors')]"
```

Use the corresponding model ID for E5 Small or E5 Base. The E5 Small ONNX
experiment needs `onnx/model_qint8_avx512_vnni.onnx` in that pinned snapshot.
Retain the cache so tools can reuse completed downloads and resume interrupted
ones. The model and tokenizer files belong in the local cache.

| Model | Model revision | Input tokens |
| --- | --- | ---: |
| `intfloat/multilingual-e5-small` | `614241f622f53c4eeff9890bdc4f31cfecc418b3` | 512 |
| `intfloat/multilingual-e5-base` | `d128750597153bb5987e10b1c3493a34e5a4502a` | 512 |
| `sentence-transformers/paraphrase-multilingual-MiniLM-L12-v2` | `e8f8c211226b894fcb81acc59f3b34ba3efd5f42` | 128 |

## Run

```text
php ../marketplace_matching/audit_dataset.php
php ../marketplace_matching/run_rule_based.php
php ../marketplace_matching/run_rule_based.php --direction=B
<python> benchmark.py --model intfloat/multilingual-e5-small
<python> benchmark.py --model intfloat/multilingual-e5-base
<python> benchmark.py --model sentence-transformers/paraphrase-multilingual-MiniLM-L12-v2
<python> benchmark.py --model intfloat/multilingual-e5-small --onnx onnx/model_qint8_avx512_vnni.onnx
```

Run the models sequentially. The recorded Ubuntu run used four inference
threads, 32-text inference chunks, and `TOKENIZERS_PARALLELISM=false`.
`--reuse-legacy <path>` accepts the recovered v1 PyTorch JSON for the associated
unchanged E5 pairs. It verifies the saved row metadata and compares spot-checked
cosines against the pinned model. Without that option a run computes fresh
embeddings and writes the same v2 report format.

## Dataset and metrics

- **Calibration** has 19 unique pairs. It selects thresholds and blend weights.
- **Held-out** has 48 unique pairs. Its labels are excluded from calibration.
- **Diagnostics** has six distinct cases covering cross-category relevance,
  bilingual negatives, and a model conflict in descriptions. The relevance
  label is independent of the MVP category policy. Two relevant cross-category
  pairs therefore have positive raw relevance labels and negative operational
  labels. The diagnostics are excluded from threshold selection.
- The direction A run uses the dataset order as Wanted to Sale or Donation.
  Direction B reverses the pair as Sale or Donation to Wanted. Each run uses
  the same content labels. The aggregate JSON counts both orientations and
  each split records counts per direction, script bucket, and case subgroup.
  These are controlled content cases. The database regression tests cover
  listing ownership, status, type, visibility, and existing requests.
- Script buckets use title and description together. A side with both scripts
  makes a pair mixed. A Burmese-only side against an English-only side makes
  the pair cross-language. Other pairs with Burmese or Latin script are
  Burmese or English, respectively. The dataset subgroup records the intended
  scenario and can differ from the detected script bucket.

The dataset audit rejects exact normalized title pairs in either order. It
removed the redundant calibration pair `cal-17` and a conflicting reversed
copy of held-out `ho-03` (`cal-21`). Earlier work replaced four leaked held-out
examples and corrected `ho-45`, laptop versus laptop bag, to a negative.
Broader product templates repeat across splits and the corpus is synthetic.

All semantic variants use masked mean pooling and L2 normalization. E5 uses
`query: ` on both inputs for symmetric similarity. MiniLM uses the plain text.
The runner compares title only and title plus description. Cosine is a
similarity score. Thresholds are fitted on calibration with precision as the
first tie-break for F1. The report includes raw semantic matching, semantic
matching behind category and incompatibility checks, the proposed
40/35/15/10 blend with a calibrated decision threshold, a fitted blend of the
production rule score and cosine, and a hybrid that can accept eligible
semantic matches alongside rule-based matches. Undefined precision or recall
is `null` in JSON.

The performance report measures cached model initialization, first embedding,
warm single-text latency, batch sizes 1/10/50/100/300, process CPU time, model
file and tokenizer bytes, and peak process RSS where supported. The CPU
percentage is relative to one logical core. On Linux the RSS figure is a process
peak in MiB. These probes exclude downloading weights, Laravel candidate
retrieval, network transport, and cache hits.

## Checkpoint result

MiniLM title-only with the compatibility gate produced 25 true positives and
5 false positives on 48 held-out pairs in each direction, with 83.3% precision
and 86.2% recall. E5 Small int8 ONNX processed 300 inputs in about 1.40 seconds
on the Ubuntu benchmark machine, compared with 2.24 seconds for E5 Small
PyTorch. Its hybrid produced 20 true positives and 5 false positives per
direction. MiniLM on PyTorch is the accuracy reference for the next checkpoint.
MiniLM quantization and native Windows execution still need measurement before
choosing a production runtime.

## M3.3 MiniLM runtime comparison

With the benchmark environment and the three cached artifacts for the pinned
MiniLM snapshot, run `python compare_minilm.py`. This compares the official
`onnx/model.onnx` and `onnx/model_quint8_avx2.onnx` artifacts with the cached
PyTorch reference. It reuses M3.2's load and latency measurements for PyTorch,
recomputes vectors for numerical comparison, and uses the stored calibration
cutoffs for all runtimes. The used held-out set serves as a regression comparison.
Reports are written to ignored `results/minilm-runtime-comparison-m33.json`.
The tokenizer, pooling, and normalization code is shared with `matching-ai/`.
Run `python compare_minilm.py --batch-stability` to compare singleton and
32-text batches without repeating the runtime measurements.

## M3.4 Laravel hybrid rescue

Laravel applies listing ownership, visibility, status, opposite listing type,
category, and existing request checks before it prepares a pair. The current
rule scorer still supplies lexical points. The Marketplace compatibility check
adds directional Apple variant rules, recognized accessory types and host
products, explicit accessory-only offers, and conflicting calculator models.
The bilingual vocabulary covers exact normalized calculator, chair, and book
titles. It is a curated lookup.

The decision is an eligible, compatible pair with lexical relevance **or** a
validated semantic score above the configured threshold plus margin. Rule-backed
matches retain their order by lexical points, recency, and listing ID. Semantic
rescues follow them, ordered by cosine, recency, and ID. The returned
`evidence` field identifies lexical, semantic, or both. The `score` field still
holds rule points and can fall below the lexical admission threshold for a
semantic rescue. It is independent of the semantic score.

Change `MARKETPLACE_AI_ENABLED` in Laravel's environment only for controlled
experiments. It defaults to false and the prototype adds no public endpoint.
The current experimental threshold is `0.71` plus a `0.04` margin. The
inference URL and internal bearer token belong in `MATCHING_AI_URL` and
`MATCHING_AI_TOKEN`. The expected model, revision, runtime, runtime version,
and artifact identity are configurable in `marketplace_matching.php` and
checked on every successful response. Changes to the pinned graph or tokenizer
should be accompanied by an identity update and a fresh evaluation.

Laravel trims surrounding whitespace like Python and preserves casing,
punctuation, and Unicode. The app cache is keyed by this input and the exact
model and artifact identity. It batches misses and validates dimensions,
vector count, finite numbers, and norm before writing. The default limit is
32 per batch and 512 distinct titles per recommendation operation. The
operation stops requesting embeddings at its three-second inference deadline
and uses any usable results already collected. A nonblocking cache lock on
supported stores reduces contention, and a five-second shared cooldown
suppresses repeated calls after a service failure. Cold titles beyond the
budget, or in later groups beyond the title cap, receive rule-only decisions.

### Reproduce the fresh evaluation

The new synthetic cases are in `../marketplace_matching/m34_pairs.json`.
Each case labels a wanted title against an available listing. The two runs
reverse which listing belongs to the viewer while preserving the Wanted
requirement. Calibration and held-out pairs occupy separate splits. The runner
rejects duplicate unordered titles, and the confusion totals reconcile against
the language and direction partitions.

Start the pinned local service using the normal launcher. From `backend`,
run the PHP evaluator and keep the output under the ignored `results/` folder.
The first command picks the lowest threshold achieving the best recall on
calibration without introducing false positives relative to the improved rules.
The margin was fixed from the earlier drift measurements before selection.
Copy the emitted threshold into the second command. Neither evaluation command
uses the development listings database.

~~~sh
php eval/marketplace_matching/run_m34.php calibrate > eval/marketplace_matching_ai/results/m34-calibrate.json
php eval/marketplace_matching/run_m34.php evaluate 0.71 > eval/marketplace_matching_ai/results/m34-evaluate.json
~~~

With both reports available, `m34_batch_stability.py` uses the service
virtual environment to exercise the cached encoder as singletons, same-pair
batches, separate batches, and repeated cache reads. Use `HF_HUB_OFFLINE=1`.
The result is `results/m34-batch-stability.json`.

### Findings and rollout limits

On the 48 fresh held-out cases per direction, original rules reached 0.294 F1,
the improved rule path reached 0.313, and hybrid rescue reached 0.622. Hybrid
precision was 66.7%, with seven false positives per direction. Four of those
were additional semantic rescues. The 0.04 margin shifted borderline
decisions and did not make batching stable. The largest range across the
four layouts was 0.1084. Repeated reads of populated cache entries returned
the same vectors.

Before broader use, address accessory-only descriptions that fall outside the
curated terms, such as "Dock only", and the legacy accessory veto that still
rejects some equivalent mixed-language camera bags. Review Burmese false
positives with a native-language reviewer. Keep the feature flag off while
validating on real eligible listings and verifying native Windows onboarding.

## M3.5 layout and compatibility validation

The M3.4 results above used dynamic INT8 batches. The graph contains dynamic
activation quantization, so a title can acquire a different scale when it shares
a tensor with other titles. Padding all titles to 128 tokens, including a fixed
four-row shape, did not remove variation. The selected `int8-singleton-v1`
layout gives each title its own forward pass and keeps grouped HTTP requests.
Both the model revision and INT8 weight file are unchanged. The readiness and
embedding metadata now include the layout in `artifact_version` so both cache
layers can distinguish it from the old layout.

With the offline model cache populated, run `m35_inference_layouts.py` with the
Python environment from `matching-ai`. Each option runs in a separate process
with two inference threads. Peak RSS is available on Linux. The M3.4 pairs are
used for shape repeatability only, and the 0.75 guarded threshold stays fixed.
The report is `results/m35-inference-layouts.json`.

The first independent panel is `../marketplace_matching/m35_pairs.json`.
After finding an accessory suffix inside a Burmese clothing word, we narrowed
the accessory check and used a separate `m35_confirmation_pairs.json` panel.
The first panel also has a regression replay with the final guard. Report those
two panels separately. Neither changes the threshold. Use the pinned service
and run `php eval/marketplace_matching/run_m34.php evaluate 0.71 --m35-confirm`
from `backend` for the confirmation cases. Keep AI disabled by default while
teammates review Burmese labels and verify the native Windows launch.
