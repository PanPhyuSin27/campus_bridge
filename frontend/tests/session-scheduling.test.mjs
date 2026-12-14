import assert from 'node:assert/strict'
import test from 'node:test'

import { getSupersededBookingIds, groupMentorBookings } from '../src/features/peer-learning/utils/groupMentorBookings.ts'
import {
  dateHasAvailability,
  describeSession,
  durationBetween,
  formatYangonTime,
  latestEndTime,
  minutesToTime,
  noTimesReason,
  sessionFitsAvailability,
  startTimeBounds,
  timeInputValue,
  yangonDateTimeToMs,
} from '../src/features/peer-learning/utils/sessionAvailability.ts'

// Node runs the TypeScript sources through its type-stripping loader, so these
// tests import the modules directly and need no Vite build.

// Monday 2026-03-02 09:00 in Myanmar Time, expressed as an epoch in UTC.
const NOW = Date.parse('2026-03-02T02:30:00.000Z')

function window(startDate, endDate, startTime, endTime) {
  return { startDate, endDate, startTime, endTime }
}

test('start time is typed manually between the first opening and last closing minute', () => {
  const windows = [window('2026-03-02', '2026-03-03', '10:00', '12:00')]

  // The picker's own bounds; every minute in between is typeable.
  assert.deepEqual(startTimeBounds(windows, '2026-03-02'), { min: '10:00', max: '11:59' })
  assert.deepEqual(startTimeBounds(windows, '2026-03-03'), { min: '10:00', max: '11:59' })
  assert.equal(startTimeBounds(windows, '2026-03-09'), null, 'a date outside the window has no bounds')

  // Arbitrary minutes, exactly as the End Time picker accepts them.
  const odd = [window('2026-03-02', '2026-03-02', '15:51', '17:21')]
  assert.deepEqual(startTimeBounds(odd, '2026-03-02'), { min: '15:51', max: '17:20' })
  assert.equal(timeInputValue('16:07'), '16:07')
  assert.equal(timeInputValue('15'), '', 'a half-typed hour is not a time yet')
})

test('15:51–17:21 window: minute-level start and end validity', () => {
  const windows = [window('2026-03-02', '2026-03-02', '15:51', '17:21')]

  // 15:50 is before the window; 15:51 is the first valid start.
  assert.equal(latestEndTime(windows, '2026-03-02', '15:50'), null)
  assert.equal(latestEndTime(windows, '2026-03-02', '15:51'), '17:21')
  assert.equal(latestEndTime(windows, '2026-03-02', '16:07'), '17:21')
  assert.equal(latestEndTime(windows, '2026-03-02', '17:21'), null, 'the closing minute is not a start')

  // 17:21 is a valid end; 17:22 is past the window.
  assert.equal(sessionFitsAvailability(windows, '2026-03-02', '15:51', '17:21'), true)
  assert.equal(sessionFitsAvailability(windows, '2026-03-02', '15:51', '17:22'), false)
  assert.equal(sessionFitsAvailability(windows, '2026-03-02', '16:07', '17:21'), true)

  assert.equal(durationBetween('15:51', '17:21'), 90)
  assert.equal(durationBetween('16:07', '17:21'), 74)
  assert.equal(durationBetween('17:21', '17:21'), null, 'end must be after start')
})

test('a session may never cross the gap between two availability windows', () => {
  const windows = [
    window('2026-03-02', '2026-03-02', '09:00', '10:00'),
    window('2026-03-02', '2026-03-02', '13:00', '14:00'),
  ]

  assert.equal(sessionFitsAvailability(windows, '2026-03-02', '09:00', '10:00'), true)
  assert.equal(sessionFitsAvailability(windows, '2026-03-02', '13:00', '14:00'), true)
  assert.equal(sessionFitsAvailability(windows, '2026-03-02', '09:00', '13:00'), false)
  assert.equal(sessionFitsAvailability(windows, '2026-03-02', '09:30', '13:30'), false)
  assert.equal(sessionFitsAvailability(windows, '2026-03-02', '10:00', '13:00'), false, 'the gap itself is unavailable')
  assert.equal(dateHasAvailability(windows, '2026-03-02'), true)
})

test('an end time that runs past its window is reported by the preview', () => {
  const windows = [window('2026-03-02', '2026-03-02', '22:00', '23:30')]
  assert.deepEqual(startTimeBounds(windows, '2026-03-02'), { min: '22:00', max: '23:29' })
  assert.equal(latestEndTime(windows, '2026-03-02', '22:00'), '23:30')
  assert.equal(minutesToTime(22 * 60 + 120), '00:00')

  const preview = describeSession({
    date: '2026-03-02',
    startTime: '22:05',
    endTime: '23:35',
    mode: 'online',
    learnerCount: 1,
    windows,
  })
  assert.equal(preview.endTime, '23:35')
  assert.equal(preview.durationMinutes, 90)
  assert.equal(preview.fitsAvailability, false)

  const missingEnd = describeSession({ date: '2026-03-02', startTime: '22:05', endTime: '', mode: 'online', learnerCount: 1, windows })
  assert.equal(missingEnd.durationMinutes, null)
  assert.equal(missingEnd.durationLabel, 'Not set')
})

test('no-times messages distinguish malformed, out-of-range and too-long sessions', () => {
  assert.match(noTimesReason([], '', 60), /no upcoming availability/)
  assert.match(noTimesReason([window('2026-03-02', '2026-03-02', '09:00', '10:00')], '2026-03-05', 30), /outside this post's availability/)
  assert.match(noTimesReason([window('2026-03-02', '2026-03-02', '09:00', '10:00')], '2026-03-02', 120), /does not fit inside any availability window/)
  assert.equal(noTimesReason([window('2026-03-02', '2026-03-02', '09:00', '10:30')], '2026-03-02', 30), null)
})

test('preview shows date, start, end, derived duration, type and learner count', () => {
  const windows = [window('2026-03-02', '2026-03-02', '09:00', '12:00')]
  const individual = describeSession({ date: '2026-03-02', startTime: '10:00', endTime: '11:00', mode: 'online', learnerCount: 1, windows })
  assert.match(individual.dateLabel, /02 Mar 2026/)
  assert.equal(individual.startLabel, '10:00 AM (Myanmar Time (Asia/Yangon))')
  assert.equal(individual.endTime, '11:00')
  assert.equal(individual.durationLabel, '1 hr')
  assert.equal(individual.modeLabel, 'Online')
  assert.equal(individual.learnerLabel, '1 learner')
  assert.equal(individual.fitsAvailability, true)

  const group = describeSession({ date: '2026-03-02', startTime: '10:00', endTime: '11:30', mode: 'in_person', learnerCount: 3, windows })
  assert.equal(group.endTime, '11:30')
  assert.equal(group.durationLabel, '1 hr 30 min')
  assert.equal(group.modeLabel, 'In person')
  assert.equal(group.learnerLabel, '3 learners')
  assert.equal(formatYangonTime('00:05'), '12:05 AM')
  assert.equal(yangonDateTimeToMs('2026-03-02', '06:30'), Date.parse('2026-03-02T00:00:00.000Z'), '06:30 in Yangon is 00:00 UTC')
})

// --- Group card / history -------------------------------------------------

const scheduledAt = '2026-03-02T04:00:00.000Z'
const post = { id: 70, title: 'Calculus Clinic', teaching_mode: 'online', topic_titles: ['Derivatives'] }

function booking(id, learner, status, overrides = {}) {
  return {
    id,
    peer_learning_match_id: id + 100,
    scheduled_at: scheduledAt,
    duration_minutes: 45,
    mode: 'online',
    location_or_link: 'https://meeting.example.test/calculus',
    notes: null,
    status,
    learner,
    mentor: null,
    mentor_post: post,
    created_at: `2026-03-01T0${id % 10}:00:00.000Z`,
    updated_at: scheduledAt,
    ...overrides,
  }
}

test('a reproposed learner counts once and their rejected attempt moves to history', () => {
  const heinn = { id: 7, name: 'Heinn' }
  const pan = { id: 9, name: 'Pan Phyu Sin' }
  const bookings = [
    // Heinn was proposed first and declined; the reproposal supersedes it.
    booking(30, heinn, 'rejected', { created_at: '2026-03-01T01:00:00.000Z' }),
    booking(31, heinn, 'pending', { created_at: '2026-03-01T05:00:00.000Z' }),
    booking(32, pan, 'confirmed'),
  ]

  const cards = groupMentorBookings(bookings)
  const groups = cards.filter((card) => card.kind === 'group')
  const individuals = cards.filter((card) => card.kind === 'individual')

  assert.equal(groups.length, 1, 'one genuine group card')
  assert.equal(groups[0].learnerCount, 2, 'distinct learners, not bookings')
  assert.deepEqual(groups[0].participants.map((b) => b.status).sort(), ['confirmed', 'pending'])
  assert.equal(individuals.length, 1)
  assert.equal(individuals[0].booking.id, 30, 'the rejected record is preserved')

  const superseded = getSupersededBookingIds(bookings)
  assert.deepEqual([...superseded], [30])
})

test('independent of which order the API returns rows in', () => {
  const heinn = { id: 7, name: 'Heinn' }
  const pan = { id: 9, name: 'Pan Phyu Sin' }
  const bookings = [
    booking(31, heinn, 'pending', { created_at: '2026-03-01T05:00:00.000Z' }),
    booking(32, pan, 'confirmed'),
    booking(30, heinn, 'rejected', { created_at: '2026-03-01T01:00:00.000Z' }),
  ]
  const groups = groupMentorBookings(bookings).filter((card) => card.kind === 'group')
  assert.equal(groups.length, 1)
  assert.equal(groups[0].learnerCount, 2)
})

test('two live bookings for one learner are both kept (duplicate-active bug stays visible)', () => {
  const heinn = { id: 7, name: 'Heinn' }
  const pan = { id: 9, name: 'Pan Phyu Sin' }
  const bookings = [
    booking(31, heinn, 'pending', { created_at: '2026-03-01T01:00:00.000Z' }),
    booking(33, heinn, 'confirmed', { created_at: '2026-03-01T05:00:00.000Z' }),
    booking(32, pan, 'confirmed'),
  ]
  assert.equal(getSupersededBookingIds(bookings).size, 0, 'a live row is never hidden')

  const groups = groupMentorBookings(bookings).filter((card) => card.kind === 'group')
  assert.equal(groups.length, 1)
  assert.equal(groups[0].participants.length, 3, 'the duplicate remains visible in the group')
  assert.equal(groups[0].learnerCount, 2)
})

test('unrelated sessions and different learners are never merged', () => {
  const heinn = { id: 7, name: 'Heinn' }
  const pan = { id: 9, name: 'Pan Phyu Sin' }
  const bookings = [
    booking(40, heinn, 'pending'),
    // Same learner and post, but a different start time.
    booking(41, heinn, 'rejected', { scheduled_at: '2026-03-02T05:00:00.000Z', created_at: '2026-03-01T09:00:00.000Z' }),
    // Same session, but neither learner has a newer attempt, so nothing is
    // superseded and the closed rows stay as they are.
    booking(42, pan, 'rejected', { created_at: '2026-03-01T09:00:00.000Z' }),
  ]
  assert.equal(getSupersededBookingIds(bookings).size, 0, 'a different learner never supersedes anyone')
  const cards = groupMentorBookings(bookings)
  const group = cards.find((card) => card.kind === 'group')
  assert.equal(group?.learnerCount, 2, 'only the two learners present at this session')
  assert.equal(cards.length, 2, 'the different-time booking stays separate')
  assert.equal(cards.filter((card) => card.kind === 'individual').length, 1)
})

test('a superseded session drops to individual cards when below two learners', () => {
  const heinn = { id: 7, name: 'Heinn' }
  const bookings = [
    booking(50, heinn, 'rejected', { created_at: '2026-03-01T01:00:00.000Z' }),
    booking(51, heinn, 'pending', { created_at: '2026-03-01T05:00:00.000Z' }),
  ]
  const cards = groupMentorBookings(bookings)
  assert.equal(cards.every((card) => card.kind === 'individual'), true, 'one learner is always individual')
})
