export type MentorTeachingMode = 'online' | 'in_person' | 'both'

export type MentorTopicType = 'official' | 'custom'

export type MentorRequestStatus = 'pending' | 'accepted' | 'completed' | 'rejected' | 'cancelled'

export interface MentorTopicSummary {
  type: MentorTopicType
  id: number
  title: string
  subtitle: string | null
}

export interface MentorAcademicSummary {
  academic_year: string | null
  year_level: string | null
  major: string | null
  semester: string | null
}

export interface MentorNextAvailability {
  start_date: string
  end_date: string | null
  start_time: string
  end_time: string | null
}

export interface MentorSummary {
  id: number
  name: string | null
  avatar_url: string | null
  introduction: string | null
  experience: string | null
  academic_summary: MentorAcademicSummary | null
  published_posts_count: number
  topics: MentorTopicSummary[]
  teaching_modes: MentorTeachingMode[]
  next_available_at: MentorNextAvailability | null
  has_upcoming_availability: boolean
}

export interface MentorAvailabilitySlot {
  start_date: string | null
  end_date: string | null
  start_time: string | null
  end_time: string | null
  is_upcoming: boolean
}

export interface PublicMentorPost {
  id: number
  title: string
  description: string
  mentor: {
    id: number
    name: string | null
    avatar_url: string | null
    introduction: string | null
    experience: string | null
    academic_summary: MentorAcademicSummary | null
    user_id: number
  } | null
  topics: MentorTopicSummary[]
  teaching_mode: MentorTeachingMode
  meeting_platform: string | null
  campus_location: {
    id: number
    name: string
    building: string | null
  } | null
  max_participants: number
  /** Learners currently occupying a seat (accepted/completed only). */
  occupied_participants_count: number
  /** Seats still available; 0 when the post is full. */
  remaining_capacity: number
  is_full: boolean
  availability_slots: MentorAvailabilitySlot[]
  has_upcoming_availability: boolean
  next_available_at: MentorNextAvailability | null
  status: 'published'
}

export interface PublicMentorPostDetail extends PublicMentorPost {
  viewer_request_status: MentorRequestStatus | null
}

export interface MentorProfileDetail extends MentorSummary {
  posts: PublicMentorPost[]
}

export interface MentorDiscoveryFilters {
  search?: string
  topic_type?: MentorTopicType
  academic_year_id?: number
  year_level_id?: number
  subject_offering_id?: number
  custom_topic_id?: number
  teaching_mode?: MentorTeachingMode
  campus_location_id?: number
  availability_date?: string
  per_page?: number
  page?: number
}

export interface MentorFilterOptionTopic {
  id: number
  title: string
  subtitle: string | null
}

export interface MentorFilterOptionSubjectOffering {
  id: number
  academic_year_id: number | null
  subject_name: string | null
  subject_code: string | null
  academic_year: string | null
  year_level_id: number | null
  year_level: string | null
  major: string | null
  semester: string | null
}

export interface MentorFilterOptionCampusLocation {
  id: number
  name: string
  building: string | null
}

export interface MentorFilterOptions {
  custom_topics: MentorFilterOptionTopic[]
  subject_offerings: MentorFilterOptionSubjectOffering[]
  campus_locations: MentorFilterOptionCampusLocation[]
  teaching_modes: MentorTeachingMode[]
}
