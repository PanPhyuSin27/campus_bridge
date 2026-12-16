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
const mentor = {
  id: 99,
  name: 'Availability mentor',
  avatar_url: null,
  introduction: 'Mentor introduction',
  experience: 'Mentor experience',
  academic_summary: null,
  published_posts_count: 3,
  topics: [],
  teaching_modes: ['online'],
  next_available_at: { start_date: '2099-01-20', end_date: '2099-01-20', start_time: '08:00', end_time: '09:00' },
  has_upcoming_availability: true,
}

function slot(start_date, start_time, end_time = '09:00', is_upcoming = true) {
  return { start_date, end_date: start_date, start_time, end_time, is_upcoming }
}

const posts = [
  {
    id: 41,
    title: 'Three slot post',
    description: 'Three upcoming times',
    availability_slots: [
      slot('2099-01-22', '12:00', '13:00'),
      slot('2099-01-20', '08:00'),
      slot('2099-01-21', '10:00', '11:00'),
    ],
  },
  {
    id: 42,
    title: 'Two slot post',
    description: 'Two upcoming times',
    availability_slots: [
      slot('2099-01-23', '14:00', '15:00'),
      slot('2099-01-21', '10:00', '11:00'),
      slot('2098-01-21', '10:00', '11:00', false),
    ],
  },
  {
    id: 43,
    title: 'One slot post',
    description: 'One upcoming time',
    availability_slots: [slot('2099-01-22', '16:00', '17:00')],
  },
].map((post) => ({
  ...post,
  mentor: { ...mentor, user_id: 98 },
  topics: [],
  teaching_mode: 'online',
  meeting_platform: 'To be arranged',
  campus_location: null,
  max_participants: 3,
  occupied_participants_count: 0,
  remaining_capacity: 3,
  is_full: false,
  has_upcoming_availability: true,
  next_available_at: post.availability_slots.find((item) => item.is_upcoming),
  status: 'published',
}))

test('Find Mentors profile summarizes upcoming availability separately per post and View keeps every slot', { timeout: 45_000 }, async (t) => {
  const directory = await mkdtemp(join(tmpdir(), 'campusbridge-mentor-profile-availability-'))
  const cleanup = [() => rm(directory, { recursive: true, force: true, maxRetries: 3 })]
  t.after(async () => { for (const close of cleanup.reverse()) await close() })

  const meta = { current_page: 1, last_page: 1, per_page: 12, total: 1 }
  function fixture(request, response, next) {
    const { pathname } = new URL(request.url, 'http://localhost')
    if (pathname === '/fixture-session.html') {
      response.writeHead(200, { 'Content-Type': 'text/html' })
      return response.end('<!doctype html><title>Mentor profile availability fixture</title>')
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
      case '/mentors/filters':
        return send({ data: { custom_topics: [], subject_offerings: [], campus_locations: [], teaching_modes: [] } })
      case `/mentors/${mentor.id}`:
        return send({ data: { ...mentor, posts } })
      case '/mentors/posts/41':
      case '/mentors/posts/42':
      case '/mentors/posts/43': {
        const post = posts.find((item) => pathname.endsWith(`/${item.id}`))
        return send({ data: { ...post, viewer_request_status: null } })
      }
      default:
        return send({ data: [] })
    }
  }

  const server = await createServer({
    root, configFile: false, envDir: false, cacheDir: join(directory, 'vite'),
    define: { 'import.meta.env.VITE_API_BASE_URL': JSON.stringify('/api/v1') },
    resolve: { alias: { '@': join(root, 'src') } },
    plugins: [vue(), { name: 'mentor-profile-availability-fixture', configureServer(app) { app.middlewares.use(fixture) } }],
    server: { host: '127.0.0.1', port: 0, strictPort: true, ws: false },
  })
  cleanup.push(() => server.close())
  await server.listen()
  const origin = `http://127.0.0.1:${server.httpServer.address().port}`
  const browser = await openBrowser(directory, cleanup)
  const { evaluate } = browser
  async function clickButton(label, scope) {
    const selector = `[...document.querySelectorAll(${JSON.stringify(scope + ' button')})]
      .find(button => button.textContent.trim() === ${JSON.stringify(label)} && !button.disabled)`
    await until(() => evaluate(`Boolean(${selector})`), `Button was not available: ${label}`)
    await evaluate(`(${selector}).click()`)
  }

  await browser.navigate(origin + '/fixture-session.html')
  await until(() => evaluate("document.title === 'Mentor profile availability fixture'"), 'Session fixture did not load')
  await evaluate("localStorage.setItem('campusbridge_token', 'learner-fixture')")
  await browser.navigate(origin + '/peer-learning/mentors')
  await clickButton('View Profile', '.mentor-list')
  await until(() => evaluate("document.querySelectorAll('.profile-post-card').length === 3"), 'Mentor posts did not load')

  const cards = await evaluate("[...document.querySelectorAll('.profile-post-card')].map(card => card.innerText)")
  assert.match(cards[0], /Three slot post[\s\S]*20\/01\/2099 · 08:00 – 09:00[\s\S]*\+2 more time slots/)
  assert.match(cards[1], /Two slot post[\s\S]*21\/01\/2099 · 10:00 – 11:00[\s\S]*\+1 more time slot/)
  assert.match(cards[2], /One slot post[\s\S]*22\/01\/2099 · 16:00 – 17:00/)
  assert.doesNotMatch(cards[2], /more time slots?/)

  await clickButton('View', '.profile-post-card')
  await until(() => evaluate("document.querySelectorAll('dialog[open] .post-details .slot-list:not(.slot-list--muted) li').length === 3"), 'View did not show every upcoming slot')
  const details = await evaluate("[...document.querySelectorAll('dialog[open] .post-details .slot-list:not(.slot-list--muted) li')].map(slot => slot.innerText)")
  assert.match(details[0], /20\/01\/2099 · 08:00 – 09:00/)
  assert.match(details[1], /21\/01\/2099 · 10:00 – 11:00/)
  assert.match(details[2], /22\/01\/2099 · 12:00 – 13:00/)
})
