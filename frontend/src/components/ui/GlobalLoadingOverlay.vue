<script setup lang="ts">
import { Component as LoadingOverlay } from 'vue-loading-overlay'
import { isLoadingOverlayActive } from '@/composables/loadingOverlay'
</script>

<template>
  <LoadingOverlay
    v-model:active="isLoadingOverlayActive"
    :can-cancel="false"
    :is-full-page="true"
    :enforce-focus="false"
    :lock-scroll="false"
    loader="spinner"
    color="#8a5be0"
    :height="44"
    :width="44"
    background-color="#fff"
    :opacity="0.76"
    :z-index="10000"
  >
    <template #after>
      <span class="loading-label">Loading...</span>
    </template>
  </LoadingOverlay>
</template>

<style scoped>
:deep(.vl-icon) {
  display: flex;
  flex-direction: column;
  align-items: center;
  gap: 10px;
}

.loading-label {
  color: #5f4b7a;
  font-size: 14px;
  font-weight: 650;
}
</style>
