import type { MentoringBooking } from '../interfaces/mentoringBooking.interface'

/**
 * A card is either one booking or one genuine group session.
 *
 * `participants` holds only the learners currently taking part. A learner's
 * earlier declined/cancelled attempt at the very same session is returned as its
 * own `individual` card instead, so the history stays visible without appearing
 * twice inside the group.
 */
type MentorBookingCard =
  | { kind: 'individual'; key: string; booking: MentoringBooking }
  | { kind: 'group'; key: string; booking: MentoringBooking; participants: MentoringBooking[]; learnerCount: number }

/** Statuses that are closed history, and can be superseded by a newer attempt. */
const TERMINAL_STATUSES = new Set(['rejected', 'cancelled', 'completed'])

function sessionKey(booking: MentoringBooking): string | null {
  const postId = booking.mentor_post?.id
  const start = Date.parse(booking.scheduled_at)

  if (postId == null || !Number.isFinite(start)) return null

  // Match the mentor calendar exception in MentoringBookingRepository.
  return JSON.stringify([postId, start, booking.duration_minutes, booking.mode, booking.location_or_link])
}

/**
 * Identity of a session for supersession purposes.
 *
 * It must not include `location_or_link`: the API hides private details from a
 * learner whose booking is not confirmed, so a rejected attempt always reports
 * `null` there. Comparing on the link would make a declined row look like a
 * different session and keep it inside the group. Leaving it out can at worst
 * treat two sessions that differ only by link as the same learner's history,
 * which is exactly the case the mentor calendar also treats as one session.
 */
function learnerSessionKey(booking: MentoringBooking): string | null {
  const postId = booking.mentor_post?.id
  const start = Date.parse(booking.scheduled_at)

  if (postId == null || !Number.isFinite(start) || !booking.learner) return null

  return JSON.stringify([postId, start, booking.duration_minutes, booking.mode, booking.learner.id])
}

/** Newest first: `created_at`, then `id` as a stable tie-breaker. */
function isNewer(candidate: MentoringBooking, than: MentoringBooking): boolean {
  const candidateAt = Date.parse(candidate.created_at)
  const thanAt = Date.parse(than.created_at)

  if (Number.isFinite(candidateAt) && Number.isFinite(thanAt) && candidateAt !== thanAt) {
    return candidateAt > thanAt
  }

  return candidate.id > than.id
}

/**
 * Bookings that a newer attempt has replaced for the same learner on the same
 * genuine session. Only closed rows can be superseded, and only by a newer row
 * for that exact learner — never by another learner, and never by name.
 *
 * Two live rows for one learner are both kept: that is a duplicate-active-booking
 * bug and hiding it would make the bug invisible.
 */
function supersededBookingIds(bookings: MentoringBooking[]): Set<number> {
  const newest = new Map<string, MentoringBooking>()

  for (const booking of bookings) {
    const key = learnerSessionKey(booking)
    if (key === null) continue

    const current = newest.get(key)

    if (current === undefined || isNewer(booking, current)) {
      newest.set(key, booking)
    }
  }

  const superseded = new Set<number>()

  for (const booking of bookings) {
    const key = learnerSessionKey(booking)
    if (key === null) continue

    const current = newest.get(key)
    if (current === undefined || current.id === booking.id) continue

    // A live row is always current. An older closed row that a newer attempt
    // (live or closed) replaced is history and belongs outside the group.
    if (TERMINAL_STATUSES.has(booking.status) && isNewer(current, booking)) {
      superseded.add(booking.id)
    }
  }

  return superseded
}

export function getSupersededBookingIds(bookings: MentoringBooking[]): Set<number> {
  return supersededBookingIds(bookings)
}

export function groupMentorBookings(
  bookings: MentoringBooking[],
  otherKnownBookings: MentoringBooking[] = [],
): MentorBookingCard[] {
  const knownLearners = new Map<string, Set<number>>()
  for (const booking of [...bookings, ...otherKnownBookings]) {
    const key = sessionKey(booking)
    if (key === null || !booking.learner) continue
    const learners = knownLearners.get(key) ?? new Set<number>()
    learners.add(booking.learner.id)
    knownLearners.set(key, learners)
  }

  const superseded = supersededBookingIds([...bookings, ...otherKnownBookings])

  const cards = new Map<string, MentorBookingCard>()
  for (const booking of bookings) {
    const key = sessionKey(booking)
    const isIndividual =
      key === null
      || !booking.learner
      || superseded.has(booking.id)
      || (knownLearners.get(key)?.size ?? 0) < 2

    if (isIndividual) {
      const individualKey = `booking:${booking.id}`
      cards.set(individualKey, { kind: 'individual', key: individualKey, booking })
      continue
    }

    const existing = cards.get(key)
    if (existing?.kind === 'group') {
      existing.participants.push(booking)
    } else {
      cards.set(key, { kind: 'group', key, booking, participants: [booking], learnerCount: 0 })
    }
  }

  return Array.from(cards.values(), (card) => {
    if (card.kind === 'individual') return card
    // Distinct learners only: one learner's closed attempt never inflates the
    // head count, even when it is shown alongside their current participation.
    const learners = new Set(card.participants.flatMap(({ learner }) => learner ? [learner.id] : []))
    return { ...card, learnerCount: learners.size }
  })
}

export type { MentorBookingCard }
