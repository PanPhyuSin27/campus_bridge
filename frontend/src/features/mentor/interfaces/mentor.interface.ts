export type MentorPostStatus = 'draft' | 'published' | 'paused' | 'archived'
export type TeachingMode = 'online' | 'in_person' | 'both'

export interface MentorProfile {
  id: number
  introduction: string | null
  experience: string | null
  is_active: boolean
  created_at: string | null
  updated_at: string | null
}

export interface MentorProfilePayload {
  introduction?: string | null
  experience?: string | null
}

export interface MentorAvailabilitySlot {
  id?: number
  start_date: string
  end_date: string
  start_time: string
  end_time: string
}

export interface MentorTopic {
  id: number
  title: string
  subtitle: string | null
}

export interface MentorPost {
  id: number
  title: string
  description: string
  selected_topic: {
    type: 'custom' | 'subject_offering'
    id: number
    subject_offering_id?: number
    title: string
    subtitle?: string | null
  } | null
  subject_offering_id: number | null
  custom_topic_id: number | null
  custom_topic_ids: number[]
  custom_topics: MentorTopic[]
  teaching_mode: TeachingMode
  meeting_platform: string | null
  meeting_url: string | null
  campus_location: {
    id: number
    name: string
    building: string | null
  } | null
  campus_location_id: number | null
  /** Topic changes are refused while pending or accepted learners exist. */
  topic_change_locked: boolean
  /** Availability changes are refused while a proposed/confirmed booking exists. */
  availability_change_locked: boolean
  status: MentorPostStatus
  /**
   * Unresolved learner commitments that block archiving. `total === 0` means
   * the post can be archived; history alone never counts here.
   */
  archive_blockers?: ArchiveBlockers | null
  availability_expired: boolean
  max_participants: number
  availability_slots: MentorAvailabilitySlot[]
  created_at: string | null
  updated_at: string | null
}

export interface ArchiveBlockers {
  pending_matches: number
  accepted_matches: number
  pending_bookings: number
  confirmed_bookings: number
  total: number
}

export interface MentorPostPayload {
  title: string
  description: string
  subject_offering_id: number | null
  custom_topic_id: number | null
  custom_topic_ids: number[]
  teaching_mode: TeachingMode
  meeting_platform?: string | null
  meeting_url?: string | null
  campus_location_id?: number | null
  max_participants: number
  availability_slots?: MentorAvailabilitySlot[]
}

export interface MentorPostFilters {
  search?: string
  teaching_mode?: TeachingMode
  status?: MentorPostStatus
  topic_type?: 'official' | 'custom'
  academic_year_id?: number
  year_level_id?: number
}

export interface CampusLocation {
  id: number
  name: string
  building: string | null
  display_name: string
  description: string | null
  is_active: boolean
}
