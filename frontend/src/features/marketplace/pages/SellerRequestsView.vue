<script setup lang="ts">
import { RouterLink } from "vue-router";
import BaseButton from "@/components/ui/BaseButton.vue";
import BaseEmptyState from "@/components/ui/BaseEmptyState.vue";
</script>

<template>
  <BaseEmptyState role="alert" title="Marketplace history link is unavailable" description="Open My Posts to select an item and view its history.">
    <template #action>
      <RouterLink :to="{ name: 'seller-requests-list' }" custom v-slot="{ navigate }">
        <BaseButton variant="outline" @click="navigate">Back to My Posts</BaseButton>
      </RouterLink>
    </template>
  </BaseEmptyState>
</template>
