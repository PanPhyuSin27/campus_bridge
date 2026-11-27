import { http } from '@/services/http'

export interface SendMentorRequestPayload {
  mentor_post_id: number
  message: string | null
}

export async function sendMentorRequest(
  requestId: number,
  payload: SendMentorRequestPayload,
): Promise<void> {
  await http.post(`/peer-learning/requests/${requestId}/matches`, payload)
}
