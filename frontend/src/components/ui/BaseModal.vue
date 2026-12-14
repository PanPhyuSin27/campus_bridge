<script lang="ts">
const openModals = new Set<symbol>()
</script>
<script setup lang="ts">
import { X } from '@lucide/vue'
import { nextTick, onBeforeUnmount, useId, useTemplateRef, watch } from 'vue'

const props = withDefaults(
  defineProps<{
    modelValue: boolean
    title: string
    eyebrow?: string
    subtitle?: string
    manageFocus?: boolean
    dismissible?: boolean
    closeOnEscape?: boolean
  }>(),
  {
    subtitle: '',
    dismissible: true,
  },
)

const emit = defineEmits<{
  'update:modelValue': [value: boolean]
  close: []
}>()

const dialog = useTemplateRef<HTMLElement>('dialog')
const closeButton = useTemplateRef<HTMLButtonElement>('close-button')
const titleId = useId()
const modalId = Symbol()
let opener: HTMLElement | null = null

function updateScrollLock(isOpen: boolean) {
  if (isOpen) openModals.add(modalId)
  else openModals.delete(modalId)
  document.documentElement.classList.toggle('modal-open', openModals.size > 0)
  document.body.classList.toggle('modal-open', openModals.size > 0)
}

function restoreFocus() {
  if (opener?.isConnected) opener.focus({ preventScroll: true })
  opener = null
}

function onDialogKeydown(event: KeyboardEvent) {
  const active = document.activeElement
  if (!dialog.value || [...openModals].at(-1) !== modalId || active?.closest('dialog[open]')) return

  if (event.key === 'Escape') {
    event.preventDefault()
    if (props.closeOnEscape) {
      event.stopPropagation()
      closeModal()
    }
    return
  }

  if (event.key === 'Tab') {
    const controls = [...dialog.value.querySelectorAll<HTMLElement>(
      'button:not(:disabled), input:not(:disabled), textarea:not(:disabled), select:not(:disabled), a[href], [tabindex="0"]',
    )].filter((element) => element.tabIndex >= 0 && element.getClientRects().length > 0)
    const first = controls[0]
    const last = controls.at(-1)
    if (!first || !last) {
      event.preventDefault()
    } else if (active === dialog.value || !dialog.value.contains(active)) {
      event.preventDefault()
      const target = event.shiftKey ? last : first
      target.focus()
    } else if (event.shiftKey && active === first) {
      event.preventDefault()
      last.focus()
    } else if (!event.shiftKey && active === last) {
      event.preventDefault()
      first.focus()
    }
  }
}

watch(
  () => props.modelValue,
  async (isOpen) => {
    if (typeof document === 'undefined') return

    updateScrollLock(isOpen)

    if (!props.manageFocus) return
    if (isOpen) {
      document.addEventListener('keydown', onDialogKeydown)
      opener = document.activeElement instanceof HTMLElement ? document.activeElement : null
      await nextTick()
      if (!props.modelValue) return
      if (closeButton.value && !closeButton.value.disabled) closeButton.value.focus()
      else dialog.value?.focus()
    } else {
      document.removeEventListener('keydown', onDialogKeydown)
      restoreFocus()
    }
  },
  { immediate: true },
)

onBeforeUnmount(() => {
  if (typeof document === 'undefined') return

  document.removeEventListener('keydown', onDialogKeydown)
  updateScrollLock(false)
  restoreFocus()
})

function closeModal() {
  if (!props.dismissible) return
  emit('update:modelValue', false)
  emit('close')
}
</script>

<template>
  <Teleport to="body">
    <Transition name="modal">
      <div
        v-if="modelValue"
        class="modal-overlay"
      >
        <section
          ref="dialog"
          class="modal-container"
          role="dialog"
          aria-modal="true"
          :aria-labelledby="titleId"
          tabindex="-1"
        >
          <header
            class="modal-header"
            :class="{ 'modal-header--form': eyebrow }"
          >
            <div class="modal-heading">
              <p v-if="eyebrow" class="modal-eyebrow">
                {{ eyebrow }}
              </p>
              <h2 :id="titleId">
                {{ title }}
              </h2>

              <p v-if="subtitle" class="modal-subtitle">
                {{ subtitle }}
              </p>
            </div>

            <button
              ref="close-button"
              type="button"
              class="close-button"
              aria-label="Close modal"
              :disabled="!dismissible"
              @click="closeModal"
            >
              <X :size="20" />
            </button>
          </header>

          <div class="modal-body">
            <slot />
          </div>
          <footer v-if="$slots.footer" class="modal-footer">
            <slot name="footer" />
          </footer>
        </section>
      </div>
    </Transition>
  </Teleport>
</template>

<style scoped>
/* ==========================================
   MODAL OVERLAY
========================================== */

.modal-overlay {
  position: fixed;
  inset: 0;
  z-index: 1000;

  display: flex;
  align-items: center;
  justify-content: center;

  box-sizing: border-box;
  padding: 20px;

  /* Important: overlay must not scroll */
  overflow: hidden;

  background: rgb(30 20 50 / 50%);
  backdrop-filter: blur(3px);
  -webkit-backdrop-filter: blur(3px);

  scrollbar-width: none !important;
  -ms-overflow-style: none !important;
}

.modal-overlay::-webkit-scrollbar {
  display: none !important;
  width: 0 !important;
  height: 0 !important;
}

/* ==========================================
   MODAL CONTAINER
========================================== */

.modal-container {
  display: flex;
  flex-direction: column;

  width: 100%;
  max-width: 620px;
  max-height: calc(100vh - 40px);
  max-height: calc(100dvh - 40px);
  min-height: 0;

  /* Container must not scroll */
  overflow: hidden;

  border: 1px solid #e6e4f5;
  border-radius: 16px;

  background: #ffffff;
  box-shadow: 0 20px 60px rgb(30 20 50 / 20%);
}

/* ==========================================
   MODAL HEADER
========================================== */

.modal-header {
  position: relative;
  z-index: 2;

  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 15px;

  flex-shrink: 0;
  padding: 18px 22px;

  border-bottom: 1px solid #eae6f2;
  background: #ffffff;
}

.modal-header--form {
  min-height: 100px;
  padding: 20px 26px;
  border-bottom: 0;
  background: #f0eaff;
}

.modal-heading {
  min-width: 0;
  overflow-wrap: anywhere;
}

.modal-eyebrow {
  margin: 0 0 4px;
  color: #6939d2;
  font-size: 11px;
  font-weight: 850;
  letter-spacing: 0.13em;
  text-transform: uppercase;
}

.modal-header--form .modal-heading h2 {
  color: #172244;
  font-size: 22px;
  line-height: 1.25;
}

.modal-header--form .modal-subtitle {
  color: #77718f;
  font-size: 13px;
}

.modal-heading h2 {
  margin: 0;
  color: #302744;
  font-size: 18px;
  font-weight: 750;
}

.modal-subtitle {
  margin: 5px 0 0;
  color: #8a849b;
  font-size: 13px;
}

/* ==========================================
   CLOSE BUTTON
========================================== */

.close-button {
  display: grid;
  width: 35px;
  height: 35px;
  flex-shrink: 0;
  place-items: center;

  border: 0;
  border-radius: 9px;

  background: #f2eeff;
  color: #652ece;

  cursor: pointer;
  transition: background 0.2s ease;
}

.close-button:hover {
  background: #e9e0ff;
}

/* ==========================================
   MODAL BODY
   Only this section can scroll
========================================== */
.modal-body {
  flex: 1 1 auto;
  min-height: 0;
  padding: 22px;

  overflow-y: scroll;
  overflow-x: hidden;

  scrollbar-width: none !important;
  -ms-overflow-style: none !important;

  overscroll-behavior: contain;
}

.modal-body::-webkit-scrollbar {
  display: none !important;
  width: 0 !important;
  height: 0 !important;
}

.modal-footer {
  display: flex;
  flex: none;
  flex-wrap: wrap;
  justify-content: flex-end;
  gap: 8px;
  padding: 12px 22px;
  border-top: 1px solid #eae6f2;
  background: #fff;
}

/* ==========================================
   TRANSITIONS
========================================== */

.modal-enter-active,
.modal-leave-active {
  transition: opacity 0.2s ease;
}

.modal-enter-active .modal-container,
.modal-leave-active .modal-container {
  transition: transform 0.2s ease;
}

.modal-enter-from,
.modal-leave-to {
  opacity: 0;
}

.modal-enter-from .modal-container,
.modal-leave-to .modal-container {
  transform: translateY(12px);
}

/* ==========================================
   RESPONSIVE
========================================== */

@media (max-width: 540px) {
  .modal-overlay {
    padding: 12px;
  }

  .modal-container {
    max-height: calc(100vh - 24px);
    max-height: calc(100dvh - 24px);
  }

  .modal-header {
    padding: 16px;
  }

  .modal-header--form {
    min-height: 84px;
    padding: 16px;
  }

  .modal-header--form .modal-heading h2 {
    font-size: 20px;
  }

  .modal-body {
    padding: 16px;
  }

  .modal-footer {
    padding: 10px 16px;
  }
}
</style>
