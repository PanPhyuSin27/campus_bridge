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
} from '../api/mentoringBooking.api'
import { mentoringBookingQueryKeys } from './mentoringBookingQueryKeys'
import { peerLearningQueryKeys } from './peerLearningQueryKeys'
import { useToast } from '@/composables/useToast'

export function useLearnerBookings() {
  return useQuery({
    queryKey: mentoringBookingQueryKeys.learner(),
    queryFn: fetchLearnerBookings,
  })
}

export function useMentorBookings() {
  return useQuery({
    queryKey: mentoringBookingQueryKeys.mentor(),
    queryFn: fetchMentorBookings,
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
      await queryClient.invalidateQueries({
        queryKey: mentoringBookingQueryKeys.mentor(),
      })
      await queryClient.invalidateQueries({
        queryKey: peerLearningQueryKeys.requestLists(),
      })
      toast.success('Session proposed successfully!')
    },
    onError: (error: Error) => {
      toast.error(error.message || 'Failed to propose session.')
    },
  })
}

export function useConfirmBooking() {
  const queryClient = useQueryClient()
  const toast = useToast()

  return useMutation({
    mutationFn: (bookingId: number) => confirmBooking(bookingId),
    onSuccess: async () => {
      await queryClient.invalidateQueries({
        queryKey: mentoringBookingQueryKeys.learner(),
      })
      await queryClient.invalidateQueries({
        queryKey: mentoringBookingQueryKeys.mentor(),
      })
      toast.success('Booking confirmed!')
    },
    onError: (error: Error) => {
      toast.error(error.message || 'Failed to confirm booking.')
    },
  })
}

export function useRejectBooking() {
  const queryClient = useQueryClient()
  const toast = useToast()

  return useMutation({
    mutationFn: (bookingId: number) => rejectBooking(bookingId),
    onSuccess: async () => {
      await queryClient.invalidateQueries({
        queryKey: mentoringBookingQueryKeys.learner(),
      })
      await queryClient.invalidateQueries({
        queryKey: mentoringBookingQueryKeys.mentor(),
      })
      toast.success('Booking declined.')
    },
    onError: (error: Error) => {
      toast.error(error.message || 'Failed to decline booking.')
    },
  })
}

export function useCancelBooking() {
  const queryClient = useQueryClient()
  const toast = useToast()

  return useMutation({
    mutationFn: (bookingId: number) => cancelBooking(bookingId),
    onSuccess: async () => {
      await queryClient.invalidateQueries({
        queryKey: mentoringBookingQueryKeys.learner(),
      })
      await queryClient.invalidateQueries({
        queryKey: mentoringBookingQueryKeys.mentor(),
      })
      toast.success('Booking cancelled.')
    },
    onError: (error: Error) => {
      toast.error(error.message || 'Failed to cancel booking.')
    },
  })
}

export function useCompleteBooking() {
  const queryClient = useQueryClient()
  const toast = useToast()

  return useMutation({
    mutationFn: (bookingId: number) => completeBooking(bookingId),
    onSuccess: async () => {
      await queryClient.invalidateQueries({
        queryKey: mentoringBookingQueryKeys.mentor(),
      })
      await queryClient.invalidateQueries({
        queryKey: peerLearningQueryKeys.requestLists(),
      })
      toast.success('Booking marked as completed.')
    },
    onError: (error: Error) => {
      toast.error(error.message || 'Failed to complete booking.')
    },
  })
}