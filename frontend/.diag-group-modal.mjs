import { mkdtemp, rm } from 'node:fs/promises'
import { tmpdir } from 'node:os'
import { join } from 'node:path'
import { fileURLToPath } from 'node:url'
import vue from '@vitejs/plugin-vue'
import { createServer } from 'vite'
import { openBrowser, until } from './tests/chrome-fixture.mjs'

const root = fileURLToPath(new URL('.', import.meta.url))
const bookingsPath = '/peer-learning/mentor?section=bookings'
const scheduledAt = new Date(Date.now() - 24 * 60 * 60_000).toISOString()
const post = { id: 70, title: 'Calculus Clinic', topic_titles: ['Derivatives'], teaching_mode: 'online' }
function booking(id, name, status) {
  return {
    id, peer_learning_match_id: id + 100, learner: { id: 500 + id, name }, mentor_post: post,
    scheduled_at: scheduledAt, duration_minutes: 45, mode: 'online', location_or_link: null, status,
    created_at: scheduledAt, updated_at: scheduledAt,
  }
}
const bookings = [booking(200, 'Aye Aye', 'confirmed'), booking(20, 'Zaw Zaw', 'pending'), booking(22, 'Nwe Nwe', 'pending')]
const user = { id: 1, name: 'Mentor', role: 'student', status: 'active' }
function fixture(request, response, next) {
  const url = new URL(request.url, 'http://127.0.0.1')
  if (url.pathname === '/fixture-session.html') {
    response.writeHead(200, { 'Content-Type': 'text/html' })
    return response.end('<!doctype html><title>Mentor fixture</title>')
  }
  if (!url.pathname.startsWith('/api/v1/')) return next()
  const path = url.pathname.slice('/api/v1'.length)
  const send = (data) => response.writeHead(200, { 'Content-Type': 'application/json' }).end(JSON.stringify({ data }))
  if (path === '/auth/me') return send(user)
  if (path === '/mentor/profile') return send({ id: 1, is_active: true, user })
  if (path === '/notifications/unread-count') return send({ unread_count: 0 })
  if (path === '/peer-learning/mentor-bookings') return send(bookings)
  return send([])
}
const directory = await mkdtemp(join(tmpdir(), 'diag-group-modal-'))
const cleanup = [() => rm(directory, { recursive: true, force: true, maxRetries: 3 })]
try {
  const server = await createServer({
    root, configFile: false, envDir: false, cacheDir: join(directory, 'vite'),
    define: { 'import.meta.env.VITE_API_BASE_URL': JSON.stringify('/api/v1') },
    resolve: { alias: { '@': join(root, 'src') } },
    plugins: [vue(), { name: 'diag', configureServer(app) { app.middlewares.use(fixture) } }],
    server: { host: '127.0.0.1', port: 0, strictPort: true, ws: false },
  })
  cleanup.push(() => server.close())
  await server.listen()
  const origin = `http://127.0.0.1:${server.httpServer.address().port}`
  const browser = await openBrowser(directory, cleanup)
  const { evaluate } = browser
  await browser.navigate(origin + '/fixture-session.html')
  await until(() => evaluate("document.title === 'Mentor fixture'"), 'fixture')
  await evaluate("localStorage.setItem('campusbridge_token', 'x')")
  await browser.navigate(origin + bookingsPath)
  await new Promise((r) => setTimeout(r, 4000))
  console.log('cards:', await evaluate("document.querySelectorAll('.booking-list--current > li').length"))
  console.log('bookies summary:', await evaluate("document.querySelector('.bookings-summary')?.innerText ?? null"))
  console.log('panel text:', await evaluate("document.querySelector('.panel')?.innerText?.slice(0, 300) ?? document.body.innerText.slice(0, 400)"))
  console.log('button found:', await evaluate("Boolean(document.querySelector('.view-participants'))"))
  console.log('click result:', await evaluate("(() => { const b = document.querySelector('.view-participants'); b.click(); return b.className })()"))
  await new Promise((r) => setTimeout(r, 1500))
  console.log('dialogs:', await evaluate("[...document.querySelectorAll('dialog')].map(d => ({ open: d.open, cls: d.className, html: d.innerHTML.slice(0, 160) }))"))
  console.log('overlay:', await evaluate("Boolean(document.querySelector('.modal-overlay'))"))
  console.log('participants:', await evaluate("document.querySelectorAll('.group-participant').length"))
  console.log('vite errors:', await evaluate("document.querySelector('vite-error-overlay')?.shadowRoot?.textContent?.slice(0, 400) ?? null"))
} finally {
  for (const close of cleanup.reverse()) await close()
}
