
<script setup lang="ts">
import {
  UserRound,
  GraduationCap,
  CalendarRange,
  BookOpen,
  Layers,
  Tag,
} from '@lucide/vue'

import BaseButton from '@/components/ui/BaseButton.vue'

import type {
  StudentEnrollment,
} from '../../interfaces/studentEnrollment.interface'

defineProps<{
  enrollment: StudentEnrollment | null
  loading: boolean
  error: string
}>()

const emit = defineEmits<{
  close: []
}>()

function getStatusClass(status: string) {
  return `status-${status}`
}
</script>

<template>
  <div class="enrollment-detail">

    <!-- LOADING -->
    <div
      v-if="loading"
      class="loading-state"
    >
      <div class="loading-spinner"></div>
      <p>Loading enrollment details...</p>
    </div>

    <!-- ERROR -->
    <div
      v-else-if="error"
      class="error-state"
    >
      <p>{{ error }}</p>
    </div>

    <!-- DETAIL -->
    <template v-else-if="enrollment">

      <!-- STUDENT INFORMATION -->
      <section class="detail-section">
        <div class="section-heading">
          <UserRound :size="19" />
          <h3>Student Information</h3>
        </div>

        <div class="detail-grid">
          <div class="detail-item">
            <span class="detail-label">Student Name</span>
            <strong>
              {{ enrollment.user?.name ?? '-' }}
            </strong>
          </div>

          <div class="detail-item">
            <span class="detail-label">Email</span>
            <strong class="email-value">
              {{ enrollment.user?.email ?? '-' }}
            </strong>
          </div>
        </div>
      </section>

      <!-- ACADEMIC INFORMATION -->
      <section class="detail-section">
        <div class="section-heading">
          <GraduationCap :size="19" />
          <h3>Academic Information</h3>
        </div>

        <div class="detail-grid">

          <div class="detail-item">
            <span class="detail-label">
              Academic Year
            </span>

            <strong>
              {{ enrollment.academic_year?.name ?? '-' }}
            </strong>
          </div>

          <div class="detail-item">
            <span class="detail-label">
              Year Level
            </span>

            <strong>
              {{ enrollment.year_level?.name ?? '-' }}
            </strong>
          </div>

          <div class="detail-item">
            <span class="detail-label">
              Major
            </span>

            <strong>
              {{ enrollment.major?.name ?? '-' }}
            </strong>
          </div>

          <div class="detail-item">
            <span class="detail-label">
              Semester
            </span>

            <strong>
              {{ enrollment.semester?.name ?? '-' }}
            </strong>
          </div>

          <div class="detail-item">
            <span class="detail-label">
              Enrollment Status
            </span>

            <span
              class="status-badge"
              :class="getStatusClass(enrollment.status)"
            >
              {{ enrollment.status }}
            </span>
          </div>

        </div>
      </section>

      <!-- SUBJECTS -->
      <section class="detail-section">
        <div class="section-heading">
          <BookOpen :size="19" />
          <h3>Subjects</h3>
        </div>

        <div
          v-if="!enrollment.subjects?.length"
          class="no-subjects"
        >
          <BookOpen :size="30" />
          <p>No subjects found for this enrollment.</p>
        </div>

        <div
          v-else
          class="subjects-list"
        >
          <div
            v-for="(item, index) in enrollment.subjects"
            :key="item.subject_offering_id ?? index"
            class="subject-card"
          >
            <div class="subject-number">
              {{ index + 1 }}
            </div>

            <div class="subject-content">
              <div class="subject-header">
                <span class="subject-code">
                  {{ item.subject?.subject_code ?? '-' }}
                </span>
              </div>

              <h4>
                {{ item.subject?.subject_name ?? 'Unnamed Subject' }}
              </h4>

              <p
                v-if="item.subject?.description"
                class="subject-description"
              >
                {{ item.subject.description }}
              </p>

              <div class="subject-offering">
                <Layers :size="13" />
                Offering ID:
                {{ item.subject_offering_id ?? '-' }}
              </div>
            </div>
          </div>
        </div>
      </section>

    </template>

    <!-- FOOTER -->
    <div class="modal-footer">
      <BaseButton
        variant="outline"
        @click="emit('close')"
      >
        Close
      </BaseButton>
    </div>

  </div>
</template>

<style scoped>
.enrollment-detail {
  display: flex;
  flex-direction: column;
  gap: 22px;
  color: #302744;
}

.detail-section {
  display: flex;
  flex-direction: column;
  gap: 14px;
}

.section-heading {
  display: flex;
  align-items: center;
  gap: 9px;
  padding-bottom: 11px;
  border-bottom: 1px solid #f0edf6;
  color: #7138e5;
}

.section-heading h3 {
  margin: 0;
  color: #302744;
  font-size: 15px;
  font-weight: 750;
}

.detail-grid {
  display: grid;
  grid-template-columns: repeat(2, minmax(0, 1fr));
  gap: 14px;
}

.detail-item {
  display: flex;
  flex-direction: column;
  gap: 6px;
  min-width: 0;
  padding: 13px;
  border: 1px solid #f0edf6;
  border-radius: 11px;
  background: #fcfbff;
}

.detail-label {
  color: #8a849b;
  font-size: 11px;
  font-weight: 650;
}

.detail-item strong {
  color: #302744;
  font-size: 13px;
  font-weight: 700;
  word-break: break-word;
}

.email-value {
  overflow-wrap: anywhere;
}

.status-badge {
  display: inline-flex;
  width: fit-content;
  padding: 5px 11px;
  border-radius: 20px;
  font-size: 11px;
  font-weight: 700;
  text-transform: capitalize;
}

.status-active {
  background: #e5f8ef;
  color: #16845b;
}

.status-completed {
  background: #eaf2ff;
  color: #3972c6;
}

.status-withdrawn {
  background: #fff3e5;
  color: #c17a26;
}

.status-suspended {
  background: #fff0f1;
  color: #cf3f55;
}

.subjects-list {
  display: flex;
  flex-direction: column;
  gap: 12px;
}

.subject-card {
  display: flex;
  align-items: flex-start;
  gap: 14px;
  padding: 15px;
  border: 1px solid #eee6fc;
  border-radius: 13px;
  background: #fcfbff;
  transition: border-color 0.2s, transform 0.2s;
}

.subject-card:hover {
  border-color: #d8c4ff;
}

.subject-number {
  display: grid;
  width: 34px;
  height: 34px;
  flex-shrink: 0;
  place-items: center;
  border-radius: 10px;
  background: #f2ecff;
  color: #7138e5;
  font-size: 13px;
  font-weight: 750;
}

.subject-content {
  min-width: 0;
  flex: 1;
}

.subject-header {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 8px;
}

.subject-code {
  display: inline-flex;
  padding: 4px 9px;
  border-radius: 7px;
  background: #eaf2ff;
  color: #3972c6;
  font-size: 11px;
  font-weight: 750;
}

.subject-content h4 {
  margin: 9px 0 0;
  color: #302744;
  font-size: 14px;
  font-weight: 750;
  overflow-wrap: anywhere;
}

.subject-description {
  margin: 7px 0 0;
  color: #8a849b;
  font-size: 12px;
  line-height: 1.6;
}

.subject-offering {
  display: flex;
  align-items: center;
  gap: 5px;
  margin-top: 10px;
  color: #9b93ac;
  font-size: 10px;
}

.no-subjects {
  display: flex;
  min-height: 130px;
  flex-direction: column;
  align-items: center;
  justify-content: center;
  gap: 10px;
  border: 1px dashed #e2ddef;
  border-radius: 12px;
  color: #a49bb6;
}

.no-subjects p {
  margin: 0;
  font-size: 12px;
}

.modal-footer {
  display: flex;
  justify-content: flex-end;
  padding-top: 14px;
  border-top: 1px solid #f0edf6;
}

.loading-state {
  display: flex;
  min-height: 180px;
  flex-direction: column;
  align-items: center;
  justify-content: center;
  gap: 12px;
  color: #8a849b;
  font-size: 13px;
}

.loading-state p {
  margin: 0;
}

.loading-spinner {
  width: 28px;
  height: 28px;
  border: 3px solid #eee8fa;
  border-top-color: #8233f4;
  border-radius: 50%;
  animation: spin 0.8s linear infinite;
}

.error-state {
  padding: 16px;
  border-radius: 10px;
  background: #fff0f1;
  color: #cf3f55;
  font-size: 13px;
}

@keyframes spin {
  to {
    transform: rotate(360deg);
  }
}

@media (max-width: 640px) {
  .detail-grid {
    grid-template-columns: 1fr;
  }
}
</style>
