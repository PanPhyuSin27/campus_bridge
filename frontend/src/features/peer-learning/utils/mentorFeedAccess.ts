import axios from 'axios'
import type { MentorProfile } from '@/features/mentor/interfaces/mentor.interface'

export function isMentorFeedDenied(profile: MentorProfile | undefined, error: unknown): boolean {
  if (error) {
    return axios.isAxiosError(error) && (
      error.response?.status === 403 || error.response?.status === 404
    )
  }

  return profile?.is_active === false
}
