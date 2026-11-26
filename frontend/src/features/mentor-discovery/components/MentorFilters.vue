<script setup lang="ts">
import { Search, SlidersHorizontal, X } from '@lucide/vue'
import BaseButton from '@/components/ui/BaseButton.vue'
import type {
  MentorFilterOptionSubjectOffering,
  MentorFilterOptions,
  MentorTeachingMode,
} from '../interfaces/mentorDiscovery.interface'

defineProps<{
  options: MentorFilterOptions | null
  loading?: boolean
}>()

const emit = defineEmits<{
  clear: []
}>()

const search = defineModel<string>('search', { default: '' })
const subjectOfferingId = defineModel<number | null>('subjectOfferingId', {
  default: null,
})
const customTopicId = defineModel<number | null>('customTopicId', {
  default: null,
})
const teachingMode = defineModel<MentorTeachingMode | ''>('teachingMode', {
  default: '',
})
const campusLocationId = defineModel<number | null>('campusLocationId', {
  default: null,
})
const availabilityDate = defineModel<string>('availabilityDate', {
  default: '',
})

function subjectOfferingLabel(
  offering: MentorFilterOptionSubjectOffering,
): string {
  const subject = [offering.subject_code, offering.subject_name]
    .filter((value): value is string => Boolean(value))
    .join(' — ')

  const context = [offering.year_level, offering.major]
    .filter((value): value is string => Boolean(value))
    .join(' · ')

  return [subject || `Subject #${offering.id}`, context]
    .filter(Boolean)
    .join(' · ')
}

function campusLocationLabel(location: {
  name: string
  building: string | null
}): string {
  return location.building
    ? `${location.name} · ${location.building}`
    : location.name
}
</script>

<template>
  <div class="mentor-filters" aria-label="Search and filter mentors">
    <label class="search-field">
      <Search :size="17" aria-hidden="true" />
      <span class="sr-only">Search mentors</span>
      <input
        v-model="search"
        type="search"
        maxlength="100"
        placeholder="Search mentors, subjects, or topics..."
      />
    </label>

    <div class="filter-grid">
      <div class="filter-field">
        <label for="mentor-subject-filter">Official subject</label>
        <select
          id="mentor-subject-filter"
          v-model="subjectOfferingId"
          :disabled="loading"
        >
          <option :value="null">All official subjects</option>
          <option
            v-for="offering in options?.subject_offerings ?? []"
            :key="offering.id"
            :value="offering.id"
          >
            {{ subjectOfferingLabel(offering) }}
          </option>
        </select>
      </div>

      <div class="filter-field">
        <label for="mentor-custom-topic-filter">Custom topic</label>
        <select
          id="mentor-custom-topic-filter"
          v-model="customTopicId"
          :disabled="loading"
        >
          <option :value="null">All custom topics</option>
          <option
            v-for="topic in options?.custom_topics ?? []"
            :key="topic.id"
            :value="topic.id"
          >
            {{ topic.title }}{{ topic.subtitle ? ` — ${topic.subtitle}` : '' }}
          </option>
        </select>
      </div>

      <div class="filter-field">
        <label for="mentor-mode-filter">Teaching mode</label>
        <select
          id="mentor-mode-filter"
          v-model="teachingMode"
          :disabled="loading"
        >
          <option value="">All modes</option>
          <option value="online">Online</option>
          <option value="in_person">In-person</option>
          <option value="both">Online &amp; in-person</option>
        </select>
      </div>

      <div class="filter-field">
        <label for="mentor-campus-filter">Campus location</label>
        <select
          id="mentor-campus-filter"
          v-model="campusLocationId"
          :disabled="loading"
        >
          <option :value="null">All locations</option>
          <option
            v-for="location in options?.campus_locations ?? []"
            :key="location.id"
            :value="location.id"
          >
            {{ campusLocationLabel(location) }}
          </option>
        </select>
      </div>

      <div class="filter-field">
        <label for="mentor-date-filter">Available on</label>
        <input
          id="mentor-date-filter"
          v-model="availabilityDate"
          type="date"
        />
      </div>

      <div class="filter-actions">
        <BaseButton variant="ghost" size="sm" @click="emit('clear')">
          <X :size="15" aria-hidden="true" />
          Clear filters
        </BaseButton>
      </div>
    </div>

    <p class="filter-hint">
      <SlidersHorizontal :size="14" aria-hidden="true" />
      Filters search mentors through their eligible published posts. A mentor
      appears once even when several posts match.
    </p>
  </div>
</template>

<style scoped>
.mentor-filters {
  display: grid;
  gap: 13px;
}

.search-field {
  display: flex;
  width: min(430px, 100%);
  min-height: 40px;
  align-items: center;
  gap: 9px;
  padding: 0 12px;
  border: 1px solid #ded7f2;
  border-radius: 10px;
  color: #817998;
  background: #fff;
}

.search-field:focus-within {
  border-color: #966cf0;
  box-shadow: 0 0 0 3px #966cf01a;
}

.search-field input {
  width: 100%;
  min-width: 0;
  border: 0;
  outline: 0;
  background: transparent;
  color: var(--text);
  font: inherit;
}

.filter-grid {
  display: flex;
  flex-wrap: wrap;
  align-items: end;
  gap: 10px;
}

.filter-field {
  display: grid;
  min-width: 155px;
  gap: 5px;
}

.filter-field label {
  color: #716b88;
  font-size: 11px;
  font-weight: 750;
}

.filter-field select,
.filter-field input {
  min-height: 36px;
  padding: 0 9px;
  border: 1px solid #ded7f2;
  border-radius: 9px;
  background: #fff;
  color: var(--text);
  font: inherit;
  font-size: 12px;
}

.filter-field select:focus-visible,
.filter-field input:focus-visible {
  outline: 2px solid #966cf0;
  outline-offset: 1px;
}

.filter-actions {
  display: flex;
  align-items: center;
  min-height: 36px;
}

.filter-hint {
  display: flex;
  align-items: flex-start;
  gap: 6px;
  margin: 0;
  color: #817998;
  font-size: 11px;
  line-height: 1.45;
}

.filter-hint svg {
  flex: none;
  margin-top: 1px;
}

@media (max-width: 700px) {
  .filter-field {
    width: calc(50% - 5px);
    min-width: 0;
  }
}

@media (max-width: 460px) {
  .filter-field {
    width: 100%;
  }
}
</style>
