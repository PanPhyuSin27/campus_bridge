<script setup lang="ts">
import { computed, nextTick, ref, watch } from 'vue'
import axios from 'axios'
import { GraduationCap, Power, X } from '@lucide/vue'
import BaseButton from '@/components/ui/BaseButton.vue'
import { useToast } from '@/composables/useToast'
import {
  useMentorProfile,
  useMentorProfileStatus,
  useSaveMentorProfile,
} from '../queries/useMentor'
import type { MentorProfilePayload } from '../interfaces/mentor.interface'
import { getMentorApiError } from '../utils/apiErrorMessage'

const dialog = ref<HTMLDialogElement | null>(null)
const introduction = ref('')
const experience = ref('')
const formError = ref('')
const toast = useToast()

const profileQuery = useMentorProfile()
const profile = computed(() => profileQuery.data.value ?? null)
const profileMissing = computed(() =>
  axios.isAxiosError(profileQuery.error.value)
  && profileQuery.error.value.response?.status === 404,
)
const save = useSaveMentorProfile()
const status = useMentorProfileStatus()
const isBusy = computed(() => save.isPending.value || status.isPending.value)

watch(profile, (value) => {
  introduction.value = value?.introduction ?? ''
  experience.value = value?.experience ?? ''
}, { immediate: true })

async function open(): Promise<void> {
  formError.value = ''

  // Refresh before copying into the form so both entry points (My Profile and
  // Mentor Center) always begin with the latest saved introduction and skills.
  await profileQuery.refetch()
  introduction.value = profile.value?.introduction ?? ''
  experience.value = profile.value?.experience ?? ''

  if (!dialog.value?.open) {
    await nextTick()
    dialog.value?.showModal()
  }
}

function close(): void {
  if (isBusy.value) return
  dialog.value?.close()
}

function saveProfile(): void {
  if (isBusy.value) return
  formError.value = ''
  const isCreatingProfile = profile.value === null

  const payload: MentorProfilePayload = {
    introduction: introduction.value.trim() || null,
    experience: experience.value.trim() || null,
  }

  save.mutate(
    { id: profile.value?.id, payload },
    {
      onSuccess: () => {
        toast.success(isCreatingProfile ? 'Mentor profile created.' : 'Mentor profile updated.')
        dialog.value?.close()
      },
      onError: (error) => {
        formError.value = getMentorApiError(error, 'save the mentor profile')
      },
    },
  )
}

function toggleStatus(): void {
  if (!profile.value || isBusy.value) return
  const willActivate = !profile.value.is_active

  status.mutate(willActivate, {
    onSuccess: () => toast.success(
      willActivate ? 'Mentor profile reactivated.' : 'Mentor profile deactivated.',
    ),
    onError: (error) => {
      formError.value = getMentorApiError(error, 'change the mentor profile status')
      toast.error(formError.value)
    },
  })
}

function closeOnBackdrop(event: MouseEvent): void {
  if (event.target === dialog.value) close()
}

defineExpose({ open })
</script>

<template>
  <dialog
    ref="dialog"
    class="mentor-profile-dialog"
    aria-labelledby="mentor-profile-dialog-title"
    @click="closeOnBackdrop"
    @cancel.prevent="close"
  >
    <section class="dialog-shell">
      <header class="dialog-heading">
        <div>
          <p class="dialog-eyebrow">MENTOR PROFILE</p>
          <h2 id="mentor-profile-dialog-title">
            {{ profile ? 'Manage Mentor Profile' : 'Become a Mentor' }}
          </h2>
        </div>
        <BaseButton variant="ghost" aria-label="Close mentor profile form" :disabled="isBusy" @click="close">
          <X :size="20" aria-hidden="true" />
        </BaseButton>
      </header>

      <div v-if="profileQuery.isPending.value" class="dialog-state" role="status">
        Loading mentor profile...
      </div>
      <div v-else-if="profileQuery.isError.value && !profileMissing" class="dialog-error" role="alert">
        <strong>Mentor profile could not be loaded.</strong>
        <p>{{ getMentorApiError(profileQuery.error.value, 'load your mentor profile') }}</p>
        <BaseButton variant="outline" size="sm" @click="profileQuery.refetch()">Try again</BaseButton>
      </div>
      <form v-else class="dialog-content" @submit.prevent="saveProfile">
        <p class="dialog-help">
          Add an introduction and describe the subjects or skills you can support.
        </p>

        <div class="form-field">
          <label for="mentor-profile-introduction">Mentor introduction</label>
          <textarea
            id="mentor-profile-introduction"
            v-model="introduction"
            rows="4"
            :disabled="isBusy"
          />
        </div>
        <div class="form-field">
          <label for="mentor-profile-experience">Experience / supported skills</label>
          <textarea
            id="mentor-profile-experience"
            v-model="experience"
            rows="4"
            :disabled="isBusy"
          />
        </div>

        <div v-if="profile" class="profile-status-row">
          <span class="status-badge" :class="{ inactive: !profile.is_active }">
            {{ profile.is_active ? 'Active' : 'Inactive' }}
          </span>
          <BaseButton
            type="button"
            size="sm"
            :variant="profile.is_active ? 'danger' : 'green'"
            :disabled="isBusy"
            @click="toggleStatus"
          >
            <Power :size="15" aria-hidden="true" />
            {{ profile.is_active ? 'Deactivate profile' : 'Reactivate profile' }}
          </BaseButton>
        </div>

        <p v-if="formError" class="form-error" role="alert">{{ formError }}</p>

        <footer class="dialog-actions">
          <BaseButton type="button" variant="outline" :disabled="isBusy" @click="close">
            Cancel
          </BaseButton>
          <BaseButton type="submit" :disabled="isBusy">
            {{ save.isPending.value ? 'Saving...' : profile ? 'Save Profile' : 'Create Profile' }}
          </BaseButton>
        </footer>
      </form>
    </section>
  </dialog>
</template>

<style scoped>
.mentor-profile-dialog {
  width: min(620px, calc(100vw - 28px));
  max-height: min(88vh, 760px);
  margin: auto;
  padding: 0;
  overflow: auto;
  border: 1px solid #e5def2;
  border-radius: 16px;
  background: #fff;
  color: var(--text);
  box-shadow: 0 22px 70px rgb(24 16 50 / 22%);
}

.mentor-profile-dialog::backdrop {
  background: rgb(24 16 50 / 42%);
  backdrop-filter: blur(4px);
}

.dialog-shell { padding: 22px; }
.dialog-heading { display: flex; align-items: center; justify-content: space-between; gap: 16px; padding-bottom: 15px; border-bottom: 1px solid var(--line); }
.dialog-eyebrow { margin: 0 0 4px; color: var(--purple); font-size: 10px; font-weight: 800; letter-spacing: .1em; }
.dialog-heading h2 { margin: 0; color: var(--text); font-size: 21px; }
.dialog-content { display: grid; gap: 16px; padding-top: 18px; }
.dialog-help { margin: 0; color: var(--muted); font-size: 13px; }
.form-field { display: grid; gap: 7px; }
.form-field label { color: var(--text); font-size: 13px; font-weight: 700; }
.form-field textarea { display: block; width: 100%; min-height: 112px; padding: 11px 12px; resize: vertical; border: 1px solid #d8d1e8; border-radius: 9px; background: #fff; color: var(--text); font: inherit; }
.form-field textarea:focus { border-color: var(--purple); outline: 3px solid rgb(114 70 219 / 13%); }
.profile-status-row { display: flex; align-items: center; justify-content: space-between; gap: 12px; padding: 12px; border: 1px solid var(--line); border-radius: 10px; background: #fbfaff; }
.status-badge { padding: 4px 9px; border-radius: 999px; background: #e9f7f1; color: #197b5d; font-size: 11px; font-weight: 750; text-transform: capitalize; }
.status-badge.inactive { background: #fff1f3; color: #b4233a; }
.dialog-actions { display: flex; justify-content: flex-end; gap: 9px; padding-top: 14px; border-top: 1px solid var(--line); }
.dialog-error, .form-error { color: var(--danger); font-size: 13px; }
.dialog-error { display: grid; gap: 9px; padding-top: 20px; }
.dialog-error p { margin: 0; }
.dialog-state { padding: 25px 0; color: var(--muted); }

@media (max-width: 520px) {
  .dialog-shell { padding: 16px; }
  .profile-status-row { align-items: flex-start; flex-direction: column; }
}
</style>
