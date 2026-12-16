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
const publishedPath = '/peer-learning/published-posts'
const mentor = { id: 99, user_id: 98, name: 'Discovery mentor', topics: [], teaching_modes: ['online'], published_posts_count: 1 }
const post = {
  id: 41, title: 'Calculus study session', mentor, topics: [], teaching_mode: 'online',
  availability_slots: [], max_participants: 3, occupied_participants_count: 0, is_full: false,
}

test('mentor request state survives reopening, refreshing, and opening from another discovery page', { timeout: 45_000 }, async (t) => {
  const directory = await mkdtemp(join(tmpdir(), 'campusbridge-mentor-request-'))
  const cleanup = [() => rm(directory, { recursive: true, force: true, maxRetries: 3 })]
  t.after(async () => { for (const close of cleanup.reverse()) await close() })

  let status = null
  let holdDetails = false
  let releaseDetails
  const meta = { current_page: 1, last_page: 1, per_page: 12, total: 1 }
  function fixture(request, response, next) {
    const { pathname } = new URL(request.url, 'http://localhost')
    if (pathname === '/fixture-session.html') {
      response.writeHead(200, { 'Content-Type': 'text/html' })
      return response.end('<!doctype html><title>Mentor request fixture</title>')
    }
    if (!pathname.startsWith('/api/v1/')) return next()
    function send(body, code = 200) {
      response.writeHead(code, { 'Content-Type': 'application/json' })
      return response.end(JSON.stringify(body))
    }
    switch (pathname.slice('/api/v1'.length)) {
      case '/auth/me':
        return send({ data: { id: 1, name: 'Learner', role: 'student', status: 'active' } })
      case '/mentor/profile':
        return send({ message: 'Mentor profile not found.' }, 404)
      case '/notifications/unread-count':
        return send({ data: { unread_count: 0 } })
      case '/mentors':
        return send({ data: [mentor], meta })
      case `/mentors/${mentor.id}`:
        return send({ data: { ...mentor, posts: [post] } })
      case '/mentors/published-posts':
        return send({ data: [post], meta })
      case `/mentors/posts/${post.id}`: {
        const sendDetails = () => send({ data: { ...post, viewer_request_status: status } })
        if (holdDetails) {
          holdDetails = false
          releaseDetails = sendDetails
          return
        }
        return sendDetails()
      }
      case `/mentors/posts/${post.id}/requests`:
        assert.equal(request.method, 'POST')
        status = 'pending'
        return send({ data: { status } }, 201)
      default:
        return send({ data: [] })
    }
  }

  const server = await createServer({
    root, configFile: false, envDir: false, cacheDir: join(directory, 'vite'),
    define: { 'import.meta.env.VITE_API_BASE_URL': JSON.stringify('/api/v1') },
    resolve: { alias: { '@': join(root, 'src') } },
    plugins: [vue(), { name: 'mentor-request-fixture', configureServer(app) { app.middlewares.use(fixture) } }],
    server: { host: '127.0.0.1', port: 0, strictPort: true, ws: false },
  })
  cleanup.push(() => server.close())
  await server.listen()
  const origin = `http://127.0.0.1:${server.httpServer.address().port}`
  const browser = await openBrowser(directory, cleanup)
  const { evaluate } = browser
  const requestForm = 'dialog[open] .request-modal__form'
  const sentState = 'dialog[open] .request-success'
  const isVisible = (selector) => evaluate(`Boolean(document.querySelector(${JSON.stringify(selector)}))`)
  async function clickButton(label, scope) {
    const selector = `[...document.querySelectorAll(${JSON.stringify(scope + ' button')})]
      .find(button => button.textContent.trim() === ${JSON.stringify(label)} && !button.disabled)`
    await until(() => evaluate(`Boolean(${selector})`), `Button was not available: ${label}`)
    await evaluate(`(${selector}).click()`)
  }
  async function closePost() {
    await evaluate(`document.querySelector('[aria-label="Close mentor post details"]').click()`)
    await until(async () => !(await isVisible('.post-details')), 'Post details did not close')
  }
  async function checkSentState() {
    const link = `${sentState} a`
    await until(() => isVisible(link), 'Request sent did not render')
    assert.equal(await isVisible(requestForm), false)
    assert.equal(await evaluate(`document.querySelector('${link}').textContent`), 'Sent Learning Requests')
    assert.equal(await evaluate(`document.querySelector('${link}').getAttribute('href')`), '/peer-learning/matched-mentors')
  }

  await browser.navigate(origin + '/fixture-session.html')
  await until(() => evaluate("document.title === 'Mentor request fixture'"), 'Session fixture did not load')
  await evaluate("localStorage.setItem('campusbridge_token', 'learner-fixture')")
  await browser.navigate(origin + publishedPath)
  await clickButton('View', '.post-list')
  await until(() => isVisible(requestForm), 'An eligible learner could not request the post')
  await closePost()

  holdDetails = true
  await clickButton('View', '.post-list')
  await until(() => releaseDetails, 'Reopening did not refresh request status')
  assert.equal(await isVisible(requestForm), false)
  releaseDetails()
  releaseDetails = undefined

  holdDetails = true
  await clickButton('Send Request', requestForm)
  await until(() => releaseDetails, 'Submission did not refresh request status')
  await checkSentState()
  releaseDetails()
  await closePost()
  await clickButton('View', '.post-list')
  await checkSentState()

  await browser.navigate(origin + publishedPath + '?reload=1')
  await until(() => evaluate("location.search === '?reload=1'"), 'Page did not reload')
  await clickButton('View', '.post-list')
  await checkSentState()

  await browser.navigate(origin + '/peer-learning/mentors')
  await clickButton('View Profile', '.mentor-list')
  await clickButton('View', '.profile-post-list')
  await checkSentState()
})
