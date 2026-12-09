# CampusBridge

CampusBridge uses a Laravel API, a Vue frontend, Laravel Reverb, and a Laravel
database queue. A single launcher starts them locally. Marketplace AI is
optional and uses rule-based matching when inference is unavailable.

## Set up a checkout

- **Backend** needs PHP 8.4.1 or newer for the current Composer lock, Composer 2,
  and the PHP extensions reported by Composer.
- **Frontend** needs Node.js 22.18+ on the 22 line, or 24.12 or newer, and npm.
- **Database** uses the team's existing development MySQL connection. Bring it up
  before starting CampusBridge. SQLite files can be used for isolated testing.
- **Windows** uses Command Prompt or PowerShell and Windows PowerShell 5.1 for
  process supervision.

Install the locked dependencies once from the repository root.

```sh
cd backend
composer install
cd ../frontend
npm ci
cd ..
```

Use the team's approved local `backend/.env` and `frontend/.env` settings. The
launcher copies the corresponding example if a file is missing, then stops
so you can review the copy. It leaves existing environment files intact.
The Laravel template's `composer setup` runs migrations, so use the individual
installation commands above.

Startup checks the configured database connection, queue table, and migration
history. If it reports pending migrations, review them with the owner before
applying them to the intended database. The launcher does not provision or
migrate databases.

### Optional Marketplace AI setup

Marketplace AI needs Python 3.12 x64 and an AVX2-capable x64 CPU. On Windows,
install the Microsoft Visual C++ Redistributable required by ONNX Runtime.

| Platform | Set up the Python environment and model | Run AI on its own |
| --- | --- | --- |
| Ubuntu | `bash scripts/setup-ai.sh` | `bash scripts/start-ai.sh` |
| Windows Command Prompt | `scripts\setup-ai.bat` | `scripts\start-ai.bat` |

The setup scripts use the platform's locked packages and cache the pinned
ONNX graph and tokenizer under the Hugging Face cache. Daily startup verifies
the model offline. Allow about 1 GiB of available RAM for inference, in addition
to Laravel, Vue, and MySQL.

To enable inference, set these existing keys in the local backend environment.

```dotenv
MARKETPLACE_AI_ENABLED=true
MATCHING_AI_URL=http://127.0.0.1:8001
```

Use `--no-ai` on the start command to force rule-based matching for that
session. When enabled, a separately started local AI service is reused only
if it reports the configured model identity. A missing or incompatible model
falls back to rules. Restart the launcher after restoring an unavailable model
to re-enable hybrid matching.

If using AI bearer auth, keep `MATCHING_AI_TOKEN` in Laravel and
`MATCHING_AI_API_TOKEN` in the inference service's environment. The model,
cache, and setup details are in the [inference guide](matching-ai/README.md).
The authenticated recommendation API reports match evidence and semantic
status. [Marketplace API contract](backend/MARKETPLACE_MATCHING_API.md)

## Start, check, and stop

Run these from the repository root. The start command stays in one terminal
and prints readiness after Laravel, Vue, Reverb, and the queue worker respond.
Use status or stop from another terminal, or press Ctrl+C in the start terminal.
To restart, stop the current launcher and run the start command again.

| Action | Ubuntu | Windows Command Prompt |
| --- | --- | --- |
| Start | `bash scripts/start-dev.sh` | `scripts\start-dev.bat` |
| Start with rule-based matching | `bash scripts/start-dev.sh --no-ai` | `scripts\start-dev.bat --no-ai` |
| Status | `bash scripts/status-dev.sh` | `scripts\status-dev.bat` |
| Stop | `bash scripts/stop-dev.sh` | `scripts\stop-dev.bat` |

In PowerShell, prefix the Windows commands with `.\`. The launcher rejects
duplicate starts for the same checkout. It stops its own service processes
and leaves independently started services, including a reused AI listener,
running.

The `--scheduler` flag starts `php artisan schedule:work`. Use it when testing
time-based mentor post expiry, elapsed confirmed bookings, or scheduled cache
cleanup. It is optional for login, realtime notifications, and automatic
Marketplace matching. Avoid a second scheduler if one already runs against
the same database.

| Service | Default address | Readiness |
| --- | --- | --- |
| Laravel API | `http://127.0.0.1:8000` | `/up` responds |
| Vue | `http://127.0.0.1:5173` | Vite serves `/@vite/client` |
| Reverb | `ws://127.0.0.1:8080` | Reverb accepts the configured browser key |
| Queue | `QUEUE_CONNECTION=database` | Laravel worker enters its processing loop |
| Marketplace AI | `http://127.0.0.1:8001` | `/health/ready` reports the pinned model |

The launcher uses the local API port in `VITE_BACKEND_URL` when present,
otherwise the port in `APP_URL`. It passes that port to the Vue API proxy.
To change the frontend port, set `CAMPUSBRIDGE_VITE_PORT` in the launcher
environment. Set `REVERB_SERVER_PORT`, `REVERB_PORT`, and
`VITE_REVERB_PORT` together when choosing a different WebSocket port.
The backend `REVERB_APP_KEY` and frontend `VITE_REVERB_APP_KEY` must
match. Keep the secret and application ID in the backend. Use
`BROADCAST_CONNECTION=reverb` and `QUEUE_CONNECTION=database` for the normal
development stack. The worker uses the configured database queue and name.

The launcher keeps a separate log for each service. The start and status
commands show the active log directory under the operating system's temporary
folder, in a checkout-specific `campusbridge-dev-*` directory. Old run logs
remain there after stop. The launcher also uses a fresh Laravel config path
for its children, so it reads local settings without clearing an existing
configuration cache.

## Troubleshooting

- **Occupied port** means another listener already uses the address. Review
  its ownership or choose a different local port. The launcher reserves the
  isolated acceptance ports `18115–18119` and MySQL port `13307` for their
  existing use.
- **Missing Reverb command** means Laravel could not resolve `reverb:start`.
  Confirm `laravel/reverb` is present with `composer show laravel/reverb` in
  `backend`, run `composer install` from the existing lock if needed, and
  rebuild discovery with `php artisan package:discover`. Run
  `php artisan reverb:start --help` to verify the command.
- **Notifications update only after a refresh or polling** can indicate that
  the private WebSocket channel is disconnected. Check `status-dev`, then
  `reverb.log` and `queue.log`. Verify matching Reverb keys, scheme and port,
  and inspect the browser's WebSocket handshake and `/api/broadcasting/auth`
  response. Incoming notifications are displayed in the bell and inbox.
  Restart the launcher after editing local environment settings.
- **AI falls back to rules** means the model could not be verified or the
  configured AI port was unusable. Check the AI log, `/health/live`, and
  `/health/ready`. Rerun the appropriate AI setup script if the cache is
  incomplete.
- **Matched requests or offers are disabled** depends on
  `MARKETPLACE_MATCHED_TRANSACTION_CREATION_ENABLED`. Follow the migration
  review and rehearsal in the [Marketplace transaction guide](backend/MARKETPLACE_TRANSACTION_API.md)
  before enabling it.

## Windows teammate acceptance

Use a checkout whose path contains a space. Verify PHP, Composer, Node, and
npm on PATH. For AI, run `py -3.12 --version`, run the Windows setup script,
and repeat startup offline with the cached model.

1. Start normally from Command Prompt, then again from PowerShell after a
   stop. Confirm one visible terminal and readiness for Laravel, Vue, Reverb,
   and the queue.
2. Use status from a second terminal. Verify a duplicate start fails cleanly
   and that the service-specific logs remain readable.
3. On a disposable configuration, verify `--no-ai`, AI-enabled startup,
   fallback with the model unavailable, and `--scheduler`.
4. Check a real notification with two development accounts. Confirm the
   recipient's inbox and unread count update after a Reverb connection
   without a popup.
5. Stop while the queue is idle and while a disposable job is running.
   Confirm the owned services exit, ports are released, and an independently
   started listener remains available. Repeat with Ctrl+C.
6. Try an occupied port and mismatched Reverb keys on a disposable setup.
   Verify the launcher reports the error and leaves other services running.

Keep local environment files, credentials, runtime logs, model files, and
private fixtures out of Git.
