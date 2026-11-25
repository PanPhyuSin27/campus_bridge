<script setup lang="ts">
import { useForm } from 'vee-validate'
import { toTypedSchema } from '@vee-validate/zod'
import { z } from 'zod'
import BaseButton from '@/components/ui/BaseButton.vue'
import type { CreateStudentPayload } from '@/features/admin/api/adminStudents.api'

const UNIVERSITY_EMAIL_DOMAIN = '@ucspyay.edu.mm'

const normalizeEmailUsername = (value: string | null | undefined): string => {
  const trimmed = (value ?? '').trim()

  if (!trimmed.includes('@')) {
    return trimmed
  }

  const [localPart = ''] = trimmed.split('@')

  return localPart.trim()
}

const emailUsernameSchema = z
  .string()
  .trim()
  .min(1, 'Enter the university email username.')
  .refine((value) => !/\s/.test(value), 'University email username cannot contain spaces.')
  .refine((value) => {
    const raw = value ?? ''
    const [localPart = ''] = raw.split('@')
    const normalized = raw.includes('@') ? localPart.trim() : raw.trim()

    if (!normalized || !/^[A-Za-z0-9._-]+$/.test(normalized)) {
      return false
    }

    if (raw.includes('@') && !raw.toLowerCase().endsWith('@ucspyay.edu.mm')) {
      return false
    }

    return true
  }, 'Use a username for @ucspyay.edu.mm only.')

const formSchema = toTypedSchema(
  z
    .object({
      name: z.string().trim().min(1, 'Enter the student name.').max(120),
      emailUsername: emailUsernameSchema,
      student_number: z
        .string()
        .trim()
        .min(1, 'Enter the roll number.')
        .max(50, 'Roll number must be 50 characters or fewer.'),
      password: z.string().min(8, 'Password must be at least 8 characters.'),
      password_confirmation: z.string().min(1, 'Confirm the password.'),
    })
    .refine((values) => values.password === values.password_confirmation, {
      message: 'Passwords do not match.',
      path: ['password_confirmation'],
    }),
)

const { defineField, errors, handleSubmit, resetForm } = useForm({
  validationSchema: formSchema,
  initialValues: {
    name: '',
    emailUsername: '',
    student_number: '',
    password: '',
    password_confirmation: '',
  },
})

const [name, nameAttrs] = defineField('name')
const [emailUsername, emailUsernameAttrs] = defineField('emailUsername')
const [studentNumber, studentNumberAttrs] = defineField('student_number')
const [password, passwordAttrs] = defineField('password')
const [passwordConfirmation, passwordConfirmationAttrs] = defineField('password_confirmation')

const onSubmit = handleSubmit((values) => {
  const username = normalizeEmailUsername(values.emailUsername)

  emit('submit', {
    ...values,
    email: `${username}${UNIVERSITY_EMAIL_DOMAIN}`,
  })
})

const props = defineProps<{
  submitting: boolean
  successMessage?: string
}>()

const emit = defineEmits<{
  submit: [payload: CreateStudentPayload]
}>()

defineExpose({ resetForm })
</script>

<template>
  <form class="create-student-form" novalidate @submit="onSubmit">
    <label class="form-field">
      <span>Full Name</span>
      <input
        v-model="name"
        v-bind="nameAttrs"
        type="text"
        autocomplete="name"
        required
        :aria-invalid="Boolean(errors.name)"
      />
      <small v-if="errors.name" class="field-error" role="alert">{{ errors.name }}</small>
    </label>

    <label class="form-field">
      <span>University Email Username</span>
      <div class="email-input-group">
        <input
          v-model="emailUsername"
          v-bind="emailUsernameAttrs"
          type="text"
          autocomplete="username"
          required
          :aria-invalid="Boolean(errors.emailUsername)"
        />
        <span class="email-domain" aria-hidden="true">@ucspyay.edu.mm</span>
      </div>
      <small v-if="errors.emailUsername" class="field-error" role="alert">
        {{ errors.emailUsername }}
      </small>
    </label>

    <label class="form-field">
      <span>Roll No</span>
      <input
        v-model="studentNumber"
        v-bind="studentNumberAttrs"
        type="text"
        required
        :aria-invalid="Boolean(errors.student_number)"
      />
      <small v-if="errors.student_number" class="field-error" role="alert">
        {{ errors.student_number }}
      </small>
    </label>

    <label class="form-field">
      <span>Password</span>
      <input
        v-model="password"
        v-bind="passwordAttrs"
        type="password"
        autocomplete="new-password"
        required
        :aria-invalid="Boolean(errors.password)"
      />
      <small v-if="errors.password" class="field-error" role="alert">{{ errors.password }}</small>
    </label>

    <label class="form-field">
      <span>Password Confirmation</span>
      <input
        v-model="passwordConfirmation"
        v-bind="passwordConfirmationAttrs"
        type="password"
        autocomplete="new-password"
        required
        :aria-invalid="Boolean(errors.password_confirmation)"
      />
      <small v-if="errors.password_confirmation" class="field-error" role="alert">
        {{ errors.password_confirmation }}
      </small>
    </label>

    <footer class="form-actions">
      <BaseButton type="submit" :disabled="submitting">
        {{ submitting ? 'Creating...' : 'Create Student' }}
      </BaseButton>
    </footer>

    <p v-if="props.successMessage" class="success-message" role="status">
      {{ props.successMessage }}
    </p>
  </form>
</template>

<style scoped>
.create-student-form {
  display: grid;
  gap: 14px;
}

.form-field {
  display: grid;
  gap: 7px;
  color: var(--text);
  font-size: 13px;
  font-weight: 700;
}

.email-input-group {
  display: flex;
  align-items: center;
  width: 100%;
  min-height: 43px;
  border: 1px solid #ddd6f7;
  border-radius: 10px;
  background: #fff;
  overflow: hidden;
}

.email-input-group:focus-within {
  border-color: #9a68ed;
  outline: 3px solid #ece4ff;
}

.email-input-group input {
  flex: 1;
  min-width: 0;
  border: 0;
  background: transparent;
  padding: 0 12px;
  min-height: 43px;
  color: var(--text);
  font: inherit;
  font-weight: 400;
}

.email-domain {
  flex-shrink: 0;
  padding: 0 12px;
  border-left: 1px solid #e7ddff;
  background: #f8f5ff;
  color: var(--muted);
  font-size: 12px;
  font-weight: 700;
}

.form-field input {
  width: 100%;
  min-height: 43px;
  padding: 0 12px;
  border: 1px solid #ddd6f7;
  border-radius: 10px;
  background: #fff;
  color: var(--text);
  font: inherit;
  font-weight: 400;
}

.form-field input:focus {
  border-color: #9a68ed;
  outline: 3px solid #ece4ff;
}

.form-field input[aria-invalid='true'] {
  border-color: var(--danger);
}

.field-error {
  color: var(--danger);
  font-size: 12px;
  font-weight: 400;
}

.form-actions {
  display: flex;
  justify-content: flex-end;
  margin-top: 4px;
}

.success-message {
  margin: 0;
  padding: 10px 12px;
  border: 1px solid #d7f6e7;
  border-radius: 10px;
  background: #ecfff5;
  color: #0f7d50;
  font-weight: 700;
}
</style>
