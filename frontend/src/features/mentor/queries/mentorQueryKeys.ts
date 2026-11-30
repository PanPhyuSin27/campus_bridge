export const mentorQueryKeys = {
  all: ['mentor'] as const,
  profile: () => ['mentor', 'profile'] as const,
  posts: () => ['mentor', 'posts'] as const,
  post: (id: number) => ['mentor', 'posts', id] as const,
  campusLocations: () => ['mentor', 'campus-locations'] as const,
}
