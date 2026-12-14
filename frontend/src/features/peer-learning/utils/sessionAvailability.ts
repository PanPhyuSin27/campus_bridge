import type { BookingMode } from '../interfaces/mentoringBooking.interface'

/** Asia/Yangon offset. Availability windows and the API are defined in this zone. */
export const YANGON_OFFSET_MS = 6.5 * 60 * 60 * 1000

/** Label used everywhere the mentor reads a time in this dialog. */
export const TIME_ZONE_LABEL = 'Myanmar Time (Asia/Yangon)'

/** Backend rule: a session must last between 1 and 480 minutes. */
export const MIN_DURATION_MINUTES = 1
export const MAX_DURATION_MINUTES = 480

export interface AvailabilitySlot {
  start_date: string | null
  end_date: string | null
  start_time: string | null
  end_time: string | null
}

/** A post availability window expressed as inclusive dates + a daily time range. */
export interface DateWindow {
  startDate: string
  endDate: string
  startTime: string
  endTime: string
}

function isValidDate(value: string | null | undefined): value is string {
  return typeof value === 'string' && /^\d{4}-\d{2}-\d{2}$/.test(value)
}

function isValidTime(value: string | null | undefined): value is string {
  if (typeof value !== 'string' || !/^\d{2}:\d{2}/.test(value)) return false
  const [hour, minute] = value.slice(0, 5).split(':').map(Number)
  return hour !== undefined && minute !== undefined && hour >= 0 && hour < 24 && minute >= 0 && minute < 60
}

function toMinutes(value: string): number {
  const [hour, minute] = value.slice(0, 5).split(':').map(Number)
  return (hour as number) * 60 + (minute as number)
}

/** Hidden fragments an `<input type="time">` can report for a partial entry (Chrome). */
const TIME_PARTIAL = /^\d\d:?$|:\d$/

/**
 * The `HH:mm` an end-time picker holds, or `''` for an incomplete value. The
 * Mentor Post's picker only ever holds a complete `HH:mm`, so the Schedule
 * Session dialog normalises into the same shape before comparing.
 */
export function timeInputValue(value: string): string {
  if (!value || TIME_PARTIAL.test(value)) return ''
  const [hour, minute] = value.split(':').map(Number)
  if (hour === undefined || minute === undefined || Number.isNaN(hour) || Number.isNaN(minute)) return ''
  if (hour > 23 || minute > 59) return ''
  return `${String(hour).padStart(2, '0')}:${String(minute).padStart(2, '0')}`
}

/** `HH:mm` for a minute offset from midnight, wrapping past 24:00 to the next day. */
export function minutesToTime(minutes: number): string {
  const wrapped = ((minutes % (24 * 60)) + 24 * 60) % (24 * 60)
  const hour = Math.floor(wrapped / 60)
  const minute = wrapped % 60
  return `${String(hour).padStart(2, '0')}:${String(minute).padStart(2, '0')}`
}

/**
 * Only windows that describe a real range are usable. Malformed rows are ignored
 * rather than guessed at, so the dialog never offers a time the API would reject.
 */
export function usableWindows(slots: AvailabilitySlot[]): DateWindow[] {
  const windows: DateWindow[] = []

  for (const slot of slots) {
    if (!isValidDate(slot.start_date) || !isValidDate(slot.end_date)) continue
    if (!isValidTime(slot.start_time) || !isValidTime(slot.end_time)) continue
    if (slot.start_date > slot.end_date) continue
    windows.push({
      startDate: slot.start_date,
      endDate: slot.end_date,
      startTime: slot.start_time.slice(0, 5),
      endTime: slot.end_time.slice(0, 5),
    })
  }

  return windows.sort((left, right) =>
    left.startDate.localeCompare(right.startDate) || left.startTime.localeCompare(right.startTime))
}

/** Today's date in Yangon, the smallest date a future session can use. */
export function todayInYangon(nowMs: number): string {
  return new Date(nowMs + YANGON_OFFSET_MS).toISOString().slice(0, 10)
}

/** The UTC instant of a Yangon wall-clock date + time. */
export function yangonDateTimeToMs(date: string, time: string): number | null {
  const [year, month, day] = date.split('-').map(Number)
  const [hour, minute] = time.split(':').map(Number)
  if ([year, month, day, hour, minute].some((value) => value === undefined || Number.isNaN(value))) return null
  return Date.UTC(year as number, (month as number) - 1, day as number, hour as number, minute as number) - YANGON_OFFSET_MS
}

/** One contiguous stretch of availability on a single date, in minutes. */
export interface AvailabilityBlock {
  start: number
  end: number
}

/** The first and last minute availability allows on a date, `HH:mm`. */
export interface StartTimeBounds {
  min: string
  max: string
}

/** A window's daily bounds. An end of `00:00` after a later start means midnight. */
function blockBounds(window: DateWindow): AvailabilityBlock | null {
  const start = toMinutes(window.startTime)
  let end = toMinutes(window.endTime)
  if (end === 0 && start > 0) end = 24 * 60
  return end > start ? { start, end } : null
}

/**
 * Contiguous availability on one date.
 *
 * Windows that touch or overlap are merged so a session may span both; a real
 * gap is never bridged, so a session can never run from one window into another
 * across unavailable time.
 */
export function availabilityBlocks(windows: DateWindow[], date: string): AvailabilityBlock[] {
  if (!isValidDate(date)) return []

  const blocks = windows
    .filter((window) => date >= window.startDate && date <= window.endDate)
    .map(blockBounds)
    .filter((block): block is AvailabilityBlock => block !== null)
    .sort((left, right) => left.start - right.start)

  const merged: AvailabilityBlock[] = []
  for (const block of blocks) {
    const last = merged[merged.length - 1]
    if (last && block.start <= last.end) {
      last.end = Math.max(last.end, block.end)
    } else {
      merged.push({ ...block })
    }
  }

  return merged
}

/** True when the post offers any time on this date. */
export function dateHasAvailability(windows: DateWindow[], date: string): boolean {
  return availabilityBlocks(windows, date).length > 0
}

/** The block a start belongs to: the start is inside it, so is the session end. */
function blockForStart(blocks: AvailabilityBlock[], startMinutes: number): AvailabilityBlock | null {
  return blocks.find((block) => startMinutes >= block.start && startMinutes < block.end) ?? null
}

/**
 * Bounds of the manual start-time picker on one date: the first minute any
 * window opens and the last minute before one closes. Every minute between the
 * bounds is typeable (e.g. 15:51), but a minute outside every block is still
 * rejected by `latestEndTime` — the caller must check both.
 */
export function startTimeBounds(windows: DateWindow[], date: string): StartTimeBounds | null {
  const blocks = availabilityBlocks(windows, date)
  if (blocks.length === 0) return null
  return {
    min: minutesToTime(Math.min(...blocks.map((block) => block.start))),
    max: minutesToTime(Math.max(...blocks.map((block) => block.end)) - 1),
  }
}

/**
 * Latest end time a session starting at `startTime` may use, `HH:mm`.
 * `null` when that start falls outside every window on the date.
 */
export function latestEndTime(windows: DateWindow[], date: string, startTime: string): string | null {
  if (!isValidTime(startTime)) return null
  const block = blockForStart(availabilityBlocks(windows, date), toMinutes(startTime))
  if (!block) return null
  return minutesToTime(Math.min(block.end, 24 * 60 - 1))
}

/**
 * Session length in minutes, derived from the picked end time minus start time.
 * `null` when either value is incomplete or the end is not after the start.
 */
export function durationBetween(startTime: string, endTime: string): number | null {
  if (!isValidTime(startTime) || !isValidTime(endTime)) return null
  const start = toMinutes(startTime)
  let end = toMinutes(endTime)
  // `00:00` after a later start is midnight, i.e. the end of that day.
  if (end === 0 && start > 0) end = 24 * 60
  const duration = end - start
  return duration > 0 ? duration : null
}

/** True when start..end stays inside ONE contiguous availability block. */
export function sessionFitsAvailability(
  windows: DateWindow[],
  date: string,
  startTime: string,
  endTime: string,
): boolean {
  const duration = durationBetween(startTime, endTime)
  if (duration === null) return false
  const start = toMinutes(startTime)
  const block = blockForStart(availabilityBlocks(windows, date), start)
  return block !== null && start + duration <= block.end
}

/** Earliest and latest date the post can be scheduled on. */
export function availableDateRange(windows: DateWindow[]): { min: string; max: string } | null {
  const first = windows[0]
  if (!first) return null
  return {
    min: first.startDate,
    max: windows.reduce((max, window) => (window.endDate > max ? window.endDate : max), first.endDate),
  }
}

/**
 * Why a time cannot be offered, or `null` when it can (or nothing is picked).
 *
 * `durationMinutes` is the length derived from the picked end time; it is `null`
 * until the mentor finishes picking, and then nothing is wrong. Distinct cases
 * get distinct advice — a different date is useless when the post has no
 * availability at all, or when the session can never fit a window.
 */
export function noTimesReason(
  windows: DateWindow[],
  date: string,
  durationMinutes: number | null,
): string | null {
  if (windows.length === 0) {
    return 'This post has no upcoming availability. Update the post\'s availability before scheduling.'
  }

  if (!date) return null

  const blocks = availabilityBlocks(windows, date)
  if (blocks.length === 0) {
    return 'The selected date is outside this post\'s availability. Choose a date inside the windows listed above.'
  }

  if (durationMinutes === null) return null

  if (durationMinutes < MIN_DURATION_MINUTES) {
    return 'End time must be later than the start time.'
  }

  if (durationMinutes > MAX_DURATION_MINUTES) {
    return `A session cannot last longer than ${MAX_DURATION_MINUTES} minutes. Choose an earlier end time.`
  }

  // No start can host this session, so changing the date would not help.
  const longest = Math.max(...blocks.map((block) => block.end - block.start))
  if (durationMinutes > longest) {
    return `A ${durationMinutes}-minute session does not fit inside any availability window on this date. Choose a shorter session or another date.`
  }

  return null
}

export interface SessionPreviewInput {
  date: string
  startTime: string
  /** End time picked by the mentor; the duration is derived from it. */
  endTime: string
  mode: BookingMode
  learnerCount: number
  windows: DateWindow[]
}

export interface SessionPreview {
  dateLabel: string
  startLabel: string
  endTime: string
  /** End falls after midnight, so the painted end belongs to the next day. */
  endsNextDay: boolean
  /** Derived: end time minus start time. `null` until both are valid. */
  durationMinutes: number | null
  durationLabel: string
  modeLabel: string
  learnerLabel: string
  fitsAvailability: boolean
}

const DATE_FORMAT = new Intl.DateTimeFormat('en-GB', {
  timeZone: 'Asia/Yangon',
  weekday: 'short',
  day: '2-digit',
  month: 'short',
  year: 'numeric',
})

/** 12-hour clock with the Myanmar Time suffix, e.g. `09:30 AM (Myanmar Time)`. */
export function formatYangonTime(time: string): string {
  const [hour, minute] = time.split(':').map(Number)
  if (hour === undefined || minute === undefined || Number.isNaN(hour) || Number.isNaN(minute)) return time
  const suffix = hour >= 12 ? 'PM' : 'AM'
  const displayHour = hour % 12 === 0 ? 12 : hour % 12
  return `${String(displayHour).padStart(2, '0')}:${String(minute).padStart(2, '0')} ${suffix}`
}

export function formatYangonDate(date: string): string {
  const startMs = yangonDateTimeToMs(date, '00:00')
  if (startMs === null) return date
  return DATE_FORMAT.format(new Date(startMs))
}

/**
 * Live summary of the session being proposed. The duration is derived exactly
 * as the backend will read it: the picked end time minus the start time in
 * Asia/Yangon.
 */
export function describeSession(input: SessionPreviewInput): SessionPreview {
  const endTime = isValidTime(input.endTime) ? input.endTime.slice(0, 5) : ''
  const durationMinutes = durationBetween(input.startTime, endTime)

  const fitsAvailability = Boolean(input.startTime) && Boolean(endTime)
    ? sessionFitsAvailability(input.windows, input.date, input.startTime, endTime)
    : false

  const measured = durationMinutes ?? 0
  const hours = Math.floor(measured / 60)
  const minutes = measured % 60
  const durationLabel = durationMinutes === null
    ? 'Not set'
    : [hours ? `${hours} hr` : '', minutes ? `${minutes} min` : ''].filter(Boolean).join(' ') || '0 min'

  return {
    dateLabel: input.date ? formatYangonDate(input.date) : 'Date not selected',
    startLabel: input.startTime ? `${formatYangonTime(input.startTime)} (${TIME_ZONE_LABEL})` : 'Start time not selected',
    endTime,
    endsNextDay: durationMinutes !== null && toMinutes(input.startTime) + durationMinutes >= 24 * 60,
    durationMinutes,
    durationLabel,
    modeLabel: input.mode === 'in_person' ? 'In person' : 'Online',
    learnerLabel: input.learnerCount > 0
      ? `${input.learnerCount} learner${input.learnerCount === 1 ? '' : 's'}`
      : 'No learner selected yet',
    fitsAvailability,
  }
}

export function formatWindowRange(window: DateWindow): string {
  const dates = window.startDate === window.endDate
    ? formatYangonDate(window.startDate)
    : `${formatYangonDate(window.startDate)} – ${formatYangonDate(window.endDate)}`
  return `${dates}, ${formatYangonTime(window.startTime)} – ${formatYangonTime(window.endTime)}`
}
