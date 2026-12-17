export type PeerLearningRequestStatus =
  | 'open'
  | 'matched'
  | 'closed'
  | 'cancelled'

export type PeerLearningMode = 'online' | 'in_person' | 'either'

export interface PeerLearningRequest {
  id: number
  title: string
  description: string | null
  learning_goal: string | null
  preferred_mode: PeerLearningMode
  preferred_availability: string | null
  preferred_start_date: string | null
  preferred_end_date: string | null
  preferred_start_time: string | null
  preferred_end_time: string | null
  subject_offering_id: number | null
  custom_topic_id: number | null
  custom_topic: { id: number; title: string } | null
  topic_title?: string | null
  status: PeerLearningRequestStatus
  /**
   * Server-controlled: 'feed' public requests, 'direct' internal anchors.
   * Always present on the request resource; it gates editability, so it must
   * not be optional or a missing value could be mistaken for an editable feed.
   */
  source: 'feed' | 'direct'
  /**
   * Count of peer learning matches. Always present on the request resource
   * (loaded with withCount). Absence must never be read as "no matches".
   */
  matches_count: number
  /**
   * Whether this owned, open, public Learning Need currently has at least one
   * eligible mentor recommendation. Derived server-side from the matching
   * strategy on every read. Absence is treated as false.
   */
  has_recommendations?: boolean
  created_at: string
  updated_at: string
}

/** Feed items are not counted with matches, so the count is not guaranteed there. */
export interface LearningNeedFeedItem extends Omit<PeerLearningRequest, 'matches_count'> {
  matches_count?: number
  learner: {
    id: number
    name: string
    avatar_url: string | null
    bio: string | null
    academic_information: {
      academic_year: string | null
      year_level: string | null
      semester: string | null
      major_code: string | null
    } | null
  }
}

export interface LearningNeedsFeedFilters {
  search?: string
  academic_year_id?: number
  year_level_id?: number
  topic_type?: 'custom' | 'official'
  per_page?: number
  page?: number
}

export interface PeerLearningRequestFilters {
  search?: string
  status?: PeerLearningRequestStatus
  academic_year_id?: number
  year_level_id?: number
  topic_type?: 'custom' | 'official'
  per_page?: number
  page?: number
}

export interface CreatePeerLearningRequestPayload {
  subject_offering_id: number | null
  custom_topic_id: number | null
  title: string
  description: string
  learning_goal: string | null
  preferred_mode: PeerLearningMode
  preferred_availability: string | null
  preferred_start_date: string | null
  preferred_end_date: string | null
  preferred_start_time: string | null
  preferred_end_time: string | null
}

export type UpdatePeerLearningRequestPayload = CreatePeerLearningRequestPayload
