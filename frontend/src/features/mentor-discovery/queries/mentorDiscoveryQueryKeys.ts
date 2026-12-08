import type { MentorDiscoveryFilters } from "../interfaces/mentorDiscovery.interface";

export const mentorDiscoveryQueryKeys = {
  all: ["mentor-discovery"] as const,

  list: (filters: MentorDiscoveryFilters) =>
    ["mentor-discovery", "mentors", filters] as const,

  detail: (mentorProfileId: number | null) =>
    ["mentor-discovery", "mentor", mentorProfileId] as const,

  post: (postId: number | null) =>
    ["mentor-discovery", "post", postId] as const,

  filters: () => ["mentor-discovery", "filters"] as const,

  recommendations: (peerLearningRequestId: number | null, limit: number) =>
    [
      "mentor-discovery",
      "recommendations",
      peerLearningRequestId,
      limit,
    ] as const,

  publishedPosts: (
    page: number,
    perPage: number,
    filters: Record<string, unknown> = {},
  ) =>
    ["mentor-discovery", "published-posts", page, perPage, filters] as const,
};