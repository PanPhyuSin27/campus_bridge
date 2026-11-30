import { http } from '@/services/http'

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
): Promise<void> {
  await http.post(`/peer-learning/requests/${requestId}/matches`, payload)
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
): Promise<void> {
  await http.post(`/mentors/posts/${mentorPostId}/requests`, {
    message: payload.message?.trim() || null,
  })
}
