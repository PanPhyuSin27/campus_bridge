# CampusBridge

CampusBridge runs Laravel and Vue locally. The optional Marketplace inference
service runs on CPU. Marketplace recommendations have a rule-based fallback
and AI is disabled by default.

## Before you start

- **Backend:** PHP 8.4.1 or newer for the current Composer lock, Composer 2,
  and the PHP extensions reported by Composer. PHP 8.5.4 was used for M3.5.
- **Frontend:** Node.js 22.18+ on the 22 line, or 24.12 or newer, and npm.
- **Database:** use the team's existing local MySQL setup and backend
  configuration. Arrange the schema and development account with the team.
  The launcher never provisions the database. SQLite with PDO is used for tests.
- **AI, optional:** Python 3.12 x64 and an AVX2-capable x64 CPU. On Windows,
  install Python with the `py` launcher and the x64 Microsoft Visual C++
  Redistributable required by ONNX Runtime. There is no CUDA, WSL, Docker,
  or paid inference dependency.

From the repository root, install Composer dependencies in `backend` using
`composer install` and frontend dependencies in `frontend` using `npm ci`.
Use the team's approved `backend/.env` settings. For a fresh local checkout,
copy the sample only if the file is missing, then configure your local
credentials and app key. Existing credentials and keys belong in local
configuration. The Laravel template `composer setup` includes a migration
command, so use the individual installation steps instead.

### Optional AI setup, once per checkout

| Platform | Install the AI environment and model | Daily launcher |
| --- | --- | --- |
| Ubuntu | `./scripts/setup-ai.sh` | `./scripts/start-dev.sh` |
| Windows Command Prompt | `scripts\setup-ai.bat` | `scripts\start-dev.bat` |

In PowerShell, use `.\scripts\setup-ai.bat` and `.\scripts\start-dev.bat`.
Setup creates or reuses the project environment, installs locked CPU packages,
then verifies the downloaded model and tokenizer. Downloads are stored in the
disk-backed Hugging Face cache. Rerun setup to recover an interrupted download.
Daily startup uses the virtual environment interpreter and the cached files
offline. Allow about 1 GiB of available RAM and 1 GiB of working disk space
for the AI service, separately from Laravel, Vue, and MySQL.

## Start the application

Open a terminal at the repository root and run your platform's daily launcher.
Wait for the readiness line before opening Vue. The launcher uses the
following local endpoints.

| Process | Address | Readiness check |
| --- | --- | --- |
| Laravel | `http://127.0.0.1:8000` | `/up` returns HTTP 200 |
| Vue via Vite | `http://127.0.0.1:5173` | Vite serves `/@vite/client` |
| Optional AI | `http://127.0.0.1:8001` | `/health/ready` returns HTTP 200 and the pinned model identity |

Use Vue at port 5173. The Vite configuration keeps the application's existing
Laravel proxy on port 8000. The launcher checks occupied ports before starting
services and can reuse a healthy AI listener if its metadata matches Laravel's
pin. Ctrl+C stops children started by that launcher. The optional `--scheduler`
argument starts `php artisan schedule:work`. Scheduled jobs can update records
in the configured database, so enable it only when your development work
requires those jobs. Default startup leaves the scheduler idle.
The scheduler pauses expired mentor posts, completes elapsed confirmed
mentoring bookings, and prunes expired Marketplace embeddings in the database
cache. Check whether a scheduler is already running before starting your own.
For an approved standalone scheduler, run `php artisan schedule:work` from
`backend` with the intended database configuration.

### Enable AI explicitly for local testing

After setup, set these existing keys in your local `backend/.env`:

~~~dotenv
MARKETPLACE_AI_ENABLED=true
MATCHING_AI_URL=http://127.0.0.1:8001
~~~

Restart the launcher. It reports whether Laravel started in hybrid mode or
uses rules because AI is unavailable. Add `--no-ai` to force rule-only startup
for that run, even if your local file enables AI. On Ubuntu run
`./scripts/start-dev.sh --no-ai`, or on Windows run
`scripts\start-dev.bat --no-ai`. Either command skips starting Python and
sets `MARKETPLACE_AI_ENABLED=false` for the launched Laravel process. An
already running AI server can stay up. If you launch Laravel independently,
set the flag to `false` in its configuration and restart Laravel. Stopping
Python by itself can still leave Laravel using cached embeddings. During a
hybrid run Laravel falls back to rules if the service or vectors are
unavailable. The authenticated
Marketplace recommendation API returns `semantic_status` and `evidence` for
each match. See the [Marketplace API contract and M5 handoff](backend/MARKETPLACE_MATCHING_API.md).

The launcher uses a fresh Laravel config path scoped to its children, so it
reads your local settings without modifying `backend/.env` or an existing
config cache. If you run Laravel separately with an older config cache, run
`php artisan config:clear` from `backend` and restart it. If you previously
set `MATCHING_AI_ARTIFACT` yourself, remove the stale override or copy the
current graph and layout identity from the [inference guide](matching-ai/README.md).
If using bearer auth, keep `MATCHING_AI_TOKEN` in Laravel and the matching
`MATCHING_AI_API_TOKEN` in the AI service configuration. Do not put either in
frontend environment variables.

### Marketplace transactions

`MARKETPLACE_MATCHED_TRANSACTION_CREATION_ENABLED` is a separate flag and is
also off by default. Use it only after the two Marketplace migrations have
been reviewed and rehearsed for your database. The transaction guide includes
backup, migration, recovery, and manual acceptance steps. [Marketplace transaction guide](backend/MARKETPLACE_TRANSACTION_API.md)

## Troubleshooting

- **Port occupied:** stop the process yourself if it is yours, or use the
  service you already launched. The launcher leaves existing processes intact.
- **Backend or frontend dependency missing:** install the locked dependencies
  from the appropriate folder and rerun startup.
- **AI not ready:** check `/health/live` and `/health/ready`. An unavailable
  model usually calls for rerunning the setup script while online. If the
  response has the old artifact identity, restart the inference service from
  the updated checkout.
- **Offline development or a CPU without AVX2:** use `--no-ai`. Your Laravel
  and Vue processes can start without the Python environment.

## Windows teammate acceptance

Native Windows execution still needs a teammate's laptop. Use a checkout whose
path contains a space. Confirm `py -3.12 --version`, `node --version`, and
`php -v`. Run setup, rerun it to confirm cache reuse, then disconnect the
network and launch with AI enabled. Verify all three readiness checks. Post a
test title to the internal embeddings endpoint using the [inference guide](matching-ai/README.md),
verify two identical titles return identical vectors, and stop the launcher
with Ctrl+C. Start again with `--no-ai` and confirm Laravel and Vue become
ready. Start AI separately once, then run the AI-enabled development launcher
and confirm it reuses the service. Ctrl+C should release the launcher-owned
Laravel and Vue ports and leave the separately started AI process running.
Report any dependency, port, or Visual C++ runtime errors.

After changes are merged, verify your team branch and review `git status --short`
before running `git pull --ff-only`. Commit or back up local work using the team's
normal workflow before pulling if the checkout is dirty. Keep `.env` files,
virtual environments, weights, model caches, and generated reports out of Git.
