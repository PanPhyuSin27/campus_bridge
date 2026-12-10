import { spawnSync } from 'node:child_process'
import { createHash } from 'node:crypto'
import { constants, copyFileSync, existsSync, mkdtempSync, readFileSync } from 'node:fs'
import { createServer } from 'node:net'
import { join } from 'node:path'
import { fileURLToPath, pathToFileURL } from 'node:url'
import { setTimeout as delay } from 'node:timers/promises'
import { controlRequest, openControl, spawnService, stopService, windows, workspaceControl } from './dev-process.mjs'

const root = fileURLToPath(new URL('..', import.meta.url))
const backend = join(root, 'backend')
const frontend = join(root, 'frontend')
const ai = join(root, 'matching-ai')
const artisanHelper = fileURLToPath(new URL('./dev-laravel.php', import.meta.url))
const python = join(ai, '.venv', windows ? 'Scripts' : 'bin', windows ? 'python.exe' : 'python')
const vite = join(frontend, 'node_modules', 'vite', 'bin', 'vite.js')
const loopback = '127.0.0.1'
const control = workspaceControl(root)
const services = []
let closeControl
let logs
let shutdownTask
let phase = 'starting'
let aiStatus = 'not checked'

function requireFile(file, hint) {
  if (!existsSync(file)) throw new Error(hint)
}

function checkTool(command, args) {
  const throughCmd = windows && ['composer', 'npm'].includes(command)
  const result = throughCmd
    ? spawnSync('cmd.exe', ['/d', '/c', command, ...args], { stdio: 'ignore', windowsHide: true, timeout: 10000 })
    : spawnSync(command, args, { stdio: 'ignore', windowsHide: true, timeout: 10000 })
  if (result.status !== 0) throw new Error(command + ' is unavailable or could not run. Check the README prerequisites.')
}

function prepareEnvFiles() {
  const created = []
  for (const directory of [backend, frontend]) {
    const target = join(directory, '.env')
    if (existsSync(target)) continue
    const example = join(directory, '.env.example')
    const name = directory === backend ? 'backend' : 'frontend'
    requireFile(example, name + '/.env is missing and its example is unavailable.')
    try {
      copyFileSync(example, target, constants.COPYFILE_EXCL)
      created.push(name + '/.env')
    } catch (error) {
      if (error.code !== 'EEXIST') throw new Error('Could not create ' + name + '/.env from its example.')
    }
  }
  if (created.length) {
    throw new Error('Copied examples to ' + created.join(' and ') + '. Review local settings and credentials, then start again.')
  }
}

function port(value, label) {
  const number = Number(value)
  if (!Number.isInteger(number) || number < 1024 || number > 65535) {
    throw new Error(label + ' needs a port between 1024 and 65535.')
  }
  if (number === 13307 || (number >= 18115 && number <= 18119)) {
    throw new Error(label + ' uses a port reserved for isolated acceptance services.')
  }
  return number
}

function isLoopback(host) {
  return ['127.0.0.1', 'localhost'].includes(host)
}

function httpUrl(value, label) {
  let url
  try { url = new URL(value) } catch { throw new Error(label + ' must be a local HTTP URL.') }
  if (!isLoopback(url.hostname) || url.username || url.password || !['http:', 'https:'].includes(url.protocol)
      || url.search || url.hash) {
    throw new Error(label + ' must be a local HTTP URL without credentials or query parameters.')
  }
  return url
}

function portAvailable(number) {
  const probe = createServer()
  return new Promise((resolve, reject) => {
    probe.once('error', (error) => {
      if (error.code === 'EADDRINUSE') resolve(false)
      else reject(new Error('Cannot check loopback port ' + number + ' (' + error.code + ').'))
    })
    probe.listen(number, loopback, () => probe.close(() => resolve(true)))
  })
}

async function request(url) {
  try { return await fetch(url, { signal: AbortSignal.timeout(800), redirect: 'error' }) }
  catch { return null }
}

async function httpReady(url) {
  const response = await request(url)
  await response?.body?.cancel()
  return response?.ok === true
}

function readLaravelConfig(env, scheduler) {
  const result = spawnSync('php', [artisanHelper, scheduler ? 'scheduler' : 'preflight'], {
    cwd: backend, env, encoding: 'utf8', timeout: 20000, windowsHide: true,
  })
  let settings
  try { settings = JSON.parse(result.stdout ?? '') } catch { /* Avoid printing raw configuration errors. */ }
  if (settings?.error) throw new Error(settings.error)
  if (result.status !== 0 || !settings) throw new Error('Laravel preflight did not complete. Check the local app and database configuration.')
  return settings
}

async function readFrontendConfig() {
  const original = process.cwd()
  try {
    process.chdir(frontend)
    const viteModule = await import(pathToFileURL(join(frontend, 'node_modules', 'vite', 'dist', 'node', 'index.js')).href)
    return await viteModule.resolveConfig({ root: frontend, logLevel: 'silent' }, 'serve', 'development')
  } catch {
    throw new Error('Vite could not load its development configuration. Run npm ci in frontend and check its local configuration.')
  } finally {
    process.chdir(original)
  }
}

function validateEndpoints(laravel, vue) {
  const override = vue.env.VITE_BACKEND_URL
  const api = httpUrl(override || laravel.appUrl, override ? 'VITE_BACKEND_URL' : 'APP_URL')
  const apiPort = port(api.port || 8000, 'Laravel API')
  if (api.protocol !== 'http:' || api.pathname !== '/') {
    throw new Error('The Laravel development server needs a plain local HTTP origin.')
  }
  const frontendPort = port(process.env.CAMPUSBRIDGE_VITE_PORT || vue.server.port || 5173, 'Vue frontend')
  const reverbPort = port(laravel.reverb.port, 'Reverb')
  const reverbHost = laravel.reverb.host
  if (reverbHost === '0.0.0.0' || reverbHost === '::') {
    console.log('Reverb wildcard bind narrowed to 127.0.0.1 for local development.')
  } else if (!isLoopback(reverbHost)) {
    throw new Error('REVERB_SERVER_HOST must use 127.0.0.1 or localhost for this launcher.')
  }
  if (laravel.reverb.path && laravel.reverb.path !== '/') {
    throw new Error('The local frontend expects Reverb at the root path. Check REVERB_SERVER_PATH.')
  }

  const key = vue.env.VITE_REVERB_APP_KEY
  if (!key || createHash('sha256').update(key).digest('hex') !== laravel.reverb.keyHash) {
    throw new Error('The frontend Reverb app key must match the Laravel Reverb app key.')
  }
  const publisher = laravel.reverb.publisher
  const frontendScheme = vue.env.VITE_REVERB_SCHEME || 'http'
  const frontendHost = vue.env.VITE_REVERB_HOST || loopback
  const frontendReverbPort = port(vue.env.VITE_REVERB_PORT || 8080, 'Frontend Reverb')
  if (!isLoopback(publisher.host) || !isLoopback(frontendHost) || !['http', 'https'].includes(publisher.scheme)
      || frontendScheme !== publisher.scheme || Number(publisher.port) !== reverbPort || frontendReverbPort !== reverbPort) {
    throw new Error('Reverb publisher, frontend, and server must use the same local port and compatible scheme.')
  }
  if (new Set([apiPort, frontendPort, reverbPort]).size !== 3) {
    throw new Error('Laravel, Vue, and Reverb need distinct local ports.')
  }
  api.port = String(apiPort)
  return { apiPort, apiOrigin: api.origin, frontendPort, reverbHost: frontendHost, reverbPort, key, reverbScheme: frontendScheme }
}

function launch(label, command, args, cwd, env, required = true) {
  const log = join(logs, label.toLowerCase() + '.log')
  const graceMs = label === 'Queue' ? 65000 : 8000
  const child = spawnService(command, args, cwd, env, log, graceMs)
  const service = { child, log, label, graceMs, finished: false, expectedExit: false, state: 'starting' }
  services.push(service)
  function exited(detail) {
    if (service.finished) return
    service.finished = true
    service.state = 'exited'
    if (service.expectedExit || shutdownTask) return
    console.error(label + ' exited (' + detail + '). See ' + log)
    if (required) void shutdown(1)
    else {
      aiStatus = 'unavailable (rule fallback)'
      void stopOwned(service).catch(() => console.error('Could not stop owned AI. See ' + log))
    }
  }
  child.once('error', (error) => exited(error.code ?? 'spawn failed'))
  child.once('exit', (code, signal) => exited(signal ?? code))
  return service
}

function stopOwned(service) {
  service.expectedExit = true
  service.stopTask ??= stopService(service)
  return service.stopTask
}

async function waitFor(service, check, milliseconds = 25000) {
  const deadline = Date.now() + milliseconds
  while (!shutdownTask && !service.finished && Date.now() < deadline) {
    if (await check()) {
      service.state = 'ready'
      return true
    }
    await delay(125)
  }
  return false
}

async function requireReady(service, check, milliseconds) {
  if (!await waitFor(service, check, milliseconds)) {
    throw new Error(service.label + ' did not become ready. See ' + service.log)
  }
}

function reverbReady(settings) {
  const protocol = settings.reverbScheme === 'https' ? 'wss' : 'ws'
  const url = protocol + '://' + settings.reverbHost + ':' + settings.reverbPort
    + '/app/' + encodeURIComponent(settings.key) + '?protocol=7&client=js&version=8.0.0'
  return new Promise((resolve) => {
    const socket = new WebSocket(url, {
      headers: { Origin: 'http://' + loopback + ':' + settings.frontendPort },
    })
    const timeout = setTimeout(() => done(false), 1000)
    function done(ok) {
      clearTimeout(timeout)
      if (socket.readyState < WebSocket.CLOSING) socket.close()
      resolve(ok)
    }
    socket.addEventListener('error', () => done(false), { once: true })
    socket.addEventListener('message', ({ data }) => {
      try { done(JSON.parse(data).event === 'pusher:connection_established') } catch { done(false) }
    }, { once: true })
    socket.addEventListener('close', () => done(false), { once: true })
  })
}

async function prepareAi(config, env, occupied) {
  let url, aiPort
  try {
    url = httpUrl(config.url, 'MATCHING_AI_URL')
    aiPort = port(url.port || 80, 'Marketplace AI')
    if (url.protocol !== 'http:' || url.pathname !== '/' || occupied.includes(aiPort)) throw new Error()
  } catch {
    console.warn('Marketplace AI needs a distinct, supported local HTTP port. Using rules.')
    return false
  }

  const endpoint = 'http://' + loopback + ':' + aiPort + '/health/ready'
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
    } catch { return false }
  }
  if (!await portAvailable(aiPort)) {
    if (!await ready()) console.warn('The Marketplace AI port is occupied by a listener without the configured model. Using rules.')
    else {
      aiStatus = 'ready (reused on port ' + aiPort + ')'
      return true
    }
    return false
  }
  const version = spawnSync(python, ['-c', 'import sys; sys.exit(sys.version_info[:2] != (3, 12))'], {
    cwd: ai, env, stdio: 'ignore', windowsHide: true, timeout: 5000,
  })
  if (version.status !== 0) {
    console.warn('Marketplace AI needs its Python 3.12 virtual environment. Run the existing setup-ai script. Using rules.')
    return false
  }
  if (shutdownTask) return false

  // Same entry point as start-ai, with offline model verification in the service readiness check.
  const service = launch('AI', python, ['-m', 'app'], ai, {
    ...env, HF_HUB_OFFLINE: '1', MATCHING_AI_HOST: loopback, MATCHING_AI_PORT: String(aiPort),
  }, false)
  if (await waitFor(service, ready)) {
    aiStatus = 'ready (port ' + aiPort + ')'
    return true
  }
  console.warn('The pinned Marketplace model did not become ready. Check the AI log or run setup-ai. Using rules.')
  await stopOwned(service)
  return false
}

function status(action) {
  if (action === 'stop') setImmediate(() => void shutdown(0))
  return {
    phase,
    ...(logs ? { logs } : {}),
    ai: aiStatus,
    services: services.map(({ label, child, state }) => ({ label, pid: child.pid, state })),
  }
}

function shutdown(code) {
  if (shutdownTask) return shutdownTask
  phase = 'stopping'
  // Stop admission first. Keep Reverb available while the queue worker winds down.
  shutdownTask = Promise.resolve().then(async () => {
    let failed = false
    const stop = async (service) => {
      try { await stopOwned(service) } catch {
        failed = true
        console.error('Could not stop owned ' + service.label + '. See ' + service.log)
      }
    }
    await Promise.all(services.filter(({ label }) => ['Laravel', 'Vue', 'Scheduler'].includes(label)).map(stop))
    await Promise.all(services.filter(({ label }) => label === 'Queue').map(stop))
    await Promise.all(services.filter(({ label }) => ['Reverb', 'AI'].includes(label)).map(stop))
    await closeControl?.()
    process.exitCode = failed ? 1 : code
  })
  return shutdownTask
}

async function runControl(action) {
  const result = await controlRequest(control, action)
  if (!result) {
    console.log('CampusBridge is stopped for this checkout.')
    return
  }
  if (action === 'stop') {
    const deadline = Date.now() + 95000
    while (Date.now() < deadline && await controlRequest(control, 'status')) await delay(150)
    if (await controlRequest(control, 'status')) {
      throw new Error('The launcher is still stopping. Check status-dev and the service logs.')
    }
    console.log('CampusBridge stopped.')
    return
  }
  console.log('CampusBridge ' + result.phase + '.')
  for (const service of result.services) {
    console.log(service.label + ' ' + service.state + (service.pid ? ' (PID ' + service.pid + ')' : ''))
  }
  console.log('Marketplace AI ' + result.ai + '.')
  if (result.logs) console.log('Logs: ' + result.logs)
}

async function start(flags) {
  closeControl = await openControl(control, status)
  process.once('SIGINT', () => void shutdown(130))
  process.once('SIGTERM', () => void shutdown(143))
  logs = mkdtempSync(join(control.directory, 'run-'))
  console.log('Logs: ' + logs)

  checkTool('php', ['--version'])
  checkTool('composer', ['--version'])
  checkTool('npm', ['--version'])
  prepareEnvFiles()
  requireFile(join(backend, 'composer.lock'), 'Missing backend/composer.lock.')
  requireFile(join(frontend, 'package-lock.json'), 'Missing frontend/package-lock.json.')
  requireFile(join(backend, 'vendor', 'autoload.php'), 'Run composer install in backend.')
  requireFile(vite, 'Run npm ci in frontend.')

  const scheduler = flags.includes('--scheduler')
  const env = { ...process.env, APP_CONFIG_CACHE: join(logs, 'config.php') }
  if (flags.includes('--no-ai')) env.MARKETPLACE_AI_ENABLED = 'false'
  const config = readLaravelConfig(env, scheduler)
  const vue = await readFrontendConfig()
  const settings = validateEndpoints(config, vue)
  const { apiPort, frontendPort, reverbPort } = settings
  for (const [label, number] of [['Laravel', apiPort], ['Vue', frontendPort], ['Reverb', reverbPort]]) {
    if (!await portAvailable(number)) throw new Error(label + ' port ' + number + ' is already occupied.')
  }

  console.log('Database connection and queue table verified (' + config.databaseDriver + ').')
  if (config.ai.enabled) {
    if (!await prepareAi(config.ai, env, [apiPort, frontendPort, reverbPort])) {
      env.MARKETPLACE_AI_ENABLED = 'false'
      aiStatus = 'unavailable (rule fallback)'
    }
  } else aiStatus = 'disabled'
  if (shutdownTask) return

  const reverb = launch('Reverb', 'php', ['artisan', 'reverb:start', '--host=' + loopback, '--port=' + reverbPort, '--no-interaction'], backend, env)
  const php = launch('Laravel', 'php', ['artisan', 'serve', '--host=' + loopback, '--port=' + apiPort,
    '--tries=1', '--no-reload', '--no-interaction'], backend, { ...env, PHP_CLI_SERVER_WORKERS: '1' })
  const frontendEnv = { ...env, VITE_BACKEND_URL: settings.apiOrigin }
  delete frontendEnv.MATCHING_AI_TOKEN
  delete frontendEnv.MATCHING_AI_API_TOKEN
  const web = launch('Vue', process.execPath, [vite, '--host', loopback, '--port', String(frontendPort), '--strictPort'], frontend, frontendEnv)

  await Promise.all([
    requireReady(php, () => httpReady('http://' + loopback + ':' + apiPort + '/up')),
    requireReady(web, () => httpReady('http://' + loopback + ':' + frontendPort + '/@vite/client')),
    requireReady(reverb, () => reverbReady(settings)),
  ])
  if (shutdownTask) return

  const timeout = Math.min(60, Number(config.queueRetryAfter) - 5)
  if (!Number.isInteger(timeout) || timeout <= 0) throw new Error('The database queue retry window is too short for a development worker.')
  const worker = launch('Queue', 'php', [artisanHelper, 'worker', config.queueConnection,
    '--queue=' + config.queue, '--sleep=1', '--timeout=' + timeout, '--no-interaction'], backend, env)
  await requireReady(worker, () => readFileSync(worker.log, 'utf8').includes('CampusBridge queue worker ready'), 10000)

  if (scheduler && !shutdownTask) {
    const schedule = launch('Scheduler', 'php', ['artisan', 'schedule:work', '--no-interaction'], backend, env)
    await delay(600)
    if (schedule.finished || shutdownTask) return
    schedule.state = 'running'
  }
  if (shutdownTask) return

  phase = 'ready'
  console.log('Ready. Vue http://' + loopback + ':' + frontendPort + ', Laravel http://' + loopback + ':'
    + apiPort + ', Reverb port ' + reverbPort + '.')
  console.log('Queue worker ready. Scheduler ' + (scheduler ? 'running' : 'disabled (use --scheduler when needed)')
    + '. Marketplace AI ' + aiStatus + '. Ctrl+C stops this session.')
}

try {
  const flags = process.argv.slice(2)
  if (flags.includes('--help')) {
    console.log('Usage: start-dev [--no-ai] [--scheduler] | stop-dev | status-dev')
  } else {
    const [major, minor] = process.versions.node.split('.').map(Number)
    if (!(major === 22 && minor >= 18) && !(major === 24 && minor >= 12) && major < 25) {
      throw new Error('Install Node.js 22.18+ on the 22 line, or Node.js 24.12 or newer.')
    }
    if (flags.length === 1 && ['--stop', '--status'].includes(flags[0])) await runControl(flags[0].slice(2))
    else if (flags.every((flag) => ['--no-ai', '--scheduler'].includes(flag))) await start(flags)
    else throw new Error('Unknown argument. Use --help for supported options.')
  }
} catch (error) {
  if (!shutdownTask) console.error(error.message)
  if (closeControl) await shutdown(1)
  else process.exitCode = 1
}
