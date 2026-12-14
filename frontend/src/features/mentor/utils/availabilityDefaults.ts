import { addMinutesToTime } from '@/utils/time'

export interface LocalAvailabilityDefaults {
  start_date: string
  end_date: string
  start_time: string
  end_time: string
}

const MINUTES_PER_DAY = 24 * 60
const LAST_MINUTE_OF_DAY = MINUTES_PER_DAY - 1

function pad(value: number): string {
  return String(value).padStart(2, '0')
}

function localDate(value: Date): string {
  return `${value.getFullYear()}-${pad(value.getMonth() + 1)}-${pad(value.getDate())}`
}

function localTime(minutes: number): string {
  return `${pad(Math.floor(minutes / 60))}:${pad(minutes % 60)}`
}

/**
 * Builds a 30-minute availability window from the browser-local clock.
 *
 * The approved availability model stores one date range per slot and requires
 * start_time < end_time, so a window that would cross midnight starts at the
 * latest time that still allows a complete 30-minute window that day.
 */
export function buildDefaultAvailabilitySlot(now: Date = new Date()): LocalAvailabilityDefaults {
  const startMinutes = Math.min(
    now.getHours() * 60 + now.getMinutes(),
    LAST_MINUTE_OF_DAY - 30,
  )
  const startDay = localDate(now)
  const startTime = localTime(startMinutes)

  return {
    start_date: startDay,
    end_date: startDay,
    start_time: startTime,
    end_time: addMinutesToTime(startTime, 30) ?? startTime,
  }
}
