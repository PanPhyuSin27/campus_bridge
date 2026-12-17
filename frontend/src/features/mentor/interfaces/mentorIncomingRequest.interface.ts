export type MentorMatchStatus = 'pending' | 'accepted' | 'rejected' | 'cancelled'

export interface IncomingMentorRequest {
  id: number
  peer_learning_request_id: number
  mentor_profile_id: number
  mentor_post_id: number | null
  message: string | null
  status: MentorMatchStatus
  /** The learner has not yet acknowledged the latest mentor post arrangement. */
  requires_confirmation?: boolean
  arrangement_version?: number | null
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
    topic_titles?: string[]
    teaching_mode: string
    status: string
  } | null
}
