import { computed, toValue, type MaybeRefOrGetter } from "vue";
import { useQuery } from "@tanstack/vue-query";
import { authSession } from "@/modules/auth/authToken";
import {
  fetchMentorFilterOptions,
  fetchMentorProfile,
  fetchMentorRecommendations,
  fetchMentors,
  fetchPublicMentorPost,
} from "../api/mentorDiscovery.api";
import type { MentorDiscoveryFilters } from "../interfaces/mentorDiscovery.interface";
import { mentorDiscoveryQueryKeys } from "./mentorDiscoveryQueryKeys";
import { isMentorRecommendationNotOpenError } from "../utils/apiErrorMessage";
import { fetchPublishedMentorPosts } from "../../mentor/api/mentor.api";
import type { PublishedMentorPostsParams } from "../../mentor/interfaces/mentor.interface";

export function useMentorDiscovery(
  filters: MaybeRefOrGetter<MentorDiscoveryFilters> = {},
) {
  const currentFilters = computed(() => ({ ...toValue(filters) }));

  return useQuery({
    queryKey: computed(() =>
      mentorDiscoveryQueryKeys.list(currentFilters.value),
    ),
    queryFn: () => fetchMentors(currentFilters.value),
  });
}

export function useMentorProfile(
  mentorProfileId: MaybeRefOrGetter<number | null>,
) {
  const id = computed(() => toValue(mentorProfileId));

  return useQuery({
    queryKey: computed(() => mentorDiscoveryQueryKeys.detail(id.value)),
    queryFn: () => fetchMentorProfile(id.value as number),
    enabled: computed(() => id.value !== null),
  });
}

export function usePublicMentorPost(
  postId: MaybeRefOrGetter<number | null>,
  recommendationRequestId: MaybeRefOrGetter<number | null>,
) {
  const id = computed(() => toValue(postId));
  const sessionVersion = authSession.value.version;

  return useQuery({
    queryKey: computed(() => [
      ...mentorDiscoveryQueryKeys.post(id.value), sessionVersion, toValue(recommendationRequestId),
    ] as const),
    queryFn: ({ queryKey: [, , postId, , requestId], signal }) => fetchPublicMentorPost(postId!, requestId, signal),
    enabled: computed(() => authSession.value.authenticated
      && authSession.value.version === sessionVersion && id.value !== null),
    staleTime: 0,
    refetchInterval: 30_000,
    refetchIntervalInBackground: false,
  });
}

export function useMentorFilterOptions() {
  return useQuery({
    queryKey: mentorDiscoveryQueryKeys.filters(),
    queryFn: fetchMentorFilterOptions,
    staleTime: 5 * 60 * 1000,
  });
}

/**
 * Ranked mentor recommendations for one owned, open public Learning Request.
 * Read-only: never creates matches or bookings.
 */
export function useMentorRecommendations(
  peerLearningRequestId: MaybeRefOrGetter<number | null>,
  limit = 6,
) {
  const id = computed(() => toValue(peerLearningRequestId));

  return useQuery({
    queryKey: computed(() =>
      mentorDiscoveryQueryKeys.recommendations(id.value, limit),
    ),
    queryFn: () => fetchMentorRecommendations(id.value as number, limit),
    enabled: computed(() => id.value !== null),
    // A closed/matched Learning Need is a terminal business state, not a
    // transient failure. Other errors keep the client's existing retry policy.
    retry: (failureCount, error) =>
      !isMentorRecommendationNotOpenError(error) && failureCount < 1,
  });
}

export function usePublishedMentorPosts(
  page: MaybeRefOrGetter<number> = 1,
  perPage = 12,
  filters: MaybeRefOrGetter<PublishedMentorPostsParams> = {},
) {
  const sessionVersion = authSession.value.version;

  return useQuery({
    queryKey: computed(() =>
      mentorDiscoveryQueryKeys.publishedPosts(
        sessionVersion,
        toValue(page),
        perPage,
        { ...toValue(filters) },
      ),
    ),
    queryFn: ({ queryKey: [, , , pageNumber, pageSize, requestFilters], signal }) =>
      fetchPublishedMentorPosts({
        ...requestFilters,
        page: pageNumber,
        per_page: pageSize,
      }, signal),
    enabled: computed(() => authSession.value.authenticated && authSession.value.version === sessionVersion),
    refetchInterval: 30_000,
    refetchIntervalInBackground: false,
  });
}
