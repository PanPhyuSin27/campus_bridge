<template>
  <SessionRouterView :key="authSession.version" />
  <GlobalLoadingOverlay />
  <AppToast />
  <ScrollToTopButton />
</template>

<script setup lang="ts">
import { watch } from 'vue'
import AppToast from '@/components/ui/AppToast.vue'
import GlobalLoadingOverlay from '@/components/ui/GlobalLoadingOverlay.vue'
import ScrollToTopButton from '@/components/ui/ScrollToTopButton.vue'
import SessionRouterView from '@/layouts/SessionRouterView.vue'
import { authSession } from '@/modules/auth/authToken'
import { useConfirmationDialog } from '@/composables/useConfirmationDialog'
import { useToast } from '@/composables/useToast'

const confirmation = useConfirmationDialog()
const toast = useToast()
watch(authSession, () => {
  confirmation.cancel()
  toast.clearAll()
}, { flush: 'sync' })
</script>
