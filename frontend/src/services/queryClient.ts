import { QueryClient } from '@tanstack/vue-query'
import { CanceledError } from 'axios'
import { watch } from 'vue'
import { authSession, isAuthSessionCurrent } from '@/modules/auth/authToken'
import { mentorQueryKeys } from '@/features/mentor/queries/mentorQueryKeys'
import { peerLearningQueryKeys } from '@/features/peer-learning/queries/peerLearningQueryKeys'

type ClientMutationOptions = NonNullable<Parameters<QueryClient['defaultMutationOptions']>[0]>

class SessionQueryClient extends QueryClient {
  private readonly sessionVersion = authSession.value.version
  private readonly guardedOptions = new WeakSet<ClientMutationOptions>()

  override defaultMutationOptions<T extends ClientMutationOptions>(options?: T): T {
    const defaults = super.defaultMutationOptions(options)
    if (this.guardedOptions.has(defaults)) return defaults

    const isCurrent = () => isAuthSessionCurrent(this.sessionVersion)
    const assertCurrent = () => {
      if (!isCurrent()) throw new CanceledError('The authentication session changed')
    }
    const { mutationFn, retry } = defaults
    const guarded: ClientMutationOptions = {
      ...defaults,
      async onMutate(...args) {
        assertCurrent()
        const context = await defaults.onMutate?.(...args)
        assertCurrent()
        return context
      },
      mutationFn: mutationFn && ((...args) => {
        // The observer belongs to the session that invoked the mutation. Check
        // again here because preparation, queueing or a retry can delay dispatch.
        assertCurrent()
        return mutationFn(...args)
      }),
      retry(failureCount, error) {
        if (!isCurrent()) return false
        if (typeof retry === 'function') return retry(failureCount, error)
        return typeof retry === 'number' ? failureCount < retry : retry === true
      },
      onSuccess(...args) {
        assertCurrent()
        return defaults.onSuccess?.(...args)
      },
      onError(...args) {
        if (isCurrent()) return defaults.onError?.(...args)
      },
      onSettled(...args) {
        if (isCurrent()) return defaults.onSettled?.(...args)
      },
    }
    this.guardedOptions.add(guarded)
    return guarded as T
  }
}

function createQueryClient(): QueryClient {
  return new SessionQueryClient({
    defaultOptions: {
      queries: {
        staleTime: 30_000,
        retry: 1,
      },
    },
  })
}

// These endpoints return the same campus catalog data for every active account.
const sharedCatalogs = [mentorQueryKeys.campusLocations(), peerLearningQueryKeys.subjectOfferings()]

export let queryClient = createQueryClient()

watch(authSession, () => {
  const previous = queryClient
  queryClient = createQueryClient()

  for (const key of sharedCatalogs) {
    const state = previous.getQueryState(key)
    if (state?.status === 'success' && !state.isInvalidated) {
      queryClient.setQueryData(key, state.data, { updatedAt: state.dataUpdatedAt })
    }
  }

  previous.clear()
}, { flush: 'sync' })
