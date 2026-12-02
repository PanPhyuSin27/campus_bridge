export type BookingStatus = 'pending' | 'confirmed' | 'completed' | 'cancelled' | 'rejected'

export type BookingMode = 'online' | 'in_person'

export interface MentorBookingFilters {
  search?: string
  mode?: BookingMode
  status?: BookingStatus
  topic_type?: 'official' | 'custom'
  academic_year_id?: number
  year_level_id?: number
}

export interface LearnerBookingFilters {
  search?: string
  mode?: BookingMode
  status?: BookingStatus
  mentor_post_id?: number
  date_from?: string
  date_to?: string
}

export interface MentoringBooking {
  id: number
  peer_learning_match_id: number
  scheduled_at: string
  duration_minutes: number
  mode: BookingMode
  location_or_link: string | null
  notes: string | null
  status: BookingStatus
  mentor_post: {
    id: number
    title: string
    teaching_mode: string
    topic_titles: string[]
  } | null
  learner: {
    id: number
    name: string
  } | null
  mentor: {
    id: number
    name: string
  } | null
  created_at: string
  updated_at: string
}

export interface ProposeSessionPayload {
  match_ids: number[]
  scheduled_at: string
  duration_minutes: number
  mode: BookingMode
}

export interface AvailableMatch {
  id: number
  peer_learning_request_id: number
  mentor_profile_id: number
  mentor_post_id: number | null
  message: string | null
  status: string
  created_at: string | null
  mentor_post?: {
    id: number
    title: string
    teaching_mode: string
    status?: string
  } | null
  peer_learning_request: {
    id: number
    title: string
    topic_title?: string | null
    learner: {
      id: number
      name: string
    } | null
  } | null
}

export interface LearnerMatch {
  id: number
  status: string
  message: string | null
  mentor: {
    id: number
    name: string
    avatar_url: string | null
  } | null
  mentor_post: {
    id: number
    title: string
    teaching_mode: string
  } | null
  topic_title: string | null
  awaiting_scheduling: boolean
  booking: {
    id: number
    status: BookingStatus
    scheduled_at: string
    mode: BookingMode
  } | null
  created_at: string
}
