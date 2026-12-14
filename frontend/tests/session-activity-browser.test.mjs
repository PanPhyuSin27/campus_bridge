import assert from 'node:assert/strict'
import { mkdtemp, rm } from 'node:fs/promises'
import { tmpdir } from 'node:os'
import { join } from 'node:path'
import { fileURLToPath } from 'node:url'
import test from 'node:test'
import vue from '@vitejs/plugin-vue'
import { createServer } from 'vite'

import { openBrowser, until } from './chrome-fixture.mjs'

const root = fileURLToPath(new URL('..', import.meta.url))
const harness = fileURLToPath(new URL('./session-activity-harness.js', import.meta.url))

// Rendered inline; the harness exposes `window.__activity.mount(createApp)`.
const PAGE = `<!doctype html><html><body><div id="app"></div>
<script type="module">
  try {
    const { createApp } = await import('/node_modules/vue/dist/vue.runtime.esm-bundler.js')
    await import('/@fs${harness}')
    window.__activity.prepare()
    window.__activity.mount(createApp)
  } catch (error) {
    window.__bootError = String(error && error.stack || error)
  }
</script></body></html>`

/**
 * Serves one page that mounts the tracker inside a real Vue app. No app routes,
 * polling hooks or WebSocket modules are present in this document, so any
 * request the harness counts must have come from the tracker itself.
 */
async function startServer(cleanups) {
  const server = await createServer({
    root,
    configFile: false,
    logLevel: 'silent',
    plugins: [vue(), {
      name: 'session-activity-page',
      configureServer(app) {
        app.middlewares.use((request, response, next) => {
          if (new URL(request.url, 'http://127.0.0.1').pathname !== '/session-activity-test.html') return next()
          response.writeHead(200, { 'Content-Type': 'text/html' })
          response.end(PAGE)
        })
      },
    }],
    server: { port: 0, hmr: false },
  })
  await server.listen()
  cleanups.push(() => server.close())
  return `http://127.0.0.1:${server.httpServer.address().port}`
}

async function openTracker(t) {
  const cleanups = []
  t.after(async () => { for (const cleanup of cleanups.reverse()) await cleanup() })

  const base = await startServer(cleanups)
  const directory = await mkdtemp(join(tmpdir(), 'session-activity-'))
  cleanups.push(() => rm(directory, { recursive: true, force: true }))
  const browser = await openBrowser(directory, cleanups)

  await browser.navigate(`${base}/session-activity-test.html`)
  const booted = await until(
    () => browser.evaluate('window.__activity?.ready === true || window.__bootError'),
    'tracker harness did not boot',
  )
  if (booted !== true) {
    assert.fail(`tracker harness failed: ${await browser.evaluate('window.__bootError')}`)
  }
  return browser
}

test('an idle visible tab never pings; a real click pings once and is throttled', async (t) => {
  const browser = await openTracker(t)

  // A keepalive timer would show up here even though no user acted.
  await new Promise((resolve) => setTimeout(resolve, 2500))
  assert.equal(await browser.evaluate('window.__activity.count'), 0)

  await browser.evaluate('window.__activity.click()')
  const recorded = await until(
    async () => (await browser.evaluate('window.__activity.count')) === 1,
    'click was not recorded',
    5_000,
  ).catch(async () => assert.fail(
    `click did not reach the API; seen requests: ${JSON.stringify(await browser.evaluate('window.__activity.requests'))}`,
  ))
  assert.equal(recorded, true)

  // Throttle: further clicks within the minute stay coalesced.
  await browser.evaluate('window.__activity.click(); window.__activity.click(); window.__activity.click()')
  await new Promise((resolve) => setTimeout(resolve, 400))
  assert.equal(await browser.evaluate('window.__activity.count'), 1)
})

test('visibility changes are not activity and a hidden tab never sends', async (t) => {
  const browser = await openTracker(t)

  await browser.evaluate('window.__activity.hide(); window.__activity.show()')
  await new Promise((resolve) => setTimeout(resolve, 400))
  assert.equal(await browser.evaluate('window.__activity.count'), 0, 'visibility alone must not ping')

  await browser.evaluate('window.__activity.hide()')
  await browser.evaluate('window.__activity.click()')
  await new Promise((resolve) => setTimeout(resolve, 400))
  assert.equal(await browser.evaluate('window.__activity.count'), 0, 'hidden tab must not queue a request')

  await browser.evaluate('window.__activity.show()')
  await new Promise((resolve) => setTimeout(resolve, 300))
  assert.equal(await browser.evaluate('window.__activity.count'), 0, 'returning to the tab is not activity')

  await browser.evaluate('window.__activity.click()')
  const recorded = await until(
    async () => (await browser.evaluate('window.__activity.count')) === 1,
    'visible click was not recorded',
    5_000,
  ).catch(async () => assert.fail(
    `click did not reach the API; seen requests: ${JSON.stringify(await browser.evaluate('window.__activity.requests'))}`,
  ))
  assert.equal(recorded, true)
})
