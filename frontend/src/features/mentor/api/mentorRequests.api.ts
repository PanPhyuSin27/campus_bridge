import { http } from '@/services/http'
import type {
  LaravelPaginatedResponse,
  LaravelResourceResponse,
} from '@/features/mentor-discovery/interfaces/apiResponse.interface'
import type { IncomingMentorRequest } from '../interfaces/mentorIncomingRequest.interface'

export async function fetchIncomingMentorRequests(): Promise<
  LaravelPaginatedResponse<IncomingMentorRequest>
> {
  const response = await http.get<LaravelPaginatedResponse<IncomingMentorRequest>>(
    '/peer-learning/incoming-requests',
  )

  return response.data
}

export async function respondToMentorRequest(
  matchId: number,
  decision: 'accept' | 'reject',
): Promise<IncomingMentorRequest> {
  const response = await http.post<LaravelResourceResponse<IncomingMentorRequest>>(
    `/peer-learning/matches/${matchId}/${decision}`,
  )

  return response.data.data
}
