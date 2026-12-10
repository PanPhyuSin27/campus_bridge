import { http } from "@/services/http";

import type {
  AIChatRequest,
  AIChatResponse,
  AIConversationListResponse,
  AIConversationDetailResponse,
} from "../types/aiAgent.types";

export const aiAgentApi = {
  // Send a chat message
  async sendMessage(payload: AIChatRequest): Promise<AIChatResponse> {
    const response = await http.post<AIChatResponse>("/ai/chat", payload);

    return response.data;
  },

  // Get authenticated user's conversation list
  async getConversations(page = 1): Promise<AIConversationListResponse> {
    const response = await http.get<AIConversationListResponse>(
      "/ai/conversations",
      {
        params: { page },
      },
    );

    return response.data;
  },

  // Get one conversation with all messages
  async getConversation(
    conversationId: number,
  ): Promise<AIConversationDetailResponse> {
    const response = await http.get<AIConversationDetailResponse>(
      `/ai/conversations/${conversationId}`,
    );

    return response.data;
  },
  // Delete one conversation
  async deleteConversation(conversationId: number): Promise<void> {
    await http.delete(`/ai/conversations/${conversationId}`);
  },
};
