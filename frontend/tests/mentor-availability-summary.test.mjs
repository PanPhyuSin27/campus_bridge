import assert from 'node:assert/strict'
import test from 'node:test'
import {
  additionalUpcomingSlotCount,
  firstUpcomingSlot,
  formatAvailabilitySlot,
  moreTimeSlotsLabel,
  sortUpcomingSlots,
  upcomingSlots,
} from '../src/features/mentor-discovery/utils/availability.ts'

const slot = (start_date, end_date, start_time, end_time, is_upcoming) => ({
  start_date,
  end_date,
  start_time,
  end_time,
  is_upcoming,
})

test('single upcoming slot summarizes without an extra-count label', () => {
  const slots = [slot('2026-12-20', '2026-12-20', '14:00', '15:00', true)]
  assert.equal(additionalUpcomingSlotCount(slots), 0)
  assert.equal(moreTimeSlotsLabel(additionalUpcomingSlotCount(slots)), '')

  const first = firstUpcomingSlot(slots)
  assert.equal(first?.start_date, '2026-12-20')
  assert.equal(formatAvailabilitySlot(first), '20/12/2026 · 14:00 – 15:00')
})

test('multiple upcoming slots count only the extras with correct singular/plural', () => {
  const two = [
    slot('2026-12-20', '2026-12-20', '14:00', '15:00', true),
    slot('2026-12-22', '2026-12-22', '10:00', '11:00', true),
  ]
  assert.equal(moreTimeSlotsLabel(additionalUpcomingSlotCount(two)), '+1 more time slot')

  const three = [...two, slot('2026-12-24', '2026-12-24', '09:00', '10:00', true)]
  assert.equal(moreTimeSlotsLabel(additionalUpcomingSlotCount(three)), '+2 more time slots')
})

test('unsorted slots pick the chronologically earliest upcoming slot', () => {
  const slots = [
    slot('2026-12-25', '2026-12-25', '09:00', '10:00', true),
    slot('2026-12-21', '2026-12-21', '16:00', '17:00', true),
    slot('2026-12-21', '2026-12-21', '08:00', '09:00', true),
  ]
  const first = firstUpcomingSlot(slots)
  assert.equal(first?.start_date, '2026-12-21')
  assert.equal(first?.start_time, '08:00')

  const ordered = sortUpcomingSlots(upcomingSlots(slots)).map((s) => s.start_date + ' ' + s.start_time)
  assert.deepEqual(ordered, ['2026-12-21 08:00', '2026-12-21 16:00', '2026-12-25 09:00'])
})

test('expired slots are neither shown as the summary nor counted as upcoming', () => {
  const slots = [
    slot('2026-12-01', '2026-12-01', '09:00', '10:00', false),
    slot('2026-12-03', '2026-12-03', '11:00', '12:00', false),
    slot('2026-12-20', '2026-12-20', '14:00', '15:00', true),
  ]
  const first = firstUpcomingSlot(slots)
  assert.equal(first?.start_date, '2026-12-20')
  assert.equal(additionalUpcomingSlotCount(slots), 0)
  assert.equal(moreTimeSlotsLabel(additionalUpcomingSlotCount(slots)), '')
})

test('a still-usable multi-day slot stays upcoming with its full date range', () => {
  // Started yesterday but ends tomorrow: usable, so the slot keeps its range.
  const multiDay = slot('2026-12-19', '2026-12-21', '08:00', '09:00', true)
  assert.equal(upcomingSlots([multiDay]).length, 1)
  assert.equal(formatAvailabilitySlot(multiDay), '19/12/2026 – 21/12/2026 · 08:00 – 09:00')
})

test('all expired means no upcoming summary and no extra count', () => {
  const expired = [
    slot('2026-11-01', '2026-11-01', '09:00', '10:00', false),
    slot('2026-11-02', '2026-11-02', '09:00', '10:00', false),
  ]
  assert.equal(firstUpcomingSlot(expired), null)
  assert.equal(additionalUpcomingSlotCount(expired), 0)
})

test('a slot without a usable window is treated as not upcoming', () => {
  const incomplete = slot('2026-12-20', '2026-12-20', '14:00', '15:00', undefined)
  assert.equal(upcomingSlots([incomplete]).length, 0)
  assert.equal(firstUpcomingSlot([incomplete]), null)
})
