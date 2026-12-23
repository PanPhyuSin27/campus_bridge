# CampusBridge

CampusBridge is a campus community web application that combines peer learning and mentoring, a student marketplace with automatic item and wanted-post matching, study materials, an AI assistant, and an admin console. It is built from a Laravel API, a Vue frontend, Laravel Reverb for realtime updates, and a Laravel database queue.

A single launcher starts the local development stack. Marketplace AI is optional and falls back to rule-based matching when inference is unavailable.

## Project overview

CampusBridge is split into three cooperating applications and a set of shared development scripts:

- **`frontend/`** — a Vue 3 + TypeScript single-page app served by Vite.
- **`backend/`** — a Laravel 13 + PHP 8.3+ API with Sanctum authentication, Reverb broadcasting, a database queue, and scheduled maintenance commands.
- **`matching-ai/`** — an optional Python FastAPI service that produces Marketplace title embeddings with a pinned ONNX model.
- **`scripts/`** — cross-platform (Ubuntu and Windows) setup, startup, status, and stop scripts.

Authentication is token-based (Laravel Sanctum). Students and mentors use the student area, and administrators use a separate admin area under `/admin`. Incoming notifications are delivered over a private WebSocket channel and displayed in the notification bell and inbox.

## Key features

The features below are verified against the source code.

| Area | Capability |
| --- | --- |
| Accounts and sessions | Token login and logout, session inactivity handling, password reset via OTP, profile management and avatar upload. |
| Marketplace | Browse and search listings, create and edit listings, save/bookmark items, listing requests, seller request management, and Marketplace notifications. |
| Marketplace matching | Bidirectional item/wanted recommendations on `/marketplace/matched-items`, with optional AI-assisted semantic matching and rule-based fallback. |
| Matched transactions | Request Item / Offer Item flows with permitted actions per participant, confirmations, scheduling, completion, and resolution of unavailable listings (gated by a feature flag). |
| Peer learning and mentoring | Learning-needs feed, posting and managing requests, matching arrangements, mentor discovery and recommendation, mentor profiles and posts, availability windows, and mentoring bookings. |
| Study materials | Upload, browse, search, bookmark, and manage study materials. |
| AI assistant | An in-app AI chat assistant backed by a configured LLM provider, with tool access to marketplace, mentor, study-material, and platform knowledge search. |
| Realtime notifications | Private WebSocket broadcasting via Laravel Reverb, with queue-backed delivery and an in-app bell and inbox. |
| Administration | Student and user management, bulk student imports, marketplace categories, academic data (academic years, year levels, semesters, majors, subjects, subject offerings, enrollments), and campus locations. |
| AI-assisted API access | Authenticated recommendation API that reports match evidence and semantic status. |

## Technology stack

| Layer | Technology |
| --- | --- |
| Frontend | Vue 3, TypeScript, Vite, Vue Router, TanStack Query (`@tanstack/vue-query`), Axios, Vee Validate + Zod, Laravel Echo + Pusher JS, DOMPurify, Marked |
| Backend | Laravel 13, PHP 8.3+ (the current Composer lock requires PHP 8.4.1+), Laravel Sanctum, Laravel Reverb, Laravel database queue and cache, PHPUnit, Laravel Pint |
| AI inference | Python 3.12 (x64), FastAPI, Uvicorn, ONNX Runtime CPU, Hugging Face `sentence-transformers/paraphrase-multilingual-MiniLM-L12-v2` (INT8 AVX2 graph) |
| AI assistant | Configured LLM provider (OpenAI configuration keys and a Gemini service) with tool calling |
| Database | MySQL for the shared development database; SQLite for isolated testing |
| Dev tooling | Node-based development launcher (`scripts/start-dev.mjs`), Windows PowerShell 5.1 service supervision |

## System architecture

```mermaid
flowchart LR
    browser["Browser<br/>Vue 3 + TypeScript (Vite)"]
    api["Laravel API<br/>PHP 8.3+"]
    reverb["Laravel Reverb<br/>WebSocket :8080"]
    queue["Queue Worker<br/>(database queue)"]
    db[("MySQL<br/>development database")]
    cache[("Database cache")]
    ai["Matching AI<br/>FastAPI + ONNX :8001"]
    llm["LLM provider<br/>(AI assistant)"]

    browser -- "REST /api via proxy" --> api
    api -- "broadcast events" --> reverb
    reverb -- "private channel push" --> browser
    api --> db
    api --> cache
    api -- "dispatch jobs" --> queue
    queue --> db
    api -- "optional embeddings (hybrid matching)" --> ai
    api -- "AI chat + tools" --> llm
```

The browser calls the Laravel API through the Vite dev proxy. Laravel owns authentication, authorization, listing ownership and availability, eligibility, compatibility, ranking, and transactions; only eligible Marketplace titles are sent to the AI service. Realtime events are broadcast through Reverb on a private channel and delivered to the browser. Background work runs on the Laravel database queue.

## Project directory structure

```text
CampusBridge/
├── backend/                 Laravel 13 API
│   ├── app/                 Models, controllers, services, jobs, notifications
│   ├── config/              Application and feature configuration
│   ├── database/            Migrations, factories, seeders
│   ├── routes/              api/ route files, channels, console scheduling
│   ├── tests/               PHPUnit unit and feature tests
│   ├── eval/                Offline matching-AI benchmark
│   ├── MARKETPLACE_MATCHING_API.md
│   └── MARKETPLACE_TRANSACTION_API.md
├── frontend/                Vue 3 + TypeScript app (Vite)
│   ├── src/                 Features, views, router, components, services
│   └── tests/               Node-based frontend tests
├── matching-ai/             Python FastAPI inference service
│   ├── app/                 FastAPI app, routers, services, config
│   ├── scripts/             Model download and HTTP measurement
│   └── tests/               Python unit tests
└── scripts/                 Cross-platform setup/start/stop scripts
```

## Prerequisites

- **Backend** needs PHP 8.4.1 or newer for the current Composer lock, Composer 2, and the PHP extensions reported by Composer.
- **Frontend** needs Node.js 22.18+ on the 22 line, or 24.12 or newer, and npm.
- **Database** uses the team's existing development MySQL connection. Bring it up before starting CampusBridge. SQLite files can be used for isolated testing.
- **Windows** uses Command Prompt or PowerShell and Windows PowerShell 5.1 for process supervision.
- **Optional Marketplace AI** needs Python 3.12 x64 and an AVX2-capable x64 CPU. On Windows, install the Microsoft Visual C++ Redistributable required by ONNX Runtime.

## Installation and setup

Install the locked dependencies once from the repository root.

```sh
cd backend
composer install
cd ../frontend
npm ci
cd ..
```

Use the team's approved local `backend/.env` and `frontend/.env` settings. The launcher copies the corresponding example if a file is missing, then stops so you can review the copy. It leaves existing environment files intact.

> **Important:** The Laravel template's `composer setup` runs migrations, so use the individual installation commands above instead.

Startup checks the configured database connection, queue table, and migration history. If it reports pending migrations, review them with the owner before applying them to the intended database. The launcher does not provision or migrate databases.

## Environment configuration

CampusBridge reads settings from `backend/.env`, `frontend/.env`, and (optionally) `matching-ai/.env`. Copy each `.env.example` and review it with the team before starting. Do not commit local environment files or credentials.

### Backend (`backend/.env`)

Key groups and the settings that matter most in development:

| Setting | Purpose |
| --- | --- |
| `APP_URL` | Base API URL; the launcher uses its port when `VITE_BACKEND_URL` is absent. |
| `DB_CONNECTION`, `DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD` | Development database connection (MySQL by default). |
| `BROADCAST_CONNECTION=reverb` | Realtime broadcasting for the normal development stack. |
| `QUEUE_CONNECTION=database` | Database queue used by the normal development stack. |
| `REVERB_APP_ID`, `REVERB_APP_KEY`, `REVERB_APP_SECRET`, `REVERB_HOST`, `REVERB_PORT`, `REVERB_SCHEME`, `REVERB_SERVER_HOST`, `REVERB_SERVER_PORT` | Reverb server and client settings. |
| `MARKETPLACE_AI_ENABLED` | Enables AI-assisted Marketplace matching (`false` by default). |
| `MATCHING_AI_URL`, `MATCHING_AI_TOKEN` | AI service URL and optional bearer token. |
| `MARKETPLACE_AI_THRESHOLD`, `MARKETPLACE_AI_BORDERLINE_MARGIN` | Semantic relevance threshold and rescue margin. |
| `MATCHING_AI_TIMEOUT`, `MATCHING_AI_CONNECT_TIMEOUT`, `MATCHING_AI_BUDGET`, `MATCHING_AI_BATCH_SIZE`, `MATCHING_AI_MAX_TITLES`, `MATCHING_AI_CACHE_SECONDS`, `MATCHING_AI_COOLDOWN_SECONDS` | Laravel client limits, caching, and fallback behavior. |
| `MARKETPLACE_MATCHED_TRANSACTION_CREATION_ENABLED` | Gates matched request/offer creation (`false` by default). |
| `OPENAI_API_KEY`, `OPENAI_ORGANIZATION` | AI assistant provider configuration. |

### Frontend (`frontend/.env`)

| Setting | Purpose |
| --- | --- |
| `VITE_API_BASE_URL` | API base path (default `/api/v1`). |
| `VITE_BACKEND_URL` | Local API origin used by the Vite proxy. |
| `VITE_BROADCAST_AUTH_ENDPOINT` | Broadcast auth endpoint (default `/api/broadcasting/auth`). |
| `VITE_REVERB_APP_KEY`, `VITE_REVERB_HOST`, `VITE_REVERB_PORT`, `VITE_REVERB_SCHEME` | Reverb client settings. |

The backend `REVERB_APP_KEY` and frontend `VITE_REVERB_APP_KEY` must match. Keep the secret and application ID in the backend.

### AI service (`matching-ai/.env`, optional)

Copy `matching-ai/.env.example` to `matching-ai/.env` to override defaults, or export settings before startup. See [AI service setup and integration](#ai-service-setup-and-integration) for the available keys.

## Running the application

Run the start, status, and stop commands from the repository root. The start command stays in one terminal and prints readiness after Laravel, Vue, Reverb, and the queue worker respond. Use status or stop from another terminal, or press Ctrl+C in the start terminal. To restart, stop the current launcher and run the start command again.

| Action | Ubuntu | Windows Command Prompt |
| --- | --- | --- |
| Start | `bash scripts/start-dev.sh` | `scripts\start-dev.bat` |
| Start with rule-based matching | `bash scripts/start-dev.sh --no-ai` | `scripts\start-dev.bat --no-ai` |
| Status | `bash scripts/status-dev.sh` | `scripts\status-dev.bat` |
| Stop | `bash scripts/stop-dev.sh` | `scripts\stop-dev.bat` |

In PowerShell, prefix the Windows commands with `.\`. The launcher rejects duplicate starts for the same checkout. It stops its own service processes and leaves independently started services, including a reused AI listener, running.

The `--scheduler` flag starts `php artisan schedule:work`. Use it when testing time-based mentor post expiry, elapsed confirmed bookings, or scheduled cache cleanup. It is optional for login, realtime notifications, and automatic Marketplace matching. Avoid a second scheduler if one already runs against the same database.

| Service | Default address | Readiness |
| --- | --- | --- |
| Laravel API | `http://127.0.0.1:8000` | `/up` responds |
| Vue | `http://127.0.0.1:5173` | Vite serves `/@vite/client` |
| Reverb | `ws://127.0.0.1:8080` | Reverb accepts the configured browser key |
| Queue | `QUEUE_CONNECTION=database` | Laravel worker enters its processing loop |
| Marketplace AI | `http://127.0.0.1:8001` | `/health/ready` reports the pinned model |

### Ports and configuration overrides

The launcher uses the local API port in `VITE_BACKEND_URL` when present, otherwise the port in `APP_URL`. It passes that port to the Vue API proxy. To change the frontend port, set `CAMPUSBRIDGE_VITE_PORT` in the launcher environment. Set `REVERB_SERVER_PORT`, `REVERB_PORT`, and `VITE_REVERB_PORT` together when choosing a different WebSocket port. The backend `REVERB_APP_KEY` and frontend `VITE_REVERB_APP_KEY` must match. Keep the secret and application ID in the backend. Use `BROADCAST_CONNECTION=reverb` and `QUEUE_CONNECTION=database` for the normal development stack. The worker uses the configured database queue and name.

### Logs

The launcher keeps a separate log for each service. The start and status commands show the active log directory under the operating system's temporary folder, in a checkout-specific `campusbridge-dev-*` directory. Old run logs remain there after stop. The launcher also uses a fresh Laravel config path for its children, so it reads local settings without clearing an existing configuration cache.

### Built-in scripts

The scripts are thin wrappers that resolve paths from their own location:

| Script | Purpose |
| --- | --- |
| `scripts/start-dev.sh` / `.bat` | Validate prerequisites, start all services, or forward `--no-ai`, `--scheduler`, `--status`, and `--stop`. |
| `scripts/status-dev.sh` / `.bat` | Show launcher status. |
| `scripts/stop-dev.sh` / `.bat` | Stop services owned by the launcher. |
| `scripts/setup-ai.sh` / `.bat` | Create the Python environment and download/verify the model. |
| `scripts/start-ai.sh` / `.bat` | Run the AI service on its own. |

Use `--help` on the start command to print supported options.

## AI service setup and integration

Marketplace AI is an optional FastAPI service that produces normalized embeddings for Marketplace titles. It runs one MiniLM model in one CPU process. The full model, cache, and HTTP contract details are in the [inference guide](matching-ai/README.md).

### Setup

The setup scripts use the platform's locked packages and cache the pinned ONNX graph and tokenizer under the Hugging Face cache. Daily startup verifies the model offline. Allow about 1 GiB of available RAM for inference, in addition to Laravel, Vue, and MySQL.

| Platform | Set up the Python environment and model | Run AI on its own |
| --- | --- | --- |
| Ubuntu | `bash scripts/setup-ai.sh` | `bash scripts/start-ai.sh` |
| Windows Command Prompt | `scripts\setup-ai.bat` | `scripts\start-ai.bat` |

On Ubuntu, setup requires Python 3.12 with `venv` support. On Windows, install the Python launcher and the x64 Microsoft Visual C++ runtime required by ONNX Runtime. The scripts install locked CPU wheels into `matching-ai/.venv`, reuse the cache, verify SHA-256, and exercise English and Burmese inference. Rerun setup to resume an interrupted download or repair an invalid cached file.

### Enable inference in Laravel

To enable inference, set these existing keys in the local backend environment.

```dotenv
MARKETPLACE_AI_ENABLED=true
MATCHING_AI_URL=http://127.0.0.1:8001
```

Use `--no-ai` on the start command to force rule-based matching for that session. When enabled, a separately started local AI service is reused only if it reports the configured model identity. A missing or incompatible model falls back to rules. Restart the launcher after restoring an unavailable model to re-enable hybrid matching.

### Service settings (`matching-ai/.env`)

Copy `matching-ai/.env.example` to `matching-ai/.env` to override defaults, or export settings before startup.

| Setting | Default | Purpose |
| --- | --- | --- |
| `MATCHING_AI_HOST` | `127.0.0.1` | Bind address. A non-loopback bind requires a token. |
| `MATCHING_AI_PORT` | `8001` | Service port. |
| `MATCHING_AI_THREADS` | `2` | Inference threads. |
| `MATCHING_AI_CONCURRENCY` | `1` | Concurrent embedding requests. |
| `MATCHING_AI_MAX_BATCH` | `32` | Maximum texts per request. |
| `MATCHING_AI_MAX_TEXT_CHARS` | `180` | Maximum characters per title. |
| `MATCHING_AI_MAX_BODY_BYTES` | `65536` | Maximum request body size. |
| `MATCHING_AI_CACHE_ENTRIES` | `2048` | In-memory LRU entries (`0` disables reuse). |
| `MATCHING_AI_API_TOKEN` | — | Shared bearer token for non-loopback binds. |
| `HF_HOME` | — | Optional local disk-backed Hugging Face cache path. |

### Health checks and authentication

Open `http://127.0.0.1:8001/health/ready` to check that the model is ready. If readiness stays at `unavailable`, check the terminal that started the service and rerun the setup script. Press Ctrl+C in that terminal to stop the service.

If using AI bearer auth, keep `MATCHING_AI_TOKEN` in Laravel and `MATCHING_AI_API_TOKEN` in the inference service's environment. The model, cache, and setup details are in the [inference guide](matching-ai/README.md). The authenticated recommendation API reports match evidence and semantic status; see the [Marketplace API contract](backend/MARKETPLACE_MATCHING_API.md).

## Testing

Run the test suites relevant to the change you are making. Isolated tests use SQLite; do not point destructive tests at the shared development database.

### Backend (Laravel / PHPUnit)

From `backend`:

```sh
php artisan test
```

To run a narrower set, pass a file path or `--filter`, for example:

```sh
php artisan test --compact
```

### Frontend

From `frontend`, type-check and build the client:

```sh
npm run type-check
npm run build-only
```

Frontend unit tests use the Node test runner. For example:

```sh
node --test tests/learning-needs-feed.test.mjs
```

Use isolated browser fixtures or a verified disposable database for browser-facing testing.

### Marketplace AI

From `matching-ai`, using `.venv/bin/python` on Ubuntu or `.venv\Scripts\python.exe` on Windows:

```text
<python> -m unittest discover -s tests -v
<python> -m scripts.download_model --offline
<python> -m scripts.measure_http
```

The HTTP probe starts and stops its own loopback process with `HF_HUB_OFFLINE=1`, validates returned vectors, and records results. Release port 8001 first or use `--port` to choose an available local port.

### Development launcher

The launcher has its own tests from the repository root:

```sh
node --test scripts/start-dev.test.mjs
```

## API documentation and related guides

| Guide | Contents |
| --- | --- |
| [Marketplace recommendations API](backend/MARKETPLACE_MATCHING_API.md) | Recommendation routes, query parameters, response contract, evidence, and ordering. |
| [Marketplace transaction API and rollout](backend/MARKETPLACE_TRANSACTION_API.md) | Matched create/read routes, actions and roles, error handling, and the rollout/migration checklist. |
| [Marketplace matched transactions design](backend/MARKETPLACE_MATCHED_TRANSACTIONS_DESIGN.md) | Schema and design background for matched transactions. |
| [Marketplace matching AI benchmark](backend/eval/marketplace_matching_ai/README.md) | Offline benchmark setup, comparison, and measurement notes. |
| [Matching inference guide](matching-ai/README.md) | Model identity, cache, internal HTTP contract, and integration details. |
| [Frontend README](frontend/README.md) | Frontend setup, Marketplace Matched Items behavior, and client verification. |
| [Backend README](backend/README.md) | Laravel framework notes for the backend package. |

## Troubleshooting

- **Occupied port** means another listener already uses the address. Review its ownership or choose a different local port. The launcher reserves the isolated acceptance ports `18115–18119` and MySQL port `13307` for their existing use.
- **Missing Reverb command** means Laravel could not resolve `reverb:start`. Confirm `laravel/reverb` is present with `composer show laravel/reverb` in `backend`, run `composer install` from the existing lock if needed, and rebuild discovery with `php artisan package:discover`. Run `php artisan reverb:start --help` to verify the command.
- **Notifications update only after a refresh or polling** can indicate that the private WebSocket channel is disconnected. Check `status-dev`, then `reverb.log` and `queue.log`. Verify matching Reverb keys, scheme and port, and inspect the browser's WebSocket handshake and `/api/broadcasting/auth` response. Incoming notifications are displayed in the bell and inbox. Restart the launcher after editing local environment settings.
- **AI falls back to rules** means the model could not be verified or the configured AI port was unusable. Check the AI log, `/health/live`, and `/health/ready`. Rerun the appropriate AI setup script if the cache is incomplete.
- **Matched requests or offers are disabled** depends on `MARKETPLACE_MATCHED_TRANSACTION_CREATION_ENABLED`. Follow the migration review and rehearsal in the [Marketplace transaction guide](backend/MARKETPLACE_TRANSACTION_API.md) before enabling it.

## Contribution guidelines

- **Keep secrets and local state out of Git.** Keep local environment files, credentials, runtime logs, model files, and private fixtures out of the repository.
- **Follow the shared conventions.** Match existing code conventions and directory layout in each package. Run Laravel Pint on modified PHP files and keep type checks and tests passing for the packages you touch.
- **Use isolated test databases.** Never run destructive tests or migrations against the shared development database; use SQLite or a verified disposable database.
- **Review migrations with the owner.** Startup checks migration history. Review pending migrations before applying them to any shared database, and follow the rollout checklist before enabling feature flags that change Marketplace transactions.
- **Verify the AI stack on both platforms.** Use the existing scripts for setup, startup, and offline verification; avoid hardcoding local paths or ports in committed code.
- **Keep documentation accurate.** Update the relevant guide when behavior, configuration, or endpoints change.

---

### Windows teammate acceptance

Use a checkout whose path contains a space. Verify PHP, Composer, Node, and npm on PATH. For AI, run `py -3.12 --version`, run the Windows setup script, and repeat startup offline with the cached model.

1. Start normally from Command Prompt, then again from PowerShell after a stop. Confirm one visible terminal and readiness for Laravel, Vue, Reverb, and the queue.
2. Use status from a second terminal. Verify a duplicate start fails cleanly and that the service-specific logs remain readable.
3. On a disposable configuration, verify `--no-ai`, AI-enabled startup, fallback with the model unavailable, and `--scheduler`.
4. Check a real notification with two development accounts. Confirm the recipient's inbox and unread count update after a Reverb connection without a popup.
5. Stop while the queue is idle and while a disposable job is running. Confirm the owned services exit, ports are released, and an independently started listener remains available. Repeat with Ctrl+C.
6. Try an occupied port and mismatched Reverb keys on a disposable setup. Verify the launcher reports the error and leaves other services running.
