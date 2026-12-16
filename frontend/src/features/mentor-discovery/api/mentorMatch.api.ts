import { http } from '@/services/http'
import type { LaravelResourceResponse } from '../interfaces/apiResponse.interface'
import type { MentorRequestStatus } from '../interfaces/mentorDiscovery.interface'

type SentMentorRequest = LaravelResourceResponse<{ status: MentorRequestStatus }>

export interface SendMentorRequestPayload {
  mentor_post_id: number
  message: string | null
}

/**
 * Request an existing Learning Request's mentor match. Kept for recommendation
 * contexts and existing consumers that already own a Learning Request.
 */
export async function sendMentorRequest(
  requestId: number,
  payload: SendMentorRequestPayload,
): Promise<MentorRequestStatus> {
  const response = await http.post<SentMentorRequest>(`/peer-learning/requests/${requestId}/matches`, payload)
  return response.data.data.status
}

export interface DirectMentorRequestPayload {
  message?: string | null
}

/**
 * Direct Mentor Request: request a mentor post without creating a Learning
 * Request first. The backend creates the internal request itself.
 */
export async function sendDirectMentorRequest(
  mentorPostId: number,
  payload: DirectMentorRequestPayload = {},
): Promise<MentorRequestStatus> {
  const response = await http.post<SentMentorRequest>(`/mentors/posts/${mentorPostId}/requests`, {
    message: payload.message?.trim() || null,
  })
  return response.data.data.status
}
