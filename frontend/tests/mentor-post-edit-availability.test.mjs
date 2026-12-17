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
const mentorCenterPath = '/peer-learning/mentor?section=posts'
const user = { id: 1, name: 'Mentor', role: 'student', status: 'active' }

function availabilitySlot(id, startDate, startTime) {
  const endDate = startDate
  const [hour, minute] = startTime.split(':').map(Number)
  const endTime = `${String(hour + 1).padStart(2, '0')}:${String(minute).padStart(2, '0')}`

  return {
    ...(id === undefined ? {} : { id }),
    start_date: startDate,
    end_date: endDate,
    start_time: startTime,
    end_time: endTime,
    is_upcoming: true,
  }
}

function futureDate(daysAhead) {
  const date = new Date()
  date.setDate(date.getDate() + daysAhead)
  const year = date.getFullYear()
  const month = String(date.getMonth() + 1).padStart(2, '0')
  const day = String(date.getDate()).padStart(2, '0')
  return `${year}-${month}-${day}`
}

test('editing mentor post submits only valid availability fields and preserves slot changes', { timeout: 60_000 }, async (t) => {
  const directory = await mkdtemp(join(tmpdir(), 'campusbridge-edit-availability-'))
  const cleanup = [() => rm(directory, { recursive: true, force: true, maxRetries: 3 })]
  t.after(async () => { for (const close of cleanup.reverse()) await close() })

  const nextDay = futureDate(7)
  const nextWeek = futureDate(14)
  const nextFortnight = futureDate(21)
  const updates = []
  let postListFetches = 0
  let nextSlotId = 3
  let post = {
    id: 70,
    mentor_profile_id: 1,
    title: 'Calculus Clinic',
    description: 'A practical calculus session.',
    selected_topic: { type: 'subject_offering', id: 1, subject_offering_id: 1, title: 'Calculus' },
    subject_offering_id: 1,
    custom_topic_id: null,
    custom_topic_ids: [],
    custom_topics: [],
    teaching_mode: 'online',
    meeting_platform: 'Google Meet',
    meeting_url: 'https://meet.google.com/example',
    campus_location: null,
    campus_location_id: null,
    topic_change_locked: false,
    has_active_booking: false,
    availability_change_locked: false,
    status: 'published',
    availability_expired: false,
    max_participants: 3,
    occupied_participants_count: 0,
    availability_slots: [availabilitySlot(1, nextDay, '09:00')],
    created_at: new Date().toISOString(),
    updated_at: new Date().toISOString(),
  }

  function send(response, body, status = 200) {
    response.writeHead(status, { 'Content-Type': 'application/json' })
    response.end(JSON.stringify(body))
  }

  function fixture(request, response, next) {
    const url = new URL(request.url, 'http://127.0.0.1')
    if (url.pathname === '/fixture-session.html') {
      response.writeHead(200, { 'Content-Type': 'text/html' })
      return response.end('<!doctype html><title>Edit availability fixture</title>')
    }
    if (!url.pathname.startsWith('/api/v1/')) return next()

    const path = url.pathname.slice('/api/v1'.length)
    if (path === '/auth/me') return send(response, { data: user })
    if (path === '/mentor/profile') {
      return send(response, { data: { id: 1, user_id: user.id, introduction: 'Mentor', experience: 'Calculus', is_active: true, user } })
    }
    if (path === '/mentor/posts') {
      postListFetches++
      return send(response, { data: [post] })
    }
    if (path === `/mentor/posts/${post.id}` && request.method === 'GET') return send(response, { data: post })
    if (path === '/academic/subject-offerings') {
      return send(response, {
        data: [{
          id: 1,
          academic_year: { id: 1, name: '2026' },
          year_level: { id: 1, name: 'First year' },
          major: { id: 1, name: 'Mathematics' },
          semester: { id: 1, name: 'First semester' },
          subject: { id: 1, subject_name: 'Calculus', subject_code: 'MATH101' },
        }],
        meta: { current_page: 1, last_page: 1, per_page: 100, total: 1 },
        links: { first: null, last: null, prev: null, next: null },
      })
    }
    if (path === '/campus/locations/active'
      || path === '/peer-learning/incoming-requests'
      || path === '/peer-learning/mentor/accepted-matches'
      || path === '/peer-learning/mentor-bookings') {
      return send(response, { data: [] })
    }
    if (path === '/notifications/unread-count') return send(response, { data: { unread_count: 0 } })

    if (path === `/mentor/posts/${post.id}` && request.method === 'PATCH') {
      let requestBody = ''
      request.on('data', (chunk) => { requestBody += chunk })
      request.on('end', () => {
        const payload = JSON.parse(requestBody)
        updates.push(payload)
        const allowedSlotFields = ['id', 'start_date', 'end_date', 'start_time', 'end_time']
        if (payload.availability_slots.some((slot) => Object.keys(slot).some((key) => !allowedSlotFields.includes(key)))) {
          return send(response, {
            message: 'The given data was invalid.',
            errors: { 'availability_slots.0': ['The availability_slots.0 field must be an array.'] },
          }, 422)
        }

        post = {
          ...post,
          ...payload,
          availability_slots: payload.availability_slots.map((slot) => ({
            ...slot,
            id: slot.id ?? nextSlotId++,
            is_upcoming: true,
          })),
        }
        return send(response, { data: post })
      })
      return
    }

    return send(response, { data: [], meta: {} })
  }

  const server = await createServer({
    root, configFile: false, envDir: false, cacheDir: join(directory, 'vite'),
    define: { 'import.meta.env.VITE_API_BASE_URL': JSON.stringify('/api/v1') },
    resolve: { alias: { '@': join(root, 'src') } },
    plugins: [vue(), { name: 'edit-availability-fixture', configureServer(app) { app.middlewares.use(fixture) } }],
    server: { host: '127.0.0.1', port: 0, strictPort: true, ws: false },
  })
  cleanup.push(() => server.close())
  await server.listen()
  const origin = `http://127.0.0.1:${server.httpServer.address().port}`
  const browser = await openBrowser(directory, cleanup)
  const { evaluate } = browser

  async function clickButton(label, scope = 'body') {
    const selector = `[...document.querySelectorAll(${JSON.stringify(scope + ' button')})]
      .find(button => (button.textContent.trim() === ${JSON.stringify(label)}
        || button.getAttribute('aria-label') === ${JSON.stringify(label)}) && !button.disabled)`
    await until(() => evaluate(`Boolean(${selector})`), `Button was not available: ${label}`)
    await evaluate(`(${selector}).click()`)
  }

  async function openEdit() {
    await clickButton('Edit', '.post-actions-group')
    await until(() => evaluate("document.querySelector('#mentor-post-dialog-title')?.textContent.includes('Edit Mentor Post')"), 'Edit Mentor Post did not open')
    await until(() => evaluate("Boolean(document.querySelector('#slot-start-date-0')?.value)"), 'Availability fields did not load')
  }

  async function setField(selector, value) {
    await evaluate(`(() => {
      const input = document.querySelector(${JSON.stringify(selector)})
      input.value = ${JSON.stringify(value)}
      input.dispatchEvent(new Event('input', { bubbles: true }))
      input.dispatchEvent(new Event('change', { bubbles: true }))
    })()`)
  }

  async function replaceServerSlots(slots) {
    const previousFetchCount = postListFetches
    post.availability_slots = slots
    await evaluate("import('/src/services/queryClient.ts').then(({ queryClient }) => queryClient.invalidateQueries({ queryKey: ['mentor', 'posts'] }))")
    await until(() => postListFetches > previousFetchCount, 'Mentor posts did not reload')
  }

  async function saveAndAssert(expectedSlots) {
    const previousCount = updates.length
    await clickButton('Save Changes', 'dialog[open]')
    await until(() => updates.length === previousCount + 1, 'Edit request was not sent')
    const payload = updates.at(-1)
    assert.deepEqual(payload.availability_slots, expectedSlots)
    for (const slot of payload.availability_slots) {
      assert.equal(slot.is_upcoming, undefined)
      assert.ok(slot.start_date)
      assert.ok(slot.end_date)
      assert.ok(slot.start_time)
      assert.ok(slot.end_time)
    }
    await until(() => evaluate("!document.querySelector('dialog[open] #mentor-post-dialog-title')"), 'Edit Mentor Post did not close after saving')
  }

  await browser.navigate(origin + '/fixture-session.html')
  await until(() => evaluate("document.title === 'Edit availability fixture'"), 'Session fixture did not load')
  await evaluate("localStorage.setItem('campusbridge_token', 'mentor-fixture')")
  await browser.navigate(origin + mentorCenterPath)
  await until(() => evaluate("document.querySelector('.post-list h3')?.textContent === 'Calculus Clinic'"), 'Existing post did not load')

  const originalOne = availabilitySlot(1, nextDay, '09:00')
  await openEdit()
  await saveAndAssert([{
    id: 1,
    start_date: originalOne.start_date,
    end_date: originalOne.end_date,
    start_time: originalOne.start_time,
    end_time: originalOne.end_time,
  }])

  const originalTwo = availabilitySlot(2, nextWeek, '11:00')
  await replaceServerSlots([originalOne, originalTwo])
  await openEdit()
  await saveAndAssert([1, 2].map((_, index) => {
    const slot = [originalOne, originalTwo][index]
    return {
      id: slot.id,
      start_date: slot.start_date,
      end_date: slot.end_date,
      start_time: slot.start_time,
      end_time: slot.end_time,
    }
  }))

  await replaceServerSlots([originalOne])
  await openEdit()
  await clickButton('Add Time Slot', 'dialog[open]')
  await setField('#slot-start-date-1', nextFortnight)
  await setField('#slot-end-date-1', nextFortnight)
  await setField('#slot-start-time-1', '15:00')
  await setField('#slot-end-time-1', '16:00')
  await saveAndAssert([
    {
      id: 1,
      start_date: originalOne.start_date,
      end_date: originalOne.end_date,
      start_time: originalOne.start_time,
      end_time: originalOne.end_time,
    },
    {
      start_date: nextFortnight,
      end_date: nextFortnight,
      start_time: '15:00',
      end_time: '16:00',
    },
  ])

  await replaceServerSlots([originalOne, originalTwo])
  await openEdit()
  await clickButton('Remove availability slot 1', 'dialog[open]')
  await saveAndAssert([{
    id: 2,
    start_date: originalTwo.start_date,
    end_date: originalTwo.end_date,
    start_time: originalTwo.start_time,
    end_time: originalTwo.end_time,
  }])

  const archivedPostFetch = postListFetches
  post = { ...post, status: 'archived', can_delete: false }
  await evaluate("import('/src/services/queryClient.ts').then(({ queryClient }) => queryClient.invalidateQueries({ queryKey: ['mentor', 'posts'] }))")
  await until(() => postListFetches > archivedPostFetch, 'Archived post state did not reload')
  assert.equal(await evaluate("[...document.querySelectorAll('.post-actions-group button')].some(button => button.textContent.trim() === 'Delete')"), false,
    'Archived posts with retained learner history must not expose Delete')

  const deletablePostFetch = postListFetches
  post = { ...post, can_delete: true }
  await evaluate("import('/src/services/queryClient.ts').then(({ queryClient }) => queryClient.invalidateQueries({ queryKey: ['mentor', 'posts'] }))")
  await until(() => postListFetches > deletablePostFetch, 'Deletion permission did not reload')
  await until(() => evaluate("[...document.querySelectorAll('.post-actions-group button')].some(button => button.textContent.trim() === 'Delete')"),
    'Archived post with no learner history did not show Delete')
})
