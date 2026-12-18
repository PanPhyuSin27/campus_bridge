import { queryOptions, useMutation, useQuery, useQueryClient, type QueryClient } from '@tanstack/vue-query'
import { computed, toValue, type MaybeRefOrGetter, type Ref } from 'vue'
import { authSession, isAuthSessionCurrent } from '@/modules/auth/authToken'
import { useToast } from '@/composables/useToast'
import { mentorDiscoveryQueryKeys } from '@/features/mentor-discovery/queries/mentorDiscoveryQueryKeys'
import { peerLearningQueryKeys } from '@/features/peer-learning/queries/peerLearningQueryKeys'
import {
  createMentorPost,
  createMentorProfile,
  deactivateMentorProfile,
  deleteMentorPost,
  fetchActiveCampusLocations,
  fetchMentorPost,
  fetchMentorPosts,
  fetchMentorProfile,
  reactivateMentorProfile,
  transitionMentorPost,
  updateMentorPost,
  updateMentorProfile,
} from '../api/mentor.api'
import type {
  MentorPostFilters,
  MentorPostPayload,
  MentorProfile,
  MentorProfilePayload,
} from '../interfaces/mentor.interface'
import { mentorQueryKeys } from './mentorQueryKeys'
import { invalidateMentorPostLifecycleSurfaces } from '../utils/mentorPostLifecycle'

export function mentorProfileQueryOptions(sessionVersion: number) {
  return queryOptions({
    queryKey: [...mentorQueryKeys.profile(), sessionVersion] as const,
    queryFn: ({ signal }) => fetchMentorProfile(signal),
    refetchOnWindowFocus: 'always',
    retry: false,
    retryOnMount: false,
  })
}

export function useMentorProfile(enabled: MaybeRefOrGetter<boolean> = true) {
  return useQuery(computed(() => ({
    ...mentorProfileQueryOptions(authSession.value.version),
    enabled: authSession.value.authenticated && toValue(enabled),
  })))
}

async function updateMentorProfileCache(
  queryClient: QueryClient,
  profile: MentorProfile,
  sessionVersion: number | undefined,
) {
  if (sessionVersion === undefined || !isAuthSessionCurrent(sessionVersion)) return
  const { queryKey } = mentorProfileQueryOptions(sessionVersion)
  await queryClient.cancelQueries({ queryKey, exact: true })
  if (!isAuthSessionCurrent(sessionVersion)) return

  queryClient.setQueryData(queryKey, profile)
  if (!profile.is_active) {
    queryClient.removeQueries({ queryKey: peerLearningQueryKeys.feed(sessionVersion) })
  }
  return true
}

export function useMentorPosts(
  enabled: Ref<boolean>,
  filters: MaybeRefOrGetter<MentorPostFilters> = {},
) {
  const currentFilters = computed(() => ({ ...toValue(filters) }))

  return useQuery({
    queryKey: computed(() => mentorQueryKeys.posts(currentFilters.value)),
    queryFn: () => fetchMentorPosts(currentFilters.value),
    enabled,
  })
}

export function useMentorPost(id: Ref<number | null>) {
  return useQuery({
    queryKey: computed(() => id.value === null
      ? [...mentorQueryKeys.posts(), 'detail', null]
      : mentorQueryKeys.post(id.value)),
    queryFn: () => {
      if (id.value === null) {
        throw new Error('A mentor post ID is required to load post details.')
      }

      return fetchMentorPost(id.value)
    },
    enabled: computed(() => id.value !== null),
  })
}

export function useCampusLocations() {
  return useQuery({
    queryKey: mentorQueryKeys.campusLocations(),
    queryFn: fetchActiveCampusLocations,
  })
}

export function useSaveMentorProfile() {
  const queryClient = useQueryClient()
  return useMutation({
    mutationFn: ({ id, payload }: { id?: number; payload: MentorProfilePayload }) =>
      id ? updateMentorProfile(payload) : createMentorProfile(payload),
    onMutate: () => authSession.value.version,
    onSuccess: (profile, _, sessionVersion) =>
      updateMentorProfileCache(queryClient, profile, sessionVersion),
  })
}

export function useMentorProfileStatus() {
  const queryClient = useQueryClient()
  return useMutation({
    mutationFn: (active: boolean) =>
      active ? reactivateMentorProfile() : deactivateMentorProfile(),
    onMutate: () => authSession.value.version,
    onSuccess: async (profile, _, sessionVersion) => {
      if (!await updateMentorProfileCache(queryClient, profile, sessionVersion)) return
      await Promise.all([
        queryClient.invalidateQueries({ queryKey: mentorQueryKeys.posts() }),
        queryClient.invalidateQueries({ queryKey: mentorDiscoveryQueryKeys.all }),
      ])
    },
  })
}

export function useSaveMentorPost() {
  const queryClient = useQueryClient()
  return useMutation({
    mutationFn: ({
      id,
      payload,
    }: {
      id?: number
      payload: MentorPostPayload | Partial<MentorPostPayload>
    }) => id ? updateMentorPost(id, payload) : createMentorPost(payload as MentorPostPayload),
    onSuccess: async (post) => {
      await Promise.all([
        queryClient.invalidateQueries({ queryKey: mentorQueryKeys.posts() }),
        post.status === 'published'
          ? queryClient.invalidateQueries({ queryKey: mentorDiscoveryQueryKeys.all })
          : undefined,
      ])
    },
  })
}

export function useTransitionMentorPost() {
  const queryClient = useQueryClient()
  return useMutation({
    mutationFn: ({
      id,
      action,
    }: {
      id: number
      action: 'publish' | 'pause' | 'resume' | 'archive'
    }) => transitionMentorPost(id, action),
    onSuccess: async (_data, variables) => {
      // Pause / resume / archive change discovery, recommendations, inbound
      // requests, accepted learners and the learner-facing match and feed
      // surfaces. Publishing adds the post to discovery and recommendations.
      if (variables.action === 'publish') {
        await Promise.all([
          queryClient.invalidateQueries({ queryKey: mentorQueryKeys.posts() }),
          queryClient.invalidateQueries({ queryKey: mentorDiscoveryQueryKeys.all }),
        ])
        return
      }

      await invalidateMentorPostLifecycleSurfaces(queryClient)
    },
  })
}

export function useDeleteMentorPost() {
  const queryClient = useQueryClient()
  const toast = useToast()

  return useMutation({
    mutationFn: (id: number) => deleteMentorPost(id),
    onSuccess: async () => {
      await queryClient.invalidateQueries({ queryKey: mentorQueryKeys.posts() })
      toast.success('Mentor post deleted.')
    },
    onError: (error: Error) => {
      toast.error(error.message || 'Unable to delete this mentor post.')
    },
  })
}
