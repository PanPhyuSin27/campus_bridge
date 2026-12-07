<script setup lang="ts">
import { computed, ref } from 'vue'
import { Plus, X } from '@lucide/vue'
import BaseButton from '@/components/ui/BaseButton.vue'
import { requestConfirmation } from '@/composables/useConfirmationDialog'
import type { CustomTopic } from '@/features/peer-learning/interfaces/customTopic.interface'
import { useCreateCustomTopic } from '@/features/peer-learning/mutations/useCreateCustomTopic'
import { useDeleteCustomTopic } from '@/features/peer-learning/mutations/useDeleteCustomTopic'
import { useRecentCustomTopics } from '@/features/peer-learning/queries/useRecentCustomTopics'
import { getPeerLearningApiErrorMessage } from '@/features/peer-learning/utils/apiErrorMessage'
import { removeTopicId, toggleTopicId } from '../utils/topicSelection'

type TopicOption = Pick<CustomTopic, 'id' | 'title' | 'subtitle'>
  & Partial<Pick<CustomTopic, 'description' | 'is_mine'>>

const props = withDefaults(
  defineProps<{
    modelValue: number[]
    initialTopics?: TopicOption[]
    disabled?: boolean
    error?: string
    errorId?: string
  }>(),
  {
    initialTopics: () => [],
    disabled: false,
    error: '',
    errorId: undefined,
  },
)

const emit = defineEmits<{
  'update:modelValue': [value: number[]]
  blur: []
}>()

const searchText = ref('')
const suggestionTitle = ref('')
const showSuggestForm = ref(false)
const locallyCreatedTopics = ref<Record<number, TopicOption>>({})

const {
  data: recentTopics,
  isPending: isTopicsPending,
  isError: isTopicsError,
  error: topicsError,
} = useRecentCustomTopics()

const {
  mutate: createTopic,
  isPending: isCreatingTopic,
  isError: isCreateTopicError,
  error: createTopicError,
  reset: resetCreateTopic,
} = useCreateCustomTopic()
const {
  mutate: deleteTopic,
  isPending: isDeletingTopic,
  isError: isDeleteTopicError,
  error: deleteTopicError,
  reset: resetDeleteTopic,
} = useDeleteCustomTopic()

const normalizedSearch = computed(() => searchText.value.trim().toLocaleLowerCase())
const deletingTopicId = ref<number | null>(null)
const deleteTopicNotice = ref('')

const knownTopics = computed(() => {
  const topics = new Map<number, TopicOption>()

  for (const topic of props.initialTopics) topics.set(topic.id, topic)
  for (const topic of recentTopics.value ?? []) {
    topics.set(topic.id, {
      id: topic.id,
      title: topic.title,
      subtitle: topic.subtitle,
      is_mine: topic.is_mine,
    })
  }
  for (const topic of Object.values(locallyCreatedTopics.value)) {
    topics.set(topic.id, topic)
  }

  return topics
})

const selectedTopics = computed(() => {
  const uniqueIds = Array.from(new Set(props.modelValue))

  return uniqueIds.map((id) => knownTopics.value.get(id) ?? {
    id,
    title: `Topic #${id}`,
    subtitle: null,
  })
})

const visibleTopics = computed(() => {
  const topicsById = new Map<number, TopicOption>()

  for (const topic of recentTopics.value ?? []) topicsById.set(topic.id, topic)
  for (const topic of Object.values(locallyCreatedTopics.value)) {
    topicsById.set(topic.id, topic)
  }

  const topics = [...topicsById.values()]
  if (!normalizedSearch.value) return topics

  return topics.filter((topic) => {
    const searchableText = [topic.title, topic.subtitle, topic.description]
      .filter(Boolean)
      .join(' ')
      .toLocaleLowerCase()

    return searchableText.includes(normalizedSearch.value)
  })
})

const recentTopicsErrorMessage = computed(() =>
  getPeerLearningApiErrorMessage(topicsError.value, 'load recent topics'),
)
const createTopicErrorMessage = computed(() =>
  getPeerLearningApiErrorMessage(createTopicError.value, 'suggest this topic'),
)
const deleteTopicErrorMessage = computed(() =>
  getPeerLearningApiErrorMessage(deleteTopicError.value, 'delete this topic'),
)

function isSelected(topicId: number): boolean {
  return props.modelValue.includes(topicId)
}

function toggleTopic(topic: TopicOption): void {
  if (props.disabled) return
  emit('update:modelValue', toggleTopicId(props.modelValue, topic.id))
}

function removeTopic(topicId: number): void {
  if (props.disabled) return
  emit('update:modelValue', removeTopicId(props.modelValue, topicId))
}

async function deleteCustomTopic(topic: TopicOption, event: MouseEvent): Promise<void> {
  event.stopPropagation()
  if (!topic.is_mine || props.disabled || isDeletingTopic.value) return

  const confirmed = await requestConfirmation({
    title: 'Delete custom topic?',
    message: `Delete your custom topic "${topic.title}"?`,
    confirmLabel: 'Delete topic',
  })
  if (!confirmed) return

  resetDeleteTopic()
  deleteTopicNotice.value = ''
  deletingTopicId.value = topic.id

  deleteTopic(topic.id, {
    onSuccess: () => {
      deleteTopicNotice.value = 'Your custom topic was deleted.'
      locallyCreatedTopics.value = Object.fromEntries(
        Object.entries(locallyCreatedTopics.value)
          .filter(([id]) => Number(id) !== topic.id),
      )
      emit('update:modelValue', removeTopicId(props.modelValue, topic.id))
    },
    onSettled: () => {
      deletingTopicId.value = null
    },
  })
}

function openSuggestForm(): void {
  resetCreateTopic()
  suggestionTitle.value = searchText.value.trim()
  showSuggestForm.value = !showSuggestForm.value
}

function suggestTopic(): void {
  const title = suggestionTitle.value.trim()
  if (!title || isCreatingTopic.value) return

  createTopic(
    { title },
    {
      onSuccess: (topic) => {
        locallyCreatedTopics.value = {
          ...locallyCreatedTopics.value,
          [topic.id]: {
            id: topic.id,
            title: topic.title,
            subtitle: topic.subtitle,
            is_mine: true,
          },
        }
        if (!isSelected(topic.id)) {
          emit('update:modelValue', toggleTopicId(props.modelValue, topic.id))
        }
        showSuggestForm.value = false
      },
    },
  )
}
</script>

<template>
  <section class="topic-picker" aria-labelledby="mentor-topic-picker-label">
    <label id="mentor-topic-picker-label" class="field-label" for="mentor-topic-search">
      Search Skills / Topics <span class="required-mark">*</span>
    </label>
    <input
      id="mentor-topic-search"
      v-model="searchText"
      class="field-control"
      type="search"
      maxlength="255"
      :disabled="props.disabled"
      :aria-invalid="Boolean(props.error)"
      :aria-describedby="props.error ? props.errorId : undefined"
      placeholder="Search MySQL, Flutter, Laravel..."
      autocomplete="off"
      @blur="emit('blur')"
    />

    <div v-if="visibleTopics.length" class="topic-chip-list" aria-label="Recent topics">
      <div
        v-for="topic in visibleTopics"
        :key="topic.id"
        class="topic-chip-group"
        :class="{
          'topic-chip-group--owned': topic.is_mine,
          'topic-chip-group--selected': isSelected(topic.id),
        }"
      >
        <button
          class="topic-chip"
          :class="{
            'topic-chip--selected': isSelected(topic.id),
            'topic-chip--mine': topic.is_mine,
            'topic-chip--pending': deletingTopicId === topic.id,
          }"
          type="button"
          :aria-pressed="isSelected(topic.id)"
          :disabled="props.disabled || deletingTopicId === topic.id"
          @click="toggleTopic(topic)"
        >
          {{ topic.title }}
        </button>
        <button
          v-if="topic.is_mine"
          class="topic-chip-remove"
          type="button"
          :aria-label="`Delete your topic ${topic.title}`"
          :title="`Delete ${topic.title}`"
          :disabled="props.disabled || isDeletingTopic"
          @click="deleteCustomTopic(topic, $event)"
        >
          <X :size="13" aria-hidden="true" />
        </button>
      </div>
    </div>
    <p v-else-if="isTopicsPending" class="field-hint" role="status">
      Loading the five newest shared topics...
    </p>
    <p v-else-if="isTopicsError" class="field-message field-message--error" role="alert">
      {{ recentTopicsErrorMessage }}
    </p>
    <p v-else class="field-hint">No matching recent topics. You can suggest a new one.</p>

    <p v-if="deleteTopicNotice" class="field-message field-message--success" role="status">
      {{ deleteTopicNotice }}
    </p>
    <p v-if="isDeleteTopicError" class="field-message field-message--error" role="alert">
      {{ deleteTopicErrorMessage }}
    </p>

    <div class="selected-topics">
      <span class="field-label">Your Selected Topics</span>
      <div v-if="selectedTopics.length" class="selected-topic-list">
        <span
          v-for="topic in selectedTopics"
          :key="topic.id"
          class="selected-topic-chip"
        >
          {{ topic.title }}
          <button
            type="button"
            :aria-label="`Remove ${topic.title}`"
            :disabled="props.disabled"
            @click="removeTopic(topic.id)"
          >
            <X :size="13" aria-hidden="true" />
          </button>
        </span>
      </div>
      <p v-else class="field-hint">Select at least one topic for this mentor post.</p>
      <p
        v-if="props.error"
        :id="props.errorId"
        class="field-message field-message--error"
        role="alert"
      >
        {{ props.error }}
      </p>
    </div>

    <BaseButton
      class="suggest-topic-button"
      variant="outline"
      type="button"
      :disabled="props.disabled"
      @click="openSuggestForm"
    >
      <Plus :size="15" aria-hidden="true" />
      {{ showSuggestForm ? 'Cancel Topic Suggestion' : 'Suggest New Topic' }}
    </BaseButton>

    <div v-if="showSuggestForm" class="suggest-topic-form">
      <label class="field-label" for="mentor-suggest-topic-title">New topic name</label>
      <div class="suggest-topic-row">
        <input
          id="mentor-suggest-topic-title"
          v-model="suggestionTitle"
          class="field-control"
          type="text"
          maxlength="255"
          placeholder="Enter a topic to share"
          :disabled="props.disabled || isCreatingTopic"
          @keydown.enter.prevent="suggestTopic"
        />
        <BaseButton
          type="button"
          size="sm"
          :disabled="props.disabled || !suggestionTitle.trim() || isCreatingTopic"
          @click="suggestTopic"
        >
          {{ isCreatingTopic ? 'Adding...' : 'Add Topic' }}
        </BaseButton>
      </div>
      <p v-if="isCreateTopicError" class="field-message field-message--error" role="alert">
        {{ createTopicErrorMessage }}
      </p>
    </div>
  </section>
</template>

<style scoped>
.topic-picker {
  display: grid;
  gap: 10px;
}

.field-label {
  color: var(--text);
  font-size: 13px;
  font-weight: 750;
}

.required-mark {
  color: #dc4860;
}

.field-hint,
.field-message {
  margin: 0;
  color: var(--muted);
  font-size: 12px;
}

.field-message--error {
  color: var(--danger);
}

.field-message--success {
  color: var(--success);
}

.field-control {
  width: 100%;
  min-width: 0;
  min-height: 48px;
  padding: 11px 14px;
  border: 1px solid #dcd8ef;
  border-radius: 11px;
  background: #fff;
  color: var(--text);
  font: inherit;
}

.field-control:focus-visible {
  border-color: var(--purple);
  outline: 2px solid #6c2dea30;
  outline-offset: 1px;
}

.field-control[aria-invalid="true"] {
  border-color: var(--danger);
}

.field-control[aria-invalid="true"]:focus-visible {
  border-color: var(--danger);
  outline-color: #d9405530;
}

.topic-chip-list {
  display: flex;
  flex-wrap: wrap;
  gap: 9px;
}

.topic-chip-group {
  display: inline-flex;
  align-items: center;
  gap: 4px;
}

.topic-chip {
  display: inline-flex;
  align-items: center;
  min-height: 42px;
  padding: 8px 14px;
  border: 1px solid #ded6fa;
  border-radius: 12px;
  background: #fff;
  color: #51447b;
  font: inherit;
  cursor: pointer;
}

.topic-chip--mine:not(.topic-chip--selected) {
  border-color: #ded6fa;
  background: #f1ddf8;
  color: #5727ce;
}

.topic-chip:hover:not(:disabled) {
  border-color: #8c5bea;
  background: #f8f4ff;
}

.topic-chip--selected {
  border-color: #6d35df;
  background: #6d35df;
  color: #fff;
}

.topic-chip-group--owned {
  min-height: 42px;
  gap: 4px;
  padding: 0 7px 0 0;
  border: 1px solid #ded6fa;
  border-radius: 12px;
  background: #f1ddf8;
  color: #5727ce;
}

.topic-chip-group--owned:hover:not(:has(.topic-chip:disabled)) {
  border-color: #8c5bea;
  background: #f8f4ff;
}

.topic-chip-group--owned .topic-chip {
  min-height: 40px;
  padding: 8px 6px 8px 14px;
  border: 0;
  border-radius: 11px;
  background: transparent;
  color: inherit;
}

.topic-chip-group--owned .topic-chip--selected {
  border: 0;
  background: transparent;
  color: #fff;
}

.topic-chip-group--owned.topic-chip-group--selected {
  border-color: #6d35df;
  background: #6d35df;
  color: #fff;
}

.topic-chip-remove {
  display: grid;
  width: 20px;
  height: 20px;
  place-items: center;
  border: 0;
  border-radius: 50%;
  background: transparent;
  color: inherit;
  transition: background 0.2s;
  cursor: pointer;
}

.topic-chip-remove:hover:not(:disabled) {
  background: rgba(87, 39, 206, 0.12);
  color: #c22d48;
}

.topic-chip-remove:disabled {
  cursor: not-allowed;
  opacity: 0.5;
}

.topic-chip-remove:focus-visible {
  position: relative;
  z-index: 1;
  outline: 2px solid #6c2dea;
  outline-offset: 2px;
}

.topic-chip--pending {
  opacity: 0.5;
}

.topic-chip:disabled {
  cursor: not-allowed;
  opacity: 0.6;
}

.selected-topics {
  display: grid;
  gap: 6px;
}

.selected-topic-list {
  display: flex;
  flex-wrap: wrap;
  gap: 8px;
}

.selected-topic-chip {
  display: inline-flex;
  align-items: center;
  gap: 8px;
  padding: 8px 11px;
  border-radius: 999px;
  background: #eee7ff;
  color: #6032c6;
  font-size: 12px;
  font-weight: 750;
}

.selected-topic-chip button {
  display: grid;
  width: 20px;
  height: 20px;
  place-items: center;
  border: 0;
  border-radius: 50%;
  background: transparent;
  color: inherit;
  cursor: pointer;
}

.selected-topic-chip button:hover:not(:disabled) {
  background: #dcd0ff;
}

.suggest-topic-button {
  justify-self: start;
}

.suggest-topic-form {
  display: grid;
  gap: 7px;
  padding: 13px;
  border: 1px solid #e2dafa;
  border-radius: 12px;
  background: #faf8ff;
}

.suggest-topic-row {
  display: grid;
  grid-template-columns: minmax(0, 1fr) auto;
  gap: 8px;
}

@media (max-width: 520px) {
  .suggest-topic-row {
    grid-template-columns: 1fr;
  }
}
</style>
