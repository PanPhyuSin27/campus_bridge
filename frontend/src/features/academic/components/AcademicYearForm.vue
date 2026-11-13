<script setup lang="ts">
import { reactive, watch } from 'vue'

import type {
  AcademicYear,
  AcademicYearFormData,
} from '../types/academic'

import {
  validateAcademicYear,
  type AcademicYearErrors,
} from '../schemas/academicYearSchema'

const props = defineProps<{
  visible: boolean
  academicYear: AcademicYear | null
  loading?: boolean
}>()

const emit = defineEmits<{
  close: []
  submit: [data: AcademicYearFormData]
}>()

const form = reactive<AcademicYearFormData>({
  name: '',
  start_date: '',
  end_date: '',
  is_active: true,
})

const errors = reactive<AcademicYearErrors>({})

function resetErrors() {
  Object.keys(errors).forEach((key) => {
    delete errors[key as keyof AcademicYearErrors]
  })
}

function resetForm() {
  form.name = ''
  form.start_date = ''
  form.end_date = ''
  form.is_active = true

  resetErrors()
}

watch(
  () => [props.visible, props.academicYear] as const,
  ([visible, academicYear]) => {
    if (!visible) return

    resetErrors()

    if (academicYear) {
      form.name = academicYear.name
      form.start_date = academicYear.start_date
      form.end_date = academicYear.end_date
      form.is_active = academicYear.is_active
    } else {
      resetForm()
    }
  },
  { immediate: true },
)

function handleSubmit() {
  resetErrors()

  const validationErrors = validateAcademicYear(form)

  Object.assign(errors, validationErrors)

  if (Object.keys(validationErrors).length > 0) {
    return
  }

  emit('submit', {
    name: form.name.trim(),
    start_date: form.start_date,
    end_date: form.end_date,
    is_active: form.is_active,
  })
}

function handleClose() {
  resetForm()
  emit('close')
}
</script>

<template>
  <div
    v-if="visible"
    class="modal-backdrop-custom"
    @click.self="handleClose"
  >
    <div class="academic-modal">
      <div class="modal-header-custom">
        <div>
          <h5 class="mb-1">
            {{ academicYear ? 'Edit Academic Year' : 'Add Academic Year' }}
          </h5>

          <p class="text-muted small mb-0">
            Enter academic year information
          </p>
        </div>

        <button
          type="button"
          class="btn-close"
          aria-label="Close"
          @click="handleClose"
        ></button>
      </div>

      <form @submit.prevent="handleSubmit">
        <div class="modal-body-custom">
          <div class="mb-3">
            <label class="form-label">
              Academic Year Name
              <span class="text-danger">*</span>
            </label>

            <input
              v-model="form.name"
              type="text"
              class="form-control"
              placeholder="Example: 2025-2026"
              maxlength="20"
            />

            <small v-if="errors.name" class="text-danger">
              {{ errors.name }}
            </small>
          </div>

          <div class="mb-3">
            <label class="form-label">
              Start Date
              <span class="text-danger">*</span>
            </label>

            <input
              v-model="form.start_date"
              type="date"
              class="form-control"
            />

            <small v-if="errors.start_date" class="text-danger">
              {{ errors.start_date }}
            </small>
          </div>

          <div class="mb-3">
            <label class="form-label">
              End Date
              <span class="text-danger">*</span>
            </label>

            <input
              v-model="form.end_date"
              type="date"
              class="form-control"
            />

            <small v-if="errors.end_date" class="text-danger">
              {{ errors.end_date }}
            </small>
          </div>

          <div class="form-check form-switch">
            <input
              id="academic-active"
              v-model="form.is_active"
              class="form-check-input"
              type="checkbox"
            />

            <label class="form-check-label" for="academic-active">
              Active Academic Year
            </label>
          </div>
        </div>

        <div class="modal-footer-custom">
          <button
            type="button"
            class="btn btn-light"
            :disabled="loading"
            @click="handleClose"
          >
            Cancel
          </button>

          <button
            type="submit"
            class="btn btn-primary"
            :disabled="loading"
          >
            <span
              v-if="loading"
              class="spinner-border spinner-border-sm me-2"
            ></span>

            {{ academicYear ? 'Update' : 'Create' }}
          </button>
        </div>
      </form>
    </div>
  </div>
</template>

<style scoped>
.modal-backdrop-custom {
  position: fixed;
  inset: 0;
  z-index: 1050;
  background: rgba(25, 20, 40, 0.45);
  display: flex;
  align-items: center;
  justify-content: center;
  padding: 16px;
}

.academic-modal {
  width: 100%;
  max-width: 520px;
  background: white;
  border-radius: 16px;
  box-shadow: 0 20px 60px rgba(0, 0, 0, 0.15);
  overflow: hidden;
}

.modal-header-custom,
.modal-footer-custom {
  padding: 20px 24px;
  display: flex;
  align-items: center;
  justify-content: space-between;
}

.modal-header-custom {
  border-bottom: 1px solid #eee;
}

.modal-body-custom {
  padding: 24px;
}

.modal-footer-custom {
  border-top: 1px solid #eee;
  justify-content: flex-end;
  gap: 10px;
}

.btn-primary {
  background: #7138e5;
  border-color: #7138e5;
}

.btn-primary:hover {
  background: #5c2bc4;
  border-color: #5c2bc4;
}
</style>
