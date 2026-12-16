export interface NotificationData {
  event?: string
  title?: string
  message?: string
  action_url?: string
  action_label?: string
  peer_learning_match_id?: number | null
  mentor_post_id?: number | null
  peer_learning_request_id?: number
  [key: string]: unknown
}

export interface NotificationItem {
  id: string
  type: string
  data: NotificationData
  read_at: string | null
  created_at: string | null
}

export type NotificationFilter = 'all' | 'unread'

export interface NotificationsPage {
  data: NotificationItem[]
  links: {
    first: string | null
    last: string | null
    prev: string | null
    next: string | null
  }
  meta: {
    current_page: number
    last_page: number
    per_page: number
    total: number
  }
}
