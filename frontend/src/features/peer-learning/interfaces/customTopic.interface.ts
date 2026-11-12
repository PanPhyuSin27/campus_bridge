export interface CustomTopic {
  id: number
  title: string
  subtitle: string | null
  description: string | null
}

export interface CreateCustomTopicPayload {
  title: string
  subtitle?: string | null
  description?: string | null
}
