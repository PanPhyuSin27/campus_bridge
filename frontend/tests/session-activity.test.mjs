import assert from 'node:assert/strict'
import { mkdir, writeFile } from 'node:fs/promises'
import test from 'node:test'
import { build } from 'vite'

// Minimal DOM for the modules under test: authToken reads localStorage and the
// tracker only touches visibility on the listeners path, which is not used here.
const store = new Map()
globalThis.localStorage = {
  getItem: (key) => (store.has(key) ? store.get(key) : null),
  setItem: (key, value) => store.set(key, String(value)),
  removeItem: (key) => store.delete(key),
}
globalThis.document = {
  visibilityState: 'visible',
  documentElement: { style: {}, setAttribute() {} },
  createElement: () => ({ style: {}, setAttribute() {} }),
  addEventListener() {},
  removeEventListener() {},
}
globalThis.window = {
  localStorage: globalThis.localStorage,
  location: { href: 'http://localhost/' },
  document: globalThis.document,
  setTimeout: globalThis.setTimeout.bind(globalThis),
  addEventListener() {},
  removeEventListener() {},
}

const [{ output }] = await build({
  configFile: false,
  logLevel: 'silent',
  resolve: {
    // The tracker talks to the API through axios; route it to the recording
    // stub so the test can count and fail requests deterministically.
    alias: { axios: new URL('./session-activity-axios-stub.mjs', import.meta.url).pathname },
  },
  build: {
    write: false,
    ssr: true,
    minify: false,
    target: 'node24',
    lib: {
      entry: new URL('./session-activity.bundle.ts', import.meta.url).pathname,
      formats: ['es'],
      fileName: () => 'session-activity.bundle.mjs',
    },
    rollupOptions: { external: ['vue'] },
  },
})
const code = output.find((chunk) => chunk.type === 'chunk').code
// Written next to the project so Node resolves `axios` from node_modules.
const cache = new URL('../node_modules/.cache', import.meta.url).pathname
await mkdir(cache, { recursive: true })
const bundle = `${cache}/session-activity.bundle.mjs`
await writeFile(bundle, code)
const mod = await import(bundle)

const {
  ACTIVITY_BOUNDARY_GUARD_MS,
  ACTIVITY_THROTTLE_MS,
  LOGIN_INACTIVITY_MS,
  TAB_MIN_GAP_MS,
  authSession,
  axiosStub,
  clearToken,
  saveToken,
  useSessionActivity,
} = mod

const HOUR = 60 * 60_000

function reset() {
  store.clear()
  clearToken()
  axiosStub.resetCalls()
}

/** Fake clock plus the shared stub's request log. */
function harness(scope) {
  let clock = 1_000_000
  const tracker = useSessionActivity({ monitor: 'virtual', now: () => clock, scope })
  return {
    tracker,
    calls: axiosStub.activityCalls,
    advance: (ms) => { clock += ms },
  }
}

const flush = () => new Promise((resolve) => setImmediate(resolve))

test('sends on the first activity, then throttles to one request per minute', async () => {
  reset()
  saveToken('token-a')
  const { tracker, calls, advance } = harness()

  tracker.observe()
  await flush()
  assert.equal(calls.length, 1)
  assert.equal(calls[0].url, '/auth/activity')

  for (let click = 0; click < 10; click++) {
    advance(5_000)
    tracker.observe()
  }
  await flush()
  assert.equal(calls.length, 1, 'bursts inside the throttle are coalesced')

  // 60s after the first send the next activity is released, not earlier.
  advance(10_000)
  tracker.observe()
  await flush()
  assert.equal(calls.length, 2)
  assert.ok(ACTIVITY_THROTTLE_MS > 0)

  tracker.stop()
})

test('never sends from a timer while the user is idle', async () => {
  reset()
  saveToken('token-a')
  const { calls, advance } = harness()

  for (let hour = 0; hour < 24; hour++) advance(HOUR)
  await flush()
  assert.equal(calls.length, 0, 'an idle visible tab must expire')
})

test('releases immediately near the boundary so active users are not logged out early', async () => {
  reset()
  saveToken('token-a')
  const { tracker, calls, advance } = harness()

  tracker.observe()
  await flush()
  assert.equal(calls.length, 1)

  advance(LOGIN_INACTIVITY_MS - ACTIVITY_BOUNDARY_GUARD_MS)
  tracker.observe()
  await flush()
  assert.equal(calls.length, 2, 'boundary guard bypasses the throttle')
  tracker.stop()
})

test('a 401 is final: the tracker retries only on the next action, and never revives', async () => {
  reset()
  saveToken('token-a')
  const { tracker, calls, advance } = harness()

  tracker.observe()
  await flush()
  assert.equal(calls.length, 1)

  advance(5 * HOUR)
  axiosStub.setNextStatus(401)
  tracker.observe()
  await flush()
  assert.equal(calls.length, 2, 'expired request is refused exactly once')
  assert.equal(authSession.value.expired, false, 'the HTTP layer, not the tracker, owns flagging')

  // No automatic retry: another hour of idleness produces nothing.
  advance(HOUR)
  await flush()
  assert.equal(calls.length, 2)

  tracker.stop()
})

test('a second tab reuses the shared claim instead of duplicating the request', async () => {
  reset()
  saveToken('token-a')

  // Both tabs share the same localStorage namespace, as real tabs do.
  const first = harness()
  first.tracker.observe()
  await flush()
  assert.equal(first.calls.length, 1)

  const second = harness()
  // A second tab starting mid-window shares the claim and stays quiet, even
  // though its own window is empty.
  second.tracker.observe()
  await flush()
  assert.equal(second.calls.length, 1, 'peer claim suppressed the duplicate')

  // Once that claim is older than the minimum gap the second tab may send; a
  // peer claim must never silence another tab for good. 31s also passes the
  // tracker's own one-minute throttle for this tab's first window.
  second.advance(ACTIVITY_THROTTLE_MS)
  second.tracker.observe()
  await flush()
  assert.equal(second.calls.length, 2, 'allowed once the peer claim is old enough')

  first.tracker.stop()
  second.tracker.stop()
})

test('logout stops tracking and a new login starts with an empty window', async () => {
  reset()
  saveToken('token-old')
  const { tracker, calls } = harness()

  tracker.observe()
  await flush()
  const sentForOldSession = calls.length
  assert.equal(sentForOldSession, 1)

  // Logout then a new login: the store's watcher restarts the tracker on a
  // microtask, so the first action after the new login must land on the restarted
  // tracker and ping immediately rather than inherit the old window.
  clearToken()
  await flush()
  saveToken('token-new')
  await flush()
  tracker.observe()
  await flush()
  assert.equal(calls.length, 2, 'the new session pings on its first action')

  clearToken()
  tracker.stop()
  tracker.observe()
  await flush()
  assert.equal(calls.length, 2, 'a stopped tracker ignores activity')
  reset()
})
