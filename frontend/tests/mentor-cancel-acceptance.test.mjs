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
const learnersPath = '/peer-learning/mentor?section=learners'
const scheduledAt = new Date(Date.now() + 24 * 60 * 60_000).toISOString()
const user = { id: 1, name: 'Mentor', role: 'student', status: 'active' }
const post = {
  id: 70,
  mentor_profile_id: 1,
  subject_offering_id: 1,
  title: 'Calculus Clinic',
  description: 'A practical calculus session.',
  teaching_mode: 'online',
  meeting_platform: 'Google Meet',
  meeting_url: 'https://meet.google.com/example',
  campus_location_id: null,
  status: 'published',
  max_participants: 3,
  occupied_participants_count: 1,
  topic_titles: ['Derivatives'],
  availability_slots: [],
  created_at: scheduledAt,
  updated_at: scheduledAt,
}

function acceptedMatch(id, learnerName, overrides = {}) {
  return {
    id,
    peer_learning_request_id: id + 1000,
    mentor_profile_id: 1,
    mentor_post_id: post.id,
    message: `Request from ${learnerName}`,
    status: 'accepted',
    requires_confirmation: false,
    created_at: new Date(Date.now() - id * 60_000).toISOString(),
    mentor_post: { id: post.id, title: post.title, teaching_mode: 'online', status: 'published' },
    peer_learning_request: {
      id: id + 1000,
      title: `Need help with derivatives ${id}`,
      topic_title: 'Derivatives',
      learner: { id: 500 + id, name: learnerName },
    },
    ...overrides,
  }
}

function booking(id, matchId, name, status) {
  return {
    id,
    peer_learning_match_id: matchId,
    scheduled_at: scheduledAt,
    duration_minutes: 45,
    mode: 'online',
    location_or_link: 'https://meeting.example.test/calculus',
    notes: null,
    status,
    mentor_post: { id: post.id, title: post.title, teaching_mode: 'online', topic_titles: ['Derivatives'] },
    learner: { id: 500 + matchId, name },
    mentor: { id: 1, name: 'Mentor' },
    created_at: scheduledAt,
    updated_at: scheduledAt,
  }
}

test('mentor cancels an accepted learner from Accepted Learners after confirming', { timeout: 65_000 }, async (t) => {
  const directory = await mkdtemp(join(tmpdir(), 'campusbridge-cancel-acceptance-'))
  const cleanup = [() => rm(directory, { recursive: true, force: true, maxRetries: 3 })]
  t.after(async () => { for (const close of cleanup.reverse()) await close() })

  const matches = [
    acceptedMatch(301, 'Aye Aye'),
    acceptedMatch(302, 'Zaw Zaw', { requires_confirmation: true }),
    // A declined proposal keeps the match accepted and awaiting scheduling.
    acceptedMatch(303, 'Nwe Nwe'),
    // Defensive guard: an active booking must never offer this action.
    acceptedMatch(304, 'Kyaw Kyaw'),
  ]
  const bookings = [
    booking(401, 303, 'Nwe Nwe', 'rejected'),
    booking(402, 304, 'Kyaw Kyaw', 'pending'),
  ]
  const cancelledMatchIds = []
  const cancelRequests = []

  function fixture(request, response, next) {
    const url = new URL(request.url, 'http://127.0.0.1')
    if (url.pathname === '/fixture-session.html') {
      response.writeHead(200, { 'Content-Type': 'text/html' })
      return response.end('<!doctype html><title>Cancel acceptance fixture</title>')
    }
    if (!url.pathname.startsWith('/api/v1/')) return next()

    const path = url.pathname.slice('/api/v1'.length)
    function send(body, status = 200) {
      response.writeHead(status, { 'Content-Type': 'application/json' })
      return response.end(JSON.stringify(body))
    }

    if (path === '/auth/me') return send({ data: user })
    if (path === '/notifications/unread-count') return send({ data: { unread_count: 0 } })
    if (path === '/mentor/profile') {
      return send({
        data: {
          id: 1,
          user_id: user.id,
          introduction: 'Mentor introduction',
          experience: 'Calculus',
          is_active: true,
          user,
        },
      })
    }
    if (path === '/mentor/posts') return send({ data: [post] })
    if (path === '/campus/locations/active') return send({ data: [] })
    if (path === '/peer-learning/incoming-requests') return send({ data: [] })
    if (path === '/peer-learning/mentor/accepted-matches') return send({ data: matches })
    if (path === '/peer-learning/mentor-bookings') return send({ data: bookings })

    const cancel = /^\/peer-learning\/matches\/(\d+)\/cancel$/.exec(path)
    if (cancel && request.method === 'POST') {
      const matchId = Number(cancel[1])
      cancelRequests.push(matchId)
      cancelledMatchIds.push(matchId)
      const index = matches.findIndex((match) => match.id === matchId)
      if (index >= 0) matches.splice(index, 1)
      return send({ message: 'Acceptance cancelled.', data: { id: matchId, status: 'cancelled' } })
    }

    return send({ data: [], meta: {} })
  }

  const server = await createServer({
    root, configFile: false, envDir: false, cacheDir: join(directory, 'vite'),
    define: { 'import.meta.env.VITE_API_BASE_URL': JSON.stringify('/api/v1') },
    resolve: { alias: { '@': join(root, 'src') } },
    plugins: [vue(), { name: 'cancel-acceptance-fixture', configureServer(app) { app.middlewares.use(fixture) } }],
    server: { host: '127.0.0.1', port: 0, strictPort: true, ws: false },
  })
  cleanup.push(() => server.close())
  await server.listen()
  const origin = `http://127.0.0.1:${server.httpServer.address().port}`
  const browser = await openBrowser(directory, cleanup)
  const { evaluate } = browser
  const text = (selector) => evaluate(`document.querySelector(${JSON.stringify(selector)})?.innerText.trim()`)
  const row = (id) => `#accepted-learner-${id}`
  const buttonSelector = (scope, label) => `[...document.querySelectorAll(${JSON.stringify(scope + ' button')})]
    .find(button => button.innerText.trim() === ${JSON.stringify(label)})`
  async function clickButton(scope, label) {
    const selector = buttonSelector(scope, label)
    await until(() => evaluate(`Boolean(${selector} && !(${selector}).disabled)`), `Missing action ${label} in ${scope}`)
    await evaluate(`(${selector}).click()`)
  }

  await browser.navigate(origin + '/fixture-session.html')
  await until(() => evaluate("document.title === 'Cancel acceptance fixture'"), 'Session fixture did not load')
  await evaluate("localStorage.setItem('campusbridge_token', 'mentor-fixture')")
  await browser.navigate(origin + learnersPath)
  await until(() => evaluate(`document.querySelectorAll('#mentor-panel-learners tbody tr[id^="accepted-learner-"]').length === 4`), 'Accepted Learners did not load')

  // Negative action first, positive action second (CampusBridge convention).
  const actions301 = await text(`${row(301)} .action-buttons`)
  assert.match(actions301, /Cancel Acceptance[\s\S]*Schedule Session/)
  assert.doesNotMatch(actions301, /Schedule Session[\s\S]*Cancel Acceptance/)
  assert.match(await text(`${row(302)} .action-buttons`), /Cancel Acceptance[\s\S]*Awaiting Learner Confirmation/)
  assert.match(await text(`${row(303)} .action-buttons`), /Cancel Acceptance[\s\S]*Reschedule Session/)
  // An active booking must be cancelled through the booking flow instead.
  assert.match(await text(`${row(304)} .action-buttons`), /View Booking/)
  assert.doesNotMatch(await text(`${row(304)} .action-buttons`), /Cancel Acceptance/)
  assert.match(await text('#mentor-tab-learners'), /Accepted Learners\s*4/)
  assert.match(await text('#accepted-learner-post-filter'), /All mentor posts \(4\)/)

  // Header and body columns share the same x offsets and widths, and the table
  // fits its container on desktop without horizontal scrolling.
  await browser.resize(1440, 900)
  const layout = await evaluate(`(() => {
    const table = document.querySelector('.accepted-learners-table')
    const scroll = table.closest('.app-table-scroll')
    const ths = [...table.querySelectorAll('thead th')].map(el => Math.round(el.getBoundingClientRect().left))
    const tds = [...table.querySelector('#accepted-learner-301').children].map(el => Math.round(el.getBoundingClientRect().left))
    return { ths, tds, scroll: scroll.scrollWidth > scroll.clientWidth }
  })()`)
  assert.deepEqual(layout.ths, layout.tds)
  assert.equal(layout.scroll, false)
  // Cancel Acceptance is the outlined (danger) negative action; Schedule Session
  // is the primary positive action, both keeping the same height.
  const buttons = await evaluate(`(() => {
    const row = document.querySelector('#accepted-learner-301')
    const cancel = [...row.querySelectorAll('.action-buttons button')].find(b => b.innerText.trim() === 'Cancel Acceptance')
    const schedule = [...row.querySelectorAll('.action-buttons button')].find(b => b.innerText.trim() === 'Schedule Session')
    return {
      cancelBeforeSchedule: cancel.getBoundingClientRect().left < schedule.getBoundingClientRect().left,
      cancelClass: cancel.className,
      scheduleClass: schedule.className,
      sameHeight: Math.round(cancel.getBoundingClientRect().height) === Math.round(schedule.getBoundingClientRect().height),
    }
  })()`)
  assert.equal(buttons.cancelBeforeSchedule, true)
  assert.match(buttons.cancelClass, /base-button--danger/)
  assert.match(buttons.scheduleClass, /base-button--primary/)
  assert.equal(buttons.sameHeight, true)
  // Opening the dialog shows the exact confirmation copy and keeps the row on Keep.
  await clickButton(row(301), 'Cancel Acceptance')
  await until(() => evaluate("Boolean(document.querySelector('.confirm-dialog[open]'))"), 'Cancel Acceptance dialog did not open')
  assert.equal(await text('#confirm-dialog-title'), 'Cancel Acceptance?')
  assert.equal(await text('#confirm-dialog-message'), "Are you sure you want to cancel this learner's accepted request?")
  const dialog = '.confirm-dialog[open]'
  // Destructive action on the left, non-destructive on the right (visual order,
  // which the dialog lays out with row-reverse while keeping DOM order stable).
  assert.equal(await evaluate(`(() => {
    const acts = document.querySelector('.confirm-dialog[open] .confirm-dialog__actions')
    const cancel = [...acts.querySelectorAll('button')].find(b => b.innerText.trim() === 'Cancel Acceptance')
    const keep = [...acts.querySelectorAll('button')].find(b => b.innerText.trim() === 'Keep Acceptance')
    const cancelStyle = getComputedStyle(cancel)
    const keepStyle = getComputedStyle(keep)
    return cancel.getBoundingClientRect().left < keep.getBoundingClientRect().left
      && Math.abs(cancel.getBoundingClientRect().top - keep.getBoundingClientRect().top) < 1
      && cancelStyle.backgroundColor !== keepStyle.backgroundColor
  })()`), true)

  await clickButton(dialog, 'Keep Acceptance')
  await until(() => evaluate("!document.querySelector('.confirm-dialog[open]')"), 'Keep Acceptance did not close the dialog')
  assert.equal(cancelledMatchIds.length, 0)
  assert.equal(await evaluate(`Boolean(document.querySelector(${JSON.stringify(row(301))}))`), true)

  // Confirming calls the existing match cancellation endpoint once and refreshes
  // Accepted Learners, the tab badge, post counts and the filter summary.
  await clickButton(row(301), 'Cancel Acceptance')
  await until(() => evaluate("Boolean(document.querySelector('.confirm-dialog[open]'))"), 'Cancel Acceptance dialog did not reopen')
  await clickButton(dialog, 'Cancel Acceptance')
  await until(() => cancelledMatchIds.length === 1, 'Cancel Acceptance was not submitted')
  assert.deepEqual(cancelRequests, [301])
  await until(() => evaluate(`!document.querySelector(${JSON.stringify(row(301))})`), 'Cancelled learner did not leave Accepted Learners')
  await until(async () => (await text('.toast--success'))?.includes('Acceptance cancelled.'), 'Success toast did not appear')
  assert.match(await text('#mentor-tab-learners'), /Accepted Learners\s*3/)
  assert.match(await text('#accepted-learner-post-filter'), /All mentor posts \(3\)/)
  assert.equal(await text('.learners-summary'), '3 waiting')
  assert.equal(await evaluate(`Boolean(document.querySelector('.confirm-dialog[open]'))`), false)
  // The cancelled row is gone, so the same learner cannot be cancelled twice
  // from the UI; the remaining learners and their actions stay intact.
  assert.equal(await evaluate(`Boolean(document.querySelector(${JSON.stringify(row(302))}))`), true)
  assert.deepEqual(cancelRequests, [301])
})
