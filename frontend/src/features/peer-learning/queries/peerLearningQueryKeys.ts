import type {
  LearningNeedsFeedFilters,
  PeerLearningRequestFilters,
} from '../interfaces/peerLearningRequest.interface'

const peerLearningRootKey = ['peer-learning'] as const

export const peerLearningQueryKeys = {
  all: peerLearningRootKey,
  requests: () => [...peerLearningRootKey, 'requests'] as const,
  requestLists: () => [...peerLearningRootKey, 'requests', 'list'] as const,
  requestList: (filters: PeerLearningRequestFilters) =>
    [...peerLearningRootKey, 'requests', 'list', filters] as const,
  feed: (sessionVersion?: number) => sessionVersion === undefined
    ? [...peerLearningRootKey, 'feed'] as const
    : [...peerLearningRootKey, 'feed', sessionVersion] as const,
  feedList: (sessionVersion: number, filters: LearningNeedsFeedFilters) =>
    [...peerLearningRootKey, 'feed', sessionVersion, 'list', filters] as const,
  recentCustomTopics: () =>
    [...peerLearningRootKey, 'custom-topics', 'recent'] as const,
  subjectOfferings: () =>
    [...peerLearningRootKey, 'subject-offerings'] as const,
}
