<script setup lang="ts">
import { computed } from 'vue'
import { Bookmark, BookmarkCheck } from '@lucide/vue'
import BaseButton from '@/components/ui/BaseButton.vue'

const props = withDefaults(
  defineProps<{
    saved: boolean
    materialTitle: string
    disabled?: boolean
  }>(),
  { disabled: false },
)

const emit = defineEmits<{
  toggle: []
}>()

const actionLabel = computed(() =>
  props.saved
    ? `Remove ${props.materialTitle} from bookmarks`
    : `Save ${props.materialTitle} to bookmarks`,
)
</script>

<template>
  <BaseButton
    variant="ghost"
    size="sm"
    class="bookmark-button"
    :class="{ 'bookmark-button--saved': saved }"
    :title="saved ? 'Remove from bookmarks' : 'Save to bookmarks'"
    :aria-label="actionLabel"
    :aria-pressed="saved"
    :disabled="disabled"
    @click="emit('toggle')"
  >
    <BookmarkCheck v-if="saved" :size="15" aria-hidden="true" />
    <Bookmark v-else :size="15" aria-hidden="true" />
    {{ saved ? 'Unsave' : 'Save' }}
  </BaseButton>
</template>

<style scoped>
.bookmark-button {
  transition: border-color 160ms ease, background-color 160ms ease, color 160ms ease;
}

.bookmark-button--saved {
  background: #f8f5ff;
  border-color: #c9b8f3;
  color: var(--purple);
}
</style>
