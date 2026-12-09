<script setup lang="ts">
import { onBeforeUnmount, onMounted, ref } from 'vue'
import { ArrowUp } from '@lucide/vue'

const isVisible = ref(false)

function updateVisibility(): void {
  isVisible.value = window.scrollY > 280
}

function scrollToTop(): void {
  const reduceMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches

  window.scrollTo({
    top: 0,
    behavior: reduceMotion ? 'auto' : 'smooth',
  })
}

onMounted(() => {
  updateVisibility()
  window.addEventListener('scroll', updateVisibility, { passive: true })
})

onBeforeUnmount(() => {
  window.removeEventListener('scroll', updateVisibility)
})
</script>

<template>
  <Transition name="scroll-to-top">
    <button
      v-if="isVisible"
      type="button"
      class="scroll-to-top-button"
      aria-label="Scroll to top"
      title="Scroll to top"
      @click="scrollToTop"
    >
      <ArrowUp :size="19" aria-hidden="true" />
    </button>
  </Transition>
</template>

<style scoped>
.scroll-to-top-button {
  position: fixed;
  z-index: 30;
  right: 24px;
  bottom: 24px;
  display: grid;
  width: 44px;
  height: 44px;
  padding: 0;
  place-items: center;
  border: 1px solid #ded5f5;
  border-radius: 50%;
  background: #fff;
  color: #6e35d7;
  box-shadow: 0 4px 16px #24154424;
  transition: background-color 160ms ease, color 160ms ease, transform 160ms ease;
}

.scroll-to-top-button:hover {
  transform: translateY(-2px);
  background: #8f65eb88;
}

.scroll-to-top-button:focus-visible {
  outline: 3px solid #8f65eb88;
  outline-offset: 3px;
}

.scroll-to-top-enter-active,
.scroll-to-top-leave-active {
  transition: opacity 160ms ease, transform 160ms ease;
}

.scroll-to-top-enter-from,
.scroll-to-top-leave-to {
  transform: translateY(8px);
  opacity: 0;
}

@media (max-width: 760px) {
  .scroll-to-top-button {
    right: 16px;
    bottom: 16px;
  }
}

@media (prefers-reduced-motion: reduce) {
  .scroll-to-top-button,
  .scroll-to-top-enter-active,
  .scroll-to-top-leave-active {
    transition: none;
  }
}
</style>
