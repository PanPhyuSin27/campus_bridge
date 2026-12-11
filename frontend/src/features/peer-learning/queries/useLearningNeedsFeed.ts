import { computed, toValue, type MaybeRefOrGetter } from 'vue'
import { useQuery } from '@tanstack/vue-query'
import axios from 'axios'
import { authSession } from '@/modules/auth/authToken'
import { fetchLearningNeedsFeed } from '../api/peerLearningRequest.api'
import type { LearningNeedsFeedFilters } from '../interfaces/peerLearningRequest.interface'
import { peerLearningQueryKeys } from './peerLearningQueryKeys'

export function useLearningNeedsFeed(
  filters: MaybeRefOrGetter<LearningNeedsFeedFilters>,
  enabled: MaybeRefOrGetter<boolean>,
) {
  return useQuery({
    queryKey: computed(() => peerLearningQueryKeys.feedList(authSession.value.version, toValue(filters))),
    queryFn: ({ queryKey: [, , , , queryFilters], signal }) => fetchLearningNeedsFeed(queryFilters, signal),
    enabled: computed(() => authSession.value.authenticated && toValue(enabled)),
    retry: (failures, error) => failures < 1
      && !(axios.isAxiosError(error) && [401, 403].includes(error.response?.status ?? 0)),
  })
}
