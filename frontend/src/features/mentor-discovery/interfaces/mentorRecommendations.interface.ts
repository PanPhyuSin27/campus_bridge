import type {
  MentorNextAvailability,
  MentorTeachingMode,
} from './mentorDiscovery.interface'

export interface RecommendationTopic {
  type: 'official' | 'custom'
  id: number
  title: string | null
}

export interface RecommendationAvailabilitySlot {
  start_date: string | null
  end_date: string | null
  start_time: string | null
  end_time: string | null
}

export interface RecommendationPost {
  id: number
  title: string
  teaching_mode: MentorTeachingMode
  topics: RecommendationTopic[]
  availability_slots: RecommendationAvailabilitySlot[]
  next_available_at: MentorNextAvailability | null
  max_participants: number
  occupied_participants_count: number
  remaining_capacity: number
  is_full: boolean
}

export interface RecommendedMentor {
  mentor: {
    mentor_profile_id: number
    user_id: number
    name: string | null
  }
  rank: Array<number | string>
  reasons: string[]
  compatible_posts_count: number
  compatible_posts: RecommendationPost[]
}

export interface MentorRecommendationsMeta {
  peer_learning_request_id: number
  generated_at: string
  requested_limit: number
  returned_count: number
}

export interface MentorRecommendationsResponse {
  meta: MentorRecommendationsMeta
  data: RecommendedMentor[]
}

/** Human-readable labels for the machine-readable reason codes. */
export const RECOMMENDATION_REASON_LABELS: Record<string, string> = {
  official_subject_match: 'Matches your subject',
  custom_topic_match: 'Matches your topic',
  preferred_time_match: 'Fits your preferred time',
  preferred_date_match: 'Fits your preferred date',
  mode_exact: 'Exact teaching mode match',
  mode_compatible: 'Compatible teaching mode',
  multiple_compatible_posts: 'Offers multiple compatible posts',
  future_availability: 'Has upcoming availability',
}
