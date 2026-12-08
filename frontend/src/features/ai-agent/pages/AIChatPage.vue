<script setup lang="ts">
import { nextTick, onMounted, ref } from "vue";
import { AxiosError } from "axios";

import { aiAgentApi } from "../api/aiAgentApi";

import type { AIMessage, AIConversation } from "../types/aiAgent.types";

const messages = ref<AIMessage[]>([]);
const conversations = ref<AIConversation[]>([]);

const inputMessage = ref("");
const conversationId = ref<number | null>(null);

const isLoading = ref(false);
const isLoadingHistory = ref(false);
const errorMessage = ref("");
const historyError = ref("");

const sidebarOpen = ref(false);
const messagesContainer = ref<HTMLElement | null>(null);

async function scrollToBottom() {
  await nextTick();

  if (messagesContainer.value) {
    messagesContainer.value.scrollTop = messagesContainer.value.scrollHeight;
  }
}

function getErrorMessage(error: unknown, fallback: string): string {
  const axiosError = error as AxiosError<{ message?: string }>;

  return axiosError.response?.data?.message ?? fallback;
}

// Load conversation list
async function loadConversations() {
  isLoadingHistory.value = true;
  historyError.value = "";

  try {
    const response = await aiAgentApi.getConversations();

    conversations.value = response.data.data;
  } catch (error) {
    historyError.value = getErrorMessage(
      error,
      "Conversation history ကို ရယူ၍မရပါ။",
    );
  } finally {
    isLoadingHistory.value = false;
  }
}

// Open an existing conversation

async function openConversation(id: number) {
  if (isLoading.value || isLoadingHistory.value) {
    return;
  }

  isLoadingHistory.value = true;
  errorMessage.value = "";
  historyError.value = "";

  try {
    const response = await aiAgentApi.getConversation(id);

    conversationId.value = response.data.id;
    messages.value = response.data.messages ?? [];

    sidebarOpen.value = false;

    await scrollToBottom();
  } catch (error) {
    historyError.value = getErrorMessage(error, "Conversation ကို ဖွင့်၍မရပါ။");
  } finally {
    isLoadingHistory.value = false;
  }
}

// Start a new conversation
function startNewChat() {
  if (isLoading.value || isLoadingHistory.value) {
    return;
  }

  messages.value = [];
  conversationId.value = null;
  inputMessage.value = "";
  errorMessage.value = "";

  sidebarOpen.value = false;
}

// Send message
async function sendMessage() {
  const message = inputMessage.value.trim();

  if (!message || isLoading.value || isLoadingHistory.value) {
    return;
  }

  errorMessage.value = "";
  inputMessage.value = "";

  // Show user message immediately
  messages.value.push({
    role: "user",
    content: message,
  });

  await scrollToBottom();

  isLoading.value = true;

  try {
    const response = await aiAgentApi.sendMessage({
      message,
      ...(conversationId.value
        ? { conversation_id: conversationId.value }
        : {}),
    });

    conversationId.value = response.data.conversation_id;

    // Replace temporary user message with saved messages
    messages.value = [
      ...messages.value.slice(0, -1),
      response.data.user_message,
      response.data.assistant_message,
    ];

    await loadConversations();
    await scrollToBottom();
  } catch (error) {
    errorMessage.value = getErrorMessage(
      error,
      "AI service ကို ချိတ်ဆက်၍မရပါ။ ထပ်မံကြိုးစားကြည့်ပါ။",
    );
  } finally {
    isLoading.value = false;
  }
}

function handleKeydown(event: KeyboardEvent) {
  if (event.key === "Enter" && !event.shiftKey) {
    event.preventDefault();
    sendMessage();
  }
}

function formatDate(date: string): string {
  return new Intl.DateTimeFormat("en-US", {
    month: "short",
    day: "numeric",
    year: "numeric",
  }).format(new Date(date));
}

onMounted(() => {
  loadConversations();
});
</script>

<template>
  <main class="ai-page">
    <section class="ai-layout">
      <!-- Mobile sidebar overlay -->
      <div
        v-if="sidebarOpen"
        class="sidebar-overlay"
        @click="sidebarOpen = false"
      />

      <!-- Sidebar -->
      <aside
        class="conversation-sidebar"
        :class="{ 'sidebar-open': sidebarOpen }"
      >
        <div class="sidebar-header">
          <div class="sidebar-brand">
            <div class="brand-icon">AI</div>
            <span>Campus_Bridge</span>
          </div>

          <button
            type="button"
            class="close-sidebar"
            @click="sidebarOpen = false"
          >
            ✕
          </button>
        </div>

        <button
          type="button"
          class="new-chat-button"
          :disabled="isLoading || isLoadingHistory"
          @click="startNewChat"
        >
          <span>＋</span>
          New Chat
        </button>

        <div class="history-heading">Recent Conversations</div>

        <div class="conversation-list">
          <div v-if="isLoadingHistory" class="history-status">
            Loading conversations...
          </div>

          <div v-else-if="historyError" class="history-status error">
            {{ historyError }}

            <button type="button" @click="loadConversations">Try again</button>
          </div>

          <div v-else-if="conversations.length === 0" class="history-status">
            No conversations yet.
          </div>

          <button
            v-for="conversation in conversations"
            :key="conversation.id"
            type="button"
            class="conversation-item"
            :class="{
              active: conversationId === conversation.id,
            }"
            :disabled="isLoading || isLoadingHistory"
            @click="openConversation(conversation.id)"
          >
            <span class="conversation-icon">◷</span>

            <span class="conversation-info">
              <span class="conversation-title">
                {{ conversation.title }}
              </span>

              <span class="conversation-date">
                {{ formatDate(conversation.updated_at) }}
              </span>
            </span>
          </button>
        </div>

        <div class="sidebar-footer">
          <span>Campus_Bridge AI Assistant</span>
          <span>Learning Partner</span>
        </div>
      </aside>

      <!-- Main Chat -->
      <section class="chat-card">
        <header class="chat-header">
          <div class="header-info">
            <button
              type="button"
              class="menu-button"
              aria-label="Open conversation history"
              @click="sidebarOpen = !sidebarOpen"
            >
              ☰
            </button>

            <div class="ai-avatar">AI</div>

            <div>
              <h1>Campus_Bridge AI Assistant</h1>
              <p>သင့်ရဲ့ Learning Partner</p>
            </div>
          </div>

          <button
            type="button"
            class="header-new-chat"
            :disabled="isLoading || isLoadingHistory"
            @click="startNewChat"
          >
            + New Chat
          </button>
        </header>

        <!-- Messages -->
        <div ref="messagesContainer" class="chat-messages">
          <div v-if="messages.length === 0" class="welcome-section">
            <div class="welcome-icon">✨</div>

            <h2>မင်္ဂလာပါ! 👋</h2>

            <p>
              Campus_Bridge AI Assistant မှ ကြိုဆိုပါတယ်။ ဘာတွေ လေ့လာချင်လဲ၊
              ဘာအကူအညီလိုလဲ မေးမြန်းနိုင်ပါတယ်။
            </p>

            <div class="suggestion-list">
              <button
                type="button"
                @click="
                  inputMessage =
                    'ကျွန်တော် HTML ကို အခြေခံကနေ စလေ့လာချင်ပါတယ်။ ဘယ်လိုစရမလဲ?'
                "
              >
                📚 HTML ကို အခြေခံကနေ လေ့လာချင်တယ်
              </button>

              <button
                type="button"
                @click="
                  inputMessage = 'ကျွန်တော် Mentor ရှာချင်ပါတယ်။ ဘယ်လိုရှာရမလဲ?'
                "
              >
                👨‍🏫 Mentor ရှာချင်တယ်
              </button>

              <button
                type="button"
                @click="
                  inputMessage =
                    'Campus_Bridge Marketplace ကို ဘယ်လိုအသုံးပြုရမလဲ?'
                "
              >
                🛍️ Marketplace အသုံးပြုနည်း သိချင်တယ်
              </button>

              <button
                type="button"
                @click="inputMessage = 'Programming ကို ဘယ်ကနေ စလေ့လာရမလဲ?'"
              >
                💻 Programming စလေ့လာချင်တယ်
              </button>
            </div>
          </div>

          <div
            v-for="(message, index) in messages"
            :key="message.id ?? index"
            class="message-row"
            :class="message.role"
          >
            <div class="message-avatar">
              {{ message.role === "assistant" ? "AI" : "You" }}
            </div>

            <div class="message-content">
              <div class="message-name">
                {{ message.role === "assistant" ? "Campus_Bridge AI" : "You" }}
              </div>

              <div class="message-bubble">
                {{ message.content }}
              </div>
            </div>
          </div>

          <div v-if="isLoading" class="message-row assistant">
            <div class="message-avatar">AI</div>

            <div class="message-content">
              <div class="message-name">Campus_Bridge AI</div>

              <div class="message-bubble typing">စဉ်းစားနေပါတယ်...</div>
            </div>
          </div>
        </div>

        <!-- Error -->
        <div v-if="errorMessage" class="error-message">
          {{ errorMessage }}
        </div>

        <!-- Input -->
        <form class="chat-input-area" @submit.prevent="sendMessage">
          <textarea
            v-model="inputMessage"
            placeholder="မေးချင်တာကို ဒီမှာ ရေးပါ..."
            rows="1"
            :disabled="isLoading || isLoadingHistory"
            @keydown="handleKeydown"
          />

          <button
            type="submit"
            class="send-button"
            :disabled="!inputMessage.trim() || isLoading || isLoadingHistory"
          >
            {{ isLoading ? "..." : "Send" }}
          </button>
        </form>

        <p class="disclaimer">
          AI မှ ပေးသောအဖြေများကို လိုအပ်ပါက ပြန်လည်စစ်ဆေးပါ။
        </p>
      </section>
    </section>
  </main>
</template>

<style scoped>
.ai-page {
  min-height: calc(100vh - 80px);
  padding: 24px;
  background: #f5f7fb;
}

.ai-layout {
  position: relative;
  display: flex;
  max-width: 1250px;
  height: calc(100vh - 130px);
  min-height: 550px;
  margin: 0 auto;
  overflow: hidden;
  background: white;
  border: 1px solid #e5e7eb;
  border-radius: 16px;
  box-shadow: 0 4px 20px rgb(0 0 0 / 4%);
}

/* Sidebar */
.conversation-sidebar {
  display: flex;
  flex-direction: column;
  flex-shrink: 0;
  width: 270px;
  padding: 18px 14px;
  background: #fafbff;
  border-right: 1px solid #e5e7eb;
}

.sidebar-header {
  display: flex;
  align-items: center;
  justify-content: space-between;
  margin-bottom: 22px;
}

.sidebar-brand {
  display: flex;
  align-items: center;
  gap: 10px;
  color: #111827;
  font-weight: 700;
}

.brand-icon {
  display: flex;
  align-items: center;
  justify-content: center;
  width: 34px;
  height: 34px;
  color: white;
  background: #4f46e5;
  border-radius: 10px;
}

.new-chat-button {
  display: flex;
  align-items: center;
  justify-content: center;
  gap: 8px;
  width: 100%;
  padding: 12px;
  color: white;
  background: #4f46e5;
  border: 0;
  border-radius: 9px;
  cursor: pointer;
  font-weight: 600;
}

.new-chat-button:hover,
.send-button:hover,
.header-new-chat:hover {
  background: #4338ca;
}

.new-chat-button:disabled {
  opacity: 0.5;
  cursor: not-allowed;
}

.history-heading {
  margin: 25px 8px 12px;
  color: #6b7280;
  font-size: 12px;
  font-weight: 700;
  text-transform: uppercase;
}

.conversation-list {
  flex: 1;
  overflow-y: auto;
}

.history-status {
  padding: 12px 8px;
  color: #9ca3af;
  font-size: 13px;
  line-height: 1.6;
}

.history-status.error {
  color: #b91c1c;
}

.history-status button {
  display: block;
  margin-top: 8px;
  color: #4f46e5;
  background: none;
  border: 0;
  cursor: pointer;
}

.conversation-item {
  display: flex;
  align-items: flex-start;
  gap: 10px;
  width: 100%;
  margin-bottom: 5px;
  padding: 11px 9px;
  color: #374151;
  text-align: left;
  background: transparent;
  border: 0;
  border-radius: 9px;
  cursor: pointer;
}

.conversation-item:hover {
  background: #eef2ff;
}

.conversation-item.active {
  color: #3730a3;
  background: #e0e7ff;
}

.conversation-item:disabled {
  cursor: not-allowed;
  opacity: 0.6;
}

.conversation-icon {
  flex-shrink: 0;
  padding-top: 2px;
}

.conversation-info {
  display: flex;
  flex: 1;
  flex-direction: column;
  min-width: 0;
  gap: 5px;
}

.conversation-title {
  overflow: hidden;
  font-size: 13px;
  font-weight: 500;
  text-overflow: ellipsis;
  white-space: nowrap;
}

.conversation-date {
  color: #9ca3af;
  font-size: 11px;
}

.sidebar-footer {
  display: flex;
  flex-direction: column;
  gap: 5px;
  padding: 15px 5px 0;
  color: #6b7280;
  border-top: 1px solid #e5e7eb;
  font-size: 11px;
}

/* Chat */
.chat-card {
  display: flex;
  flex: 1;
  flex-direction: column;
  min-width: 0;
  background: white;
}

.chat-header {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 16px;
  padding: 18px 24px;
  border-bottom: 1px solid #e5e7eb;
}

.header-info {
  display: flex;
  align-items: center;
  gap: 12px;
}

.ai-avatar,
.message-avatar {
  display: flex;
  align-items: center;
  justify-content: center;
  flex-shrink: 0;
  border-radius: 50%;
  font-weight: 700;
}

.ai-avatar {
  width: 44px;
  height: 44px;
  color: white;
  background: #4f46e5;
}

.chat-header h1 {
  margin: 0;
  color: #111827;
  font-size: 18px;
}

.chat-header p {
  margin: 4px 0 0;
  color: #6b7280;
  font-size: 13px;
}

.header-new-chat {
  padding: 9px 14px;
  color: white;
  background: #4f46e5;
  border: 0;
  border-radius: 8px;
  cursor: pointer;
}

.header-new-chat:disabled {
  opacity: 0.5;
  cursor: not-allowed;
}

.menu-button,
.close-sidebar {
  display: none;
  color: #374151;
  background: transparent;
  border: 0;
  cursor: pointer;
  font-size: 20px;
}

.chat-messages {
  flex: 1;
  overflow-y: auto;
  padding: 24px;
}

.welcome-section {
  max-width: 540px;
  margin: 45px auto;
  text-align: center;
}

.welcome-icon {
  font-size: 42px;
}

.welcome-section h2 {
  margin: 12px 0;
  color: #111827;
}

.welcome-section > p {
  color: #6b7280;
  line-height: 1.7;
}

.suggestion-list {
  display: grid;
  gap: 10px;
  margin-top: 24px;
}

.suggestion-list button {
  padding: 13px 16px;
  color: #374151;
  text-align: left;
  background: #f9fafb;
  border: 1px solid #e5e7eb;
  border-radius: 10px;
  cursor: pointer;
}

.suggestion-list button:hover {
  background: #eef2ff;
  border-color: #a5b4fc;
}

.message-row {
  display: flex;
  align-items: flex-start;
  gap: 10px;
  margin-bottom: 22px;
}

.message-row.user {
  flex-direction: row-reverse;
}

.message-avatar {
  width: 34px;
  height: 34px;
  color: white;
  background: #4f46e5;
  font-size: 11px;
}

.message-row.user .message-avatar {
  background: #059669;
}

.message-content {
  max-width: 78%;
}

.message-name {
  margin-bottom: 6px;
  color: #6b7280;
  font-size: 12px;
}

.message-row.user .message-name {
  text-align: right;
}

.message-bubble {
  padding: 12px 16px;
  color: #1f2937;
  background: #f3f4f6;
  border-radius: 12px;
  line-height: 1.8;
  white-space: pre-wrap;
  overflow-wrap: anywhere;
}

.message-row.user .message-bubble {
  color: white;
  background: #4f46e5;
}

.typing {
  color: #6b7280;
  font-style: italic;
}

.error-message {
  margin: 0 24px 12px;
  padding: 10px 14px;
  color: #b91c1c;
  background: #fef2f2;
  border-radius: 8px;
  font-size: 13px;
}

.chat-input-area {
  display: flex;
  align-items: flex-end;
  gap: 12px;
  padding: 16px 24px;
  border-top: 1px solid #e5e7eb;
}

.chat-input-area textarea {
  flex: 1;
  resize: vertical;
  min-height: 44px;
  max-height: 120px;
  padding: 12px;
  color: #111827;
  border: 1px solid #d1d5db;
  border-radius: 10px;
  outline: none;
  font: inherit;
}

.chat-input-area textarea:focus {
  border-color: #6366f1;
}

.send-button {
  min-width: 76px;
  height: 44px;
  color: white;
  background: #4f46e5;
  border: 0;
  border-radius: 10px;
  cursor: pointer;
}

.send-button:disabled {
  opacity: 0.5;
  cursor: not-allowed;
}

.disclaimer {
  margin: 0;
  padding: 0 12px 12px;
  color: #9ca3af;
  text-align: center;
  font-size: 11px;
}

.sidebar-overlay {
  display: none;
}

/* Responsive */
@media (max-width: 760px) {
  .ai-page {
    padding: 8px;
  }

  .ai-layout {
    height: calc(100vh - 100px);
    min-height: 450px;
  }

  .conversation-sidebar {
    position: absolute;
    z-index: 20;
    top: 0;
    bottom: 0;
    left: 0;
    width: 280px;
    transform: translateX(-100%);
    transition: transform 0.25s ease;
    box-shadow: 5px 0 20px rgb(0 0 0 / 8%);
  }

  .conversation-sidebar.sidebar-open {
    transform: translateX(0);
  }

  .sidebar-overlay {
    position: absolute;
    z-index: 15;
    inset: 0;
    display: block;
    background: rgb(0 0 0 / 35%);
  }

  .menu-button,
  .close-sidebar {
    display: block;
  }

  .chat-header {
    padding: 14px;
  }

  .chat-header h1 {
    font-size: 14px;
  }

  .chat-header p {
    font-size: 11px;
  }

  .header-new-chat {
    padding: 8px;
    font-size: 12px;
  }

  .chat-messages {
    padding: 16px;
  }

  .message-content {
    max-width: 88%;
  }

  .chat-input-area {
    padding: 12px;
  }
}

@media (min-width: 761px) {
  .header-new-chat {
    display: none;
  }
}
</style>
