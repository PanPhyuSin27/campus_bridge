import { computed, toValue, type MaybeRefOrGetter } from 'vue'
import { useQuery, useMutation, useQueryClient } from '@tanstack/vue-query'
import {
  proposeMentoringSession,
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
} from '../api/mentoringBooking.api'
import { mentoringBookingQueryKeys } from './mentoringBookingQueryKeys'
import { peerLearningQueryKeys } from './peerLearningQueryKeys'
import { getPeerLearningApiErrorMessage } from '../utils/apiErrorMessage'
import { useToast } from '@/composables/useToast'
import type { QueryClient } from '@tanstack/vue-query'
import type {
  LearnerBookingFilters,
  MentorBookingFilters,
} from '../interfaces/mentoringBooking.interface'

/**
 * Every booking mutation changes both sides: the learner's and mentor's
 * booking lists, both match surfaces, booking details and the scheduling
 * candidates. Invalidating the whole booking namespace plus the match surfaces
 * keeps all of them consistent without per-hook guesswork.
 */
async function invalidateBookingSurfaces(queryClient: QueryClient): Promise<void> {
  await Promise.all([
    queryClient.invalidateQueries({ queryKey: mentoringBookingQueryKeys.all }),
    queryClient.invalidateQueries({ queryKey: peerLearningQueryKeys.feed() }),
  ])
}

export function useLearnerBookings(
  filters: MaybeRefOrGetter<LearnerBookingFilters> = {},
) {
  const currentFilters = computed(() => ({ ...toValue(filters) }))

  return useQuery({
    queryKey: computed(() => mentoringBookingQueryKeys.learner(currentFilters.value)),
    queryFn: () => fetchLearnerBookings(currentFilters.value),
  })
}

export function useMentorBookings(
  filters: MaybeRefOrGetter<MentorBookingFilters> = {},
) {
  const currentFilters = computed(() => ({ ...toValue(filters) }))

  return useQuery({
    queryKey: computed(() => mentoringBookingQueryKeys.mentor(currentFilters.value)),
    queryFn: () => fetchMentorBookings(currentFilters.value),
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
  })
}

export function useLearnerMatches() {
  return useQuery({
    queryKey: mentoringBookingQueryKeys.learnerMatches(),
    queryFn: fetchLearnerMatches,
  })
}

export function useMentorAcceptedMatches() {
  return useQuery({
    queryKey: mentoringBookingQueryKeys.mentorAcceptedMatches(),
    queryFn: fetchMentorAcceptedMatches,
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
    onSuccess: async () => {
      await invalidateBookingSurfaces(queryClient)
      await queryClient.invalidateQueries({ queryKey: peerLearningQueryKeys.requestLists() })
      toast.success('Session proposed successfully!')
    },
    onError: (error: Error) => {
      toast.error(getPeerLearningApiErrorMessage(error, 'propose the session'))
    },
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
