import type { MentoringBooking } from '../interfaces/mentoringBooking.interface'

/** Return a new list with the most recently changed booking first. */
export function sortBookingsByLatestActivity(
  bookings: MentoringBooking[],
): MentoringBooking[] {
  return [...bookings].sort((first, second) => {
    const firstActivity = Date.parse(first.updated_at || first.created_at)
    const secondActivity = Date.parse(second.updated_at || second.created_at)

    const firstTime = Number.isNaN(firstActivity) ? 0 : firstActivity
    const secondTime = Number.isNaN(secondActivity) ? 0 : secondActivity

    return secondTime - firstTime || second.id - first.id
  })
}
