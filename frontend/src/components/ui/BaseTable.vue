<script setup lang="ts">
defineProps<{
  caption?: string
  columns?: readonly string[]
  columnClasses?: readonly (string | undefined)[]
}>()
</script>

<template>
  <table>
    <caption v-if="caption" class="sr-only">{{ caption }}</caption>
    <slot name="colgroup" />
    <thead v-if="columns?.length">
      <tr>
        <th
          v-for="(column, index) in columns"
          :key="column"
          :class="columnClasses?.[index]"
          scope="col"
        >
          {{ column }}
        </th>
      </tr>
    </thead>
    <slot />
  </table>
</template>
