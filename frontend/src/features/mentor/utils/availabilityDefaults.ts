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
 * Builds a one-hour availability window from the browser-local clock.
 *
 * The approved availability model stores one date range per slot and requires
 * start_time < end_time, so a window that would cross midnight is clamped to
 * 23:59 on the start date instead of producing an invalid range. The final
 * minute of the day keeps a valid one-minute window.
 */
export function buildDefaultAvailabilitySlot(now: Date = new Date()): LocalAvailabilityDefaults {
  const startMinutes = now.getHours() * 60 + now.getMinutes()
  const startDay = localDate(now)

  if (startMinutes + 60 <= LAST_MINUTE_OF_DAY) {
    return {
      start_date: startDay,
      end_date: startDay,
      start_time: localTime(startMinutes),
      end_time: localTime(startMinutes + 60),
    }
  }

  return {
    start_date: startDay,
    end_date: startDay,
    start_time: localTime(Math.min(startMinutes, LAST_MINUTE_OF_DAY - 1)),
    end_time: localTime(LAST_MINUTE_OF_DAY),
  }
}
