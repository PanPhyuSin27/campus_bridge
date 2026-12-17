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
const bookingsPath = '/peer-learning/mentor?section=bookings'
const scheduledAt = new Date(Date.now() - 24 * 60 * 60_000).toISOString()
const post = { id: 70, title: 'Calculus Clinic', topic_titles: ['Derivatives'], teaching_mode: 'online' }

/** Stable learner ids per name, mirroring the API's user ids. */
const learnerIds = { 'Aye Aye': 501, 'Zaw Zaw': 502, 'Nwe Nwe': 503, 'Kyaw Kyaw': 504 }

function booking(id, name, status, overrides = {}) {
  return {
    id,
    peer_learning_match_id: id + 100,
    // The learner id is a user id, so it is stable across a learner's bookings.
    learner: { id: learnerIds[name] ?? id, name },
    mentor_post: post,
    scheduled_at: scheduledAt,
    duration_minutes: 45,
    mode: 'online',
    location_or_link: 'https://meeting.example.test/calculus',
    status,
    created_at: new Date(Date.parse(scheduledAt) + id).toISOString(),
    updated_at: scheduledAt,
    ...overrides,
  }
}

test('Mentor Bookings groups matching sessions before pagination and preserves each learner action', { timeout: 65_000 }, async (t) => {
  const directory = await mkdtemp(join(tmpdir(), 'campusbridge-group-bookings-'))
  const cleanup = [() => rm(directory, { recursive: true, force: true, maxRetries: 3 })]
  t.after(async () => { for (const close of cleanup.reverse()) await close() })

  const group = [
    booking(200, 'Aye Aye', 'confirmed'),
    booking(20, 'Zaw Zaw', 'pending'),
    booking(21, 'Nwe Nwe', 'rejected', { created_at: new Date(Date.parse(scheduledAt) + 21_000).toISOString() }),
    // A declined proposal with no newer attempt stays in the group with actions.
    booking(23, 'Kyaw Kyaw', 'rejected', { peer_learning_match_id: 123 }),
    // Nwe Nwe declined earlier and the mentor reproposed: the newer live row
    // supersedes her rejected attempt for this exact session. The timestamps
    // must be explicit so "newer" is unambiguous.
    booking(22, 'Nwe Nwe', 'pending', {
      created_at: new Date(Date.parse(scheduledAt) + 120_000).toISOString(),
      updated_at: new Date(Date.parse(scheduledAt) + 120_000).toISOString(),
    }),
  ]
  const individual = [
    booking(113, 'Different post', 'completed', { mentor_post: { ...post, id: 71 } }),
    booking(112, 'Different duration', 'cancelled', { duration_minutes: 60 }),
    booking(111, 'Different mode', 'cancelled', { mode: 'in_person' }),
    booking(110, 'Different link', 'cancelled', { location_or_link: 'https://meeting.example.test/other' }),
    ...Array.from({ length: 9 }, (_, index) => booking(101 + index, `Solo learner ${index + 1}`, 'cancelled', {
      scheduled_at: new Date(Date.parse(scheduledAt) + (index + 1) * 60_000).toISOString(),
    })),
  ]
  const bookings = [...group, ...individual]
  let acceptedMatches = [{
    id: 123,
    peer_learning_match_id: 123,
    mentor_post_id: 70,
    status: 'accepted',
    requires_confirmation: false,
    peer_learning_request: { learner: { id: 504, name: 'Kyaw Kyaw' } },
    mentor_post: { id: 70, title: post.title, teaching_mode: 'online', status: 'published' },
  }]
  let scheduleSlots = {
    start_date: new Date(Date.now() + 24 * 60 * 60_000).toISOString().slice(0, 10),
    end_date: new Date(Date.now() + 3 * 24 * 60 * 60_000).toISOString().slice(0, 10),
    start_time: '09:00',
    end_time: '12:00',
  }
  const proposeBodies = []
  const mutations = []
  const user = { id: 1, name: 'Mentor', role: 'student', status: 'active' }
  function fixture(request, response, next) {
    const url = new URL(request.url, 'http://127.0.0.1')
    if (url.pathname === '/fixture-session.html') {
      response.writeHead(200, { 'Content-Type': 'text/html' })
      return response.end('<!doctype html><title>Mentor fixture</title>')
    }
    if (!url.pathname.startsWith('/api/v1/')) return next()
    const path = url.pathname.slice('/api/v1'.length)
    function send(data) {
      response.writeHead(200, { 'Content-Type': 'application/json' })
      response.end(JSON.stringify({ data }))
    }
    if (path === '/auth/me') return send(user)
    if (path === '/mentor/profile') return send({ id: 1, is_active: true, user })
    if (path === '/notifications/unread-count') return send({ unread_count: 0 })
    if (path === '/peer-learning/mentor-bookings') {
      const status = url.searchParams.get('status')
      const search = url.searchParams.get('search')?.toLowerCase()
      return send(bookings.filter((item) => (!status || item.status === status)
        && (!search || item.learner.name.toLowerCase().includes(search))))
    }
    if (path === '/peer-learning/mentor/accepted-matches') return send(acceptedMatches)
    if (/^\/peer-learning\/matches\/\d+\/bookings\/review-conflicts$/.test(path) && request.method === 'POST') {
      return send({
        total_learners: 1,
        eligible_learners: 1,
        conflicting_learners: 0,
        learners: [],
        mentor_conflicts: [],
        review_token: 'fixture-review-token',
      })
    }
    if (/^\/peer-learning\/posts\/\d+\/available-matches$/.test(path)) {
      return response.writeHead(200, { 'Content-Type': 'application/json' }).end(JSON.stringify({
        data: acceptedMatches,
        meta: { mentor_post_id: 70, availability_slots: [scheduleSlots] },
      }))
    }
    if (/^\/peer-learning\/matches\/\d+\/bookings\/propose$/.test(path) && request.method === 'POST') {
      let body = ''
      request.on('data', (chunk) => { body += chunk })
      return request.on('end', () => {
        proposeBodies.push(JSON.parse(body))
        const proposal = proposeBodies.at(-1)
        const proposedMatch = acceptedMatches.find((match) => match.id === proposal.match_ids[0])
        if (proposedMatch) {
          bookings.push(booking(24, 'Kyaw Kyaw', 'pending', {
            peer_learning_match_id: proposedMatch.id,
            scheduled_at: proposal.scheduled_at,
            created_at: new Date().toISOString(),
          }))
          acceptedMatches = acceptedMatches.filter((match) => match.id !== proposedMatch.id)
        }
        return send([])
      })
    }
    const mutation = /^\/peer-learning\/bookings\/(\d+)\/(cancel|complete)$/.exec(path)
    if (mutation && request.method === 'POST') {
      const id = Number(mutation[1])
      mutations.push([id, mutation[2]])
      const item = bookings.find((item) => item.id === id)
      item.status = mutation[2] === 'cancel' ? 'cancelled' : 'completed'
      return send(item)
    }
    return send([])
  }

  const server = await createServer({
    root, configFile: false, envDir: false, cacheDir: join(directory, 'vite'),
    define: { 'import.meta.env.VITE_API_BASE_URL': JSON.stringify('/api/v1') },
    resolve: { alias: { '@': join(root, 'src') } },
    plugins: [vue(), { name: 'mentor-bookings-fixture', configureServer(app) { app.middlewares.use(fixture) } }],
    server: { host: '127.0.0.1', port: 0, strictPort: true, ws: false },
  })
  cleanup.push(() => server.close())
  await server.listen()
  const origin = `http://127.0.0.1:${server.httpServer.address().port}`
  const browser = await openBrowser(directory, cleanup)
  const { evaluate } = browser
  const text = (selector) => evaluate(`document.querySelector(${JSON.stringify(selector)})?.innerText.trim()`)
  const groupCard = '.booking-card:has(.view-participants)'
  const participantsModal = '.modal-overlay [role="dialog"] .group-participants'
  const isModalOpen = () => evaluate(`Boolean(document.querySelector(${JSON.stringify(participantsModal)}))`)
  const button = (selector, label) => `[...document.querySelectorAll(${JSON.stringify(selector + ' button')})].find(button => button.innerText.trim() === ${JSON.stringify(label)})`
  async function click(selector, label) {
    const target = button(selector, label)
    await until(() => evaluate(`Boolean((${target}) && !(${target}).disabled)`), `Missing action ${label}`)
    await evaluate(`(${target}).click()`)
  }

  await browser.navigate(origin + '/fixture-session.html')
  await until(() => evaluate("document.title === 'Mentor fixture'"), 'Session fixture did not load')
  await evaluate("localStorage.setItem('campusbridge_token', 'mentor-fixture')")
  await browser.navigate(origin + bookingsPath)
  await until(() => evaluate("document.querySelectorAll('.booking-list--current > li').length === 12"), 'First booking page did not load')

  // The superseded attempt is history, beside (not inside) the group.
  await until(() => evaluate("Boolean(document.querySelector('.booking-history'))"), 'Previous Booking Attempts section did not render')
  assert.equal(await evaluate("document.querySelectorAll('.booking-list').length"), 2)

  // The section is collapsed by default: heading shows the count, the list is
  // hidden and the toggle reports aria-expanded="false" with the chevron in
  // its collapsed state.
  const historyToggle = '.booking-history .history-toggle'
  const historyList = '.booking-history .booking-list--history'
  await until(() => evaluate(`Boolean(document.querySelector(${JSON.stringify(historyToggle)}))`), 'History toggle did not render')
  assert.equal(await evaluate(`document.querySelector(${JSON.stringify(historyToggle)}).getAttribute('aria-expanded')`), 'false')
  assert.equal(await evaluate(`Boolean(document.querySelector(${JSON.stringify(historyList)})?.offsetParent)`), false, 'History list starts collapsed')
  assert.equal(await evaluate(`document.querySelector(${JSON.stringify(historyToggle)}).classList.contains('history-toggle')`), true)
  assert.match(await text(historyToggle), /Previous Booking Attempts \(1\)/)
  assert.equal(await evaluate(`Boolean(document.querySelector('.booking-history .history-chevron--expanded'))`), false, 'Chevron should show the collapsed state')

  // Clicking the heading expands the section and reveals the history card.
  await evaluate(`document.querySelector(${JSON.stringify(historyToggle)}).click()`)
  await until(() => evaluate(`document.querySelector(${JSON.stringify(historyToggle)}).getAttribute('aria-expanded') === 'true'`), 'History did not expand on click')
  assert.equal(await evaluate(`Boolean(document.querySelector(${JSON.stringify(historyList)})?.offsetParent)`), true, 'History list should be visible after expanding')
  assert.equal(await evaluate(`Boolean(document.querySelector('.booking-history .history-chevron--expanded'))`), true, 'Chevron should show the expanded state')
  assert.match(await text('.booking-history'), /Previous Booking Attempts[\s\S]*Nwe Nwe[\s\S]*Rejected/)
  assert.equal(await evaluate(`Boolean(document.querySelector('.booking-history .booking-list > [data-booking-id="21"]'))`), true)
  assert.equal(await evaluate("document.querySelectorAll('.booking-history [data-booking-id=\"22\"]').length"), 0)

  assert.equal(await evaluate("document.querySelectorAll('.view-participants').length"), 1)
  assert.equal(await isModalOpen(), false, 'participants start behind a button, not inline')
  assert.match(await text(groupCard), /Calculus Clinic[\s\S]*Derivatives[\s\S]*4 learners shown[\s\S]*Group Session/)
  assert.match(await text(`${groupCard} .booking-meta`), /Online[\s\S]*45 minutes/)
  const displayDate = new Intl.DateTimeFormat('en-US', {
    timeZone: 'Asia/Yangon', dateStyle: 'medium',
  }).format(new Date(scheduledAt))
  const displayTime = new Intl.DateTimeFormat('en-US', {
    timeZone: 'Asia/Yangon', timeStyle: 'short',
  }).format(new Date(scheduledAt))
  const groupMeta = await text(`${groupCard} .booking-meta`)
  assert.ok(groupMeta.includes(displayDate), 'Session date should be rendered in Myanmar Time')
  assert.ok(groupMeta.includes(displayTime), 'Session start time should be rendered in Myanmar Time')
  for (const item of individual.slice(0, 4)) {
    const selector = `.booking-list > [data-booking-id="${item.id}"]`
    assert.equal(await text(`${selector} .booking-topic-title`), item.learner.name)
    assert.equal(await text(`${selector} .booking-mentor`), item.mentor_post.title)
    assert.equal(await text(`${selector} .booking-post-topics`), 'Derivatives')
    assert.equal(await text(`${selector} .status-badge`), item.status === 'completed' ? 'Completed' : 'Cancelled')
    if (item.status === 'completed') {
      assert.equal(await text(selector + ' .booking-card-status'), 'Session completed')
      assert.equal(await evaluate(`Boolean(${button(selector, 'Reschedule')})`), false)
    }
  }
  assert.match(await text('.pagination-info'), /Showing 1–12/)
  assert.equal(await evaluate("document.querySelectorAll('.group-participant').length"), 0)

  // The card stays compact; participants live in a modal behind one button.
  await evaluate(`document.querySelector(${JSON.stringify(`${groupCard} .view-participants`)}).click()`)
  await until(isModalOpen, 'View Participants did not open the modal')
  const row = (id) => `.group-participant[data-booking-id="${id}"]`
  // The group modal must not stretch the individual cards beside it; the list
  // lays rows out as equal-height grid rows, so adjacent cards stay aligned.
  const heights = () => evaluate("[...document.querySelectorAll('.booking-list--current > li')].map(li => Math.round(li.getBoundingClientRect().height))")
  const expandedHeights = await heights()
  assert.ok(expandedHeights.length >= 2)
  for (let index = 1; index < Math.min(expandedHeights.length, 2); index += 1) {
    assert.equal(expandedHeights[index], expandedHeights[0], 'adjacent cards in a row keep equal heights')
  }

  for (const item of group.filter((entry) => entry.id !== 21)) {
    assert.equal(await text(row(item.id) + ' .booking-topic-title'), item.learner.name)
    assert.equal((await text(row(item.id) + ' .status-badge')).toLowerCase(), item.status)
  }
  assert.equal(await evaluate(`document.querySelectorAll('${row(21)}').length`), 0, 'the superseded attempt is not a group participant')
  assert.equal(await evaluate(`document.querySelector('${row(200)} .join-link').href`), group[0].location_or_link)
  await click(row(23), 'Reschedule')
  await until(() => evaluate("Boolean(document.querySelector('dialog[open] #schedule-session-title'))"), 'Reschedule did not open the existing dialog')

  // Availability is shown from the API, with the fit rule explained.
  const dialogText = () => evaluate("document.querySelector('dialog[open] .dialog-content').innerText")
  // The available-matches query loads asynchronously after the dialog opens.
  await until(async () => /POST AVAILABILITY/.test(await dialogText()), 'Post availability did not load')
  // Titles are CSS-uppercased, so innerText reports them in capitals.
  assert.match(await dialogText(), /POST AVAILABILITY/)
  assert.match(await dialogText(), /09:00 AM|10:00 AM/, 'Daily time range should be listed')
  assert.match(await dialogText(), /Available dates:/)

  // The fixture window starts tomorrow (Myanmar Time) and the listed availability
  // is that same window, rendered in Myanmar Time.
  const windowDay = scheduleSlots.start_date.slice(8)
  assert.equal(scheduleSlots.start_date, new Date(Date.now() + 24 * 60 * 60_000).toISOString().slice(0, 10))
  assert.match(await dialogText(), new RegExp(`${windowDay}.*${scheduleSlots.end_date.slice(8)}`))
  const tomorrow = scheduleSlots.start_date
  const setDate = (value) => evaluate(`(() => {
    const input = document.querySelector('dialog[open] #schedule-date')
    input.value = ${JSON.stringify(value)}
    input.dispatchEvent(new Event('input', { bubbles: true }))
    input.dispatchEvent(new Event('change', { bubbles: true }))
  })()`)
  const setTime = (id, value) => evaluate(`(() => {
    const input = document.querySelector('dialog[open] #${id}')
    input.value = ${JSON.stringify(value)}
    input.dispatchEvent(new Event('input', { bubbles: true }))
    input.dispatchEvent(new Event('change', { bubbles: true }))
  })()`)
  const durationValue = () => evaluate("document.querySelector('dialog[open] #schedule-duration').value ?? ''")
  const proposeButton = "document.querySelector('dialog[open] .dialog-actions button:last-child')"

  // Rescheduling opens the dialog with no learner preselected, so the mentor
  // picks the accepted learner explicitly before proposing.
  await evaluate("document.querySelector('dialog[open] .learner-row input[type=checkbox]').click()")
  await until(() => evaluate("document.querySelector('dialog[open] .learner-row input[type=checkbox]').checked"), 'Learner was not selected')

  // Start and End are both manual time pickers; the duration is derived into
  // the read-only Duration field as total minutes (90 = 1 hr 30 min).
  await setDate(tomorrow)
  await setTime('schedule-start-time', '09:00')
  await setTime('schedule-end-time', '09:00')
  const endTimeError = 'dialog[open] #schedule-end-time + [role="alert"]'
  await until(async () => /at least 1 minute/.test(await text(endTimeError)), 'Minimum duration was not explained')
  assert.equal(await evaluate(`${proposeButton}.disabled`), true)

  await setTime('schedule-end-time', '09:01')
  await until(async () => (await durationValue()) === '1', 'Minimum valid duration did not render')
  assert.equal(await evaluate(`${proposeButton}.disabled`), false)

  await setTime('schedule-end-time', '10:30')
  await until(async () => (await durationValue()) === '90', 'Derived 90-minute duration missing')
  assert.equal(await evaluate("document.querySelector('dialog[open] #schedule-mode').value"), 'online')
  assert.equal(await evaluate(`${proposeButton}.disabled`), false, 'Propose must be enabled for a valid session')

  // An end that runs past the window is rejected and blocks submission.
  await setTime('schedule-start-time', '11:00')
  await setTime('schedule-end-time', '12:30')
  await until(async () => /latest end|unavailable time/i.test(await dialogText()), 'Cross-window end was not explained')
  assert.equal(await evaluate(`${proposeButton}.disabled`), true, 'Propose must be disabled for an out-of-window end')

  // No availability on that date explains itself.
  await setDate('2030-01-01')
  await until(async () => /outside this post's availability/.test(await dialogText()), 'No-availability message missing')

  // Back to a valid session: 09:00–10:30 = 90 minutes.
  await setDate(tomorrow)
  await setTime('schedule-start-time', '09:00')
  await setTime('schedule-end-time', '10:30')
  await until(async () => (await durationValue()) === '90', 'Valid 90-minute duration did not return')
  assert.equal(await evaluate(`${proposeButton}.disabled`), false)

  await proposeBodies.length === 0
  await evaluate(`${proposeButton}.click()`)
  await until(async () => proposeBodies.length === 1, 'Proposal was not submitted')
  assert.deepEqual(proposeBodies[0].match_ids, [123])
  assert.equal(proposeBodies[0].duration_minutes, 90)
  assert.equal(new Date(proposeBodies[0].scheduled_at).getTime() > Date.now(), true)
  await until(() => evaluate("!document.querySelector('dialog[open] #schedule-session-title')"), 'Scheduling dialog did not close')
  assert.equal(await evaluate(`Boolean(${button(row(23), 'Reschedule')})`), false,
    'A pending replacement booking makes the rejected attempt ineligible for rescheduling')

  await click(row(20), 'Cancel Booking')
  await click('.confirm-dialog[open]', 'Cancel Booking')
  await until(async () => (await text(row(20) + ' .status-badge'))?.toLowerCase() === 'cancelled', 'Cancelled participant did not refresh')
  assert.equal((await text(row(200) + ' .status-badge')).toLowerCase(), 'confirmed')
  assert.equal((await text(row(22) + ' .status-badge')).toLowerCase(), 'pending')
  assert.deepEqual(mutations, [[20, 'cancel']])

  // Completion is automatic on the backend, so no booking action may offer a
  // manual Complete button and no completion request may be sent.
  assert.equal(await evaluate(`Boolean(${button(row(200), 'Complete')})`), false, 'Confirmed participant must not show a manual Complete button')
  assert.equal(await evaluate(`Boolean(${button(row(200), 'Reschedule')})`), false, 'Confirmed bookings must not show Reschedule')
  assert.equal(await evaluate(`Boolean(${button(row(22), 'Complete')})`), false, 'Pending participant must not show a manual Complete button')
  assert.equal(await evaluate(`Boolean(${button('.booking-list--current', 'Complete')})`), false, 'Booking cards must not show a manual Complete button')
  assert.deepEqual(mutations, [[20, 'cancel']], 'Only the cancellation reached the API')
  // Close the participants modal before paging.
  await evaluate("document.querySelector('.modal-overlay .close-button').click()")
  await until(async () => !(await isModalOpen()), 'Participants modal did not close')
  await click('.base-pagination', 'Next')
  await until(() => evaluate("document.querySelectorAll('.booking-list--current > li').length === 3"), 'Second card page did not load')
  assert.equal(await evaluate("document.querySelectorAll('.view-participants').length"), 0)

  await evaluate(`import('/src/router/index.ts').then(({ default: router }) => router.push('${bookingsPath}&booking=22'))`)
  await until(() => evaluate(`Boolean(document.querySelector('[role="dialog"] ${row(22)}'))`), 'Deep link did not open the learner in the group')
  assert.equal(await isModalOpen(), true)

  await evaluate(`(() => {
    const filter = document.querySelector('[aria-label="Filter by booking status"]')
    filter.value = 'rejected'
    filter.dispatchEvent(new Event('change', { bubbles: true }))
  })()`)
  await until(async () => (await text(groupCard))?.includes('1 learner shown'), 'Filtered group did not report the displayed learner count')
  // Rejected history also matches the filter, so two lists render.
  assert.equal(await evaluate("document.querySelectorAll('.booking-list > li').length"), 2)
  assert.equal(await evaluate("document.querySelectorAll('.booking-list--current > li').length"), 1)
  assert.match(await text('.bookings-summary'), /2 matching bookings/)
  assert.equal(await evaluate("document.querySelector('.base-pagination')"), null)

  await browser.resize(320, 700)
  await until(() => evaluate('innerWidth === 320'), 'Mobile viewport did not apply')
  assert.equal(await evaluate(`(() => {
    const card = document.querySelector('.booking-card')
    return card.scrollWidth <= card.clientWidth && card.getBoundingClientRect().right <= innerWidth
  })()`), true)
})
