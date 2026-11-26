import type { MentorAvailabilitySlot, TeachingMode } from '../interfaces/mentor.interface'

export const MENTOR_MIN_PARTICIPANTS = 1
export const MENTOR_MAX_PARTICIPANTS = 30
export const MENTOR_MAX_TITLE_LENGTH = 200
export const MENTOR_MEETING_PLATFORMS = [
  'Google Meet',
  'Zoom',
  'Microsoft Teams',
  'Jitsi Meet',
  'Other',
] as const

const TEACHING_MODES: readonly TeachingMode[] = ['online', 'in_person', 'both']
const AVAILABILITY_FIELDS = [
  'start_date',
  'end_date',
  'start_time',
  'end_time',
] as const

export type MentorPostTopicSource = 'subject_offering' | 'custom_topic'
export type MentorAvailabilityField = (typeof AVAILABILITY_FIELDS)[number]
export type MentorPostFieldErrors = Record<string, string>

export interface MentorPostValidationState {
  title: string
  description: string
  topicSource: MentorPostTopicSource
  subjectOfferingId: number | null
  customTopicIds: number[]
  teachingMode: TeachingMode
  meetingPlatform: string
  meetingUrl: string
  campusLocationId: number | null
  maxParticipantsInput: string
  availabilitySlots: MentorAvailabilitySlot[]
}

interface AvailabilityFieldValues {
  start_date: string
  end_date: string
  start_time: string
  end_time: string
}

function setError(errors: MentorPostFieldErrors, path: string, message: string): void {
  if (!errors[path]) errors[path] = message
}

function appendError(errors: MentorPostFieldErrors, path: string, message: string): void {
  const existing = errors[path]
  errors[path] = existing ? `${existing} ${message}` : message
}

function normalizeValue(value: string | null | undefined): string {
  return typeof value === 'string' ? value.trim() : ''
}

export function isValidCalendarDate(value: string): boolean {
  const match = /^(\d{4})-(\d{2})-(\d{2})$/.exec(value)
  if (!match) return false

  const yearText = match[1]
  const monthText = match[2]
  const dayText = match[3]
  if (yearText === undefined || monthText === undefined || dayText === undefined) {
    return false
  }

  const year = Number(yearText)
  const month = Number(monthText)
  const day = Number(dayText)
  const date = new Date(Date.UTC(year, month - 1, day))

  return date.getUTCFullYear() === year
    && date.getUTCMonth() === month - 1
    && date.getUTCDate() === day
}

export function isValidTimeValue(value: string): boolean {
  return /^([01]\d|2[0-3]):[0-5]\d$/.test(value)
}

export function isValidHttpsMeetingUrl(value: string): boolean {
  const trimmed = normalizeValue(value)
  if (!trimmed) return false

  try {
    const url = new URL(trimmed)
    return url.protocol === 'https:' && Boolean(url.hostname)
  } catch {
    return false
  }
}

function slotValues(slot: MentorAvailabilitySlot | undefined): AvailabilityFieldValues {
  return {
    start_date: normalizeValue(slot?.start_date),
    end_date: normalizeValue(slot?.end_date),
    start_time: normalizeValue(slot?.start_time),
    end_time: normalizeValue(slot?.end_time),
  }
}

function hasValidSlotRange(values: AvailabilityFieldValues): boolean {
  return isValidCalendarDate(values.start_date)
    && isValidCalendarDate(values.end_date)
    && values.start_date <= values.end_date
    && isValidTimeValue(values.start_time)
    && isValidTimeValue(values.end_time)
    && values.start_time < values.end_time
}

function validateAvailabilitySlot(
  errors: MentorPostFieldErrors,
  index: number,
  values: AvailabilityFieldValues,
): void {
  const prefix = `availability_slots.${index}`

  if (!values.start_date) {
    setError(errors, `${prefix}.start_date`, 'Start date is required.')
  } else if (!isValidCalendarDate(values.start_date)) {
    setError(errors, `${prefix}.start_date`, 'Enter a valid start date.')
  }

  if (!values.end_date) {
    setError(errors, `${prefix}.end_date`, 'End date is required.')
  } else if (!isValidCalendarDate(values.end_date)) {
    setError(errors, `${prefix}.end_date`, 'Enter a valid end date.')
  }

  if (!values.start_time) {
    setError(errors, `${prefix}.start_time`, 'Start time is required.')
  } else if (!isValidTimeValue(values.start_time)) {
    setError(errors, `${prefix}.start_time`, 'Enter a valid start time.')
  }

  if (!values.end_time) {
    setError(errors, `${prefix}.end_time`, 'End time is required.')
  } else if (!isValidTimeValue(values.end_time)) {
    setError(errors, `${prefix}.end_time`, 'Enter a valid end time.')
  }

  if (
    isValidCalendarDate(values.start_date)
    && isValidCalendarDate(values.end_date)
    && values.start_date > values.end_date
  ) {
    setError(
      errors,
      `${prefix}.end_date`,
      'End date must be on or after the start date.',
    )
  }

  if (
    isValidTimeValue(values.start_time)
    && isValidTimeValue(values.end_time)
    && values.start_time >= values.end_time
  ) {
    setError(
      errors,
      `${prefix}.end_time`,
      'End time must be later than the start time.',
    )
  }
}

/**
 * Validates every field that is currently applicable to the mentor post form.
 * Hidden fields (for example meeting details on an in-person post) are skipped.
 */
export function validateMentorPostState(
  state: MentorPostValidationState,
): MentorPostFieldErrors {
  const errors: MentorPostFieldErrors = {}

  if (state.topicSource === 'subject_offering') {
    if (state.subjectOfferingId === null
      || !Number.isInteger(state.subjectOfferingId)
      || state.subjectOfferingId < 1) {
      setError(
        errors,
        'subject_offering_id',
        'Select an official subject, including its academic year, year level, major, and semester.',
      )
    }
  } else {
    if (!state.customTopicIds.length) {
      setError(errors, 'custom_topic_ids', 'Select at least one custom topic.')
    } else if (state.customTopicIds.some((id) => !Number.isInteger(id) || id < 1)) {
      setError(
        errors,
        'custom_topic_ids',
        'One or more selected topics are invalid. Remove them and select them again.',
      )
    }
  }

  const title = state.title.trim()
  if (!title) {
    setError(errors, 'title', 'Post title is required.')
  } else if (title.length > MENTOR_MAX_TITLE_LENGTH) {
    setError(
      errors,
      'title',
      `Post title must be ${MENTOR_MAX_TITLE_LENGTH} characters or fewer.`,
    )
  }

  if (!state.description.trim()) {
    setError(errors, 'description', 'Description is required.')
  }

  if (!TEACHING_MODES.includes(state.teachingMode)) {
    setError(errors, 'teaching_mode', 'Select a teaching mode.')
  }

  const capacity = state.maxParticipantsInput.trim()
  if (!capacity) {
    setError(errors, 'max_participants', 'Maximum participants is required.')
  } else if (!/^-?\d+$/.test(capacity)) {
    setError(
      errors,
      'max_participants',
      'Enter a whole number between 1 and 30.',
    )
  } else {
    const capacityValue = Number(capacity)
    if (
      !Number.isInteger(capacityValue)
      || capacityValue < MENTOR_MIN_PARTICIPANTS
      || capacityValue > MENTOR_MAX_PARTICIPANTS
    ) {
      setError(
        errors,
        'max_participants',
        `Maximum participants must be between ${MENTOR_MIN_PARTICIPANTS} and ${MENTOR_MAX_PARTICIPANTS}.`,
      )
    }
  }

  const usesOnline = state.teachingMode === 'online' || state.teachingMode === 'both'
  const usesCampus = state.teachingMode === 'in_person' || state.teachingMode === 'both'

  if (usesOnline) {
    const platform = state.meetingPlatform.trim()
    if (!platform) {
      setError(errors, 'meeting_platform', 'Select a meeting platform.')
    } else if (!(MENTOR_MEETING_PLATFORMS as readonly string[]).includes(platform)) {
      setError(errors, 'meeting_platform', 'Select a supported meeting platform.')
    }

    const meetingUrl = state.meetingUrl.trim()
    if (!meetingUrl) {
      setError(errors, 'meeting_url', 'Meeting URL is required.')
    } else if (!isValidHttpsMeetingUrl(meetingUrl)) {
      setError(errors, 'meeting_url', 'Enter a valid HTTPS meeting URL.')
    }
  }

  if (usesCampus && state.campusLocationId === null) {
    setError(errors, 'campus_location_id', 'Select an approved campus location.')
  }

  if (!state.availabilitySlots.length) {
    setError(errors, 'availability_slots', 'Add at least one availability slot.')
  } else {
    const slotValueList = state.availabilitySlots.map((slot) => slotValues(slot))

    slotValueList.forEach((values, index) => {
      validateAvailabilitySlot(errors, index, values)
    })

    for (let leftIndex = 0; leftIndex < slotValueList.length; leftIndex += 1) {
      const left = slotValueList[leftIndex]
      if (!left || !hasValidSlotRange(left)) continue

      for (let rightIndex = leftIndex + 1; rightIndex < slotValueList.length; rightIndex += 1) {
        const right = slotValueList[rightIndex]
        if (!right || !hasValidSlotRange(right)) continue

        const datesOverlap = left.start_date <= right.end_date
          && right.start_date <= left.end_date
        const timesOverlap = left.start_time < right.end_time
          && right.start_time < left.end_time

        if (datesOverlap && timesOverlap) {
          setError(
            errors,
            `availability_slots.${rightIndex}.start_time`,
            'This availability slot overlaps with another availability slot.',
          )
        }
      }
    }
  }

  return errors
}

/**
 * Tells whether an error path belongs to the part of the form that is currently
 * visible. Server errors can reference the inactive topic mode or hidden
 * meeting fields, and those must never surface in the active form.
 */
export function mentorPostErrorIsApplicable(
  state: MentorPostValidationState,
  path: string,
): boolean {
  if (path === 'subject_offering_id') {
    return state.topicSource === 'subject_offering'
  }

  if (path === 'custom_topic_ids') {
    return state.topicSource === 'custom_topic'
  }

  if (path === 'meeting_platform' || path === 'meeting_url') {
    return state.teachingMode === 'online' || state.teachingMode === 'both'
  }

  if (path === 'campus_location_id') {
    return state.teachingMode === 'in_person' || state.teachingMode === 'both'
  }

  return true
}

export function mentorPostFieldOrder(state: MentorPostValidationState): string[] {
  const paths: string[] = []

  paths.push(state.topicSource === 'subject_offering'
    ? 'subject_offering_id'
    : 'custom_topic_ids')
  paths.push('title', 'description', 'teaching_mode', 'max_participants')

  if (state.teachingMode === 'online' || state.teachingMode === 'both') {
    paths.push('meeting_platform', 'meeting_url')
  }

  if (state.teachingMode === 'in_person' || state.teachingMode === 'both') {
    paths.push('campus_location_id')
  }

  paths.push('availability_slots')

  state.availabilitySlots.forEach((_, index) => {
    for (const field of AVAILABILITY_FIELDS) {
      paths.push(`availability_slots.${index}.${field}`)
    }
  })

  return paths
}

export function mentorPostFocusId(path: string): string | null {
  if (path === 'subject_offering_id') return 'mentor-subject-offering'
  if (path === 'custom_topic_ids') return 'mentor-topic-search'
  if (path === 'availability_slots') return 'add-slot-button'

  const slotMatch = /^availability_slots\.(\d+)\.(start_date|end_date|start_time|end_time)$/.exec(path)
  if (slotMatch) {
    const index = slotMatch[1]
    const field = slotMatch[2]
    if (index !== undefined && field !== undefined) {
      return `slot-${index}-${field.replace(/_/g, '-')}`
    }
  }

  const fieldIds: Record<string, string> = {
    title: 'post-title',
    description: 'post-description',
    teaching_mode: 'teaching-mode',
    max_participants: 'max-participants',
    meeting_platform: 'meeting-platform',
    meeting_url: 'meeting-url',
    campus_location_id: 'post-location',
  }

  return fieldIds[path] ?? null
}

function looksLikeRawDatabaseMessage(message: string): boolean {
  return /SQLSTATE|unknown column|base table or view|syntax error|constraint fails/i.test(message)
}

function sanitizeServerMessage(message: string): string {
  const trimmed = message.trim()
  if (!trimmed) return ''
  if (looksLikeRawDatabaseMessage(trimmed)) {
    return 'This value could not be validated. Please review it and try again.'
  }

  return trimmed
}

function normalizeServerErrorPath(rawPath: string): string {
  if (rawPath === 'custom_topic_id' || rawPath.startsWith('custom_topic_ids.')) {
    return 'custom_topic_ids'
  }

  if (rawPath === 'availability_slots') return rawPath

  const slotMatch = /^availability_slots\.(\d+)(?:\.(.+))?$/.exec(rawPath)
  if (slotMatch) {
    const index = slotMatch[1]
    const field = slotMatch[2]
    if (index === undefined) return '_form'
    if (field !== undefined && (AVAILABILITY_FIELDS as readonly string[]).includes(field)) {
      return `availability_slots.${index}.${field}`
    }

    return 'availability_slots'
  }

  const knownFields = new Set([
    'title',
    'description',
    'subject_offering_id',
    'teaching_mode',
    'meeting_platform',
    'meeting_url',
    'campus_location_id',
    'max_participants',
  ])

  return knownFields.has(rawPath) ? rawPath : '_form'
}

/**
 * Converts Laravel's HTTP 422 validation errors into the same field paths the
 * inline form uses, including indexed availability slot paths.
 */
export function mapMentorPostServerErrors(
  input: Record<string, string | string[]>,
): MentorPostFieldErrors {
  const errors: MentorPostFieldErrors = {}

  for (const [rawPath, rawValue] of Object.entries(input)) {
    const messages = (Array.isArray(rawValue) ? rawValue : [rawValue])
      .map((message) => sanitizeServerMessage(String(message)))
      .filter(Boolean)

    if (!messages.length) continue

    appendError(
      errors,
      normalizeServerErrorPath(rawPath),
      messages.join(' '),
    )
  }

  return errors
}
