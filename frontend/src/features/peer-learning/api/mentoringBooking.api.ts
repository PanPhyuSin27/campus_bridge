import { http } from '@/services/http'
import type { LaravelPaginatedResponse, LaravelResourceResponse } from '@/features/mentor-discovery/interfaces/apiResponse.interface'
import type {
  MentoringBooking,
  ProposeSessionPayload,
  AvailableMatch,
  LearnerMatch,
  LearnerBookingFilters,
  LearnerMatchFilters,
  MentorBookingFilters,
  SessionConflictReview,
} from '../interfaces/mentoringBooking.interface'

export async function reviewMentoringSession(
  matchId: number,
  payload: ProposeSessionPayload,
): Promise<SessionConflictReview> {
  const response = await http.post<{ data: SessionConflictReview }>(
    `/peer-learning/matches/${matchId}/bookings/review-conflicts`,
    payload,
  )
  return response.data.data
}

export async function confirmArrangement(
  matchId: number,
  arrangementVersion: number,
): Promise<LearnerMatch> {
  const response = await http.post<LaravelResourceResponse<LearnerMatch>>(
    `/peer-learning/matches/${matchId}/confirm-changes`,
    { arrangement_version: arrangementVersion },
  )
  return response.data.data
}

export async function proposeMentoringSession(
  matchId: number,
  payload: ProposeSessionPayload,
): Promise<MentoringBooking[]> {
  const response = await http.post<{ data: MentoringBooking[] }>(
    `/peer-learning/matches/${matchId}/bookings/propose`,
    payload,
  )

  return response.data.data
}

export async function fetchLearnerBookings(
  filters: LearnerBookingFilters = {},
): Promise<MentoringBooking[]> {
  const response = await http.get<{ data: MentoringBooking[] }>(
    '/peer-learning/my-bookings',
    { params: filters },
  )

  return response.data.data
}

export async function fetchMentorBookings(
  filters: MentorBookingFilters = {},
): Promise<MentoringBooking[]> {
  const response = await http.get<{ data: MentoringBooking[] }>(
    '/peer-learning/mentor-bookings',
    { params: filters },
  )

  return response.data.data
}

export async function fetchBookingDetails(bookingId: number): Promise<MentoringBooking> {
  const response = await http.get<LaravelResourceResponse<MentoringBooking>>(
    `/peer-learning/bookings/${bookingId}`,
  )

  return response.data.data
}

export async function confirmBooking(bookingId: number): Promise<MentoringBooking> {
  const response = await http.post<LaravelResourceResponse<MentoringBooking>>(
    `/peer-learning/bookings/${bookingId}/confirm`,
  )

  return response.data.data
}

export async function rejectBooking(bookingId: number): Promise<MentoringBooking> {
  const response = await http.post<LaravelResourceResponse<MentoringBooking>>(
    `/peer-learning/bookings/${bookingId}/reject`,
  )

  return response.data.data
}

export async function cancelBooking(bookingId: number): Promise<MentoringBooking> {
  const response = await http.post<LaravelResourceResponse<MentoringBooking>>(
    `/peer-learning/bookings/${bookingId}/cancel`,
  )

  return response.data.data
}

export async function completeBooking(bookingId: number): Promise<MentoringBooking> {
  const response = await http.post<LaravelResourceResponse<MentoringBooking>>(
    `/peer-learning/bookings/${bookingId}/complete`,
  )

  return response.data.data
}

export interface AvailableMatchesMeta {
  mentor_post_id: number
  availability_slots: Array<{
    start_date: string | null
    end_date: string | null
    start_time: string | null
    end_time: string | null
  }>
}

export async function fetchAvailableMatches(
  mentorPostId: number,
): Promise<{ matches: AvailableMatch[]; meta: AvailableMatchesMeta | null }> {
  const response = await http.get<{ data: AvailableMatch[]; meta?: AvailableMatchesMeta }>(
    `/peer-learning/posts/${mentorPostId}/available-matches`,
  )

  return { matches: response.data.data, meta: response.data.meta ?? null }
}

export async function fetchLearnerMatches(
  filters: LearnerMatchFilters = {},
): Promise<LearnerMatch[]> {
  const response = await http.get<{ data: LearnerMatch[] }>(
    '/peer-learning/my-matches',
    { params: filters },
  )

  return response.data.data
}

export async function cancelPeerLearningMatch<T = unknown>(matchId: number): Promise<T> {
  const response = await http.post<LaravelResourceResponse<T>>(
    `/peer-learning/matches/${matchId}/cancel`,
  )

  return response.data.data
}

export async function cancelLearnerMatch(matchId: number): Promise<LearnerMatch> {
  return cancelPeerLearningMatch<LearnerMatch>(matchId)
}

/** The owning mentor ends an accepted learner's commitment awaiting a session. */
export async function cancelMentorAcceptance(matchId: number): Promise<unknown> {
  return cancelPeerLearningMatch(matchId)
}

export async function fetchMentorAcceptedMatches(): Promise<AvailableMatch[]> {
  const response = await http.get<{ data: AvailableMatch[] }>(
    '/peer-learning/mentor/accepted-matches',
  )

  return response.data.data
}
