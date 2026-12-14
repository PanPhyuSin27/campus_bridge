const MINUTES_PER_DAY = 24 * 60
const LAST_MINUTE_OF_DAY = MINUTES_PER_DAY - 1

export function addMinutesToTime(time: string, minutes: number): string | null {
  const match = /^([01]\d|2[0-3]):([0-5]\d)$/.exec(time)
  if (!match || !Number.isInteger(minutes) || minutes < 0) return null

  const startMinutes = Number(match[1]) * 60 + Number(match[2])
  const endMinutes = Math.min(startMinutes + minutes, LAST_MINUTE_OF_DAY)

  return `${String(Math.floor(endMinutes / 60)).padStart(2, '0')}:${String(endMinutes % 60).padStart(2, '0')}`
}
