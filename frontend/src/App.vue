<template>
  <RouterView />
  <AppToast />
  <ScrollToTopButton />
</template>

<script setup lang="ts">
import AppToast from '@/components/ui/AppToast.vue'
import ScrollToTopButton from '@/components/ui/ScrollToTopButton.vue'
</script>
