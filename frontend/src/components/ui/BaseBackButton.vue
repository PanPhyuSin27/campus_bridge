<script setup lang="ts">
import { useRouter } from 'vue-router'
import { ArrowLeft } from '@lucide/vue'

const router = useRouter()

const props = withDefaults(
  defineProps<{
    label?: string
    to?: string
    useHistory?: boolean
  }>(),
  {
    label: 'Back',
    to: '/admin/academics',
  },
)

function goBack() {
  if (props.useHistory) router.back()
  else router.push(props.to)
}
</script>

<template>
  <button
    type="button"
    class="base-back-button"
    @click="goBack"
  >
    <ArrowLeft :size="17" />
    <span>{{ label }}</span>
  </button>
</template>

<style scoped>
.base-back-button {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  gap: 6px;
  padding: 10px 15px;
  border: 1px solid var(--button-outline-border);
  border-radius: 10px;
  background: var(--button-outline-background);
  color: var(--button-outline-color);
  font: inherit;
  font-weight: 750;
  white-space: nowrap;
  cursor: pointer;
  transition:
    border-color 160ms ease,
    background-color 160ms ease,
    color 160ms ease;
}

.base-back-button:hover {
  filter: brightness(1.07);
}

.base-back-button:focus-visible {
  outline: 2px solid var(--button-focus-outline);
  outline-offset: 2px;
}

.base-back-button:disabled {
  opacity: 0.45;
  cursor: not-allowed;
}
</style>
