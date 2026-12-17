<script setup lang="ts">
import axios from 'axios'
import { computed, nextTick, onMounted, ref, watch } from 'vue'
import {
  Camera,
  CircleUserRound,
  GraduationCap,
  KeyRound,
  Pencil,
  UserCog,
  UserRound,
  Trash2,
  X,
} from '@lucide/vue'
import { useRoute, useRouter } from 'vue-router'
import BaseButton from '@/components/ui/BaseButton.vue'
import BaseCard from '@/components/ui/BaseCard.vue'
import PageHero from '@/components/layout/PageHero.vue'
import MentorProfileManagementDialog from '@/features/mentor/components/MentorProfileManagementDialog.vue'
import { useToast } from '@/composables/useToast'
import { requestConfirmation } from '@/composables/useConfirmationDialog'
import { authApi } from '@/modules/auth/api/authApi'
import { profileApi } from '../api/profile.api'
import type { ProfileUser } from '../interfaces/profile.interface'

const user = ref<ProfileUser | null>(null)
const avatarUrl = ref('')
const bio = ref('')
const draftBio = ref('')
const isLoading = ref(true)
const isUploading = ref(false)
const isRemovingAvatar = ref(false)
const isSavingBio = ref(false)
const errorMessage = ref('')
const avatarInput = ref<HTMLInputElement | null>(null)
const profileDialog = ref<HTMLDialogElement | null>(null)
const passwordDialog = ref<HTMLDialogElement | null>(null)
const mentorProfileManager = ref<{ open: () => Promise<void> } | null>(null)
const route = useRoute()
const router = useRouter()
const toast = useToast()
const currentPasswordInput = ref<HTMLInputElement | null>(null)
const newPasswordInput = ref<HTMLInputElement | null>(null)
const currentPassword = ref('')
const newPassword = ref('')
const confirmPassword = ref('')
const passwordStep = ref<'current' | 'new'>('current')
const isVerifyingPassword = ref(false)
const isChangingPassword = ref(false)
const passwordError = ref('')

async function openMentorProfileManagement(): Promise<void> {
  await mentorProfileManager.value?.open()
}

const initials = computed(() => {
  const words = user.value?.name.trim().split(/\s+/).filter(Boolean) ?? []
  return words.slice(0, 2).map((word) => word[0]?.toUpperCase()).join('') || '?'
})

const memberSince = computed(() => {
  if (!user.value?.created_at) return 'Unavailable'
  const date = new Date(user.value.created_at)
  return Number.isNaN(date.valueOf())
    ? 'Unavailable'
    : new Intl.DateTimeFormat(undefined, { dateStyle: 'long' }).format(date)
})

async function loadProfile(): Promise<void> {
  isLoading.value = true
  errorMessage.value = ''

  try {
    user.value = await authApi.me()
    avatarUrl.value = user.value.avatar_url ?? ''
    bio.value = user.value.bio ?? ''
  } catch {
    errorMessage.value = 'Your profile could not be loaded. Please try again.'
  } finally {
    isLoading.value = false
  }
}

async function openChangePasswordDialog(): Promise<void> {
  passwordError.value = ''
  passwordStep.value = 'current'
  currentPassword.value = ''
  newPassword.value = ''
  confirmPassword.value = ''
  profileDialog.value?.close()
  await nextTick()
  if (!passwordDialog.value?.open) {
    passwordDialog.value?.showModal()
  }
  await nextTick()
  currentPasswordInput.value?.focus({ preventScroll: true })
}

watch(() => [route.query.section, user.value?.role] as const, ([section, role]) => {
  if (section === 'mentor' && role === 'student') {
    void openMentorProfileManagement().then(() => {
      const query = { ...route.query }
      delete query.section
      void router.replace({ path: route.path, query, hash: route.hash })
    })
  }
}, { immediate: true, flush: 'post' })

watch(() => route.query.section, (section) => {
  if (section === 'password') void openChangePasswordDialog()
})

function resetPasswordDialog(): void {
  currentPassword.value = ''
  newPassword.value = ''
  confirmPassword.value = ''
  passwordStep.value = 'current'
  passwordError.value = ''

  if (route.query.section === 'password') {
    const query = { ...route.query }
    delete query.section
    void router.replace({ path: route.path, query, hash: route.hash })
  }
}

function closeChangePasswordDialog(): void {
  passwordDialog.value?.close()
}

function getPasswordError(error: unknown): string {
  if (axios.isAxiosError<{ message?: string; errors?: Record<string, string[]> }>(error)) {
    const validationMessage = Object.values(error.response?.data?.errors ?? {})
      .flat()
      .find((message) => typeof message === 'string' && message.length > 0)

    return validationMessage
      ?? error.response?.data?.message
      ?? 'Your password could not be changed. Please try again.'
  }

  return 'Your password could not be changed. Please try again.'
}

async function verifyCurrentPassword(): Promise<void> {
  passwordError.value = ''

  isVerifyingPassword.value = true
  try {
    await profileApi.verifyCurrentPassword(currentPassword.value)
    passwordStep.value = 'new'
    await nextTick()
    newPasswordInput.value?.focus()
  } catch (error: unknown) {
    passwordError.value = getPasswordError(error)
  } finally {
    isVerifyingPassword.value = false
  }
}

async function changePassword(): Promise<void> {
  passwordError.value = ''

  if (newPassword.value.length < 8) {
    passwordError.value = 'Your new password must be at least 8 characters.'
    return
  }

  if (newPassword.value !== confirmPassword.value) {
    passwordError.value = 'The new password and confirmation do not match.'
    return
  }

  if (currentPassword.value === newPassword.value) {
    passwordError.value = 'Choose a new password that differs from your current one.'
    return
  }

  isChangingPassword.value = true

  try {
    await profileApi.changePassword({
      current_password: currentPassword.value,
      password: newPassword.value,
      password_confirmation: confirmPassword.value,
    })
    currentPassword.value = ''
    newPassword.value = ''
    confirmPassword.value = ''
    toast.success('Your password was changed successfully.')
    closeChangePasswordDialog()
  } catch (error: unknown) {
    passwordError.value = getPasswordError(error)
    toast.error('Your password could not be changed. Please check the details and try again.')
  } finally {
    isChangingPassword.value = false
  }
}

async function saveBio(): Promise<void> {
  errorMessage.value = ''
  isSavingBio.value = true

  try {
    bio.value = (await profileApi.updateBio(draftBio.value)) ?? ''
    if (user.value) {
      user.value.bio = bio.value
    }
    toast.success('Your profile was updated successfully.')
    closeProfileEditor()
  } catch {
    errorMessage.value = 'Your bio could not be saved. Please try again.'
    toast.error('Your profile could not be updated. Please try again.')
  } finally {
    isSavingBio.value = false
  }
}

async function openProfileEditor(): Promise<void> {
  draftBio.value = bio.value
  errorMessage.value = ''
  await nextTick()
  profileDialog.value?.showModal()
}

function closeProfileEditor(): void {
  profileDialog.value?.close()
}

function openAvatarPicker(): void {
  avatarInput.value?.click()
}

async function uploadAvatar(event: Event): Promise<void> {
  const input = event.target as HTMLInputElement
  const file = input.files?.[0]
  input.value = ''
  errorMessage.value = ''

  if (!file) return

  const acceptedTypes = ['image/jpeg', 'image/png', 'image/webp']
  if (!acceptedTypes.includes(file.type)) {
    errorMessage.value = 'Choose a JPG, PNG, or WebP image.'
    return
  }

  if (file.size > 2 * 1024 * 1024) {
    errorMessage.value = 'The image must be 2 MB or smaller.'
    return
  }

  isUploading.value = true
  try {
    const result = await profileApi.uploadAvatar(file)
    avatarUrl.value = result.avatar_url
    toast.success('Your profile photo was updated.')
  } catch {
    errorMessage.value = 'Your profile photo could not be uploaded. Please try again.'
    toast.error('Your profile photo could not be uploaded. Please try again.')
  } finally {
    isUploading.value = false
  }
}

async function removeAvatar(): Promise<void> {
  if (!avatarUrl.value || isRemovingAvatar.value) return

  const confirmed = await requestConfirmation({
    title: 'Remove profile photo?',
    message: 'Your current profile photo will be removed and your initials will be shown instead.',
    confirmLabel: 'Remove photo',
    confirmVariant: 'danger',
  })

  if (!confirmed) return

  errorMessage.value = ''
  isRemovingAvatar.value = true

  try {
    await profileApi.removeAvatar()
    avatarUrl.value = ''

    if (user.value) {
      user.value.avatar_url = null
    }

    toast.success('Your profile photo was removed.')
  } catch {
    errorMessage.value = 'Your profile photo could not be removed. Please try again.'
    toast.error('Your profile photo could not be removed. Please try again.')
  } finally {
    isRemovingAvatar.value = false
  }
}

onMounted(() => {
  void loadProfile()
  if (route.query.section === 'password') {
    void openChangePasswordDialog()
  }
})
</script>

<template>
  <section class="profile-page" aria-labelledby="profile-page-title">
    <PageHero
      title="My Profile"
      title-id="profile-page-title"
      description="View your account information and share a little about yourself."
      :icon="UserRound"
    />

    <p v-if="errorMessage && !profileDialog?.open" class="feedback feedback--error" role="alert">
      {{ errorMessage }}
    </p>

    <div v-if="isLoading" class="loading-state" role="status">Loading your profile…</div>

    <template v-else-if="user">
      <div class="profile-grid">
        <BaseCard as="section" padded class="profile-card profile-actions-card" aria-label="Profile photo and actions">
          <div class="profile-identity">
            <div class="avatar-wrap">
              <img v-if="avatarUrl" class="profile-avatar" :src="avatarUrl" alt="Profile photo" />
              <span v-else class="profile-avatar avatar-fallback" aria-label="No profile photo">
                <CircleUserRound v-if="!initials" :size="42" />
                <span v-else>{{ initials }}</span>
              </span>
              <input
                ref="avatarInput"
                class="visually-hidden"
                type="file"
                accept="image/jpeg,image/png,image/webp"
                aria-label="Choose a profile photo"
                @change="uploadAvatar"
              />
              <button
                v-if="user.role === 'student'"
                class="avatar-camera"
                type="button"
                aria-label="Update profile photo"
                title="Update profile photo"
                :disabled="isUploading || isRemovingAvatar"
                @click="openAvatarPicker"
              >
                <Camera :size="16" aria-hidden="true" />
              </button>
            </div>

            <div class="identity-copy">
              <h3>{{ user.name }}</h3>
              <p>{{ user.email }}</p>
            </div>
          </div>

          <div class="profile-actions">
            <template v-if="user.role === 'student'">
              <BaseButton type="button" variant="ghost" @click="openProfileEditor">
                <Pencil :size="15" aria-hidden="true" />
                Edit Profile
              </BaseButton>
              <BaseButton type="button" variant="ghost" @click="openMentorProfileManagement">
                <UserCog :size="15" aria-hidden="true" />
                Manage Mentor Profile
              </BaseButton>
              <BaseButton
                v-if="avatarUrl"
                type="button"
                variant="danger"
                :disabled="isUploading || isRemovingAvatar"
                @click="removeAvatar"
              >
                <Trash2 :size="15" aria-hidden="true" />
                {{ isRemovingAvatar ? 'Removing photo…' : 'Remove Photo' }}
              </BaseButton>
            </template>
            <BaseButton type="button" variant="outline" @click="openChangePasswordDialog">
              <KeyRound :size="15" aria-hidden="true" />
              Change Password
            </BaseButton>
          </div>

          <section v-if="user.role === 'student'" class="academic-info-card" aria-labelledby="academic-info-title">
            <div class="academic-info-heading">
              <GraduationCap :size="18" aria-hidden="true" />
              <h2 id="academic-info-title">Academic Information</h2>
            </div>
            <dl class="academic-info-list">
              <div>
                <dt>Academic year</dt>
                <dd>{{ user.academic_information?.academic_year || 'Not set' }}</dd>
              </div>
              <div>
                <dt>Year</dt>
                <dd>{{ user.academic_information?.year_level || 'Not set' }}</dd>
              </div>
              <div>
                <dt>Semester</dt>
                <dd>{{ user.academic_information?.semester || 'Not set' }}</dd>
              </div>
              <div>
                <dt>Major</dt>
                <dd>{{ user.academic_information?.major || 'Not set' }}</dd>
              </div>
            </dl>
          </section>
        </BaseCard>

        <BaseCard as="section" padded class="profile-card" aria-labelledby="student-info-title">
          <div class="section-heading">
            <span class="section-icon" aria-hidden="true"><UserRound :size="19" /></span>
            <div>
              <h2 id="student-info-title">Account Information</h2>
              <p>Your CampusBridge account details.</p>
            </div>
          </div>

          <dl class="info-list">
            <div>
              <dt>Full name</dt>
              <dd>{{ user.name }}</dd>
            </div>
            <div>
              <dt>University email</dt>
              <dd>{{ user.email }}</dd>
            </div>
            <div>
              <dt>Account role</dt>
              <dd class="capitalize">{{ user.role }}</dd>
            </div>
            <div>
              <dt>Account status</dt>
              <dd class="capitalize">{{ user.status }}</dd>
            </div>
            <div>
              <dt>Member since</dt>
              <dd>{{ memberSince }}</dd>
            </div>
            <div>
              <dt>Bio</dt>
              <dd class="bio-value" :class="{ 'bio-preview--empty': !bio }">
                {{ bio || 'No bio added yet.' }}
              </dd>
            </div>
          </dl>
        </BaseCard>
      </div>
    </template>

    <dialog
      ref="passwordDialog"
      class="profile-dialog password-dialog"
      aria-labelledby="password-dialog-title"
      @cancel.prevent
      @close="resetPasswordDialog"
    >
      <section class="profile-editor">
        <header class="editor-heading">
          <div>
            <p class="editor-eyebrow">ACCOUNT SECURITY</p>
            <h2 id="password-dialog-title">Change Password</h2>
          </div>
          <button
            class="editor-close"
            type="button"
            aria-label="Close change password dialog"
            @click="closeChangePasswordDialog"
          >
            <X :size="19" aria-hidden="true" />
          </button>
        </header>

        <form v-if="passwordStep === 'current'" class="editor-form" @submit.prevent="verifyCurrentPassword">
          <p class="read-only-note">
            Enter your current password to continue. Your new password fields will appear after it is verified.
          </p>
          <div class="password-field">
            <label for="current-password">Current password</label>
            <input
              id="current-password"
              ref="currentPasswordInput"
              v-model="currentPassword"
              type="password"
              name="current_password"
              autocomplete="current-password"
              required
              :disabled="isVerifyingPassword"
            />
          </div>
          <p v-if="passwordError" class="password-feedback password-feedback--error" role="alert">
            {{ passwordError }}
          </p>
          <footer class="editor-actions">
            <BaseButton type="submit" :disabled="isVerifyingPassword">
              {{ isVerifyingPassword ? 'Verifying…' : 'Continue' }}
            </BaseButton>
          </footer>
        </form>

        <form v-else class="editor-form" @submit.prevent="changePassword">
          <p class="read-only-note">
            Current password verified. Enter and confirm your new password.
          </p>
          <div class="password-field">
            <label for="new-password">New password</label>
            <input
              id="new-password"
              ref="newPasswordInput"
              v-model="newPassword"
              type="password"
              name="password"
              autocomplete="new-password"
              minlength="8"
              required
              :disabled="isChangingPassword"
            />
            <small>Use at least 8 characters.</small>
          </div>
          <div class="password-field">
            <label for="confirm-password">Confirm new password</label>
            <input
              id="confirm-password"
              v-model="confirmPassword"
              type="password"
              name="password_confirmation"
              autocomplete="new-password"
              minlength="8"
              required
              :disabled="isChangingPassword"
            />
          </div>
          <p v-if="passwordError" class="password-feedback password-feedback--error" role="alert">
            {{ passwordError }}
          </p>
          <footer class="editor-actions">
            <BaseButton type="submit" :disabled="isChangingPassword">
              {{ isChangingPassword ? 'Updating password…' : 'Update Password' }}
            </BaseButton>
          </footer>
        </form>
      </section>
    </dialog>

    <dialog
      ref="profileDialog"
      class="profile-dialog"
      aria-labelledby="profile-editor-title"
      @cancel.prevent
    >
      <section v-if="user" class="profile-editor">
        <header class="editor-heading">
          <div>
            <p class="editor-eyebrow">MY ACCOUNT</p>
            <h2 id="profile-editor-title">Edit Profile</h2>
          </div>
          <button
            class="editor-close"
            type="button"
            aria-label="Close profile editor"
            @click="closeProfileEditor"
          >
            <X :size="19" aria-hidden="true" />
          </button>
        </header>

        <form class="editor-form" @submit.prevent="saveBio">
          <p class="read-only-note">
            Your account details are read-only here. You can add or update your optional bio.
          </p>

          <dl class="read-only-details">
            <div><dt>Full name</dt><dd>{{ user.name }}</dd></div>
            <div><dt>University email</dt><dd>{{ user.email }}</dd></div>
          </dl>

          <div class="bio-field">
            <label for="profile-bio">Bio <span>(optional)</span></label>
            <textarea
              id="profile-bio"
              v-model="draftBio"
              maxlength="1000"
              rows="6"
              :disabled="isSavingBio"
              placeholder="Tell your campus community a little about yourself, your interests, or what you are learning."
            />
            <span class="bio-count">{{ draftBio.length }} / 1000 characters</span>
          </div>

          <p v-if="errorMessage" class="editor-error" role="alert">{{ errorMessage }}</p>

          <footer class="editor-actions">
            <BaseButton type="submit" :disabled="isSavingBio">
              {{ isSavingBio ? 'Saving…' : 'Save changes' }}
            </BaseButton>
          </footer>
        </form>
      </section>
    </dialog>

    <MentorProfileManagementDialog
      v-if="user?.role === 'student'"
      ref="mentorProfileManager"
    />
  </section>
</template>

<style scoped>
.profile-page {
  display: grid;
  gap: 17px;
  color: var(--text);
}

.profile-grid {
  display: grid;
  grid-template-columns: repeat(2, minmax(0, 1fr));
  align-items: start;
  gap: 17px;
}

.profile-card {
  min-width: 0;
  min-height: 100%;
}

.section-heading {
  display: flex;
  align-items: center;
  gap: 12px;
  margin-bottom: 23px;
}

.section-icon {
  display: grid;
  width: 43px;
  height: 43px;
  flex: none;
  place-items: center;
  border-radius: 13px;
  background: #f1eaff;
  color: #7039dd;
}

.section-heading h2,
.section-heading p {
  margin: 0;
}

.section-heading h2 {
  color: #182246;
  font-size: 18px;
}

.section-heading p {
  margin-top: 5px;
  color: var(--muted);
  font-size: 12px;
  line-height: 1.5;
}

.avatar-wrap {
  position: relative;
  display: grid;
  width: 120px;
  height: 120px;
  flex: none;
  margin: 0 auto;
}

.profile-avatar {
  display: grid;
  width: 120px;
  height: 120px;
  place-items: center;
  overflow: hidden;
  border: 4px solid #f0e9ff;
  border-radius: 50%;
  object-fit: cover;
  box-shadow: 0 4px 15px #6c2dea18;
}

.avatar-fallback {
  background: linear-gradient(140deg, #e7dcff, #d4c9ff);
  color: #6035bc;
  font-size: 26px;
  font-weight: 800;
}

.avatar-camera {
  position: absolute;
  right: -2px;
  bottom: -2px;
  display: grid;
  width: 32px;
  height: 32px;
  place-items: center;
  padding: 0;
  border: 2px solid #fff;
  border-radius: 50%;
  background: linear-gradient(125deg, #8233f4, #5727ce);
  color: #fff;
  box-shadow: 0 2px 8px #24124a30;
  cursor: pointer;
}

.avatar-camera:hover:not(:disabled) {
  filter: brightness(1.08);
}

.avatar-camera:focus-visible {
  outline: 2px solid #6c2dea;
  outline-offset: 3px;
}

.avatar-camera:disabled {
  cursor: wait;
  opacity: 0.6;
}

.visually-hidden {
  position: absolute;
  width: 1px;
  height: 1px;
  overflow: hidden;
  clip: rect(0, 0, 0, 0);
  white-space: nowrap;
  clip-path: inset(50%);
}

.info-list {
  display: grid;
  margin: 12px 0 0;
}

.info-list > div {
  display: grid;
  grid-template-columns: minmax(105px, 0.7fr) minmax(0, 1fr);
  gap: 12px;
  padding: 13px 0;
  border-bottom: 1px solid #f0edf6;
}

.info-list > div:last-child {
  border-bottom: 0;
}

.info-list dt {
  color: var(--muted);
  font-size: 12px;
}

.info-list dd {
  display: flex;
  align-items: center;
  gap: 7px;
  min-width: 0;
  margin: 0;
  color: #272342;
  font-size: 12px;
  font-weight: 700;
  overflow-wrap: anywhere;
}

.info-list dd svg {
  flex: none;
  color: #7a59cd;
}

.capitalize {
  text-transform: capitalize;
}

.bio-preview--empty {
  color: var(--muted);
}

.profile-actions {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  justify-content: center;
  gap: 10px;
  width: 100%;
  margin-top: 8px;
}

.academic-info-card {
  width: 100%;
  box-sizing: border-box;
  margin-top: 4px;
  padding: 15px;
  border: 1px solid #e5d9ff;
  border-radius: 13px;
  background: #f7f2ff;
}

.academic-info-heading {
  display: flex;
  align-items: center;
  gap: 8px;
  color: #6844bb;
}

.academic-info-heading h2 {
  margin: 0;
  font-size: 14px;
  font-weight: 750;
}

.academic-info-list {
  display: grid;
  grid-template-columns: repeat(2, minmax(0, 1fr));
  gap: 11px 16px;
  margin: 13px 0 0;
}

.academic-info-list > div {
  display: grid;
  gap: 4px;
  min-width: 0;
}

.academic-info-list dt {
  color: var(--muted);
  font-size: 11px;
}

.academic-info-list dd {
  margin: 0;
  color: var(--text);
  font-size: 12px;
  font-weight: 700;
  overflow-wrap: anywhere;
}

.profile-actions-card {
  display: flex;
  flex-direction: column;
  align-items: center;
  justify-content: center;
  gap: 16px;
  min-height: 100%;
  height: 100%;
  box-sizing: border-box;
}

.profile-actions-card .profile-actions {
  margin-top: 8px;
}

.profile-identity {
  display: flex;
  flex-direction: column;
  align-items: center;
  justify-content: center;
  gap: 15px;
  width: 100%;
  min-width: 0;
  text-align: center;
}

.identity-copy {
  display: grid;
  justify-items: center;
  gap: 7px;
  width: 100%;
  min-width: 0;
  text-align: center;
}

.identity-copy h3 {
  margin: 0;
  color: #172244;
  font-size: 21px;
  font-weight: 800;
  line-height: 1.4;
  overflow-wrap: anywhere;
}

.identity-copy p {
  margin: 0;
  color: var(--muted);
  font-size: 13px;
  line-height: 1.5;
  overflow-wrap: anywhere;
}

.info-list dd.bio-value {
  display: block;
  font-weight: 500;
  line-height: 1.6;
  white-space: pre-wrap;
}

.password-field {
  display: grid;
  gap: 7px;
}

.password-field label {
  color: #292345;
  font-size: 13px;
  font-weight: 750;
}

.password-field input {
  width: 100%;
  min-height: 46px;
  padding: 10px 13px;
  border: 1px solid #ded7f2;
  border-radius: 11px;
  outline: none;
  background: #fff;
  color: var(--text);
  font: inherit;
  font-size: 13px;
}

.password-field input:focus {
  border-color: #966cf0;
  box-shadow: 0 0 0 3px #966cf01a;
}

.password-field input:disabled {
  background: #f8f7fb;
}

.password-field small {
  color: var(--muted);
  font-size: 11px;
}

.password-feedback {
  margin: 0;
  font-size: 12px;
  line-height: 1.5;
}

.password-feedback--error {
  color: #ae2b40;
}

.password-feedback--success {
  color: #16734f;
}

.profile-dialog {
  position: fixed;
  inset: 0;
  width: min(600px, calc(100vw - 28px));
  max-width: none;
  max-height: calc(100dvh - 28px);
  margin: auto;
  padding: 0;
  overflow: auto;
  border: 1px solid #e7e0f5;
  border-radius: 18px;
  background: #fff;
  box-shadow: 0 24px 80px #21134230;
}

.profile-dialog::backdrop {
  background: #17112b75;
  backdrop-filter: blur(6px);
}

.profile-editor {
  overflow: hidden;
}

.editor-heading {
  display: flex;
  align-items: flex-start;
  justify-content: space-between;
  gap: 14px;
  padding: 20px 22px;
  background: linear-gradient(105deg, #f3edff, #e6ddff);
}

.editor-eyebrow {
  margin: 0 0 6px;
  color: #6a43cc;
  font-size: 10px;
  font-weight: 850;
  letter-spacing: 0.13em;
}

.editor-heading h2 {
  margin: 0;
  color: #172244;
  font-size: 21px;
}

.editor-close {
  display: grid;
  width: 36px;
  height: 36px;
  flex: none;
  place-items: center;
  border: 0;
  border-radius: 10px;
  background: #fff;
  color: #6335c5;
  cursor: pointer;
}

.editor-close:focus-visible {
  outline: 2px solid #6c2dea;
  outline-offset: 2px;
}

.editor-form {
  display: grid;
  gap: 17px;
  padding: 22px;
}

.read-only-note {
  margin: 0;
  color: var(--muted);
  font-size: 12px;
  line-height: 1.5;
}

.read-only-details {
  display: grid;
  gap: 10px;
  margin: 0;
}

.read-only-details > div {
  display: grid;
  grid-template-columns: 140px minmax(0, 1fr);
  gap: 12px;
  padding: 11px 12px;
  border: 1px solid #efedf6;
  border-radius: 10px;
  background: #fcfbff;
}

.read-only-details dt {
  color: var(--muted);
  font-size: 12px;
}

.read-only-details dd {
  min-width: 0;
  margin: 0;
  color: #272342;
  font-size: 12px;
  font-weight: 700;
  overflow-wrap: anywhere;
}

.bio-field {
  display: grid;
  gap: 8px;
}

.bio-field label {
  color: #292345;
  font-size: 13px;
  font-weight: 750;
}

.bio-field label span {
  color: var(--muted);
  font-size: 11px;
  font-weight: 500;
}

.bio-field textarea {
  width: 100%;
  min-height: 150px;
  resize: vertical;
  padding: 12px 13px;
  border: 1px solid #ded7f2;
  border-radius: 11px;
  outline: none;
  background: #fff;
  color: var(--text);
  font: inherit;
  font-size: 13px;
  line-height: 1.6;
}

.bio-field textarea:focus {
  border-color: #966cf0;
  box-shadow: 0 0 0 3px #966cf01a;
}

.bio-field textarea:disabled {
  background: #f8f7fb;
}

.bio-count {
  justify-self: end;
  color: var(--muted);
  font-size: 11px;
}

.editor-error {
  margin: 0;
  color: #ae2b40;
  font-size: 12px;
}

.editor-actions {
  display: flex;
  flex-wrap: wrap;
  justify-content: flex-end;
  gap: 10px;
  padding-top: 3px;
}

.feedback,
.loading-state {
  margin: 0;
  padding: 12px 14px;
  border-radius: 11px;
  font-size: 13px;
}

.feedback--error {
  border: 1px solid #facbd2;
  background: #fff5f6;
  color: #ae2b40;
}

.loading-state {
  border: 1px solid #e8e3f3;
  background: #fff;
  color: var(--muted);
}

@media (max-width: 900px) {
  .profile-grid {
    grid-template-columns: 1fr;
  }
}

@media (max-width: 520px) {
  .profile-card {
    padding: 16px;
  }

  .profile-avatar {
    width: 120px;
    height: 120px;
  }

  .avatar-wrap {
    width: 120px;
    height: 120px;
  }

  .info-list > div {
    grid-template-columns: 1fr;
    gap: 5px;
  }

  .profile-actions {
    align-items: center;
    flex-direction: column;
    width: 100%;
  }

  .profile-actions :deep(button) {
    width: min(100%, 260px);
  }

  .editor-form {
    padding: 17px;
  }

  .read-only-details > div {
    grid-template-columns: 1fr;
    gap: 5px;
  }
}
</style>
