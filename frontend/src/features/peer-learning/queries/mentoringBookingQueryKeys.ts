import type { MentorBookingFilters } from '../interfaces/mentoringBooking.interface'

export const mentoringBookingQueryKeys = {
  all: ['mentoring-bookings'] as const,
  learner: () => [...mentoringBookingQueryKeys.all, 'learner'] as const,
  mentor: (filters?: MentorBookingFilters) => filters
    ? [...mentoringBookingQueryKeys.all, 'mentor', filters] as const
    : [...mentoringBookingQueryKeys.all, 'mentor'] as const,
  detail: (bookingId: number | null) =>
    [...mentoringBookingQueryKeys.all, 'detail', bookingId] as const,
  availableMatches: (mentorPostId: number | null) =>
    [...mentoringBookingQueryKeys.all, 'available-matches', mentorPostId] as const,
  learnerMatches: () => [...mentoringBookingQueryKeys.all, 'learner-matches'] as const,
  mentorAcceptedMatches: () =>
    [...mentoringBookingQueryKeys.all, 'mentor-accepted-matches'] as const,
}
