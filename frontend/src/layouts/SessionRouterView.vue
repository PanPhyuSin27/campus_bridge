<script setup lang="ts">
import { VUE_QUERY_CLIENT } from '@tanstack/vue-query'
import { onScopeDispose, provide } from 'vue'
import { RouterView, useRoute } from 'vue-router'
import { authSession } from '@/modules/auth/authToken'
import { protectedSessionVersion } from '@/router'
import { queryClient } from '@/services/queryClient'

const route = useRoute()
const client = queryClient
provide(VUE_QUERY_CLIENT, client)
client.mount()
onScopeDispose(() => client.unmount())
</script>

<template>
  <RouterView v-if="!route.meta.requiresAuth || protectedSessionVersion === authSession.version" />
</template>
