import axios from 'axios'

const state = { ready: false, count: 0, visible: true, requests: [] }

// Replace only the transport, before the app's axios instance is created, so
// the tracker's real code path (authApi → http → axios) is what gets exercised.
axios.defaults.adapter = async (config) => {
  state.requests.push(String(config.url))
  if (!String(config.url).includes('/auth/activity')) {
    return { data: null, status: 500, statusText: 'Unexpected request', headers: {}, config }
  }
  state.count += 1
  return { data: null, status: 204, statusText: 'No Content', headers: {}, config }
}

const { saveToken } = await import('/src/modules/auth/authToken.ts')
const { useSessionActivity } = await import('/src/modules/auth/composables/useSessionActivity.ts')

// `useSessionActivity` needs a component scope for `onScopeDispose`.
const Activity = {
  setup() {
    useSessionActivity({ monitor: 'listeners' })
    return () => null
  },
}

Object.defineProperty(document, 'visibilityState', { get: () => (state.visible ? 'visible' : 'hidden'), configurable: true })

window.__activity = {
  get ready() { return state.ready },
  get count() { return state.count },
  get requests() { return state.requests.slice() },
  prepare() {
    saveToken('browser-test-token')
  },
  click: () => document.body.dispatchEvent(new MouseEvent('click', { bubbles: true })),
  hide: () => { state.visible = false; document.dispatchEvent(new Event('visibilitychange')) },
  show: () => { state.visible = true; document.dispatchEvent(new Event('visibilitychange')) },
  mount(createApp) {
    // Mirror production: the tracker starts on a real Vue microtask, not
    // synchronously, so a click right after boot is the realistic case.
    createApp(Activity).mount(document.getElementById('app'))
    Promise.resolve().then(() => { state.ready = true })
  },
}
