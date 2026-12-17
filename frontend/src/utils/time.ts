const MINUTES_PER_DAY = 24 * 60
const LAST_MINUTE_OF_DAY = MINUTES_PER_DAY - 1

/** Format a stored 24-hour `HH:mm[:ss]` time for display as `h:mm AM/PM`. */
export function formatTime12Hour(value: string | null | undefined): string {
  if (!value) return ''
  const match = /^([01]?\d|2[0-3]):([0-5]\d)(?::[0-5]\d)?$/.exec(value.trim())
  if (!match) return value

  const hour = Number(match[1])
  const minute = match[2]
  const suffix = hour >= 12 ? 'PM' : 'AM'
  const displayHour = hour % 12 || 12

  return `${displayHour}:${minute} ${suffix}`
}

export function addMinutesToTime(time: string, minutes: number): string | null {
  const match = /^([01]\d|2[0-3]):([0-5]\d)$/.exec(time)
  if (!match || !Number.isInteger(minutes) || minutes < 0) return null

  const startMinutes = Number(match[1]) * 60 + Number(match[2])
  const endMinutes = Math.min(startMinutes + minutes, LAST_MINUTE_OF_DAY)

  return `${String(Math.floor(endMinutes / 60)).padStart(2, '0')}:${String(endMinutes % 60).padStart(2, '0')}`
}
