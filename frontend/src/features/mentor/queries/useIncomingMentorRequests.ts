import { useMutation, useQuery, useQueryClient } from '@tanstack/vue-query'
import { fetchIncomingMentorRequests, respondToMentorRequest } from '../api/mentorRequests.api'
import { mentoringBookingQueryKeys } from '@/features/peer-learning/queries/mentoringBookingQueryKeys'
import { peerLearningQueryKeys } from '@/features/peer-learning/queries/peerLearningQueryKeys'
import { mentorDiscoveryQueryKeys } from '@/features/mentor-discovery/queries/mentorDiscoveryQueryKeys'

const incomingRequestsKey = ['mentor', 'incoming-requests'] as const

export function useIncomingMentorRequests() {
  return useQuery({
    queryKey: incomingRequestsKey,
    queryFn: fetchIncomingMentorRequests,
    // New learner requests arrive while the mentor keeps this tab open.
    refetchInterval: 30_000,
    refetchIntervalInBackground: false,
  })
}

/**
 * Accepting or rejecting changes several surfaces at once: the incoming list,
 * the mentor's Accepted Learners, the learner's Matched Mentors, both booking
 * lists and the learner's learning request status. Every one of them is
 * invalidated so no view keeps showing the pre-decision state.
 */
export function useRespondToMentorRequest() {
  const queryClient = useQueryClient()

  return useMutation({
    mutationFn: ({ matchId, decision }: { matchId: number; decision: 'accept' | 'reject' }) =>
      respondToMentorRequest(matchId, decision),
    onSuccess: async (_, { decision }) => {
      await Promise.all([
        queryClient.invalidateQueries({ queryKey: incomingRequestsKey }),
        queryClient.invalidateQueries({
          queryKey: mentoringBookingQueryKeys.mentorAcceptedMatches(),
        }),
        queryClient.invalidateQueries({ queryKey: mentoringBookingQueryKeys.learnerMatches() }),
        queryClient.invalidateQueries({ queryKey: mentoringBookingQueryKeys.mentor() }),
        queryClient.invalidateQueries({ queryKey: mentoringBookingQueryKeys.learner() }),
        queryClient.invalidateQueries({ queryKey: peerLearningQueryKeys.requestLists() }),
        queryClient.invalidateQueries({ queryKey: peerLearningQueryKeys.feed() }),
        decision === 'accept'
          ? queryClient.invalidateQueries({ queryKey: mentorDiscoveryQueryKeys.all })
          : undefined,
      ])
    },
  })
}
