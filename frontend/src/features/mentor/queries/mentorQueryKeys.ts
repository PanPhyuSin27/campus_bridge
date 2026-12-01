import type { MentorPostFilters } from '../interfaces/mentor.interface'

export const mentorQueryKeys = {
  all: ['mentor'] as const,
  profile: () => ['mentor', 'profile'] as const,
  posts: (filters?: MentorPostFilters) => filters
    ? ['mentor', 'posts', filters] as const
    : ['mentor', 'posts'] as const,
  post: (id: number) => ['mentor', 'posts', 'detail', id] as const,
  campusLocations: () => ['mentor', 'campus-locations'] as const,
}
