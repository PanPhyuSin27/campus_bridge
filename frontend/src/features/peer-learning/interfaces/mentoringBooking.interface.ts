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

export interface LearnerMatchFilters {
  search?: string
  status?: 'pending' | 'accepted' | 'completed'
  topic_type?: 'official' | 'custom'
  academic_year_id?: number
  year_level_id?: number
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
    status?: string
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
  conflict_review_token?: string
}

export interface BookingConflictDetail {
  title: string
  scheduled_at: string
  duration_minutes: number
}

export interface LearnerBookingConflict {
  match_id: number
  learner_id: number
  learner_name: string
  bookings: BookingConflictDetail[]
}

export interface SessionConflictReview {
  total_learners: number
  eligible_learners: number
  conflicting_learners: number
  learners: LearnerBookingConflict[]
  mentor_conflicts: BookingConflictDetail[]
  review_token: string
}

export interface AvailableMatch {
  id: number
  peer_learning_request_id: number
  mentor_profile_id: number
  mentor_post_id: number | null
  message: string | null
  status: string
  /** True when the learner has not yet acknowledged the latest arrangement. */
  requires_confirmation?: boolean
  created_at: string | null
  mentor_post?: {
    id: number
    title: string
    topic_titles?: string[]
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

export interface ArrangementSlot {
  start_date: string | null
  end_date: string | null
  start_time: string | null
  end_time: string | null
}

/**
 * Learner-facing arrangement description. The private meeting URL is never part
 * of this shape: only a boolean signal that meeting arrangements changed.
 */
export interface ArrangementSummary {
  availability: ArrangementSlot[]
  teaching_mode: string | null
  meeting_platform: string | null
  campus_location_id: number | null
  meeting_arrangements_changed: boolean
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
    /** Post lifecycle. A paused or archived post limits what the learner can do. */
    status?: string
  } | null
  topic_title: string | null
  /** True when the learner has not yet acknowledged the latest arrangement. */
  requires_confirmation?: boolean
  /**
   * An accepted match on an archived post whose availability already lapsed.
   * The mentor cannot propose a session for it any more.
   */
  archived_availability_expired?: boolean
  arrangement_version?: number | null
  confirmed_arrangement_version?: number | null
  confirmed_arrangement?: ArrangementSummary | null
  current_arrangement?: ArrangementSummary | null
  awaiting_scheduling: boolean
  booking: {
    id: number
    status: BookingStatus
    scheduled_at: string
    mode: BookingMode
  } | null
  created_at: string
}
