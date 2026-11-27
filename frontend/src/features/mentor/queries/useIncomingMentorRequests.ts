import { useMutation, useQuery, useQueryClient } from '@tanstack/vue-query'
import { fetchIncomingMentorRequests, respondToMentorRequest } from '../api/mentorRequests.api'

const incomingRequestsKey = ['mentor', 'incoming-requests'] as const

export function useIncomingMentorRequests() {
  return useQuery({
    queryKey: incomingRequestsKey,
    queryFn: fetchIncomingMentorRequests,
  })
}

export function useRespondToMentorRequest() {
  const queryClient = useQueryClient()

  return useMutation({
    mutationFn: ({ matchId, decision }: { matchId: number; decision: 'accept' | 'reject' }) =>
      respondToMentorRequest(matchId, decision),
    onSuccess: async () => {
      await queryClient.invalidateQueries({ queryKey: incomingRequestsKey })
    },
  })
}
