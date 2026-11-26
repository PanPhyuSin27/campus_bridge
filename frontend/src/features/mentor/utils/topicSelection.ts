export function normalizeTopicIds(ids: readonly number[]): number[] {
  return Array.from(new Set(ids))
}

export function toggleTopicId(ids: readonly number[], topicId: number): number[] {
  const unique = normalizeTopicIds(ids)

  return unique.includes(topicId)
    ? unique.filter((id) => id !== topicId)
    : [...unique, topicId]
}

export function removeTopicId(ids: readonly number[], topicId: number): number[] {
  return normalizeTopicIds(ids).filter((id) => id !== topicId)
}
