<script setup lang="ts">
import { computed } from 'vue'
import { Search } from '@lucide/vue'
import ClearFiltersButton from '@/components/ui/ClearFiltersButton.vue'
import type {
  MentorFilterOptions,
  MentorTopicType,
} from '../interfaces/mentorDiscovery.interface'

const props = defineProps<{
  options: MentorFilterOptions | null
  loading?: boolean
}>()

const emit = defineEmits<{
  clear: []
}>()

const search = defineModel<string>('search', { default: '' })
const topicType = defineModel<MentorTopicType | ''>('topicType', { default: '' })
const academicYearId = defineModel<number | null>('academicYearId', { default: null })
const yearLevelId = defineModel<number | null>('yearLevelId', { default: null })
const availabilityDate = defineModel<string>('availabilityDate', { default: '' })

const academicYearOptions = computed(() => {
  const options = new Map<number, string>()

  for (const offering of props.options?.subject_offerings ?? []) {
    if (offering.academic_year_id !== null) {
      options.set(offering.academic_year_id, offering.academic_year ?? 'Unnamed year')
    }
  }

  return [...options].map(([id, name]) => ({ id, name }))
})

const yearLevelOptions = computed(() => {
  const options = new Map<number, string>()

  for (const offering of props.options?.subject_offerings ?? []) {
    if (
      offering.year_level_id !== null
      && (!academicYearId.value || offering.academic_year_id === academicYearId.value)
    ) {
      options.set(offering.year_level_id, offering.year_level ?? 'Unnamed level')
    }
  }

  return [...options].map(([id, name]) => ({ id, name }))
})

const hasActiveFilters = computed(() => Boolean(
  search.value.trim()
  || topicType.value
  || academicYearId.value
  || yearLevelId.value
  || availabilityDate.value,
))
</script>

<template>
  <div class="mentor-filters" role="group" aria-label="Search and filter mentors">
    <label class="search-field">
      <Search :size="16" aria-hidden="true" />
      <span class="sr-only">Search mentors</span>
      <input
        v-model="search"
        type="search"
        maxlength="100"
        placeholder="Search mentors, subjects, or topics..."
      />
    </label>

    <div class="filter-grid" role="group" aria-label="Mentor filters">
      <label class="filter-field">
        <span class="sr-only">Filter by topic type</span>
        <select id="mentor-topic-type-filter" v-model="topicType" :disabled="loading">
          <option value="">All topics</option>
          <option value="official">Official subjects</option>
          <option value="custom">Custom topics</option>
        </select>
      </label>

      <label class="filter-field">
        <span class="sr-only">Filter by academic year</span>
        <select
          id="mentor-academic-year-filter"
          v-model="academicYearId"
          :disabled="loading || topicType === 'custom' || !academicYearOptions.length"
        >
          <option :value="null">All years</option>
          <option v-for="option in academicYearOptions" :key="option.id" :value="option.id">
            {{ option.name }}
          </option>
        </select>
      </label>

      <label class="filter-field">
        <span class="sr-only">Filter by year level</span>
        <select
          id="mentor-year-level-filter"
          v-model="yearLevelId"
          :disabled="loading || topicType === 'custom' || !academicYearId || !yearLevelOptions.length"
        >
          <option :value="null">All levels</option>
          <option v-for="option in yearLevelOptions" :key="option.id" :value="option.id">
            {{ option.name }}
          </option>
        </select>
      </label>

      <label class="filter-field filter-field--date">
        <span class="sr-only">Filter by availability date</span>
        <input
          id="mentor-date-filter"
          v-model="availabilityDate"
          type="date"
          aria-label="Available on"
        />
      </label>

      <ClearFiltersButton v-if="hasActiveFilters" @clear="emit('clear')" />
    </div>
  </div>
</template>

<style scoped>
.mentor-filters {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  justify-content: space-between;
  gap: 10px 14px;
}

.search-field {
  display: flex;
  flex: 1 1 260px;
  width: min(350px, 100%);
  min-width: 200px;
  min-height: 38px;
  align-items: center;
  gap: 8px;
  padding: 0 10px;
  border: 1px solid #dcd8ef;
  border-radius: 8px;
  background: #fff;
  color: #817998;
}

.search-field:focus-within {
  border-color: #966cf0;
  box-shadow: 0 0 0 3px #966cf01a;
}

.search-field input {
  width: 100%;
  min-width: 0;
  padding: 0;
  border: 0;
  outline: 0;
  background: transparent;
  color: var(--text);
  font: inherit;
  font-size: 12px;
}

.filter-grid {
  display: flex;
  flex: 0 1 auto;
  flex-wrap: wrap;
  align-items: center;
  justify-content: flex-end;
  gap: 8px;
  margin-left: auto;
}

.filter-field {
  display: block;
  min-width: 0;
}

.filter-field select,
.filter-field input {
  width: 145px;
  min-height: 36px;
  padding: 0 9px;
  border: 1px solid #dcd8ef;
  border-radius: 8px;
  background: #fff;
  color: var(--text);
  font: inherit;
  font-size: 11px;
}

.filter-field--date input {
  width: 150px;
}

.filter-field select:focus-visible,
.filter-field input:focus-visible {
  outline: 2px solid #966cf0;
  outline-offset: 1px;
}

.filter-field select:disabled {
  border-color: #e7e3ed;
  background: #f5f4f8;
  color: #9994a6;
  cursor: not-allowed;
}

@media (max-width: 760px) {
  .mentor-filters {
    align-items: stretch;
    flex-direction: column;
  }

  .search-field {
    flex-basis: auto;
    width: 100%;
  }

  .filter-grid {
    justify-content: flex-start;
    margin-left: 0;
  }

  .filter-field {
    flex: 1 1 145px;
  }

  .filter-field select,
  .filter-field input,
  .filter-field--date input {
    width: 100%;
  }
}

@media (max-width: 460px) {
  .filter-field {
    flex-basis: 100%;
  }
}
</style>
