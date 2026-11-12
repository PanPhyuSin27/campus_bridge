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
  subject_offering_id: number | null
  custom_topic_id: number | null
  campus_location_id: number | null
  status: PeerLearningRequestStatus
  matches_count?: number
  created_at: string
  updated_at: string
}

export interface PeerLearningRequestFilters {
  search?: string
  status?: PeerLearningRequestStatus
  per_page?: number
  page?: number
}

export interface CreatePeerLearningRequestPayload {
  custom_topic_id: number
  title: string
  description: string | null
  learning_goal: string | null
  preferred_mode: PeerLearningMode
  preferred_availability: string | null
}
