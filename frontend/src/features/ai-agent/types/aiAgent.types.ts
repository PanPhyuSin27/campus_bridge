export type AIMessageRole = "user" | "assistant";

export interface AIMessage {
  id?: number;
  conversation_id?: number;
  role: AIMessageRole;
  content: string;
  metadata?: Record<string, unknown> | null;
  created_at?: string;
  updated_at?: string;
}

export interface AIConversation {
  id: number;
  user_id: number;
  title: string;
  created_at: string;
  updated_at: string;
  messages_count?: number;
  messages?: AIMessage[];
}

export interface AIPaginatedConversations {
  current_page: number;
  data: AIConversation[];
  first_page_url: string | null;
  from: number | null;
  last_page: number;
  last_page_url: string | null;
  next_page_url: string | null;
  path: string;
  per_page: number;
  prev_page_url: string | null;
  to: number | null;
  total: number;
}

export interface AIConversationListResponse {
  success: boolean;
  message: string;
  data: AIPaginatedConversations;
}

export interface AIConversationDetailResponse {
  success: boolean;
  message: string;
  data: AIConversation;
}

export interface AIChatRequest {
  message: string;
  conversation_id?: number;
}

export interface AIChatResponse {
  success: boolean;
  message: string;
  data: {
    conversation_id: number;
    title: string;
    user_message: AIMessage;
    assistant_message: AIMessage;
  };
}
