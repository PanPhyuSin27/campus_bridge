import type { QueryClient } from '@tanstack/vue-query'
import { mentorQueryKeys } from '../queries/mentorQueryKeys'
import { mentoringBookingQueryKeys } from '@/features/peer-learning/queries/mentoringBookingQueryKeys'
import { peerLearningQueryKeys } from '@/features/peer-learning/queries/peerLearningQueryKeys'
import { mentorDiscoveryQueryKeys } from '@/features/mentor-discovery/queries/mentorDiscoveryQueryKeys'

/** Query key of the mentor's incoming learner requests. */
export const incomingMentorRequestsKey = ['mentor', 'incoming-requests'] as const

/**
 * A publish / pause / resume / archive changes far more than the post itself.
 *
 * Every surface below is derived from the post's status or from its learner
 * commitments, so each one must be refetched:
 *
 * - `mentorQueryKeys.posts()`            -> My Mentor Posts (status, blockers)
 * - `mentorDiscoveryQueryKeys.all`       -> discovery + recommendations (paused
 *                                           and archived posts are excluded)
 * - `incomingMentorRequestsKey`          -> Accept is disabled per post state
 * - `mentorAcceptedMatches()`            -> who may still be scheduled
 * - `availableMatches`                   -> per-post scheduling candidates
 * - `learnerMatches()`                   -> learner-facing match status
 * - `peerLearningQueryKeys.feed()`, `requestLists()` -> what learners may join
 *
 * These hooks already poll in the foreground, so no push channel is needed.
 */
export async function invalidateMentorPostLifecycleSurfaces(
  queryClient: QueryClient,
): Promise<void> {
  await Promise.all([
    queryClient.invalidateQueries({ queryKey: mentorQueryKeys.posts() }),
    queryClient.invalidateQueries({ queryKey: mentorQueryKeys.profile() }),
    queryClient.invalidateQueries({ queryKey: mentorDiscoveryQueryKeys.all }),
    queryClient.invalidateQueries({ queryKey: incomingMentorRequestsKey }),
    queryClient.invalidateQueries({ queryKey: mentoringBookingQueryKeys.mentorAcceptedMatches() }),
    queryClient.invalidateQueries({ queryKey: mentoringBookingQueryKeys.learnerMatches() }),
    queryClient.invalidateQueries({ queryKey: mentoringBookingQueryKeys.mentor() }),
    queryClient.invalidateQueries({ queryKey: mentoringBookingQueryKeys.learner() }),
    queryClient.invalidateQueries({ queryKey: peerLearningQueryKeys.feed() }),
    queryClient.invalidateQueries({ queryKey: peerLearningQueryKeys.requestLists() }),
  ])
}
