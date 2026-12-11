import assert from 'node:assert/strict'
import { spawn, spawnSync } from 'node:child_process'
import { once } from 'node:events'
import { cp, mkdir, mkdtemp, readFile, rename, rm, symlink, writeFile } from 'node:fs/promises'
import { createServer } from 'node:net'
import { tmpdir } from 'node:os'
import { join } from 'node:path'
import { fileURLToPath } from 'node:url'
import { setTimeout as delay } from 'node:timers/promises'
import test from 'node:test'
import { workspaceControl } from './dev-process.mjs'

const repository = fileURLToPath(new URL('..', import.meta.url))
const launcherEnv = {
  PATH: process.env.PATH,
  HOME: process.env.HOME,
  ...(process.env.HF_HOME ? { HF_HOME: process.env.HF_HOME } : {}),
  ...(process.env.HF_HUB_CACHE ? { HF_HUB_CACHE: process.env.HF_HUB_CACHE } : {}),
}

async function reservePort() {
  const server = createServer()
  server.listen(0, '127.0.0.1')
  await once(server, 'listening')
  if (server.address().port === 13307 || (server.address().port >= 18115 && server.address().port <= 18119)) {
    await new Promise((resolve) => server.close(resolve))
    return reservePort()
  }
  return server
}

async function until(description, check, timeout = 35000) {
  const deadline = Date.now() + timeout
  while (Date.now() < deadline) {
    if (await check()) return
    await delay(100)
  }
  assert.fail(description)
}

test('Ubuntu development launcher with real services and isolated configuration', {
  skip: process.platform !== 'linux',
  timeout: 180000,
}, async (t) => {
  const root = await mkdtemp(join(tmpdir(), 'campusbridge startup test '))
  const scripts = join(root, 'scripts')
  const backend = join(root, 'backend')
  const frontend = join(root, 'frontend')
  const appEnv = join(backend, '.env')
  const vueEnv = join(frontend, '.env')
  const database = join(backend, 'synthetic.sqlite')
  const running = new Set()
  const servers = new Set()

  function cli(script, flags = [], extraEnv = {}) {
    return spawnSync('bash', [join(scripts, script), ...flags], {
      cwd: root, env: { ...launcherEnv, ...extraEnv }, encoding: 'utf8', timeout: 100000,
    })
  }

  function launch(flags = [], extraEnv = {}) {
    const process = spawn('bash', [join(scripts, 'start-dev.sh'), ...flags], {
      cwd: root, env: { ...launcherEnv, ...extraEnv },
    })
    const result = { process, output: '', exit: once(process, 'exit') }
    running.add(result)
    for (const stream of [process.stdout, process.stderr]) stream.on('data', (data) => { result.output += data })
    return result
  }

  function stop() {
    const stopped = cli('stop-dev.sh')
    assert.equal(stopped.status, 0, stopped.stdout + stopped.stderr)
  }

  await mkdir(backend)
  await mkdir(frontend)
  t.after(async () => {
    try { stop() } catch { /* Also signal direct fixture children below. */ }
    for (const { process, exit } of running) {
      if (process.exitCode === null && process.signalCode === null) process.kill('SIGTERM')
      await exit
    }
    for (const server of servers) await new Promise((resolve) => server.close(resolve))
    await rm(workspaceControl(root).directory, { recursive: true, force: true })
    await rm(root, { recursive: true, force: true })
  })

  await cp(join(repository, 'scripts'), scripts, { recursive: true })
  for (const path of ['app', 'composer.json', 'composer.lock', 'config', 'database', 'resources', 'routes', 'vendor']) {
    await symlink(join(repository, 'backend', path), join(backend, path))
  }
  await cp(join(repository, 'backend', 'artisan'), join(backend, 'artisan'))
  await mkdir(join(backend, 'public'))
  await cp(join(repository, 'backend', 'public', 'index.php'), join(backend, 'public', 'index.php'))
  await mkdir(join(backend, 'bootstrap', 'cache'), { recursive: true })
  await cp(join(repository, 'backend', 'bootstrap', 'app.php'), join(backend, 'bootstrap', 'app.php'))
  await cp(join(repository, 'backend', 'bootstrap', 'providers.php'), join(backend, 'bootstrap', 'providers.php'))
  for (const path of ['framework/cache/data', 'framework/sessions', 'framework/views', 'logs']) {
    await mkdir(join(backend, 'storage', path), { recursive: true })
  }
  for (const path of ['index.html', 'node_modules', 'package-lock.json', 'package.json', 'public', 'src']) {
    await symlink(join(repository, 'frontend', path), join(frontend, path))
  }
  const viteConfig = await readFile(join(repository, 'frontend', 'vite.config.ts'), 'utf8')
  await writeFile(join(frontend, 'vite.config.ts'), viteConfig.replace('plugins: [vue(), vueDevTools()],', "plugins: [vue(), vueDevTools()], cacheDir: '.vite-test',"))

  const allocated = await Promise.all(Array.from({ length: 4 }, reservePort))
  const [api, vue, reverb, ai] = allocated.map((server) => server.address().port)
  await Promise.all(allocated.map((server) => new Promise((resolve) => server.close(resolve))))
  const backendConfig = [
    'APP_ENV=testing', 'APP_KEY=base64:AAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAA=',
    'APP_URL=http://127.0.0.1:' + api, 'DB_CONNECTION=sqlite', 'DB_DATABASE="' + database + '"',
    'CACHE_STORE=array', 'SESSION_DRIVER=array', 'QUEUE_CONNECTION=database', 'DB_QUEUE=fixture-jobs',
    'BROADCAST_CONNECTION=reverb', 'REVERB_APP_ID=launcher-test', 'REVERB_APP_KEY=launcher-test',
    'REVERB_APP_SECRET=launcher-test-secret', 'REVERB_HOST=127.0.0.1', 'REVERB_PORT=' + reverb,
    'REVERB_SCHEME=http', 'REVERB_SERVER_HOST=127.0.0.1', 'REVERB_SERVER_PORT=' + reverb,
    'REVERB_ALLOWED_ORIGINS=127.0.0.1',
    'MARKETPLACE_AI_ENABLED=true', 'MATCHING_AI_URL=http://127.0.0.1:' + ai, '',
  ].join('\n')
  const frontendConfig = [
    'VITE_REVERB_APP_KEY=launcher-test', 'VITE_REVERB_HOST=127.0.0.1',
    'VITE_REVERB_PORT=' + reverb, 'VITE_REVERB_SCHEME=http', '',
  ].join('\n')
  Object.assign(launcherEnv, {
    APP_ENV: 'testing', DB_CONNECTION: 'sqlite', DB_DATABASE: database, DB_URL: '',
    CACHE_STORE: 'array', SESSION_DRIVER: 'array', CAMPUSBRIDGE_VITE_PORT: String(vue),
  })

  const seed = spawnSync('php', ['-r', `
    $database = new PDO('sqlite:'.$argv[1]);
    $database->exec('CREATE TABLE migrations (id INTEGER PRIMARY KEY, migration TEXT, batch INTEGER)');
    $database->exec('CREATE TABLE jobs (id INTEGER PRIMARY KEY AUTOINCREMENT, queue TEXT, payload TEXT, attempts INTEGER, reserved_at INTEGER, available_at INTEGER, created_at INTEGER)');
    $database->exec('CREATE TABLE failed_jobs (uuid TEXT UNIQUE, connection TEXT, queue TEXT, payload TEXT, exception TEXT, failed_at TEXT)');
    $statement = $database->prepare('INSERT INTO migrations (migration, batch) VALUES (?, 1)');
    foreach (glob('database/migrations/*.php') as $path) $statement->execute([basename($path, '.php')]);
  `, database], { cwd: backend, env: launcherEnv, encoding: 'utf8' })
  assert.equal(seed.status, 0, seed.stderr)
  await writeFile(join(backend, '.env.example'), backendConfig)
  await writeFile(join(frontend, '.env.example'), frontendConfig)
  if (process.env.CAMPUSBRIDGE_TEST_LIVE_AI === '1') {
    await symlink(join(repository, 'matching-ai'), join(root, 'matching-ai'))
  } else {
    await mkdir(join(root, 'matching-ai'))
  }

  await t.test('missing environment files are copied, existing local settings are preserved', async () => {
    await writeFile(vueEnv, frontendConfig + '# preserve this line\n')
    const result = cli('start-dev.sh', ['--no-ai'])
    assert.equal(result.status, 1, result.stdout + result.stderr)
    assert.match(result.stderr, /Copied examples to backend\/.env/)
    assert.equal(await readFile(appEnv, 'utf8'), backendConfig)
    assert.equal(await readFile(vueEnv, 'utf8'), frontendConfig + '# preserve this line\n')
  })

  await t.test('an incorrect Reverb key and isolated acceptance ports fail before starting', async () => {
    await writeFile(vueEnv, frontendConfig.replace('APP_KEY=launcher-test', 'APP_KEY=wrong-key'))
    const wrongKey = cli('start-dev.sh', ['--no-ai'])
    assert.equal(wrongKey.status, 1)
    assert.match(wrongKey.stderr, /frontend Reverb app key must match/)
    assert.doesNotMatch(wrongKey.stderr, /wrong-key|launcher-test-secret/)
    await writeFile(vueEnv, frontendConfig)
    const reserved = cli('start-dev.sh', ['--no-ai'], { CAMPUSBRIDGE_VITE_PORT: '18115' })
    assert.equal(reserved.status, 1)
    assert.match(reserved.stderr, /reserved for isolated acceptance/)
    const reservedDatabase = cli('start-dev.sh', ['--no-ai'], { DB_CONNECTION: 'mysql', DB_PORT: '13307' })
    assert.equal(reservedDatabase.status, 1)
    assert.match(reservedDatabase.stderr, /isolated acceptance MySQL port 13307/)
  })

  await t.test('an occupied port leaves the unrelated listener running', async () => {
    const occupied = await reservePort()
    servers.add(occupied)
    const result = cli('start-dev.sh', ['--no-ai'], { CAMPUSBRIDGE_VITE_PORT: String(occupied.address().port) })
    assert.equal(result.status, 1)
    assert.match(result.stderr, /Vue port \d+ is already occupied/)
    assert.equal(occupied.listening, true)
  })

  await t.test('real health checks, duplicate start, queue processing, and graceful stop', async () => {
    const run = launch(['--no-ai'])
    await until('No startup readiness line', () => run.output.includes('Queue worker ready.') || run.process.exitCode !== null)
    assert.match(run.output, /Queue worker ready.*Marketplace AI disabled/, run.output)
    const status = cli('status-dev.sh')
    for (const service of ['Reverb', 'Laravel', 'Vue', 'Queue']) assert.match(status.stdout, new RegExp(service + ' ready'))
    assert.equal((await fetch('http://127.0.0.1:' + api + '/up')).ok, true)
    assert.equal((await fetch('http://127.0.0.1:' + vue + '/@vite/client')).ok, true)

    const duplicate = cli('start-dev.sh', ['--no-ai'])
    assert.equal(duplicate.status, 1)
    assert.match(duplicate.stderr, /already starting or running/)
    const marker = join(root, 'worker-result.txt')
    const enqueue = join(backend, 'test-queue.php')
    await writeFile(enqueue, `<?php
require 'vendor/autoload.php';
$app = require 'bootstrap/app.php';
$app->make(Illuminate\\Contracts\\Console\\Kernel::class)->bootstrap();
$marker = $argv[1];
$handler = Illuminate\\Queue\\CallQueuedClosure::create(static function () use ($marker): void {
    file_put_contents($marker, 'processing');
    sleep(2);
    file_put_contents($marker, 'processed');
});
$app->make('queue')->connection('database')->push($handler);
`)
    const job = spawnSync('php', [enqueue, marker], { cwd: backend, env: launcherEnv, encoding: 'utf8' })
    assert.equal(job.status, 0, job.stderr + job.stdout)
    await until('The real queue worker did not claim the synthetic job', async () => (await readFile(marker, 'utf8').catch(() => '')) === 'processing', 10000)
    stop()
    assert.deepEqual(await run.exit, [0, null])
    assert.equal(await readFile(marker, 'utf8'), 'processed')
    assert.match(cli('status-dev.sh').stdout, /stopped/)
    for (const number of [api, vue, reverb]) {
      await assert.rejects(fetch('http://127.0.0.1:' + number + '/up', { signal: AbortSignal.timeout(1500) }))
    }
    for (const server of servers) assert.equal(server.listening, true)
  })

  await t.test('restart with AI enabled and scheduler opt-in', async () => {
    const run = launch(['--scheduler'])
    await until('No readiness across restart', () => run.output.includes('Queue worker ready.') || run.process.exitCode !== null)
    assert.match(run.output, /Queue worker ready.*Scheduler running/, run.output)
    if (process.env.CAMPUSBRIDGE_TEST_LIVE_AI === '1') {
      assert.match(run.output, /Marketplace AI ready \(port/, run.output)
      const model = await fetch('http://127.0.0.1:' + ai + '/health/ready')
      assert.equal((await model.json()).status, 'ready')
      // Unlink only the synthetic fixture's model directory link for the following outage test.
      await rm(join(root, 'matching-ai'))
      await mkdir(join(root, 'matching-ai'))
    } else {
      assert.match(run.output, /Marketplace AI unavailable \(rule fallback\)/)
    }
    stop()
    assert.deepEqual(await run.exit, [0, null])
  })

  await t.test('AI unavailable falls back and other owned services start', async () => {
    const run = launch()
    await until('No readiness with AI absent', () => run.output.includes('Queue worker ready.') || run.process.exitCode !== null)
    assert.match(run.output, /Queue worker ready.*Marketplace AI unavailable \(rule fallback\)/, run.output)
    stop()
    assert.deepEqual(await run.exit, [0, null])
  })

  await t.test('a required service failure after launch cleans up its owned siblings', async () => {
    await rename(join(frontend, 'index.html'), join(frontend, 'index-disabled.html'))
    const vitePath = join(frontend, 'vite.config.ts')
    await writeFile(vitePath, (await readFile(vitePath, 'utf8')).replace('plugins: [vue(), vueDevTools()]',
      "plugins: [vue(), { name: 'fixture-failure', configureServer() { throw new Error('fixture startup failure') } }]"))
    const run = launch(['--no-ai'])
    assert.deepEqual(await run.exit, [1, null], run.output)
    assert.match(run.output, /Vue exited|Vue did not become ready/)
    assert.match(cli('status-dev.sh').stdout, /stopped/)
    for (const number of [api, vue, reverb]) {
      await assert.rejects(fetch('http://127.0.0.1:' + number + '/up', { signal: AbortSignal.timeout(1500) }))
    }
    for (const server of servers) assert.equal(server.listening, true)
  })
})
