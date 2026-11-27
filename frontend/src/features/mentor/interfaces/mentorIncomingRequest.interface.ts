export type MentorMatchStatus = 'pending' | 'accepted' | 'rejected' | 'cancelled'

export interface IncomingMentorRequest {
  id: number
  peer_learning_request_id: number
  mentor_profile_id: number
  mentor_post_id: number | null
  message: string | null
  status: MentorMatchStatus
  created_at: string | null
  peer_learning_request: {
    id: number
    title: string
    description: string | null
    topic_title: string | null
    learner: { id: number; name: string | null } | null
  } | null
  mentor_post: {
    id: number
    title: string
    teaching_mode: string
    status: string
  } | null
}
