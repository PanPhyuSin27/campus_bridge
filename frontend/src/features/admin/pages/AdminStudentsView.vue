<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import { useQuery, useQueryClient } from '@tanstack/vue-query'
import { useMutation } from '@tanstack/vue-query'
import { Search, ShieldCheck, ShieldX, Trash2, UserCog } from '@lucide/vue'
import BaseButton from '@/components/ui/BaseButton.vue'
import BaseCard from '@/components/ui/BaseCard.vue'
import BaseEmptyState from '@/components/ui/BaseEmptyState.vue'
import {
  deleteStudent,
  fetchAllStudents,
  updateStudent,
  type AdminStudent,
  type StudentUpdatePayload,
} from '@/features/admin/api/adminStudents.api'

const queryClient = useQueryClient()

const searchQuery = ref('')
const statusFilter = ref('all')
const selectedStudentId = ref<number | null>(null)
const draftName = ref('')
const draftEmail = ref('')
const isSaving = ref(false)

const { data, isLoading, isError } = useQuery({
  queryKey: ['admin-students'],
  queryFn: fetchAllStudents,
})

const students = computed(() => data.value ?? [])

const filteredStudents = computed(() => {
  const query = searchQuery.value.trim().toLowerCase()

  return students.value.filter((student) => {
    const matchesSearch =
      !query ||
      student.name.toLowerCase().includes(query) ||
      student.email.toLowerCase().includes(query)

    const matchesStatus =
      statusFilter.value === 'all' || student.status === statusFilter.value

    return matchesSearch && matchesStatus
  })
})

const selectedStudent = computed(() => {
  if (!filteredStudents.value.length) {
    return null
  }

  return (
    filteredStudents.value.find((student) => student.id === selectedStudentId.value) ??
    filteredStudents.value[0]
  )
})

watch(
  filteredStudents,
  (nextStudents) => {
    if (!nextStudents?.length) {
      selectedStudentId.value = null
      return
    }

    const current = nextStudents.find((student) => student.id === selectedStudentId.value)
    const fallbackStudent = nextStudents[0]

    if (!current && fallbackStudent) {
      selectedStudentId.value = fallbackStudent.id
    }
  },
  { immediate: true },
)

watch(
  selectedStudent,
  (student) => {
    if (!student) {
      draftName.value = ''
      draftEmail.value = ''
      return
    }

    draftName.value = student.name
    draftEmail.value = student.email
  },
  { immediate: true },
)

const updateMutation = useMutation({
  mutationFn: ({ studentId, payload }: { studentId: number; payload: StudentUpdatePayload }) =>
    updateStudent(studentId, payload),
  onSuccess: () => {
    queryClient.invalidateQueries({ queryKey: ['admin-students'] })
    queryClient.invalidateQueries({ queryKey: ['admin-dashboard-students'] })
  },
})

const deleteMutation = useMutation({
  mutationFn: (studentId: number) => deleteStudent(studentId),
  onSuccess: () => {
    queryClient.invalidateQueries({ queryKey: ['admin-students'] })
    queryClient.invalidateQueries({ queryKey: ['admin-dashboard-students'] })
  },
})

async function saveStudentChanges() {
  if (!selectedStudent.value) {
    return
  }

  isSaving.value = true

  try {
    await updateMutation.mutateAsync({
      studentId: selectedStudent.value.id,
      payload: {
        name: draftName.value.trim(),
        email: draftEmail.value.trim(),
      },
    })
  } finally {
    isSaving.value = false
  }
}

async function toggleStudentStatus(student: AdminStudent) {
  const nextStatus = student.status === 'active' ? 'suspended' : 'active'

  await updateMutation.mutateAsync({
    studentId: student.id,
    payload: { status: nextStatus },
  })
}

async function handleDelete(student: AdminStudent) {
  if (!window.confirm(`Soft-delete ${student.name}'s account?`)) {
    return
  }

  await deleteMutation.mutateAsync(student.id)
}

const statusOptions = [
  { value: 'all', label: 'All statuses' },
  { value: 'active', label: 'Active' },
  { value: 'suspended', label: 'Suspended' },
  { value: 'inactive', label: 'Inactive' },
]
</script>

<template>
  <section class="students-page" aria-labelledby="admin-students-title">
    <header class="page-header">
      <div>
        <p class="eyebrow">ADMINISTRATION</p>
        <h1 id="admin-students-title">Student management</h1>
      </div>
    </header>

    <div class="toolbar" aria-label="Student filters">
      <label class="search-box">
        <Search :size="16" aria-hidden="true" />
        <input
          v-model="searchQuery"
          type="search"
          placeholder="Search by name or email"
          aria-label="Search students by name or email"
        />
      </label>

      <label class="status-filter">
        <span>Status</span>
        <select v-model="statusFilter" aria-label="Filter students by account status">
          <option v-for="option in statusOptions" :key="option.value" :value="option.value">
            {{ option.label }}
          </option>
        </select>
      </label>
    </div>

    <div v-if="isLoading" class="empty-state-wrap">
      <BaseEmptyState
        title="Loading students"
        description="Fetching active records from the admin API."
      >
        <template #icon><UserCog :size="42" /></template>
      </BaseEmptyState>
    </div>

    <div v-else-if="isError" class="empty-state-wrap">
      <BaseEmptyState
        title="Unable to load students"
        description="The admin student list is temporarily unavailable. Please refresh and try again."
      >
        <template #icon><ShieldX :size="42" /></template>
      </BaseEmptyState>
    </div>

    <div v-else-if="!filteredStudents.length" class="empty-state-wrap">
      <BaseEmptyState
        title="No matching students"
        description="Try a different search term or change the status filter."
      >
        <template #icon><Search :size="42" /></template>
      </BaseEmptyState>
    </div>

    <div v-else class="content-grid">
      <div class="student-list" aria-label="Student list">
        <button
          v-for="student in filteredStudents"
          :key="student.id"
          type="button"
          class="student-row"
          :class="{ active: selectedStudent?.id === student.id }"
          @click="selectedStudentId = student.id"
        >
          <div>
            <strong>{{ student.name }}</strong>
            <small>{{ student.email }}</small>
          </div>
          <span class="status-pill" :class="`status-${student.status}`">
            {{ student.status }}
          </span>
        </button>
      </div>

      <BaseCard v-if="selectedStudent" as="section" class="detail-card" padded>
        <div class="detail-header">
          <div>
            <p class="eyebrow detail-eyebrow">Account overview</p>
            <h2>{{ selectedStudent.name }}</h2>
          </div>
          <span class="status-pill" :class="`status-${selectedStudent.status}`">
            {{ selectedStudent.status }}
          </span>
        </div>

        <div class="detail-fields">
          <label>
            <span>Name</span>
            <input v-model="draftName" type="text" />
          </label>

          <label>
            <span>Email</span>
            <input v-model="draftEmail" type="email" />
          </label>
        </div>

        <div class="detail-meta">
          <p><strong>ID:</strong> {{ selectedStudent.id }}</p>
          <p><strong>Role:</strong> {{ selectedStudent.role }}</p>
          <p><strong>Member since:</strong> {{ new Date(selectedStudent.created_at).toLocaleDateString() }}</p>
        </div>

        <div class="actions">
          <BaseButton type="button" :disabled="isSaving || updateMutation.isPending.value" @click="saveStudentChanges">
            {{ isSaving ? 'Saving...' : 'Save changes' }}
          </BaseButton>

          <BaseButton
            type="button"
            variant="outline"
            :disabled="updateMutation.isPending.value"
            @click="toggleStudentStatus(selectedStudent)"
          >
            {{ selectedStudent.status === 'active' ? 'Suspend' : 'Activate' }}
          </BaseButton>

          <BaseButton
            type="button"
            variant="danger"
            :disabled="deleteMutation.isPending.value"
            @click="handleDelete(selectedStudent)"
          >
            <Trash2 :size="16" aria-hidden="true" />
            Delete
          </BaseButton>
        </div>
      </BaseCard>
    </div>
  </section>
</template>

<style scoped>
.students-page {
  color: var(--text);
}

.page-header {
  margin-bottom: 18px;
}

.eyebrow {
  margin: 0 0 8px;
  color: #6a43cc;
  font-size: 10px;
  font-weight: 800;
  letter-spacing: 0.15em;
  text-transform: uppercase;
}

h1 {
  margin: 0;
  font-size: clamp(28px, 2.7vw, 36px);
}

.toolbar {
  display: flex;
  align-items: end;
  gap: 14px;
  margin-bottom: 18px;
}

.search-box,
.status-filter {
  display: flex;
  align-items: center;
  gap: 10px;
  min-height: 44px;
  padding: 0 12px;
  border: 1px solid #e0dbf3;
  border-radius: 12px;
  background: #fff;
}

.search-box {
  flex: 1;
}

.search-box input {
  flex: 1;
  min-width: 0;
  border: 0;
  outline: 0;
  background: transparent;
  color: var(--text);
}

.status-filter {
  gap: 8px;
  color: var(--muted);
}

.status-filter select {
  border: 0;
  background: transparent;
  color: var(--text);
  font: inherit;
}

.content-grid {
  display: grid;
  grid-template-columns: minmax(260px, 360px) minmax(0, 1fr);
  gap: 18px;
}

.student-list {
  display: grid;
  gap: 10px;
}

.student-row {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 12px;
  width: 100%;
  padding: 16px 14px;
  border: 1px solid #e5e0fb;
  border-radius: 14px;
  background: #fff;
  color: var(--text);
  text-align: left;
  cursor: pointer;
}

.student-row.active {
  border-color: #7a4adc;
  background: #f6f0ff;
}

.student-row strong {
  display: block;
  margin-bottom: 3px;
}

.student-row small {
  color: var(--muted);
}

.status-pill {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  min-width: 82px;
  padding: 7px 10px;
  border-radius: 999px;
  font-size: 11px;
  font-weight: 700;
  letter-spacing: 0.04em;
  text-transform: capitalize;
}

.status-active {
  background: #daf8ea;
  color: #0b7b58;
}

.status-suspended {
  background: #ffe7d7;
  color: #b05d0b;
}

.status-inactive {
  background: #eceaf9;
  color: #4c4b66;
}

.empty-state-wrap {
  margin-top: 20px;
}

.detail-card {
  min-height: 100%;
}

.detail-header {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 12px;
  margin-bottom: 18px;
}

.detail-header h2 {
  margin: 0;
}

.detail-eyebrow {
  margin-bottom: 7px;
}

.detail-fields {
  display: grid;
  gap: 14px;
}

.detail-fields label {
  display: grid;
  gap: 8px;
  color: var(--muted);
  font-size: 13px;
}

.detail-fields input {
  width: 100%;
  min-height: 42px;
  padding: 0 12px;
  border: 1px solid #ddd6f7;
  border-radius: 10px;
  background: #fff;
  color: var(--text);
}

.detail-meta {
  display: grid;
  gap: 8px;
  margin: 18px 0;
  color: var(--muted);
}

.detail-meta p {
  margin: 0;
}

.actions {
  display: flex;
  flex-wrap: wrap;
  gap: 10px;
}

@media (max-width: 760px) {
  .toolbar {
    flex-direction: column;
    align-items: stretch;
  }

  .content-grid {
    grid-template-columns: 1fr;
  }

  .actions {
    flex-direction: column;
  }
}
</style>
