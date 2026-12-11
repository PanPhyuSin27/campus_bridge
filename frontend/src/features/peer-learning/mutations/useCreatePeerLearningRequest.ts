import { useMutation, useQueryClient } from '@tanstack/vue-query'
import { createPeerLearningRequest } from '../api/peerLearningRequest.api'
import { peerLearningQueryKeys } from '../queries/peerLearningQueryKeys'

export function useCreatePeerLearningRequest() {
  const queryClient = useQueryClient()

  return useMutation({
    mutationFn: createPeerLearningRequest,
    onSuccess: async () => {
      await Promise.all([
        queryClient.invalidateQueries({
          queryKey: peerLearningQueryKeys.requests(),
        }),
        queryClient.invalidateQueries({
          queryKey: peerLearningQueryKeys.feed(),
        }),
      ])
    },
  })
}
