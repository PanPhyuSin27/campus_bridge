import { useMutation, useQuery, useQueryClient } from '@tanstack/vue-query'
import { computed, toValue, type MaybeRefOrGetter, type Ref } from 'vue'
import {
  createMentorPost,
  createMentorProfile,
  deactivateMentorProfile,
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
  MentorProfilePayload,
} from '../interfaces/mentor.interface'
import { mentorQueryKeys } from './mentorQueryKeys'
import { invalidateMentorPostLifecycleSurfaces } from '../utils/mentorPostLifecycle'

export function useMentorProfile() {
  return useQuery({
    queryKey: mentorQueryKeys.profile(),
    queryFn: fetchMentorProfile,
    retry: false,
  })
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
    onSuccess: async () => {
      await queryClient.invalidateQueries({ queryKey: mentorQueryKeys.profile() })
    },
  })
}

export function useMentorProfileStatus() {
  const queryClient = useQueryClient()
  return useMutation({
    mutationFn: (active: boolean) =>
      active ? reactivateMentorProfile() : deactivateMentorProfile(),
    onSuccess: async () => {
      await queryClient.invalidateQueries({ queryKey: mentorQueryKeys.profile() })
      await queryClient.invalidateQueries({ queryKey: mentorQueryKeys.posts() })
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
    onSuccess: async () => {
      await queryClient.invalidateQueries({ queryKey: mentorQueryKeys.posts() })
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
      // surfaces, not just the post list. Publishing has no such side effects.
      if (variables.action === 'publish') {
        await queryClient.invalidateQueries({ queryKey: mentorQueryKeys.posts() })
        return
      }

      await invalidateMentorPostLifecycleSurfaces(queryClient)
    },
  })
}
