<script setup lang="ts">
import { computed, ref } from 'vue'
import BaseButton from '@/components/ui/BaseButton.vue'
import type { CustomTopic } from '../interfaces/customTopic.interface'
import { useCreateCustomTopic } from '../mutations/useCreateCustomTopic'
import { useRecentCustomTopics } from '../queries/useRecentCustomTopics'

const props = withDefaults(
  defineProps<{
    modelValue: number | null
    disabled?: boolean
  }>(),
  { disabled: false },
)

const emit = defineEmits<{
  'update:modelValue': [value: number | null]
}>()

const searchText = ref('')
const showSuggestions = ref(false)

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
} = useCreateCustomTopic()

const normalizedSearch = computed(() => searchText.value.trim().toLocaleLowerCase())

const matchingTopics = computed(() => {
  if (!normalizedSearch.value) return []

  return (recentTopics.value ?? []).filter((topic) => {
    const searchableText = [topic.title, topic.subtitle, topic.description]
      .filter(Boolean)
      .join(' ')
      .toLocaleLowerCase()

    return searchableText.includes(normalizedSearch.value)
  })
})

const exactRecentTopicExists = computed(() =>
  (recentTopics.value ?? []).some(
    (topic) => topic.title.trim().toLocaleLowerCase() === normalizedSearch.value,
  ),
)

function handleInput(): void {
  showSuggestions.value = true
  emit('update:modelValue', null)
}

function selectTopic(topic: CustomTopic): void {
  searchText.value = topic.title
  showSuggestions.value = false
  emit('update:modelValue', topic.id)
}

function addCustomTopic(): void {
  const title = searchText.value.trim()

  if (!title || exactRecentTopicExists.value || isCreatingTopic.value) return

  createTopic(
    { title },
    {
      onSuccess: (topic) => selectTopic(topic),
    },
  )
}
</script>

<template>
  <div class="topic-picker">
    <label class="field-label" for="custom-topic-search">Learning topic</label>
    <p class="field-hint">
      Type to find one of the five recent topics, or add a new shared topic.
    </p>

    <div class="topic-entry">
      <div class="input-row">
        <input
          id="custom-topic-search"
          v-model="searchText"
          class="field-control"
          type="text"
          maxlength="255"
          role="combobox"
          aria-autocomplete="list"
          aria-controls="custom-topic-suggestions"
          :aria-expanded="showSuggestions && matchingTopics.length > 0"
          :disabled="props.disabled"
          placeholder="Start typing a topic..."
          @input="handleInput"
          @focus="showSuggestions = normalizedSearch.length > 0"
          @keydown.esc="showSuggestions = false"
        />

        <BaseButton
          type="button"
          size="sm"
          :disabled="
            props.disabled ||
            !normalizedSearch ||
            exactRecentTopicExists ||
            isCreatingTopic
          "
          @click="addCustomTopic"
        >
          {{ isCreatingTopic ? 'Adding...' : 'Add' }}
        </BaseButton>
      </div>

      <ul
        v-if="showSuggestions && matchingTopics.length"
        id="custom-topic-suggestions"
        class="suggestion-list"
        role="listbox"
        aria-label="Recent topic suggestions"
      >
        <li v-for="topic in matchingTopics" :key="topic.id" role="option">
          <button
            class="suggestion-option"
            type="button"
            :aria-selected="props.modelValue === topic.id"
            @mousedown.prevent
            @click="selectTopic(topic)"
          >
            <span>{{ topic.title }}</span>
            <small v-if="topic.subtitle">{{ topic.subtitle }}</small>
          </button>
        </li>
      </ul>
    </div>

    <p v-if="isTopicsPending" class="field-hint" role="status">
      Loading recent topics...
    </p>
    <p v-else-if="isTopicsError" class="field-message field-message--error" role="alert">
      {{ topicsError?.message || 'Recent topics could not be loaded.' }}
      You can still add a new one.
    </p>
    <p
      v-else-if="normalizedSearch && !matchingTopics.length"
      class="field-hint"
    >
      No recent topic matches. Use Add to create this topic.
    </p>
    <p v-if="isCreateTopicError" class="field-message field-message--error" role="alert">
      {{ createTopicError?.message || 'Could not add the topic.' }}
    </p>
  </div>
</template>

<style scoped>
.topic-picker {
  display: grid;
  gap: 6px;
}

.field-label {
  color: var(--text);
  font-size: 12px;
  font-weight: 750;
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

.topic-entry {
  position: relative;
}

.input-row {
  display: grid;
  grid-template-columns: minmax(0, 1fr) auto;
  align-items: center;
  gap: 8px;
}

.field-control {
  width: 100%;
  min-width: 0;
  min-height: 42px;
  padding: 9px 11px;
  border: 1px solid var(--line);
  border-radius: 10px;
  background: #fff;
  color: var(--text);
  font: inherit;
}

.field-control:focus-visible {
  border-color: var(--purple);
  outline: 2px solid #6c2dea30;
  outline-offset: 1px;
}

.suggestion-list {
  position: absolute;
  z-index: 5;
  top: calc(100% + 5px);
  right: 0;
  left: 0;
  max-height: 220px;
  margin: 0;
  padding: 5px;
  overflow-y: auto;
  border: 1px solid var(--line);
  border-radius: 10px;
  background: #fff;
  box-shadow: 0 10px 25px #2014381a;
  list-style: none;
}

.suggestion-option {
  display: grid;
  width: 100%;
  gap: 2px;
  padding: 9px 10px;
  border: 0;
  border-radius: 7px;
  background: transparent;
  color: var(--text);
  text-align: left;
  cursor: pointer;
}

.suggestion-option:hover,
.suggestion-option:focus-visible {
  outline: none;
  background: #f3edff;
}

.suggestion-option small {
  color: var(--muted);
}
</style>
