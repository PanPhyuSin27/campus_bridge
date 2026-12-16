import { http } from '@/services/http'
import type {
  LaravelPaginatedResponse,
  LaravelResourceResponse,
} from '../interfaces/apiResponse.interface'
import type {
  MentorDiscoveryFilters,
  MentorFilterOptions,
  MentorProfileDetail,
  MentorSummary,
  PublicMentorPostDetail,
} from '../interfaces/mentorDiscovery.interface'
import type { MentorRecommendationsResponse } from '../interfaces/mentorRecommendations.interface'

export async function fetchMentors(
  filters: MentorDiscoveryFilters = {},
): Promise<LaravelPaginatedResponse<MentorSummary>> {
  const response = await http.get<LaravelPaginatedResponse<MentorSummary>>(
    '/mentors',
    { params: filters },
  )

  return response.data
}

export async function fetchMentorProfile(
  mentorProfileId: number,
): Promise<MentorProfileDetail> {
  const response = await http.get<LaravelResourceResponse<MentorProfileDetail>>(
    `/mentors/${mentorProfileId}`,
  )

  return response.data.data
}

export async function fetchPublicMentorPost(
  postId: number,
  recommendationRequestId: number | null,
  signal?: AbortSignal,
): Promise<PublicMentorPostDetail> {
  const response = await http.get<LaravelResourceResponse<PublicMentorPostDetail>>(
    `/mentors/posts/${postId}`,
    { params: { peer_learning_request_id: recommendationRequestId }, signal },
  )

  return response.data.data
}

export async function fetchMentorFilterOptions(): Promise<MentorFilterOptions> {
  const response = await http.get<LaravelResourceResponse<MentorFilterOptions>>(
    '/mentors/filters',
  )

  return response.data.data
}

export async function fetchMentorRecommendations(
  peerLearningRequestId: number,
  limit = 6,
): Promise<MentorRecommendationsResponse> {
  const response = await http.get<MentorRecommendationsResponse>(
    `/peer-learning/requests/${peerLearningRequestId}/mentor-recommendations`,
    { params: { limit } },
  )

  return response.data
}
