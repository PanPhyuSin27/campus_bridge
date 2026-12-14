<script setup lang="ts">
import { X } from '@lucide/vue'
import BaseButton from './BaseButton.vue'

withDefaults(defineProps<{
  eyebrow: string
  title: string
  titleId: string
  closeLabel: string
  disabled?: boolean
  autofocus?: boolean
}>(), {
  disabled: false,
  autofocus: false,
})

const emit = defineEmits<{
  close: []
}>()
</script>

<template>
  <header class="form-dialog-heading">
    <div class="form-dialog-heading__copy">
      <p class="form-dialog-heading__eyebrow">{{ eyebrow }}</p>
      <h2 :id="titleId">{{ title }}</h2>
    </div>
    <BaseButton
      variant="ghost"
      :aria-label="closeLabel"
      :disabled="disabled"
      :autofocus="autofocus"
      @click="emit('close')"
    >
      <X :size="18" aria-hidden="true" />
    </BaseButton>
  </header>
</template>

<style scoped>
.form-dialog-heading {
  display: flex;
  min-height: 126px;
  align-items: center;
  justify-content: space-between;
  gap: 15px;
  margin: 0;
  padding: 28px 32px;
  background: linear-gradient(105deg, #f3edff, #e6ddff);
  flex-shrink: 0;
  position: relative;
  z-index: 2;
}

.form-dialog-heading__copy {
  min-width: 0;
}

.form-dialog-heading__eyebrow {
  margin: 0 0;
  color: #6939d2;
  font-size: 12px;
  font-weight: 850;
  letter-spacing: 0.13em;
}

.form-dialog-heading h2 {
  margin: 0;
  font-size: 28px;
  line-height: 1.25;
  letter-spacing: -0.4px;
  overflow-wrap: anywhere;
}

.form-dialog-heading :deep(.base-button) {
  width: 44px;
  height: 44px;
  flex: none;
  padding: 0;
  border-radius: 12px;
}

@media (max-width: 600px) {
  .form-dialog-heading {
    min-height: 104px;
    padding: 20px;
  }

  .form-dialog-heading h2 {
    font-size: 23px;
  }

  .form-dialog-heading :deep(.base-button) {
    width: 44px;
    height: 44px;
  }
}
</style>
