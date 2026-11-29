import { http } from '@/services/http'
import type { LaravelPaginatedResponse, LaravelResourceResponse } from '@/features/mentor-discovery/interfaces/apiResponse.interface'
import type {
  MentoringBooking,
  ProposeSessionPayload,
  AvailableMatch,
} from '../interfaces/mentoringBooking.interface'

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

export async function fetchLearnerBookings(): Promise<MentoringBooking[]> {
  const response = await http.get<{ data: MentoringBooking[] }>(
    '/peer-learning/my-bookings',
  )

  return response.data.data
}

export async function fetchMentorBookings(): Promise<MentoringBooking[]> {
  const response = await http.get<{ data: MentoringBooking[] }>(
    '/peer-learning/mentor-bookings',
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

export async function fetchAvailableMatches(
  mentorPostId: number,
): Promise<AvailableMatch[]> {
  const response = await http.get<{ data: AvailableMatch[] }>(
    `/peer-learning/posts/${mentorPostId}/available-matches`,
  )

  return response.data.data
}