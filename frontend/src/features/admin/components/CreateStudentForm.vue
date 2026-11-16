<script setup lang="ts">
import { useForm } from 'vee-validate'
import { toTypedSchema } from '@vee-validate/zod'
import { z } from 'zod'
import BaseButton from '@/components/ui/BaseButton.vue'
import type { CreateStudentPayload } from '@/features/admin/api/adminStudents.api'

defineProps<{
  submitting: boolean
}>()

const emit = defineEmits<{
  submit: [payload: CreateStudentPayload]
}>()

const formSchema = toTypedSchema(
  z
    .object({
      name: z.string().trim().min(1, 'Enter the student name.').max(120),
      email: z
        .string()
        .trim()
        .email('Enter a valid university email.')
        .refine(
          (email) => email.toLowerCase().endsWith('@ucspyay.edu.mm'),
          'Use an @ucspyay.edu.mm email address.',
        ),
      student_number: z
        .string()
        .trim()
        .min(1, 'Enter the student number.')
        .max(50, 'Student number must be 50 characters or fewer.'),
      password: z.string().min(8, 'Password must be at least 8 characters.'),
      password_confirmation: z.string().min(1, 'Confirm the password.'),
    })
    .refine((values) => values.password === values.password_confirmation, {
      message: 'Passwords do not match.',
      path: ['password_confirmation'],
    }),
)

const { defineField, errors, handleSubmit } = useForm({
  validationSchema: formSchema,
  initialValues: {
    name: '',
    email: '',
    student_number: '',
    password: '',
    password_confirmation: '',
  },
})

const [name, nameAttrs] = defineField('name')
const [email, emailAttrs] = defineField('email')
const [studentNumber, studentNumberAttrs] = defineField('student_number')
const [password, passwordAttrs] = defineField('password')
const [passwordConfirmation, passwordConfirmationAttrs] = defineField('password_confirmation')

const onSubmit = handleSubmit((values) => {
  emit('submit', values)
})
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
      <span>University Email</span>
      <input
        v-model="email"
        v-bind="emailAttrs"
        type="email"
        autocomplete="email"
        required
        :aria-invalid="Boolean(errors.email)"
      />
      <small v-if="errors.email" class="field-error" role="alert">{{ errors.email }}</small>
    </label>

    <label class="form-field">
      <span>Student Number</span>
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
</style>
