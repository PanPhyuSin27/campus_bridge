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
  PublicMentorPost,
} from '../interfaces/mentorDiscovery.interface'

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
): Promise<PublicMentorPost> {
  const response = await http.get<LaravelResourceResponse<PublicMentorPost>>(
    `/mentors/posts/${postId}`,
  )

  return response.data.data
}

export async function fetchMentorFilterOptions(): Promise<MentorFilterOptions> {
  const response = await http.get<LaravelResourceResponse<MentorFilterOptions>>(
    '/mentors/filters',
  )

  return response.data.data
}
