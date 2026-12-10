<script setup lang="ts">
defineProps<{
  caption?: string
  columns?: readonly string[]
}>()
</script>

<template>
  <table>
    <caption v-if="caption" class="sr-only">{{ caption }}</caption>
    <slot name="colgroup" />
    <thead v-if="columns?.length">
      <tr>
        <th v-for="column in columns" :key="column" scope="col">{{ column }}</th>
      </tr>
    </thead>
    <slot />
  </table>
</template>
