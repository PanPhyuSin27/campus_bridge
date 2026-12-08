import assert from 'node:assert/strict'
import { spawn } from 'node:child_process'
import { once } from 'node:events'
import { mkdtemp, readFile, rm } from 'node:fs/promises'
import { tmpdir } from 'node:os'
import { join } from 'node:path'
import { setTimeout as delay } from 'node:timers/promises'
import { fileURLToPath } from 'node:url'
import test from 'node:test'
import vue from '@vitejs/plugin-vue'
import { createServer } from 'vite'

const root = fileURLToPath(new URL('..', import.meta.url))
const feedPath = '/peer-learning/feed'
const ownNeedsPath = '/peer-learning/requests'
const feedTitle = 'Calculus study group fixture'
const denialWarning = 'Learning Needs Feed is only available to active mentors.'

async function until(check, message) {
  const deadline = Date.now() + 10_000
  do {
    const result = await check()
    if (result) return result
    await delay(50)
  } while (Date.now() < deadline)
  assert.fail(message)
}

function fixtureApi(profiles, feed) {
  const details = new Map()

  return async (request, response, next) => {
    const url = new URL(request.url, 'http://127.0.0.1')
    const path = url.pathname.replace(/^\/api\/v1/, '')
    if (path === url.pathname) return next()

    const account = request.headers.authorization?.replace(/^Bearer /, '')
    function send(status, data) {
      response.writeHead(status, { 'Content-Type': 'application/json' })
      response.end(JSON.stringify(data))
    }
    if (!profiles.has(account)) return send(401, { message: 'Unauthenticated.' })
    if (path === '/auth/me') {
      return send(200, { data: { id: account, name: account, role: 'student', status: 'active' } })
    }
    if (path === '/auth/logout') return send(200, {})
    if (path === '/mentor/profile' || path.startsWith('/mentor/profile/')) {
      if (path.endsWith('/deactivate') || path.endsWith('/reactivate')) {
        if (feed.failNextStatusChange) {
          feed.failNextStatusChange = false
          return send(503, { message: 'Profile service unavailable.' })
        }
        const active = path.endsWith('/reactivate')
        feed.profileStatusChanges.push(active)
        profiles.set(account, active)
      } else if (request.method === 'POST' || request.method === 'PATCH') {
        let body = ''
        for await (const chunk of request) body += chunk
        details.set(account, JSON.parse(body))
        if (request.method === 'POST') profiles.set(account, true)
      }
      const active = profiles.get(account)
      return active === null
        ? send(404, { message: 'Mentor profile not found.' })
        : send(200, { data: { id: 1, introduction: null, experience: null, ...details.get(account), is_active: active } })
    }
    if (path === '/notifications/unread-count') return send(200, { data: { unread_count: 0 } })
    if (path === '/notifications') {
      return send(200, {
        data: [{
          id: 'old-feed-link',
          data: { title: 'Learning Needs link from earlier activity', action_url: feedPath },
          read_at: '2026-12-07T00:00:00Z',
        }],
        meta: { total: 1, current_page: 1, last_page: 1 },
      })
    }
    if (path === feedPath) {
      feed.requests.push(account)
      if (!profiles.get(account)) return send(403, { message: 'Forbidden.' })
      const sendFeed = () => send(200, {
        data: Array.from({ length: 8 }, (_, index) => ({
          id: index + 1, title: feedTitle, learner: { name: 'Fixture learner' }, status: 'open',
        })),
        meta: { total: 8, current_page: 1, last_page: 1, per_page: 10 },
      })
      if (url.searchParams.get('search') === 'delayed') {
        feed.releaseDelayedResponse = sendFeed
        return
      }
      return sendFeed()
    }
    if (path === ownNeedsPath) {
      return send(200, {
        data: Array.from({ length: 8 }, (_, index) => ({
          id: index + 1, title: `My learning need ${index + 1}`, source: 'feed', status: 'open',
          matches_count: 0, created_at: '2026-12-07T00:00:00Z',
        })),
        meta: { total: 8, current_page: 1, last_page: 1 },
      })
    }

    return send(200, { data: [], meta: { total: 0, current_page: 1, last_page: 1 } })
  }
}

async function openBrowser(directory, cleanup) {
  const chrome = spawn(process.env.CHROME_BIN || 'google-chrome', [
    '--headless', '--disable-dev-shm-usage',
    '--disable-background-networking', '--remote-debugging-port=0',
    `--user-data-dir=${join(directory, 'chrome')}`,
    ...(process.env.CHROME_NO_SANDBOX === '1' ? ['--no-sandbox'] : []),
    'about:blank',
  ], { stdio: 'ignore' })
  cleanup.push(async () => {
    if (chrome.exitCode === null && chrome.signalCode === null && chrome.pid) {
      const stopped = once(chrome, 'exit')
      chrome.kill()
      await stopped
    }
  })
  await once(chrome, 'spawn')
  const portFile = await until(async () => {
    if (chrome.exitCode !== null) assert.fail(`Chrome exited with code ${chrome.exitCode}`)
    return readFile(join(directory, 'chrome', 'DevToolsActivePort'), 'utf8').catch(() => null)
  }, 'Chrome did not publish a DevTools port')
  const [port] = portFile.split('\n')
  const targets = await fetch(`http://127.0.0.1:${port}/json/list`).then((response) => response.json())
  const socket = new WebSocket(targets.find((target) => target.type === 'page').webSocketDebuggerUrl)
  cleanup.push(() => socket.close())
  await once(socket, 'open')
  let sequence = 0
  const pending = new Map()
  socket.addEventListener('message', ({ data }) => {
    const message = JSON.parse(data)
    const promise = pending.get(message.id)
    if (!promise) return
    pending.delete(message.id)
    if (message.error) promise.reject(new Error(message.error.message))
    else promise.resolve(message.result)
  })
  function command(method, params) {
    return new Promise((resolve, reject) => {
      const id = ++sequence
      pending.set(id, { resolve, reject })
      socket.send(JSON.stringify({ id, method, params }))
    })
  }
  return {
    navigate: (url) => command('Page.navigate', { url }),
    resize: (width, height) => command('Emulation.setDeviceMetricsOverride', {
      width, height, deviceScaleFactor: 1, mobile: false,
    }),
    async evaluate(expression) {
      const result = await command('Runtime.evaluate', { expression, awaitPromise: true, returnByValue: true })
      assert.equal(result.exceptionDetails, undefined, result.exceptionDetails?.exception?.description)
      return result.result.value
    },
  }
}

// Run with node --test tests/learning-needs-feed.test.mjs from frontend.
test('Learning Needs navigation and displayed data follow mentor eligibility and the current session', { timeout: 60_000 }, async (t) => {
  const directory = await mkdtemp(join(tmpdir(), 'campusbridge-learning-feed-'))
  const cleanup = [() => rm(directory, { recursive: true, force: true })]
  t.after(async () => {
    for (const close of cleanup.reverse()) await close()
  })
  const accounts = new Map([['student', null], ['mentor', true], ['learner', null]])
  const feed = { requests: [], profileStatusChanges: [] }
  const server = await createServer({
    root,
    configFile: false,
    envDir: false,
    define: { 'import.meta.env.VITE_API_BASE_URL': JSON.stringify('/api/v1') },
    cacheDir: join(directory, 'vite'),
    resolve: { alias: { '@': join(root, 'src') } },
    plugins: [
      vue(),
      { name: 'learning-feed-fixture', configureServer(vite) { vite.middlewares.use(fixtureApi(accounts, feed)) } },
    ],
    server: { host: '127.0.0.1', port: 0, strictPort: true, ws: false },
  })
  cleanup.push(() => server.close())
  await server.listen()
  const origin = `http://127.0.0.1:${server.httpServer.address().port}`
  const tab = await openBrowser(directory, cleanup)
  const feedLink = 'a[href="/peer-learning/feed"]'
  const at = (path) => tab.evaluate(`location.pathname === ${JSON.stringify(path)} && !!document.querySelector('#sidebar')`)
  const hasFeedLink = () => tab.evaluate(`!!document.querySelector('${feedLink}')`)
  const showsFeed = () => tab.evaluate(`document.body?.innerText.includes('${feedTitle}')`)
  const warningCount = () => tab.evaluate(`[...document.querySelectorAll('.toast--warning')].filter(toast => toast.textContent.includes('${denialWarning}')).length`)
  const hasToast = (text) => tab.evaluate(`[...document.querySelectorAll('.toast')].some(toast => toast.textContent.includes(${JSON.stringify(text)}))`)
  const hasText = (selector, text) => tab.evaluate(`document.querySelector(${JSON.stringify(selector)})?.textContent.includes(${JSON.stringify(text)}) ?? false`)
  async function clickButton(label, scope = 'body') {
    const selector = `[...document.querySelectorAll(${JSON.stringify(scope + ' button')})]
      .find(button => button.textContent.trim() === ${JSON.stringify(label)} && !button.disabled)`
    await until(() => tab.evaluate(`Boolean(${selector})`), `Button was not available: ${label}`)
    await tab.evaluate(`(${selector}).click()`)
  }
  const navigateInApp = (path) => tab.evaluate(`import('/src/router/index.ts').then(({ default: router }) => router.push(${JSON.stringify(path)}).then(() => true))`)
  const switchAccount = (account) => tab.evaluate(`import('/src/modules/auth/authToken.ts').then(({ saveToken }) => saveToken(${JSON.stringify(account)}))`)
  const search = (text) => tab.evaluate(`(() => { const input = document.querySelector('.learning-feed input[type="search"]'); input.value = ${JSON.stringify(text)}; input.dispatchEvent(new Event('input', { bubbles: true })) })()`)

  await tab.navigate(origin + '/login')
  await until(() => tab.evaluate('!!document.querySelector("#app")'), 'Login page did not load')
  await tab.evaluate('localStorage.setItem("campusbridge_token", "student")')
  await tab.navigate(origin + feedPath)
  await until(() => at(ownNeedsPath), 'A student without a profile was not redirected')
  await until(async () => await warningCount() === 1, 'The direct navigation warning did not appear once')
  assert.equal(await hasFeedLink(), false)
  assert.deepEqual(feed.requests, [])
  await tab.evaluate('document.querySelector(".toast--warning button").click()')

  await navigateInApp('/notifications')
  await until(() => tab.evaluate('!!document.querySelector(".notification-row")'), 'Notification fixture did not load')
  await tab.evaluate('document.querySelector(".notification-row").click()')
  await until(() => at(ownNeedsPath), 'A notification link bypassed the feed guard')
  await until(async () => await warningCount() === 1, 'The notification navigation warning did not appear once')
  assert.deepEqual(feed.requests, [])
  await tab.evaluate('document.querySelector(".toast--warning button").click()')
  assert.equal(await hasText('#peer-learning-title', 'My Learning Needs'), true)
  await clickButton('Create Learning Need')
  await until(() => hasText('dialog[open] #request-dialog-title', 'Create Learning Need'), 'The learner could not open the create dialog')
  await clickButton('Cancel', '.create-dialog[open]')

  await navigateInApp('/peer-learning/mentor')
  await clickButton('Create Profile', '.mentor-profile-overview')
  await until(() => tab.evaluate(`!!document.querySelector('#mentor-profile-introduction')`), 'Mentor registration dialog did not open')
  await tab.evaluate(`document.querySelector('#mentor-profile-introduction').closest('form').requestSubmit()`)
  await until(hasFeedLink, 'The feed link did not appear after registration')
  await clickButton('Manage Profile', '.mentor-profile-overview')
  await until(() => hasText('.mentor-profile-dialog[open]', 'Save Profile'), 'The profile editor did not open')
  assert.equal(await hasText('.mentor-profile-dialog[open]', 'Deactivate Profile'), false)
  assert.equal(await hasText('.mentor-profile-overview', 'Mentor status: Active'), true)
  await tab.evaluate(`(() => { const field = document.querySelector('#mentor-profile-introduction'); field.value = 'Fixture mentor introduction'; field.dispatchEvent(new Event('input', { bubbles: true })) })()`)
  await clickButton('Save Profile', '.mentor-profile-dialog[open]')
  await until(() => hasText('.mentor-profile-overview', 'Fixture mentor introduction'), 'Saving the profile did not update the overview')
  assert.deepEqual(feed.profileStatusChanges, [])

  await clickButton('Deactivate Profile', '.mentor-profile-overview')
  assert.equal(await hasText('.confirm-dialog[open]', 'pending requests and existing bookings'), true)
  await clickButton('Cancel', '.confirm-dialog[open]')
  assert.equal(await hasText('.mentor-profile-overview', 'Mentor status: Active'), true)
  assert.deepEqual(feed.profileStatusChanges, [])

  feed.failNextStatusChange = true
  await clickButton('Deactivate Profile', '.mentor-profile-overview')
  await clickButton('Deactivate Profile', '.confirm-dialog[open]')
  await until(() => hasToast('Something went wrong on the server. Please try again.'), 'The failed status change was not reported')
  assert.equal(await hasText('.mentor-profile-overview', 'Mentor status: Active'), true)
  assert.equal(await hasFeedLink(), true)

  await clickButton('Deactivate Profile', '.mentor-profile-overview')
  await clickButton('Deactivate Profile', '.confirm-dialog[open]')
  await until(() => hasText('.mentor-profile-overview', 'Mentor status: Inactive'), 'Deactivation did not update the status')
  await until(() => hasToast('Mentor profile deactivated.'), 'The deactivation success toast was missing')
  assert.equal(await hasFeedLink(), false)
  await navigateInApp(feedPath)
  await until(() => at(ownNeedsPath), 'An inactive mentor was not redirected')
  await until(async () => await warningCount() === 1, 'The inactive mentor warning did not appear once')
  assert.deepEqual(feed.requests, [])
  await tab.evaluate('document.querySelector(".toast--warning button").click()')

  await navigateInApp('/peer-learning/mentor')
  await clickButton('Reactivate Profile', '.mentor-profile-overview')
  await until(hasFeedLink, 'Reactivation did not restore feed access')
  await until(() => hasToast('Mentor profile reactivated.'), 'The reactivation success toast was missing')
  assert.equal(await hasText('.mentor-profile-overview', 'Mentor status: Active'), true)
  assert.deepEqual(feed.profileStatusChanges, [false, true])
  await tab.evaluate(`document.querySelector('${feedLink}').click()`)
  await until(showsFeed, 'The registered mentor could not load the feed')
  assert.equal(await warningCount(), 0)

  const viewportWidths = [1440, 960, 768, 390]
  for (const width of viewportWidths) {
    await tab.resize(width, 700)
    const layout = await tab.evaluate(`(() => {
      const badge = document.querySelector('.heading-count')
      const range = new Range()
      range.selectNodeContents(badge)
      return {
        badgeLines: range.getClientRects().length,
        searchWidth: document.querySelector('.search-field input').clientWidth,
        overflow: document.documentElement.scrollWidth > innerWidth,
      }
    })()`)
    assert.equal(layout.badgeLines, 1, `The count badge wrapped at ${width}px`)
    assert.ok(layout.searchWidth >= 150, `The search input narrowed to ${layout.searchWidth}px at ${width}px`)
    assert.equal(layout.overflow, false, `The feed overflowed at ${width}px`)
  }

  await tab.resize(900, 620)
  await tab.evaluate('window.scrollTo(0, 420)')
  await navigateInApp(ownNeedsPath)
  await until(() => tab.evaluate('scrollY === 0'), 'Fresh navigation retained the previous page scroll position')
  for (const width of viewportWidths) {
    await tab.resize(width, 620)
    const layout = await tab.evaluate(`(() => {
      const action = document.querySelector('.create-button').getBoundingClientRect()
      return {
        visible: action.top >= document.querySelector('.topbar').getBoundingClientRect().bottom
          && action.bottom <= innerHeight && action.right <= innerWidth,
        overflow: document.documentElement.scrollWidth > innerWidth,
      }
    })()`)
    assert.equal(layout.visible, true, `The create button was obscured at ${width}px`)
    assert.equal(layout.overflow, false, `My Learning Needs overflowed at ${width}px`)
  }
  await tab.resize(900, 620)
  await tab.evaluate('history.back()')
  await until(() => at(feedPath), 'Back did not return to the feed')
  await until(() => tab.evaluate('scrollY === 420'), 'Back did not restore the previous scroll position')
  await tab.evaluate('history.forward()')
  await until(() => at(ownNeedsPath), 'Forward did not return to My Learning Needs')
  await until(() => tab.evaluate('scrollY === 0'), 'Forward did not restore the My Learning Needs position')
  await navigateInApp(feedPath)
  await until(showsFeed, 'The feed did not load after returning from My Learning Needs')

  accounts.set('student', false)
  await search('access changed')
  await until(() => at(ownNeedsPath), 'A feed denial did not remove the mentor from the page')
  await until(async () => !(await hasFeedLink()), 'The feed link stayed visible after access was revoked')
  assert.equal(await showsFeed(), false)

  await switchAccount('mentor')
  await navigateInApp(feedPath)
  await until(showsFeed, 'An active mentor could not load the feed')
  await search('delayed')
  await until(() => feed.releaseDelayedResponse, 'The mentor request did not reach the fixture')
  await tab.evaluate(`(() => {
    localStorage.setItem('campusbridge_token', 'learner')
    window.dispatchEvent(new StorageEvent('storage', { key: 'campusbridge_token', storageArea: localStorage }))
  })()`)
  await until(() => at(ownNeedsPath), 'The cross-tab account switch did not close the feed')
  feed.releaseDelayedResponse()
  await until(() => tab.evaluate(`import('/src/services/queryClient.ts').then(({ queryClient }) =>
    queryClient.getQueriesData({ queryKey: ['peer-learning', 'feed'] }).length === 0
  )`), 'The previous mentor’s feed remained in the query cache')
  assert.equal(await hasFeedLink(), false)
  assert.equal(await showsFeed(), false)

  await switchAccount('mentor')
  await navigateInApp(feedPath)
  await until(showsFeed, 'The mentor could not reload the feed before signing out')
  await tab.evaluate(`[...document.querySelectorAll('button')].find(button => button.textContent.trim() === 'Sign out').click()`)
  await until(() => tab.evaluate('location.pathname === "/login"'), 'The mentor was not logged out')
  await switchAccount('learner')
  await navigateInApp(feedPath)
  await until(() => at(ownNeedsPath), 'The next learner was not redirected')
  assert.equal(await hasFeedLink(), false)
  assert.equal(await showsFeed(), false)
  assert.equal(feed.requests.includes('learner'), false)
})
