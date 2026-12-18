import { computed, toValue, type MaybeRefOrGetter } from 'vue'
import { useQuery, useMutation, useQueryClient } from '@tanstack/vue-query'
import {
  proposeMentoringSession,
  reviewMentoringSession,
  fetchLearnerBookings,
  fetchMentorBookings,
  fetchBookingDetails,
  confirmBooking,
  rejectBooking,
  cancelBooking,
  completeBooking,
  fetchAvailableMatches,
  fetchLearnerMatches,
  fetchMentorAcceptedMatches,
  confirmArrangement,
  cancelLearnerMatch,
  cancelMentorAcceptance,
} from '../api/mentoringBooking.api'
import { mentoringBookingQueryKeys } from './mentoringBookingQueryKeys'
import { peerLearningQueryKeys } from './peerLearningQueryKeys'
import { mentorQueryKeys } from '@/features/mentor/queries/mentorQueryKeys'
import { mentorDiscoveryQueryKeys } from '@/features/mentor-discovery/queries/mentorDiscoveryQueryKeys'
import { getPeerLearningApiErrorMessage } from '../utils/apiErrorMessage'
import { useToast } from '@/composables/useToast'
import type { QueryClient } from '@tanstack/vue-query'
import type {
  LearnerBookingFilters,
  LearnerMatchFilters,
  MentorBookingFilters,
} from '../interfaces/mentoringBooking.interface'

/**
 * Every booking mutation changes both sides: the learner's and mentor's
 * booking lists, both match surfaces, booking details and the scheduling
 * candidates. Invalidating the whole booking namespace plus the match surfaces
 * keeps all of them consistent without per-hook guesswork.
 */
async function invalidateBookingSurfaces(queryClient: QueryClient): Promise<void> {
  // Every booking mutation changes both sides and the post's capacity, so the
  // mentor post list, discovery surfaces and recommendations are refreshed too.
  await Promise.all([
    queryClient.invalidateQueries({ queryKey: mentoringBookingQueryKeys.all }),
    queryClient.invalidateQueries({ queryKey: peerLearningQueryKeys.feed() }),
    queryClient.invalidateQueries({ queryKey: peerLearningQueryKeys.requestLists() }),
    queryClient.invalidateQueries({ queryKey: mentorQueryKeys.posts() }),
    queryClient.invalidateQueries({ queryKey: mentorQueryKeys.profile() }),
    queryClient.invalidateQueries({ queryKey: mentorDiscoveryQueryKeys.all }),
  ])
}

/**
 * Lightweight refresh for pages that show live Peer Learning state.
 *
 * Status also changes server-side (the scheduler completes elapsed sessions,
 * and the other party may act in their own session), so a periodic refetch is
 * the only reliable way for a second browser to converge. Vue Query still
 * applies normal focus and reconnect refetching on top of this.
 */
const LIVE_REFRESH_INTERVAL_MS = 30_000

function liveRefreshOptions(enabled: boolean) {
  return {
    refetchInterval: enabled ? LIVE_REFRESH_INTERVAL_MS : (false as const),
    // Only poll while the page is actually visible.
    refetchIntervalInBackground: false,
  }
}

/**
 * Filters and foreground polling are independent concerns, so the booking
 * lists accept BOTH: the teammate's search/filter parameters drive the query
 * key and the request, while `live` keeps the periodic refresh that lets a
 * second browser converge on server-side status changes.
 */
export function useLearnerBookings(
  filters: MaybeRefOrGetter<LearnerBookingFilters> = {},
  options: { live?: boolean } = {},
) {
  const currentFilters = computed(() => ({ ...toValue(filters) }))

  return useQuery({
    queryKey: computed(() => mentoringBookingQueryKeys.learner(currentFilters.value)),
    queryFn: () => fetchLearnerBookings(currentFilters.value),
    ...liveRefreshOptions(options.live ?? true),
  })
}

export function useMentorBookings(
  filters: MaybeRefOrGetter<MentorBookingFilters> = {},
  options: { live?: boolean; enabled?: MaybeRefOrGetter<boolean> } = {},
) {
  const currentFilters = computed(() => ({ ...toValue(filters) }))

  return useQuery({
    queryKey: computed(() => mentoringBookingQueryKeys.mentor(currentFilters.value)),
    queryFn: () => fetchMentorBookings(currentFilters.value),
    enabled: computed(() => toValue(options.enabled ?? true)),
    ...liveRefreshOptions(options.live ?? true),
  })
}

export function useBookingDetails(
  bookingId: MaybeRefOrGetter<number | null>,
) {
  const id = computed(() => toValue(bookingId))

  return useQuery({
    queryKey: computed(() => mentoringBookingQueryKeys.detail(id.value)),
    queryFn: () => fetchBookingDetails(id.value as number),
    enabled: computed(() => id.value !== null),
  })
}

export function useAvailableMatches(
  mentorPostId: MaybeRefOrGetter<number | null>,
) {
  const id = computed(() => toValue(mentorPostId))

  return useQuery({
    queryKey: computed(() => mentoringBookingQueryKeys.availableMatches(id.value)),
    queryFn: () => fetchAvailableMatches(id.value as number),
    enabled: computed(() => id.value !== null),
    // The scheduling dialog stays open while the mentor picks learners, so the
    // candidate list must keep converging with server-side changes made in
    // another session.
    refetchInterval: 30_000,
    refetchIntervalInBackground: false,
  })
}

export function useLearnerMatches(
  filters: MaybeRefOrGetter<LearnerMatchFilters> = {},
  options: { live?: boolean } = {},
) {
  const currentFilters = computed(() => ({ ...toValue(filters) }))

  return useQuery({
    queryKey: computed(() => mentoringBookingQueryKeys.learnerMatches(currentFilters.value)),
    queryFn: () => fetchLearnerMatches(currentFilters.value),
    ...liveRefreshOptions(options.live ?? true),
  })
}

export function useMentorAcceptedMatches(options: { live?: boolean } = {}) {
  return useQuery({
    queryKey: mentoringBookingQueryKeys.mentorAcceptedMatches(),
    queryFn: fetchMentorAcceptedMatches,
    ...liveRefreshOptions(options.live ?? true),
  })
}

export function useConfirmArrangement() {
  const queryClient = useQueryClient()
  const toast = useToast()

  return useMutation({
    mutationFn: ({ matchId, version }: { matchId: number; version: number }) =>
      confirmArrangement(matchId, version),
    onSuccess: async () => {
      // Confirming changes scheduling eligibility and the mentor's view too.
      await invalidateBookingSurfaces(queryClient)
      toast.success('Updated arrangements confirmed.')
    },
    onError: (error: Error) => {
      toast.error(getPeerLearningApiErrorMessage(error, 'confirm the updated arrangements'))
    },
  })
}

/**
 * Withdraws a pending or accepted mentor request. The backend also ends any
 * active booking on that match, so every booking surface is refreshed.
 */
export function useCancelLearnerMatch() {
  const queryClient = useQueryClient()
  const toast = useToast()

  return useMutation({
    mutationFn: (matchId: number) => cancelLearnerMatch(matchId),
    onSuccess: async () => {
      await invalidateBookingSurfaces(queryClient)
      await queryClient.invalidateQueries({ queryKey: peerLearningQueryKeys.requestLists() })
      toast.success('Mentor request cancelled.')
    },
    onError: (error: Error) => {
      toast.error(getPeerLearningApiErrorMessage(error, 'cancel the mentor request'))
    },
  })
}

export function useCancelMentorAcceptance() {
  const queryClient = useQueryClient()
  const toast = useToast()

  return useMutation({
    mutationFn: (matchId: number) => cancelMentorAcceptance(matchId),
    onSuccess: async () => {
      await invalidateBookingSurfaces(queryClient)
      toast.success('Acceptance cancelled.')
    },
    onError: (error: Error) => {
      toast.error(getPeerLearningApiErrorMessage(error, 'cancel this learner acceptance'))
    },
  })
}

export function useProposeMentoringSession() {
  const queryClient = useQueryClient()
  const toast = useToast()

  return useMutation({
    mutationFn: ({
      matchId,
      payload,
    }: {
      matchId: number
      payload: Parameters<typeof proposeMentoringSession>[1]
    }) => proposeMentoringSession(matchId, payload),
    onSuccess: async (bookings) => {
      await invalidateBookingSurfaces(queryClient)
      await queryClient.invalidateQueries({ queryKey: peerLearningQueryKeys.requestLists() })
      if (bookings.length > 1) {
        const joined = bookings.filter((booking) => booking.status === 'pending').length
        const rejected = bookings.filter((booking) => booking.status === 'rejected').length
        if (joined === 0) {
          toast.error(`No learners joined the group session. ${rejected} learners were rejected due to scheduling conflicts.`)
        } else {
          toast.success(`Group session scheduled. ${joined} learners joined and ${rejected} learners were rejected due to scheduling conflicts.`)
        }
      } else {
        toast.success('Session proposed successfully!')
      }
    },
    onError: (error: Error) => {
      const responseCode = (error as { response?: { data?: { code?: string } } })
        ?.response?.data?.code
      if ([
        'learner_booking_conflict',
        'mentor_booking_conflict',
        'conflict_review_required',
        'conflict_review_changed',
      ].includes(responseCode ?? '')) return
      toast.error(getPeerLearningApiErrorMessage(error, 'propose the session'))
    },
  })
}

export function useReviewMentoringSession() {
  return useMutation({
    mutationFn: ({
      matchId,
      payload,
    }: {
      matchId: number
      payload: Parameters<typeof reviewMentoringSession>[1]
    }) => reviewMentoringSession(matchId, payload),
  })
}

export function useConfirmBooking() {
  const queryClient = useQueryClient()
  const toast = useToast()

  return useMutation({
    mutationFn: (bookingId: number) => confirmBooking(bookingId),
    onSuccess: async () => {
      await invalidateBookingSurfaces(queryClient)
      toast.success('Booking confirmed!')
    },
    onError: (error: Error) => {
      toast.error(getPeerLearningApiErrorMessage(error, 'confirm the booking'))
    },
  })
}

export function useRejectBooking() {
  const queryClient = useQueryClient()
  const toast = useToast()

  return useMutation({
    mutationFn: (bookingId: number) => rejectBooking(bookingId),
    onSuccess: async () => {
      await invalidateBookingSurfaces(queryClient)
      toast.success('Booking declined.')
    },
    onError: (error: Error) => {
      toast.error(getPeerLearningApiErrorMessage(error, 'decline the booking'))
    },
  })
}

export function useCancelBooking() {
  const queryClient = useQueryClient()
  const toast = useToast()

  return useMutation({
    mutationFn: (bookingId: number) => cancelBooking(bookingId),
    onSuccess: async () => {
      await invalidateBookingSurfaces(queryClient)
      toast.success('Booking cancelled.')
    },
    onError: (error: Error) => {
      toast.error(getPeerLearningApiErrorMessage(error, 'cancel the booking'))
    },
  })
}

export function useCompleteBooking() {
  const queryClient = useQueryClient()
  const toast = useToast()

  return useMutation({
    mutationFn: (bookingId: number) => completeBooking(bookingId),
    onSuccess: async () => {
      await invalidateBookingSurfaces(queryClient)
      // Completing also closes the match, so the learner's request list changes.
      await queryClient.invalidateQueries({ queryKey: peerLearningQueryKeys.requestLists() })
      toast.success('Booking marked as completed.')
    },
    onError: (error: Error) => {
      toast.error(getPeerLearningApiErrorMessage(error, 'complete the booking'))
    },
  })
}
