import { spawn, spawnSync } from 'node:child_process'
import { existsSync, mkdtempSync, rmdirSync } from 'node:fs'
import { createServer } from 'node:net'
import { tmpdir } from 'node:os'
import { join } from 'node:path'
import { fileURLToPath } from 'node:url'
import { setTimeout as delay } from 'node:timers/promises'

const flags = process.argv.slice(2)
if (flags.includes('--help')) {
  console.log('Usage: start-dev [--no-ai] [--scheduler]')
  process.exit(0)
}
if (flags.some((flag) => !['--no-ai', '--scheduler'].includes(flag))) {
  console.error('Unknown argument. Use --help for supported options.')
  process.exit(1)
}
const [major, minor] = process.versions.node.split('.').map(Number)
if (!(major === 22 && minor >= 18) && !(major === 24 && minor >= 12) && major < 25) {
  console.error('Install Node.js 22.18+ on the 22 line, or Node.js 24.12 or newer.')
  process.exit(1)
}

const root = fileURLToPath(new URL('..', import.meta.url))
const backend = join(root, 'backend')
const frontend = join(root, 'frontend')
const ai = join(root, 'matching-ai')
const node = process.execPath
const windows = process.platform === 'win32'
const python = join(ai, '.venv', windows ? 'Scripts' : 'bin', windows ? 'python.exe' : 'python')
const vite = join(frontend, 'node_modules', 'vite', 'bin', 'vite.js')
const owned = new Set()
let scratch
let stopping = false

function requireFile(file, hint) {
  if (!existsSync(file)) throw new Error(hint)
}

async function portAvailable(port) {
  const server = createServer()
  return new Promise((resolve, reject) => {
    server.once('error', (error) => {
      if (error.code === 'EADDRINUSE') resolve(false)
      else reject(new Error('Cannot check loopback port ' + port + ' (' + error.code + ').'))
    })
    server.listen(port, '127.0.0.1', () => server.close(() => resolve(true)))
  })
}

async function request(url) {
  try {
    return await fetch(url, { signal: AbortSignal.timeout(600), redirect: 'error' })
  } catch {
    return null
  }
}

function launch(label, command, args, cwd, env, required = true) {
  const child = spawn(command, args, {
    cwd, env, stdio: ['ignore', 'inherit', 'inherit'], detached: !windows,
  })
  const tracked = { child, label, finished: false, ignoreExit: false }
  owned.add(tracked)
  child.once('error', (error) => processFailed(tracked, error.code ?? 'spawn failed', required))
  child.once('exit', (code, signal) => processFailed(tracked, signal ?? code, required))
  return tracked
}

function processFailed(tracked, status, required) {
  if (tracked.finished) return
  tracked.finished = true
  if (stopping || tracked.ignoreExit) return
  console.error(tracked.label + ' exited (' + status + ').')
  if (required) void shutdown(1)
  else console.warn('Laravel will use its rule fallback for unavailable embeddings.')
}

function sendStop(tracked, signal) {
  const { child } = tracked
  if (!child.pid || tracked.finished) return
  try {
    if (windows) {
      const stopped = spawnSync('taskkill.exe', ['/PID', String(child.pid), '/T', '/F'], {
        stdio: 'ignore', windowsHide: true, timeout: 8000,
      })
      if (stopped.error || stopped.status !== 0) child.kill()
    } else {
      process.kill(-child.pid, signal)
    }
  } catch (error) {
    if (error.code !== 'ESRCH') console.error('Could not stop ' + tracked.label + ' (' + error.code + ').')
  }
}

async function stopProcess(tracked) {
  tracked.ignoreExit = true
  sendStop(tracked, 'SIGTERM')
  const deadline = Date.now() + 5000
  while (!tracked.finished && tracked.child.pid && Date.now() < deadline) await delay(75)
  sendStop(tracked, 'SIGKILL')
}

async function shutdown(code) {
  if (stopping) return
  stopping = true
  await Promise.all([...owned].reverse().map(stopProcess))
  if (scratch) {
    try { rmdirSync(scratch) } catch { /* Never remove files created by other tools. */ }
  }
  process.exit(code)
}

process.once('SIGINT', () => void shutdown(130))
process.once('SIGTERM', () => void shutdown(143))

async function waitFor(tracked, label, check, milliseconds) {
  const deadline = Date.now() + milliseconds
  while (!stopping && !tracked?.finished && Date.now() < deadline) {
    if (await check()) return true
    await delay(125)
  }
  console.error(label + ' did not become ready.')
  return false
}

function readLaravelConfig(env) {
  const php = spawnSync('php', ['-r', [
    "require 'vendor/autoload.php';",
    "$app = require 'bootstrap/app.php';",
    "$app->make(Illuminate\\Contracts\\Console\\Kernel::class)->bootstrap();",
    "echo json_encode(['enabled'=>config('marketplace_matching.ai.enabled'),",
    "'url'=>config('marketplace_matching.ai.url'),'identity'=>config('marketplace_matching.ai.identity')]);",
  ].join(' ')], { cwd: backend, env, encoding: 'utf8', timeout: 15000, windowsHide: true })
  if (php.error?.code === 'ENOENT') throw new Error('PHP was not found on PATH.')
  if (php.error || php.status !== 0) throw new Error('Laravel could not load its local configuration. Check PHP, Composer dependencies, and backend/.env.')
  try {
    return JSON.parse(php.stdout)
  } catch {
    throw new Error('Laravel returned an unreadable development configuration.')
  }
}

async function prepareAi(config, env) {
  let url
  try { url = new URL(config.url) } catch { return false }
  const port = Number(url.port || 80)
  if (url.protocol !== 'http:' || !['127.0.0.1', 'localhost'].includes(url.hostname)
      || url.username || url.password || url.pathname !== '/' || url.search || url.hash || port < 1024) {
    console.warn('AI URL is outside the supported local HTTP configuration.')
    return false
  }
  const endpoint = 'http://127.0.0.1:' + port + '/health/ready'
  const ready = async () => {
    const response = await request(endpoint)
    if (!response?.ok) {
      await response?.body?.cancel()
      return false
    }
    try {
      const metadata = await response.json()
      return metadata.status === 'ready' && Object.entries(config.identity)
        .every(([key, expected]) => metadata[key] === expected)
    } catch {
      return false
    }
  }
  if (!(await portAvailable(port))) {
    if (await ready()) {
      console.log('AI ready (reusing compatible service on port ' + port + ').')
      return true
    }
    console.warn('AI port ' + port + ' is occupied by a service that did not confirm the configured model.')
    return false
  }
  if (!existsSync(python)) {
    console.warn('AI environment is missing. Run scripts/setup-ai on your platform.')
    return false
  }
  const process = launch('AI', python, ['-m', 'app'], ai, {
    ...env, HF_HUB_OFFLINE: '1', MATCHING_AI_HOST: '127.0.0.1', MATCHING_AI_PORT: String(port),
  }, false)
  if (await waitFor(process, 'AI model', ready, 25000)) {
    console.log('AI ready on port ' + port + '.')
    return true
  }
  await stopProcess(process)
  return false
}

try {
  requireFile(join(backend, 'vendor', 'autoload.php'), 'Backend packages missing. Run composer install in backend.')
  requireFile(vite, 'Frontend packages missing. Run npm ci in frontend.')
  for (const [label, port] of [['Laravel', 8000], ['Vite', 5173]]) {
    if (!(await portAvailable(port))) throw new Error(label + ' port ' + port + ' is already occupied. Stop the existing process yourself or use it directly.')
  }

  // Read .env fresh for the launched children without deleting or altering an existing config cache.
  scratch = mkdtempSync(join(tmpdir(), 'campusbridge-dev-'))
  const env = { ...process.env, APP_CONFIG_CACHE: join(scratch, 'config.php') }
  if (flags.includes('--no-ai')) env.MARKETPLACE_AI_ENABLED = 'false'
  const config = readLaravelConfig(env)
  const aiReady = config.enabled && await prepareAi(config, env)
  if (stopping) throw new Error('Startup interrupted.')
  if (!aiReady) {
    env.MARKETPLACE_AI_ENABLED = 'false'
    console.log(config.enabled ? 'Marketplace uses rules because AI is unavailable.' : 'Marketplace uses rules (AI disabled).')
  } else {
    console.log('Marketplace hybrid matching is enabled. Laravel falls back to rules when embeddings are unavailable.')
  }

  const php = launch('Laravel', 'php', [
    'artisan', 'serve', '--host=127.0.0.1', '--port=8000', '--tries=1', '--no-reload',
  ], backend, { ...env, PHP_CLI_SERVER_WORKERS: '1' })
  const frontendEnv = { ...env }
  delete frontendEnv.MATCHING_AI_TOKEN
  delete frontendEnv.MATCHING_AI_API_TOKEN
  const vue = launch('Vite', node, [vite, '--host', '127.0.0.1', '--port', '5173', '--strictPort'],
    frontend, frontendEnv)
  async function httpReady(url) {
    const response = await request(url)
    await response?.body?.cancel()
    return response?.ok ?? false
  }
  const checks = await Promise.all([
    waitFor(php, 'Laravel /up', () => httpReady('http://127.0.0.1:8000/up'), 25000),
    waitFor(vue, 'Vite', () => httpReady('http://127.0.0.1:5173/@vite/client'), 25000),
  ])
  if (checks.some((ready) => !ready)) await shutdown(1)

  if (flags.includes('--scheduler')) {
    const scheduler = launch('Scheduler', 'php', ['artisan', 'schedule:work'], backend, env)
    await delay(500)
    if (scheduler.finished) await shutdown(1)
    console.log('Laravel scheduler process started.')
  }
  console.log('Ready: Laravel http://127.0.0.1:8000 and Vue http://127.0.0.1:5173. Press Ctrl+C to stop this launcher.')
} catch (error) {
  console.error(error.message)
  await shutdown(1)
}
