import type {
  LearnerBookingFilters,
  LearnerMatchFilters,
  MentorBookingFilters,
} from '../interfaces/mentoringBooking.interface'

export const mentoringBookingQueryKeys = {
  all: ['mentoring-bookings'] as const,
  learner: (filters?: LearnerBookingFilters) => filters
    ? [...mentoringBookingQueryKeys.all, 'learner', filters] as const
    : [...mentoringBookingQueryKeys.all, 'learner'] as const,
  mentor: (filters?: MentorBookingFilters) => filters
    ? [...mentoringBookingQueryKeys.all, 'mentor', filters] as const
    : [...mentoringBookingQueryKeys.all, 'mentor'] as const,
  detail: (bookingId: number | null) =>
    [...mentoringBookingQueryKeys.all, 'detail', bookingId] as const,
  availableMatches: (mentorPostId: number | null) =>
    [...mentoringBookingQueryKeys.all, 'available-matches', mentorPostId] as const,
  learnerMatches: (filters?: LearnerMatchFilters) => filters
    ? [...mentoringBookingQueryKeys.all, 'learner-matches', filters] as const
    : [...mentoringBookingQueryKeys.all, 'learner-matches'] as const,
  mentorAcceptedMatches: () =>
    [...mentoringBookingQueryKeys.all, 'mentor-accepted-matches'] as const,
}
