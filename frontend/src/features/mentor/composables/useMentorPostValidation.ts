import { computed, reactive, ref, watch } from 'vue'
import type {
  MentorPostFieldErrors,
  MentorPostValidationState,
} from '../utils/mentorPostValidation'
import {
  mapMentorPostServerErrors,
  mentorPostErrorIsApplicable,
  mentorPostFieldOrder,
  mentorPostFocusId,
  validateMentorPostState,
} from '../utils/mentorPostValidation'

const AVAILABILITY_FIELDS = [
  'start_date',
  'end_date',
  'start_time',
  'end_time',
] as const

type FieldValues = Record<string, string>

function stateFieldValues(state: MentorPostValidationState): FieldValues {
  const values: FieldValues = {
    title: state.title,
    description: state.description,
    subject_offering_id: state.subjectOfferingId === null
      ? ''
      : String(state.subjectOfferingId),
    custom_topic_ids: JSON.stringify([...state.customTopicIds].sort((left, right) => left - right)),
    teaching_mode: state.teachingMode,
    max_participants: state.maxParticipantsInput,
    meeting_platform: state.meetingPlatform,
    meeting_url: state.meetingUrl,
    campus_location_id: state.campusLocationId === null
      ? ''
      : String(state.campusLocationId),
    availability_slots: JSON.stringify(state.availabilitySlots.map((slot) => [
      slot.start_date,
      slot.end_date,
      slot.start_time,
      slot.end_time,
    ])),
  }

  state.availabilitySlots.forEach((slot, index) => {
    for (const field of AVAILABILITY_FIELDS) {
      values[`availability_slots.${index}.${field}`] = slot[field] ?? ''
    }
  })

  return values
}

function serverErrorIsStale(
  path: string,
  previous: FieldValues,
  next: FieldValues,
): boolean {
  if (path === '_form') return false

  const slotMatch = /^availability_slots\.(\d+)(?:\.(.+))?$/.exec(path)
  if (slotMatch) {
    const index = slotMatch[1]
    const field = slotMatch[2]
    if (index === undefined) return false

    if (field !== undefined) {
      const fieldPath = `availability_slots.${index}.${field}`
      return previous[fieldPath] !== next[fieldPath]
    }

    return AVAILABILITY_FIELDS.some((candidate) => (
      previous[`availability_slots.${index}.${candidate}`]
      !== next[`availability_slots.${index}.${candidate}`]
    ))
  }

  if (path === 'availability_slots') {
    return previous.availability_slots !== next.availability_slots
  }

  return previous[path] !== next[path]
}

export interface MentorPostValidationResult {
  valid: boolean
  firstInvalid: string | null
  errors: MentorPostFieldErrors
}

export function useMentorPostValidation(
  getState: () => MentorPostValidationState,
) {
  const touched = reactive<Record<string, boolean>>({})
  const serverErrors = ref<MentorPostFieldErrors>({})
  const submitted = ref(false)
  let previousFieldValues = stateFieldValues(getState())

  const localErrors = computed(() => validateMentorPostState(getState()))

  function applicableServerErrors(): MentorPostFieldErrors {
    const state = getState()
    const visible: MentorPostFieldErrors = {}

    for (const [path, message] of Object.entries(serverErrors.value)) {
      if (mentorPostErrorIsApplicable(state, path)) visible[path] = message
    }

    return visible
  }

  const errors = computed<MentorPostFieldErrors>(() => {
    const visible: MentorPostFieldErrors = {}

    for (const [path, message] of Object.entries(localErrors.value)) {
      if (submitted.value || touched[path]) visible[path] = message
    }

    Object.assign(visible, applicableServerErrors())

    return visible
  })

  watch(
    () => stateFieldValues(getState()),
    (nextValues) => {
      if (!Object.keys(serverErrors.value).length) {
        previousFieldValues = nextValues
        return
      }

      const remaining: MentorPostFieldErrors = {}
      let changed = false

      for (const [path, message] of Object.entries(serverErrors.value)) {
        if (serverErrorIsStale(path, previousFieldValues, nextValues)) {
          changed = true
          continue
        }

        remaining[path] = message
      }

      if (changed) serverErrors.value = remaining
      previousFieldValues = nextValues
    },
  )

  function allErrors(): MentorPostFieldErrors {
    return {
      ...validateMentorPostState(getState()),
      ...applicableServerErrors(),
    }
  }

  function firstInvalidPath(currentErrors: MentorPostFieldErrors): string | null {
    const state = getState()

    for (const path of mentorPostFieldOrder(state)) {
      if (currentErrors[path]) return path
    }

    for (const path of Object.keys(currentErrors)) {
      if (mentorPostFocusId(path)) return path
    }

    return null
  }

  function markTouched(path: string): void {
    touched[path] = true

    const slotMatch = /^availability_slots\.(\d+)/.exec(path)
    const index = slotMatch?.[1]
    if (index !== undefined) {
      for (const field of AVAILABILITY_FIELDS) {
        touched[`availability_slots.${index}.${field}`] = true
      }
    }
  }

  function validateAll(): MentorPostValidationResult {
    submitted.value = true
    // A fresh submit attempt should not be blocked by stale server-side
    // messages from an earlier request. Laravel will re-validate the payload.
    serverErrors.value = {}

    const currentErrors = validateMentorPostState(getState())

    return {
      valid: Object.keys(currentErrors).length === 0,
      firstInvalid: firstInvalidPath(currentErrors),
      errors: currentErrors,
    }
  }

  function applyServerErrors(
    rawErrors: Record<string, string | string[]>,
  ): MentorPostValidationResult {
    submitted.value = true

    const state = getState()
    const mapped = mapMentorPostServerErrors(rawErrors)
    const applicable: MentorPostFieldErrors = {}

    for (const [path, message] of Object.entries(mapped)) {
      if (mentorPostErrorIsApplicable(state, path)) applicable[path] = message
    }

    serverErrors.value = applicable
    const currentErrors = allErrors()

    return {
      valid: Object.keys(currentErrors).length === 0,
      firstInvalid: firstInvalidPath(currentErrors),
      errors: currentErrors,
    }
  }

  function reset(): void {
    for (const path of Object.keys(touched)) delete touched[path]
    serverErrors.value = {}
    submitted.value = false
    previousFieldValues = stateFieldValues(getState())
  }

  return {
    errors,
    submitted,
    localErrors,
    markTouched,
    validateAll,
    applyServerErrors,
    firstInvalidPath,
    reset,
  }
}
