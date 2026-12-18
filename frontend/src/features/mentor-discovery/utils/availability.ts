/**
 * One availability slot as shown on owner and public post cards. Both views
 * must read the same slot data the same way; the helpers here are the single
 * place that decides which slot is shown first, how it is formatted, and how
 * the remaining-slot count is worded.
 */
import { formatTime12Hour } from '@/utils/time'

export interface AvailabilitySlotLike {
  start_date?: string | null
  end_date?: string | null
  start_time?: string | null
  end_time?: string | null
  is_upcoming?: boolean
}

export interface AvailabilitySlotSummary {
  startDate: string
  endDate: string
  startTime: string | null
  endTime: string | null
}

/** dd/mm/yyyy — the date format the whole app uses (see formatDate / owner cards). */
export function formatDialogDate(value: string | null | undefined): string {
  if (!value) return '—'

  const [year, month, day] = value.slice(0, 10).split('-')
  if (!year || !month || !day) return value

  return `${day}/${month}/${year}`
}

function timeValue(value: string | null | undefined): string | null {
  if (!value) return null

  const trimmed = value.slice(0, 5)
  return trimmed.length ? trimmed : null
}

/**
 * Slots the backend marks as upcoming (usable) take part in the summary. A
 * slot without a usable end time is never upcoming, so a missing flag means
 * "not upcoming" rather than "unknown".
 */
export function upcomingSlots<T extends AvailabilitySlotLike>(slots: readonly T[] | null | undefined): T[] {
  if (!slots) return []

  return slots.filter((slot) => slot.is_upcoming === true)
}

/** Sort by the day the slot actually becomes usable, then by start time. */
export function sortUpcomingSlots<T extends AvailabilitySlotLike>(slots: readonly T[]): T[] {
  return [...slots].sort((left, right) => {
    const leftKey = `${(left.start_date ?? '').slice(0, 10)} ${(left.start_time ?? '').slice(0, 5)}`
    const rightKey = `${(right.start_date ?? '').slice(0, 10)} ${(right.start_time ?? '').slice(0, 5)}`

    return leftKey.localeCompare(rightKey)
  })
}

export function firstUpcomingSlot<T extends AvailabilitySlotLike>(slots: readonly T[] | null | undefined): T | null {
  return sortUpcomingSlots(upcomingSlots(slots))[0] ?? null
}

export function slotSummary(slot: AvailabilitySlotLike | null | undefined): AvailabilitySlotSummary | null {
  if (!slot?.start_date) return null

  const endDate = (slot.end_date ?? slot.start_date).slice(0, 10)

  return {
    startDate: slot.start_date.slice(0, 10),
    endDate: endDate || slot.start_date.slice(0, 10),
    startTime: timeValue(slot.start_time),
    endTime: timeValue(slot.end_time),
  }
}

/** "+1 more time slot" / "+2 more time slots" — correct singular/plural. */
export function moreTimeSlotsLabel(remaining: number): string {
  if (remaining <= 0) return ''

  return `+${remaining} more time ${remaining === 1 ? 'slot' : 'slots'}`
}

/** Number of upcoming slots beyond the one already summarized on the card. */
export function additionalUpcomingSlotCount(slots: readonly AvailabilitySlotLike[] | null | undefined): number {
  return Math.max(0, upcomingSlots(slots).length - 1)
}

/** Date range label: "dd/mm/yyyy – dd/mm/yyyy" or a single date. */
export function availabilityDateRange(summary: AvailabilitySlotSummary): string {
  const start = formatDialogDate(summary.startDate)

  return summary.endDate && summary.endDate !== summary.startDate
    ? `${start} – ${formatDialogDate(summary.endDate)}`
    : start
}

/** Daily time range label: "hh:mm – hh:mm", or null when the slot has none. */
export function availabilityTimeRange(summary: AvailabilitySlotSummary): string | null {
  if (!summary.startTime && !summary.endTime) return null

  if (summary.startTime && summary.endTime) {
    return `${formatTime12Hour(summary.startTime)} – ${formatTime12Hour(summary.endTime)}`
  }

  const time = summary.startTime ?? summary.endTime
  return time ? formatTime12Hour(time) : null
}

/** Full one-line slot label: "dd/mm/yyyy – dd/mm/yyyy · hh:mm – hh:mm". */
export function formatAvailabilitySlot(slot: AvailabilitySlotLike): string {
  const summary = slotSummary(slot)
  if (!summary) return 'No availability'

  const dates = availabilityDateRange(summary)
  const times = availabilityTimeRange(summary)

  return times ? `${dates} · ${times}` : dates
}
