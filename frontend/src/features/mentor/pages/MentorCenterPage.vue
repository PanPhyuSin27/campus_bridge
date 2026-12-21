<script setup lang="ts">
import { computed, nextTick, onBeforeUnmount, ref, watch } from 'vue'
import axios from 'axios'
import { useRoute, useRouter } from 'vue-router'
import {
  Archive,
  Calendar,
  CalendarDays,
  Clock,
  FileText,
  GraduationCap,
  Inbox,
  Pencil,
  Plus,
  Power,
  Search,
  Trash2,
  X,
  UsersRound,
  Video,
} from '@lucide/vue'
import BaseButton from '@/components/ui/BaseButton.vue'
import BaseCard from '@/components/ui/BaseCard.vue'
import BaseEmptyState from '@/components/ui/BaseEmptyState.vue'
import BasePagination from '@/components/ui/BasePagination.vue'
import FormDialogHeader from '@/components/ui/FormDialogHeader.vue'
import ClearFiltersButton from '@/components/ui/ClearFiltersButton.vue'
import PageHero from '@/components/layout/PageHero.vue'
import { ITEMS_PER_PAGE } from '@/constants/pagination'
import { useToast } from '@/composables/useToast'
import { useMentorProfileStatusAction } from '../composables/useMentorProfileStatusAction'
import MentorTopicMultiPicker from '../components/MentorTopicMultiPicker.vue'
import IncomingMentorRequests from '../components/IncomingMentorRequests.vue'
import AcceptedLearnersSection from '../components/AcceptedLearnersSection.vue'
import MentorProfileManagementDialog from '../components/MentorProfileManagementDialog.vue'
import ScheduleSessionDialog from '../../peer-learning/components/ScheduleSessionDialog.vue'
import MentorBookingsSection from '../../peer-learning/components/MentorBookingsSection.vue'
import ConfirmDialog from '@/components/ui/ConfirmDialog.vue'
import { useMentorAcceptedMatches } from '../../peer-learning/queries/useMentoringBooking'
import { useSubjectOfferings } from '../../peer-learning/queries/useSubjectOfferings'
import { useIncomingMentorRequests } from '../queries/useIncomingMentorRequests'
import OfficialSubjectPicker from '@/features/peer-learning/components/OfficialSubjectPicker.vue'
import { redirectToNotFound } from '@/router/notFoundHandling'
import { isPositiveSafeIntegerRouteId } from '@/router/routeValidation'
import {
  useCampusLocations,
  useDeleteMentorPost,
  useMentorPost,
  useMentorPosts,
  useMentorProfile,
  useSaveMentorPost,
  useTransitionMentorPost,
} from '../queries/useMentor'
import type {
  MentorAvailabilitySlot,
  MentorAvailabilitySlotPayload,
  MentorPost,
  MentorPostFilters,
  MentorPostPayload,
  MentorProfile,
  MentorTopic,
  TeachingMode,
} from '../interfaces/mentor.interface'
import { useMentorPostValidation } from '../composables/useMentorPostValidation'
import { buildDefaultAvailabilitySlot } from '../utils/availabilityDefaults'
import {
  additionalUpcomingSlotCount,
  firstUpcomingSlot,
  formatAvailabilitySlot,
  moreTimeSlotsLabel,
  sortUpcomingSlots,
  upcomingSlots,
} from '@/features/mentor-discovery/utils/availability'
import { addMinutesToTime, formatTime12Hour } from '@/utils/time'
import {
  getMentorApiError,
  getMentorValidationErrors,
} from '../utils/apiErrorMessage'
import {
  MENTOR_MEETING_PLATFORMS,
  mentorPostFocusId,
  type MentorPostValidationState,
} from '../utils/mentorPostValidation'
import { normalizeMaximumParticipantsInput } from '../utils/maximumParticipants'

const toast = useToast()
const route = useRoute()
const router = useRouter()
const todayDate = (() => {
  const today = new Date()
  const year = today.getFullYear()
  const month = String(today.getMonth() + 1).padStart(2, '0')
  const day = String(today.getDate()).padStart(2, '0')
  return `${year}-${month}-${day}`
})()

const profileQuery = useMentorProfile()
const profile = computed(() => profileQuery.data.value ?? null)
const profileStatus = useMentorProfileStatusAction(profile)
const mentorProfileManager = ref<{ open: () => Promise<void> } | null>(null)
const profileMissing = computed(() =>
  axios.isAxiosError(profileQuery.error.value)
  && profileQuery.error.value.response?.status === 404,
)
const profileAvailable = computed(() => Boolean(profile.value))
const hasProfileQueryError = computed(() =>
  profileQuery.isError.value && !profileMissing.value,
)
const postSearchInput = ref('')
const postSearchTerm = ref('')
const postTeachingMode = ref<TeachingMode | ''>('')
const postStatus = ref<MentorPost['status'] | ''>('')
const postTopicType = ref<'official' | 'custom' | ''>('')
const postAcademicYearId = ref<number | null>(null)
const postYearLevelId = ref<number | null>(null)
const currentPostsPage = ref(1)
const { data: subjectOfferingPage } = useSubjectOfferings()
let postSearchTimer: ReturnType<typeof setTimeout> | undefined

watch(postSearchInput, (value) => {
  if (postSearchTimer) clearTimeout(postSearchTimer)
  postSearchTimer = setTimeout(() => {
    postSearchTerm.value = value.trim()
  }, 350)
})

onBeforeUnmount(() => {
  if (postSearchTimer) clearTimeout(postSearchTimer)
})

const postAcademicYearOptions = computed(() => {
  const options = new Map<number, string>()

  for (const offering of subjectOfferingPage.value?.data ?? []) {
    if (offering.academic_year.id !== null) {
      options.set(offering.academic_year.id, offering.academic_year.name ?? 'Unnamed')
    }
  }

  return [...options].map(([id, name]) => ({ id, name }))
})
const postYearLevelOptions = computed(() => {
  const options = new Map<number, string>()

  for (const offering of subjectOfferingPage.value?.data ?? []) {
    if (
      offering.year_level.id !== null
      && (!postAcademicYearId.value || offering.academic_year.id === postAcademicYearId.value)
    ) {
      options.set(offering.year_level.id, offering.year_level.name ?? 'Unnamed')
    }
  }

  return [...options].map(([id, name]) => ({ id, name }))
})
const postFilters = computed<MentorPostFilters>(() => ({
  search: postSearchTerm.value || undefined,
  teaching_mode: postTeachingMode.value || undefined,
  status: postStatus.value || undefined,
  topic_type: postTopicType.value || undefined,
  academic_year_id: postAcademicYearId.value ?? undefined,
  year_level_id: postYearLevelId.value ?? undefined,
}))
watch(
  [postSearchTerm, postTeachingMode, postStatus, postTopicType, postAcademicYearId, postYearLevelId],
  () => {
    currentPostsPage.value = 1
  },
  { flush: 'sync' },
)
const hasActivePostFilters = computed(() => Boolean(
  postSearchInput.value.trim()
  || postSearchTerm.value
  || postTeachingMode.value
  || postStatus.value
  || postTopicType.value
  || postAcademicYearId.value
  || postYearLevelId.value,
))

watch(postTopicType, (type) => {
  if (type !== 'official') {
    postAcademicYearId.value = null
    postYearLevelId.value = null
  }
}, { flush: 'sync' })
watch(postAcademicYearId, () => {
  postYearLevelId.value = null
})

const postsQuery = useMentorPosts(computed(() => profileAvailable.value), postFilters)
const viewingPostId = ref<number | null>(null)
const postDetailsQuery = useMentorPost(viewingPostId)
const locationsQuery = useCampusLocations()

const postSave = useSaveMentorPost()
const postTransition = useTransitionMentorPost()
const postDelete = useDeleteMentorPost()

const postDialog = ref<HTMLDialogElement | null>(null)
const postDetailsDialog = ref<HTMLDialogElement | null>(null)
const postDialogMode = ref<'create' | 'edit'>('create')
const activePost = ref<MentorPost | null>(null)
const schedulePostId = ref<number | null>(null)
const selectedMatchId = ref<number | null>(null)
const transitionTarget = ref<MentorPost | null>(null)
const transitionAction = ref<'pause' | 'archive' | null>(null)
const deleteTarget = ref<MentorPost | null>(null)

/**
 * Booking deep link: `?section=bookings&booking=<id>`.
 * Parsed with the shared strict positive-integer validator. The bookings
 * section resolves the id against this mentor's own authoritative list and
 * reports a missing booking only after a successful unfiltered lookup; the
 * list query's own 401/403 and generic error handling stays intact.
 */
const focusedBookingId = computed<number | null>(() =>
  isPositiveSafeIntegerRouteId(route.query.booking),
)

function onMissingLinkedBooking(): void {
  redirectToNotFound(router)
}
const showScheduleDialog = ref(false)
const scheduleNotice = ref('')
const acceptedMatchesQuery = useMentorAcceptedMatches()
const acceptedMatches = computed(() => acceptedMatchesQuery.data.value ?? [])
const incomingRequestsQuery = useIncomingMentorRequests()
const incomingRequestCount = computed(() => incomingRequestsQuery.data.value?.data.length ?? 0)
const activeSection = ref<'posts' | 'incoming' | 'learners' | 'bookings'>('posts')

function isPostSchedulable(post: MentorPost): boolean {
  return post.status === 'published' || post.status === 'paused'
}

/**
 * Opens the scheduling dialog for one post. A post with no accepted learner
 * who is still waiting for a session cannot be scheduled, so everything else
 * gets an explicit, actionable notice instead of an empty dialog.
 *
 * A paused post stays schedulable for learners who were already accepted:
 * pausing only stops new recruitment. Archived posts are read-only and are
 * scheduled from Accepted Learners as a legacy exception.
 */
function openSchedule(post: MentorPost) {
  if (!isPostSchedulable(post)) {
    scheduleNotice.value = post.status === 'archived'
      ? 'This post is archived. Any learner accepted before it was archived can still be scheduled from Accepted Learners.'
      : 'This post is not published yet. Publish this post before scheduling a session.'
    return
  }

  scheduleNotice.value = ''
  const eligible = acceptedMatches.value.some((match) => match.mentor_post_id === post.id)
  if (!eligible) {
    scheduleNotice.value = 'No accepted learner without an active booking is waiting on this post. '
      + 'Accept a new request, or wait for a learner to decline before proposing another session.'
    return
  }

  schedulePostId.value = post.id
  selectedMatchId.value = null
  showScheduleDialog.value = true
}

/**
 * Opens scheduling for one specific learner. The match id is forwarded so the
 * dialog can preselect exactly that participant instead of the whole group.
 *
 * The post is located from the accepted match first, because the learner row
 * already carries the authoritative post status (including `archived`).
 */
function openScheduleForMatch(payload: { mentorPostId: number; matchId?: number }) {
  const match = acceptedMatches.value.find((item) => item.id === payload.matchId)
  const postStatus = match?.mentor_post?.status ?? posts.value.find(
    (item) => item.id === payload.mentorPostId,
  )?.status

  if (postStatus !== undefined && postStatus !== 'published' && postStatus !== 'paused' && postStatus !== 'archived') {
    scheduleNotice.value = 'This post is not published yet. Publish this post before scheduling a session.'
    return
  }

  scheduleNotice.value = ''
  schedulePostId.value = payload.mentorPostId
  selectedMatchId.value = payload.matchId ?? null
  showScheduleDialog.value = true
}

/** Opens scheduling from the bookings section's Reschedule action. */
function openScheduleById(postId: number) {
  const post = posts.value.find((item) => item.id === postId)
  if (post) {
    if (post.status === 'archived') {
      // Rescheduling after a decline must still work on a retired post for an
      // already-accepted learner, so open the dialog directly instead of
      // routing through the published/paused-only guard.
      scheduleNotice.value = ''
      schedulePostId.value = post.id
      selectedMatchId.value = null
      showScheduleDialog.value = true
      return
    }

    openSchedule(post)
    return
  }
  schedulePostId.value = postId
  selectedMatchId.value = null
  showScheduleDialog.value = true
}

function closeSchedule() {
  showScheduleDialog.value = false
  schedulePostId.value = null
  selectedMatchId.value = null
}

/**
 * Whether a post currently has an accepted learner who can still be scheduled.
 * `acceptedMatches` already excludes learners with a pending/confirmed booking,
 * so this mirrors what the backend would actually accept.
 */
function hasEligibleLearner(post: MentorPost): boolean {
  // A paused post stays schedulable for learners who were already accepted;
  // pausing only stops new recruitment.
  if (!isPostSchedulable(post)) return false

  return acceptedMatches.value.some((match) => match.mentor_post_id === post.id)
}

/** Explains why the Schedule Session button is unavailable for a post. */
function scheduleUnavailableReason(post: MentorPost): string {
  if (post.status === 'archived') {
    return 'Archived posts are read-only. Learners accepted before the archive can be scheduled from Accepted Learners.'
  }

  if (!isPostSchedulable(post)) {
    return 'This post is not published yet. Publish this post before scheduling a session.'
  }

  return 'No accepted learner is waiting for a session on this post. '
    + 'Accept a new request, or wait for a learner to decline before proposing another session.'
}

const postTitle = ref('')
const postDescription = ref('')
const topicSource = ref<'subject_offering' | 'custom_topic'>('subject_offering')
const subjectOfferingId = ref<number | null>(null)
const customTopicIds = ref<number[]>([])
const teachingMode = ref<TeachingMode>('online')
const meetingPlatform = ref('')
const meetingUrl = ref('')
const campusLocationId = ref<number | null>(null)
const maxParticipantsInput = ref('1')
const maxParticipantsMessage = ref('')
const maxParticipantsMessageType = ref<'warning' | 'error' | null>(null)
const availabilitySlots = ref<MentorAvailabilitySlotPayload[]>([])
const formError = ref('')

/**
 * Explains, before saving, that a meaningful change will require live learners
 * to reconfirm. The server remains the authority and re-checks on save.
 */
const reconfirmationWarning = computed(() => {
  if (postDialogMode.value !== 'edit' || activePost.value === null) return ''

  const affected = acceptedMatches.value.filter(
    (match) => match.mentor_post_id === activePost.value?.id,
  ).length

  if (affected === 0) {
    return 'Changing availability, learning mode, meeting arrangements or campus location will ask your learners to reconfirm. You currently have no learners waiting on this post.'
  }

  const label = affected === 1 ? 'learner' : 'learners'

  return `Changing availability, learning mode, meeting arrangements or campus location will require ${affected} ${label} to reconfirm before they can be scheduled.`
})

/**
 * The backend refuses an actual topic change while learners are committed.
 * Lock only the topic controls so the mentor can still update availability,
 * title, description, mode and meeting details.
 */
const isTopicChangeLocked = computed(() =>
  postDialogMode.value === 'edit' && activePost.value?.topic_change_locked === true,
)

/**
 * A proposed or confirmed booking pins the availability window. Lock only the
 * availability controls: meeting details, title, description and mode remain
 * editable, and the backend still validates the final payload.
 */
const isAvailabilityChangeLocked = computed(() =>
  postDialogMode.value === 'edit' && activePost.value?.availability_change_locked === true,
)

const activeBookingTooltip = 'This post has an active booking.'
const validationAnnouncement = ref('')

function getPostValidationState(): MentorPostValidationState {
  return {
    title: postTitle.value,
    description: postDescription.value,
    topicSource: topicSource.value,
    subjectOfferingId: subjectOfferingId.value,
    customTopicIds: customTopicIds.value,
    teachingMode: teachingMode.value,
    meetingPlatform: meetingPlatform.value,
    meetingUrl: meetingUrl.value,
    campusLocationId: campusLocationId.value,
    maxParticipantsInput: maxParticipantsInput.value,
    availabilitySlots: availabilitySlots.value,
  }
}

const {
  errors: postErrors,
  markTouched: markPostFieldTouched,
  validateAll: validatePostForm,
  applyServerErrors: applyPostServerErrors,
  reset: resetPostValidation,
} = useMentorPostValidation(getPostValidationState)

const maxParticipantsDescribedBy = computed(() => {
  const ids = ['max-participants-hint']
  if (maxParticipantsMessage.value) ids.push('max-participants-message')
  if (postErrors.value.max_participants) ids.push('post-max-participants-error')
  return ids.join(' ')
})

function slotFieldError(
  index: number,
  field: 'start_date' | 'end_date' | 'start_time' | 'end_time',
): string | undefined {
  return postErrors.value[`availability_slots.${index}.${field}`]
}

const campusLocations = computed(() => locationsQuery.data.value ?? [])
const posts = computed(() => postsQuery.data.value ?? [])
const visiblePosts = computed(() => {
  const start = (currentPostsPage.value - 1) * ITEMS_PER_PAGE
  return posts.value.slice(start, start + ITEMS_PER_PAGE)
})
const postsLastPage = computed(() =>
  Math.max(1, Math.ceil(posts.value.length / ITEMS_PER_PAGE)),
)
watch(posts, () => {
  if (currentPostsPage.value > postsLastPage.value) {
    currentPostsPage.value = postsLastPage.value
  }
})
const postDetails = computed(() => {
  const post = postDetailsQuery.data.value
  return post?.id === viewingPostId.value ? post : null
})

// Post details list every upcoming usable slot in chronological order, using the
// same is_upcoming flag and sort as the public details view. Expired windows are
// kept separate so they never inflate the upcoming count.
const upcomingDetailSlots = computed(() =>
  sortUpcomingSlots(upcomingSlots(postDetails.value?.availability_slots)),
)
const pastDetailSlots = computed(() =>
  (postDetails.value?.availability_slots ?? []).filter((slot) => slot.is_upcoming !== true),
)
const isBusy = computed(() =>
  postSave.isPending.value
  || postTransition.isPending.value
  || postDelete.isPending.value,
)

const postsLoading = computed(() => postsQuery.isPending.value)
const postsHasError = computed(() => postsQuery.isError.value)

/**
 * Deep-link support: another part of the Mentor Center (for example the
 * Accepted Learners "View Booking" action) can open a specific section.
 */
watch(
  () => route.query.section,
  (section) => {
    if (section === 'bookings' || section === 'incoming' || section === 'learners' || section === 'posts') {
      activeSection.value = section
    }
  },
  { immediate: true },
)

function clearPostFilters(): void {
  if (postSearchTimer) clearTimeout(postSearchTimer)
  postSearchInput.value = ''
  postSearchTerm.value = ''
  postTeachingMode.value = ''
  postStatus.value = ''
  postTopicType.value = ''
  postAcademicYearId.value = null
  postYearLevelId.value = null
}

watch(
  () => route.query.create_profile,
  async (createProfile) => {
    if (createProfile !== '1') return

    await router.replace({ name: 'profile', query: { section: 'mentor' } })
  },
  { immediate: true },
)

async function openMentorProfileManagement(): Promise<void> {
  await mentorProfileManager.value?.open()
}

function emptySlot(): MentorAvailabilitySlot {
  return buildDefaultAvailabilitySlot()
}

function handleMaximumParticipantsInput(event: Event): void {
  const input = event.currentTarget
  if (!(input instanceof HTMLInputElement)) return

  if (input.value === '-') {
    maxParticipantsInput.value = input.value
    return
  }

  const normalized = normalizeMaximumParticipantsInput(input.value)
  maxParticipantsInput.value = normalized.value
  maxParticipantsMessage.value = normalized.message
  maxParticipantsMessageType.value = normalized.messageType
  if (input.value !== '') input.value = normalized.value
}

function resolveMaximumParticipants(): number | null {
  const trimmedValue = maxParticipantsInput.value.trim()
  if (!trimmedValue) return null

  const value = Number(trimmedValue)
  if (Number.isNaN(value)) return null

  if (Number.isInteger(value) && value >= 1 && value <= 30) return value

  const normalized = normalizeMaximumParticipantsInput(trimmedValue)
  maxParticipantsInput.value = normalized.value
  maxParticipantsMessage.value = normalized.message
  maxParticipantsMessageType.value = normalized.messageType

  const adjustedValue = Number(normalized.value)
  return Number.isInteger(adjustedValue) && adjustedValue >= 1 && adjustedValue <= 30
    ? adjustedValue
    : null
}

function handleMaximumParticipantsBlur(): void {
  markPostFieldTouched('max_participants')
}

function resetPostForm(post: MentorPost | null = null): void {
  activePost.value = post
  postDialogMode.value = post ? 'edit' : 'create'
  postTitle.value = post?.title ?? ''
  postDescription.value = post?.description ?? ''
  const savedCustomTopicIds = post?.custom_topics?.map((topic) => topic.id)
    ?? (post?.custom_topic_id ? [post.custom_topic_id] : [])
  topicSource.value = savedCustomTopicIds.length ? 'custom_topic' : 'subject_offering'
  subjectOfferingId.value = post?.subject_offering_id ?? null
  customTopicIds.value = savedCustomTopicIds
  teachingMode.value = post?.teaching_mode ?? 'online'
  meetingPlatform.value = post?.meeting_platform ?? ''
  meetingUrl.value = post?.meeting_url ?? ''
  campusLocationId.value = post?.campus_location_id ?? null
  maxParticipantsInput.value = String(post?.max_participants ?? 1)
  maxParticipantsMessage.value = ''
  maxParticipantsMessageType.value = null
  const slots = (post?.availability_slots ?? []).map((slot) => ({
    ...(slot.id === undefined ? {} : { id: slot.id }),
    start_date: slot.start_date,
    end_date: slot.end_date,
    start_time: slot.start_time,
    end_time: slot.end_time,
  }))
  availabilitySlots.value = slots.length ? slots : [emptySlot()]
  formError.value = ''
  validationAnnouncement.value = ''
  resetPostValidation()
}

function openPostDialog(post: MentorPost | null = null): void {
  if (post?.status === 'archived') return
  if (post?.has_active_booking || post?.availability_change_locked) return
  resetPostForm(post)
  postDialog.value?.showModal()
}

function closePostDialog(): void {
  postDialog.value?.close()
}

function openPostDetails(post: MentorPost): void {
  viewingPostId.value = post.id
  if (postDetailsDialog.value && !postDetailsDialog.value.open) {
    postDetailsDialog.value.showModal()
  }
}

function closePostDetails(): void {
  postDetailsDialog.value?.close()
  viewingPostId.value = null
}

function handlePostDetailsClose(): void {
  viewingPostId.value = null
}

function editViewedPost(): void {
  const post = postDetails.value
  if (!post || post.status === 'archived') return
  if (post.has_active_booking || post.availability_change_locked) return

  closePostDetails()
  openPostDialog(post)
}

function selectTopicSource(source: 'subject_offering' | 'custom_topic'): void {
  if (isTopicChangeLocked.value || source === topicSource.value) return

  topicSource.value = source

  // Switching modes is not an interaction with the newly active fields. Keep
  // every entered value, but hide validation feedback until the user blurs a
  // field or submits the active form again.
  formError.value = ''
  validationAnnouncement.value = ''
  resetPostValidation()
}

function addSlot(): void {
  if (isAvailabilityChangeLocked.value) return
  availabilitySlots.value.push(emptySlot())
}

function removeSlot(index: number): void {
  if (isAvailabilityChangeLocked.value) return
  availabilitySlots.value.splice(index, 1)
  markPostFieldTouched('availability_slots')
}

function setSlotEndTime(slot: MentorAvailabilitySlot): void {
  const endTime = addMinutesToTime(slot.start_time, 30)
  if (endTime) slot.end_time = endTime
}

function announceValidationFailure(errorCount: number): void {
  const count = Math.max(errorCount, 1)
  validationAnnouncement.value = count === 1
    ? 'Mentor post was not saved. 1 field needs attention.'
    : `Mentor post was not saved. ${count} fields need attention.`
}

function isFocusableElement(element: HTMLElement): boolean {
  if (element instanceof HTMLButtonElement
    || element instanceof HTMLInputElement
    || element instanceof HTMLSelectElement
    || element instanceof HTMLTextAreaElement) {
    return !element.disabled
  }

  return element.tabIndex >= 0
}

function focusIdCandidates(path: string): string[] {
  const primaryId = mentorPostFocusId(path)
  const candidates = primaryId ? [primaryId] : []

  if (path === 'subject_offering_id') {
    candidates.push(
      'mentor-academic-year',
      'mentor-year-level',
      'mentor-major',
      'mentor-semester',
    )
  }

  return candidates
}

async function focusFirstInvalid(path: string | null): Promise<void> {
  await nextTick()
  if (!path) return

  let scrollTarget: HTMLElement | null = null

  for (const focusId of focusIdCandidates(path)) {
    const element = document.getElementById(focusId)
    if (!(element instanceof HTMLElement)) continue
    if (!scrollTarget) scrollTarget = element
    if (!isFocusableElement(element)) continue

    element.focus({ preventScroll: true })
    element.scrollIntoView({ behavior: 'smooth', block: 'center' })
    return
  }

  scrollTarget?.scrollIntoView({ behavior: 'smooth', block: 'center' })
}

async function handlePostSaveError(error: unknown): Promise<void> {
  const laravelErrors = getMentorValidationErrors(error)
  if (laravelErrors) {
    const result = applyPostServerErrors(laravelErrors)
    const errorCount = Object.keys(result.errors).length
    if (errorCount) {
      announceValidationFailure(errorCount)
      await focusFirstInvalid(result.firstInvalid)
      return
    }
  }

  const message = getMentorApiError(error, 'save the mentor post')
  formError.value = message
  toast.error(message)
}

async function savePost(): Promise<void> {
  if (postSave.isPending.value) return
  formError.value = ''
  validationAnnouncement.value = ''

  const capacity = resolveMaximumParticipants()
  const validationResult = validatePostForm()

  if (!validationResult.valid || capacity === null) {
    const firstInvalid = validationResult.firstInvalid
      ?? (capacity === null ? 'max_participants' : null)
    announceValidationFailure(Object.keys(validationResult.errors).length)
    await focusFirstInvalid(firstInvalid)
    return
  }

  const selectedCustomTopicIds = Array.from(new Set(customTopicIds.value))
  const payload: Partial<MentorPostPayload> = {
    title: postTitle.value.trim(),
    description: postDescription.value.trim(),
    subject_offering_id: topicSource.value === 'subject_offering'
      ? subjectOfferingId.value
      : null,
    custom_topic_id: topicSource.value === 'custom_topic'
      ? (selectedCustomTopicIds[0] ?? null)
      : null,
    custom_topic_ids: topicSource.value === 'custom_topic'
      ? selectedCustomTopicIds
      : [],
    teaching_mode: teachingMode.value,
    max_participants: capacity,
    availability_slots: availabilitySlots.value,
  }

  if (teachingMode.value === 'online' || teachingMode.value === 'both') {
    payload.meeting_platform = meetingPlatform.value
    payload.meeting_url = meetingUrl.value
  } else {
    payload.meeting_platform = null
    payload.meeting_url = null
  }
  if (teachingMode.value === 'in_person' || teachingMode.value === 'both') {
    payload.campus_location_id = campusLocationId.value
  } else {
    payload.campus_location_id = null
  }

  postSave.mutate(
    {
      id: activePost.value?.id,
      payload: postDialogMode.value === 'create'
        ? payload as MentorPostPayload
        : payload,
    },
    {
      onSuccess: () => {
        toast.success(
          postDialogMode.value === 'edit'
            ? 'Mentor post updated successfully.'
            : 'Mentor post created successfully.',
        )
        validationAnnouncement.value = ''
        closePostDialog()
      },
      onError: (error) => {
        void handlePostSaveError(error)
      },
    },
  )
}

function transitionPost(post: MentorPost, action: 'publish' | 'pause' | 'resume' | 'archive'): void {
  if (action === 'archive') {
    requestTransition(post, action)
    return
  }

  if (action === 'pause') {
    requestTransition(post, action)
    return
  }

  runTransition(post, action)
}

/**
 * Runs the transition and reports the outcome. Archive and pause both explain
 * themselves in a dedicated dialog first, because both change what learners can
 * do with the post and neither is the routine, reversible action.
 */
function runTransition(post: MentorPost, action: 'publish' | 'pause' | 'resume' | 'archive'): void {
  if (postTransition.isPending.value) return

  postTransition.mutate(
    { id: post.id, action },
    {
      onSuccess: () => {
        const successMessage = action === 'publish'
          ? 'Mentor post published successfully.'
          : action === 'pause'
            ? 'Mentor post paused. Existing learners and bookings remain active.'
            : action === 'resume'
              ? 'Mentor post resumed successfully.'
              : 'Mentor post archived successfully.'
        toast.success(successMessage)
      },
      onError: (error) => {
        // A blocked archive returns HTTP 409 with the exact commitment counts,
        // and the helper now surfaces that sentence instead of a generic one.
        toast.error(getMentorApiError(error, `${action} the mentor post`), { duration: 9000 })
        void postsQuery.refetch()
      },
    },
  )
}

function requestTransition(post: MentorPost, action: 'pause' | 'archive'): void {
  transitionTarget.value = post
  transitionAction.value = action
}

function closeTransitionDialog(): void {
  if (postTransition.isPending.value) return
  transitionTarget.value = null
  transitionAction.value = null
}

function confirmTransition(): void {
  const post = transitionTarget.value
  const action = transitionAction.value
  if (!post || !action) return

  runTransition(post, action)
  transitionTarget.value = null
  transitionAction.value = null
}

function requestDelete(post: MentorPost): void {
  if (post.status !== 'archived' || post.can_delete !== true) return
  deleteTarget.value = post
}

function confirmDelete(): void {
  const post = deleteTarget.value
  if (!post || postDelete.isPending.value) return

  postDelete.mutate(post.id, {
    onSuccess: () => { deleteTarget.value = null },
  })
}

/** Human-readable summary of what still blocks archiving this post. */
function archiveBlockerSummary(post: MentorPost | null): string {
  const blockers = post?.archive_blockers
  if (!blockers || blockers.total <= 0) return ''

  const parts: string[] = []
  if (blockers.accepted_matches) {
    parts.push(`Learners awaiting a session: ${blockers.accepted_matches}`)
  }
  if (blockers.pending_bookings) {
    parts.push(`Pending bookings: ${blockers.pending_bookings}`)
  }
  if (blockers.confirmed_bookings) {
    parts.push(`Confirmed bookings: ${blockers.confirmed_bookings}`)
  }
  if (blockers.pending_matches) {
    parts.push(`Pending learner requests: ${blockers.pending_matches}`)
  }

  return `This post still has unresolved commitments (${parts.join(', ')}). Resolve them before archiving, or pause the post instead.`
}

function formatAvailabilityDate(value: string): string {
  const [year, month, day] = value.split('-')
  return year && month && day ? `${day}/${month}/${year}` : value
}

// Owner cards use the same availability summary as the public card: the
// earliest upcoming usable slot (from the backend's is_upcoming flag) and the
// count of remaining upcoming slots, never expired ones.
function primarySlot(post: MentorPost) {
  return firstUpcomingSlot(post.availability_slots)
}

function moreSlotsLabel(post: MentorPost): string {
  return moreTimeSlotsLabel(additionalUpcomingSlotCount(post.availability_slots))
}

function minimumAvailabilityEndDate(startDate: string): string {
  return startDate && startDate > todayDate ? startDate : todayDate
}

function formatSlot(slot: MentorAvailabilitySlot): string {
  return formatAvailabilitySlot(slot)
}

function formatTeachingMode(mode: TeachingMode): string {
  const labels: Record<TeachingMode, string> = {
    online: 'Online',
    in_person: 'In person',
    both: 'Online & in person',
  }

  return labels[mode]
}

function topicChipsFor(post: MentorPost): MentorTopic[] {
  if (post.custom_topics?.length) return post.custom_topics
  if (post.selected_topic) {
    return [{
      id: post.selected_topic.id,
      title: post.selected_topic.title,
      subtitle: post.selected_topic.subtitle ?? null,
    }]
  }
  if (post.subject_offering_id !== null) {
    return [{
      id: post.subject_offering_id,
      title: `Subject offering #${post.subject_offering_id}`,
      subtitle: null,
    }]
  }
  if (post.custom_topic_id !== null) {
    return [{
      id: post.custom_topic_id,
      title: `Topic #${post.custom_topic_id}`,
      subtitle: null,
    }]
  }
  return []
}

function visibleTopicChipsFor(post: MentorPost): MentorTopic[] {
  return topicChipsFor(post).slice(0, 5)
}

function hiddenTopicCountFor(post: MentorPost): number {
  return Math.max(0, topicChipsFor(post).length - 5)
}

function formatCreatedAt(value: string | null): string {
  if (!value) return 'Not available'

  const date = new Date(value)
  if (Number.isNaN(date.getTime())) return 'Not available'

  return new Intl.DateTimeFormat(undefined, {
    dateStyle: 'medium',
    timeStyle: 'short',
    hour12: true,
  }).format(date)
}

function formatCampusLocation(post: MentorPost): string {
  if (!post.campus_location) {
    return post.campus_location_id
      ? `Campus location #${post.campus_location_id}`
      : 'Not specified'
  }

  return post.campus_location.building
    ? `${post.campus_location.name} — ${post.campus_location.building}`
    : post.campus_location.name
}

function profileErrorMessage(): string {
  if (profileQuery.error.value) {
    return getMentorApiError(profileQuery.error.value, 'load your mentor profile')
  }
  return 'Your mentor profile could not be loaded.'
}
</script>

<template>
  <section class="mentor-center" aria-labelledby="mentor-center-title">
    <PageHero
      title="Mentor Center"
      title-id="mentor-center-title"
      description="Manage learner requests, accepted learners, mentoring sessions, and your mentor posts."
      :icon="GraduationCap"
    />

    <BaseCard
      as="section"
      padded
      class="mentor-profile-overview"
      aria-labelledby="mentor-profile-overview-title"
    >
      <span class="mentor-profile-overview-icon" aria-hidden="true">
        <GraduationCap :size="21" />
      </span>

      <div class="mentor-profile-overview-copy">
        <div class="mentor-profile-overview-heading">
          <h2 id="mentor-profile-overview-title">Mentor Profile</h2>
          <span
            v-if="profile"
            class="mentor-profile-status"
            :class="{ 'mentor-profile-status--inactive': !profile.is_active }"
          >
            Mentor status: {{ profile.is_active ? 'Active' : 'Inactive' }}
          </span>
        </div>

        <p v-if="profileQuery.isPending.value" class="mentor-profile-state" role="status">
          Loading your mentor profile...
        </p>
        <div v-else-if="hasProfileQueryError" class="mentor-profile-error" role="alert">
          <p>{{ profileErrorMessage() }}</p>
          <BaseButton variant="outline" size="sm" @click="profileQuery.refetch()">
            Try again
          </BaseButton>
        </div>
        <div v-else-if="profile" class="mentor-profile-details">
          <div>
            <h3>Introduction</h3>
            <p>{{ profile.introduction || 'No introduction added yet.' }}</p>
          </div>
          <div>
            <h3>Experience / supported skills</h3>
            <p>{{ profile.experience || 'No experience or skills added yet.' }}</p>
          </div>
        </div>
        <p v-else class="mentor-profile-state">
          Add an introduction and your supported skills so learners can learn about you.
        </p>
      </div>

      <div class="mentor-profile-actions">
        <BaseButton
          :variant="profile ? 'ghost' : 'primary'"
          :disabled="profileQuery.isPending.value || hasProfileQueryError || profileStatus.busy.value"
          @click="openMentorProfileManagement"
        >
          {{ profile ? 'Manage Profile' : 'Create Profile' }}
        </BaseButton>
        <BaseButton
          v-if="profile"
          :variant="profile.is_active ? 'danger' : 'green'"
          :disabled="hasProfileQueryError || profileStatus.busy.value"
          :aria-busy="profileStatus.isPending.value"
          @click="profileStatus.changeStatus"
        >
          <Power :size="15" aria-hidden="true" />
          {{ profileStatus.label.value }}
        </BaseButton>
      </div>
    </BaseCard>

    <nav class="mentor-section-tabs" aria-label="Mentor Center sections">
      <BaseButton
        id="mentor-tab-posts"
        size="sm"
        :variant="activeSection === 'posts' ? 'primary' : 'ghost'"
        :aria-pressed="activeSection === 'posts'"
        aria-controls="mentor-panel-posts"
        @click="activeSection = 'posts'"
      >
        <GraduationCap :size="16" aria-hidden="true" />
        My Mentor Posts
      </BaseButton>
      <BaseButton
        id="mentor-tab-incoming"
        size="sm"
        :variant="activeSection === 'incoming' ? 'primary' : 'ghost'"
        :aria-pressed="activeSection === 'incoming'"
        aria-controls="mentor-panel-incoming"
        @click="activeSection = 'incoming'"
      >
        <Inbox :size="16" aria-hidden="true" />
        Incoming Requests
        <span v-if="incomingRequestCount" class="tab-count">{{ incomingRequestCount }}</span>
      </BaseButton>
      <BaseButton
        id="mentor-tab-learners"
        size="sm"
        :variant="activeSection === 'learners' ? 'primary' : 'ghost'"
        :aria-pressed="activeSection === 'learners'"
        aria-controls="mentor-panel-learners"
        @click="activeSection = 'learners'"
      >
        <UsersRound :size="16" aria-hidden="true" />
        Accepted Learners
        <span v-if="acceptedMatches.length" class="tab-count">{{ acceptedMatches.length }}</span>
      </BaseButton>
      <BaseButton
        id="mentor-tab-bookings"
        size="sm"
        :variant="activeSection === 'bookings' ? 'primary' : 'ghost'"
        :aria-pressed="activeSection === 'bookings'"
        aria-controls="mentor-panel-bookings"
        @click="activeSection = 'bookings'"
      >
        <Calendar :size="16" aria-hidden="true" />
        Mentor Bookings
      </BaseButton>
    </nav>

    <p v-if="scheduleNotice" class="schedule-notice" role="status">{{ scheduleNotice }}</p>

    <div
      v-if="activeSection === 'incoming'"
      id="mentor-panel-incoming"
      role="region"
      aria-labelledby="mentor-tab-incoming"
    >
      <IncomingMentorRequests />
    </div>

    <div
      v-else-if="activeSection === 'learners'"
      id="mentor-panel-learners"
      class="mentor-section-panel"
      role="region"
      aria-labelledby="mentor-tab-learners"
    >
      <AcceptedLearnersSection :matches="acceptedMatches" @schedule="openScheduleForMatch" />
    </div>

    <div
      v-else-if="activeSection === 'bookings'"
      id="mentor-panel-bookings"
      role="region"
      aria-labelledby="mentor-tab-bookings"
    >
      <MentorBookingsSection
        :focus-booking-id="focusedBookingId"
        @reschedule="openScheduleById"
        @missing-booking="onMissingLinkedBooking"
      />
    </div>

    <ScheduleSessionDialog
      v-if="showScheduleDialog"
      :mentor-post-id="schedulePostId"
      :preselected-match-id="selectedMatchId"
      @close="closeSchedule"
    />

    <!--
      Pause and Archive both change what learners can do, so each is confirmed
      with an explanation rather than a terse browser prompt. Archive also shows
      the exact unresolved commitments that would block it.
    -->
    <ConfirmDialog
      :open="transitionAction === 'pause' && transitionTarget !== null"
      title="Pause this mentor post?"
      message="Pausing hides this post and stops new mentoring requests. Existing accepted learners and bookings will remain active. You can resume the post later."
      confirm-label="Pause Post"
      cancel-label="Keep Published"
      :busy="postTransition.isPending.value"
      @confirm="confirmTransition"
      @cancel="closeTransitionDialog"
    />

    <ConfirmDialog
      :open="transitionAction === 'archive' && transitionTarget !== null"
      title="Archive this mentor post?"
      :message="archiveBlockerSummary(transitionTarget) || 'Archiving permanently retires this mentor post. It cannot be edited or resumed afterward. Existing historical records will be preserved.'"
      confirm-label="Archive Post"
      cancel-label="Cancel"
      confirm-variant="danger"
      :busy="postTransition.isPending.value"
      :confirm-disabled="Boolean(transitionTarget?.archive_blockers?.total)"
      @confirm="confirmTransition"
      @cancel="closeTransitionDialog"
    />
    <ConfirmDialog
      :open="deleteTarget !== null"
      title="Delete archived mentor post?"
      message="This permanently deletes the archived post and its availability. Posts with any learner request, match, or booking history cannot be deleted."
      confirm-label="Delete Post"
      cancel-label="Keep Post"
      confirm-variant="danger"
      :busy="postDelete.isPending.value"
      @confirm="confirmDelete"
      @cancel="deleteTarget = null"
    />
    <MentorProfileManagementDialog ref="mentorProfileManager" :show-status-controls="false" />

    <BaseCard
      v-if="activeSection === 'posts'"
      id="mentor-panel-posts"
      role="region"
      aria-labelledby="mentor-tab-posts"
      as="section"
      padded
      class="panel"
    >
      <div v-if="profileQuery.isPending.value" class="detail-state" role="status">
        Checking your mentor profile...
      </div>
      <div v-else-if="hasProfileQueryError" class="error-state" role="alert">
        <strong>Mentor profile could not be loaded.</strong>
        <p>{{ profileErrorMessage() }}</p>
      </div>
      <BaseEmptyState
        v-else-if="profileMissing || !profile"
        title="Set up your mentor profile first"
        description="Add your introduction and experience from My Profile before creating mentor posts."
      >
        <template #icon><GraduationCap :size="38" /></template>
        <template #action>
          <BaseButton @click="openMentorProfileManagement">
            <Pencil :size="15" aria-hidden="true" />
            Manage Mentor Profile
          </BaseButton>
        </template>
      </BaseEmptyState>
      <template v-else>
      <div class="posts-toolbar">
      </div>

      <div class="post-filters" aria-label="Search and filter mentor posts">
        <label class="post-search-field">
          <Search :size="17" aria-hidden="true" />
          <span class="sr-only">Search your mentor posts</span>
          <input
            v-model="postSearchInput"
            type="search"
            placeholder="Search titles, descriptions, or topics..."
          />
        </label>

        <div class="post-filter-controls">
          <label class="post-filter-field">
            <span class="sr-only">Teaching mode</span>
            <select v-model="postTeachingMode">
              <option value="">All modes</option>
              <option value="online">Online</option>
              <option value="in_person">In person</option>
              <option value="both">Online and in person</option>
            </select>
          </label>
          <label class="post-filter-field">
            <span class="sr-only">Post status</span>
            <select v-model="postStatus">
              <option value="">All statuses</option>
              <option value="draft">Draft</option>
              <option value="published">Published</option>
              <option value="paused">Paused</option>
              <option value="archived">Archived</option>
            </select>
          </label>
          <label class="post-filter-field">
            <span class="sr-only">Topic type</span>
            <select v-model="postTopicType">
              <option value="">All topics</option>
              <option value="official">Official subjects</option>
              <option value="custom">Custom topics</option>
            </select>
          </label>
          <label class="post-filter-field">
            <span class="sr-only">Academic year</span>
            <select
              v-model="postAcademicYearId"
              :disabled="postTopicType === 'custom' || !postAcademicYearOptions.length"
            >
              <option :value="null">All years</option>
              <option v-for="option in postAcademicYearOptions" :key="option.id" :value="option.id">
                {{ option.name }}
              </option>
            </select>
          </label>
          <label class="post-filter-field">
            <span class="sr-only">Year level</span>
            <select
              v-model="postYearLevelId"
              :disabled="postTopicType === 'custom' || !postAcademicYearId || !postYearLevelOptions.length"
            >
              <option :value="null">All levels</option>
              <option v-for="option in postYearLevelOptions" :key="option.id" :value="option.id">
                {{ option.name }}
              </option>
            </select>
          </label>
          <ClearFiltersButton v-if="hasActivePostFilters" @clear="clearPostFilters" />
          <BaseButton :disabled="isBusy" @click="openPostDialog()">
            <Plus :size="17" aria-hidden="true" />
            Create Mentor Post
          </BaseButton>
        </div>
      </div>
      <div v-if="!postsLoading && !postsHasError" class="posts-summary" aria-live="polite">
        {{ posts.length }} {{ hasActivePostFilters ? 'matching' : 'total' }}
        {{ posts.length === 1 ? 'post' : 'posts' }}
      </div>

      <BaseEmptyState
        v-if="postsLoading"
        title="Loading mentor posts..."
        description="Your mentor posts will appear here shortly."
      />
      <div v-else-if="postsHasError" class="error-state" role="alert">
        <strong>Mentor posts could not be loaded.</strong>
        <p>{{ getMentorApiError(postsQuery.error.value, 'load your mentor posts') }}</p>
      </div>
      <BaseEmptyState
        v-else-if="posts.length === 0"
        :title="hasActivePostFilters ? 'No matching mentor posts' : 'No mentor posts yet'"
        :description="hasActivePostFilters
          ? 'Try different search terms or filters, or clear them to see all your posts.'
          : 'Create a draft post, add availability, and publish it when you are ready.'"
      >
        <template #icon><Calendar :size="38" /></template>
        <template #action>
          <BaseButton size="sm" @click="openPostDialog()">Create a post</BaseButton>
        </template>
      </BaseEmptyState>

      <ul v-else class="post-list">
        <li v-for="post in visiblePosts" :key="post.id">
          <div class="post-card-top">
            <div class="post-topic-chips">
              <template v-if="topicChipsFor(post).length">
                <span
                  v-for="topic in visibleTopicChipsFor(post)"
                  :key="topic.id"
                  class="topic-chip"
                >
                  {{ topic.title }}
                </span>
                <span v-if="hiddenTopicCountFor(post)" class="topic-chip topic-chip--more">
                  +{{ hiddenTopicCountFor(post) }} more
                </span>
              </template>
              <span v-else class="topic-chip">Topic not selected</span>
            </div>
            <span class="post-status" :class="`post-status--${post.status}`">
              {{ post.status }}
            </span>
          </div>
          <div class="post-copy">
            <h3>{{ post.title }}</h3>
            <p>{{ post.description }}</p>
          </div>
          <div class="post-card-meta">
            <div class="post-meta-item">
              <template v-if="post.teaching_mode === 'both'">
                <span class="post-meta-mode-icons" aria-hidden="true">
                  <Video :size="16" class="post-meta-icon" />
                  <UsersRound :size="16" class="post-meta-icon" />
                </span>
              </template>
              <Video
                v-else-if="post.teaching_mode === 'online'"
                :size="16"
                class="post-meta-icon"
                aria-hidden="true"
              />
              <UsersRound
                v-else
                :size="16"
                class="post-meta-icon"
                aria-hidden="true"
              />
              <strong>{{ formatTeachingMode(post.teaching_mode) }}</strong>
            </div>

            <div class="post-meta-item">
              <CalendarDays :size="16" class="post-meta-icon" aria-hidden="true" />
              <div v-if="primarySlot(post)" class="post-meta-values">
                <strong>From: {{ formatAvailabilityDate(primarySlot(post)!.start_date ?? '') }}</strong>
                <strong v-if="primarySlot(post)!.end_date && primarySlot(post)!.end_date !== primarySlot(post)!.start_date">
                  To: {{ formatAvailabilityDate(primarySlot(post)!.end_date ?? '') }}
                </strong>
                <span v-if="moreSlotsLabel(post)" class="post-meta-extra">
                  {{ moreSlotsLabel(post) }}
                </span>
              </div>
              <strong v-else class="post-meta-empty">No availability</strong>
            </div>

            <div class="post-meta-item">
              <Clock :size="16" class="post-meta-icon" aria-hidden="true" />
              <div v-if="primarySlot(post)?.start_time" class="post-meta-values">
                <strong>From: {{ formatTime12Hour(primarySlot(post)!.start_time) }}</strong>
                <strong v-if="primarySlot(post)!.end_time">
                  To: {{ formatTime12Hour(primarySlot(post)!.end_time) }}
                </strong>
              </div>
              <strong v-else class="post-meta-empty">No time</strong>
            </div>
          </div>
          <div
            v-if="post.availability_expired && post.status !== 'archived'"
            class="availability-warning"
            role="status"
          >
            <strong>Availability expired</strong>
            <span v-if="post.status === 'draft'">
              Your availability has expired. Please update your availability before publishing this post.
            </span>
            <span v-else>
              Your availability has expired. Please update your availability before resuming this post.
            </span>
          </div>
          <div
            v-if="post.status !== 'archived' && (post.archive_blockers?.total ?? 0) > 0"
            class="archive-blocker-note"
            role="status"
          >
            <strong>Cannot be archived yet</strong>
            <span>{{ archiveBlockerSummary(post) }}</span>
          </div>
          <div class="post-card-actions">
            <span class="post-capacity">
              <UsersRound :size="15" aria-hidden="true" />
              <strong>{{ post.occupied_participants_count ?? 0 }} / {{ post.max_participants }}</strong>
              <span>learners</span>
            </span>
            <div class="post-actions-group">
              <BaseButton variant="ghost" size="sm" @click="openPostDetails(post)">
                <FileText :size="15" aria-hidden="true" />
                View
              </BaseButton>
              <!-- Paused posts can still schedule; archived posts are read-only. -->
              <BaseButton
                v-if="post.status !== 'archived'"
                variant="ghost"
                size="sm"
                :disabled="isBusy || !hasEligibleLearner(post)"
                :title="hasEligibleLearner(post) ? 'Schedule a session for this post' : scheduleUnavailableReason(post)"
                @click="openSchedule(post)"
              >
                Schedule Session
              </BaseButton>
              <template v-if="post.status !== 'archived'">
                <BaseButton
                  variant="ghost"
                  size="sm"
                  :disabled="isBusy || post.has_active_booking || post.availability_change_locked"
                  :title="post.has_active_booking || post.availability_change_locked ? activeBookingTooltip : undefined"
                  @click="openPostDialog(post)"
                >
                  <Pencil :size="15" aria-hidden="true" />
                  {{ post.availability_expired ? 'Edit Availability' : 'Edit' }}
                </BaseButton>
                <BaseButton
                  v-if="post.status === 'draft'"
                  size="sm"
                  :disabled="isBusy"
                  @click="transitionPost(post, 'publish')"
                >
                  Publish
                </BaseButton>
                <BaseButton
                  v-if="post.status === 'published'"
                  variant="ghost"
                  size="sm"
                  :disabled="isBusy"
                  @click="transitionPost(post, 'pause')"
                >
                  Pause
                </BaseButton>
                <BaseButton
                  v-if="post.status === 'paused'"
                  size="sm"
                  :disabled="isBusy"
                  @click="transitionPost(post, 'resume')"
                >
                  Resume
                </BaseButton>
                <BaseButton
                  variant="danger"
                  size="sm"
                  :disabled="isBusy"
                  @click="transitionPost(post, 'archive')"
                >
                  <Archive :size="15" aria-hidden="true" />
                  Archive
                </BaseButton>
              </template>
              <template v-else>
                <BaseButton
                  v-if="post.can_delete"
                  variant="danger"
                  size="sm"
                  :disabled="isBusy"
                  @click="requestDelete(post)"
                >
                  <Trash2 :size="15" aria-hidden="true" />
                  Delete
                </BaseButton>
                <span v-else class="read-only-label">View only · Archived</span>
              </template>
            </div>
          </div>
        </li>
      </ul>

      <BasePagination
        v-if="!postsLoading && !postsHasError && posts.length > ITEMS_PER_PAGE"
        label="My mentor posts pagination"
        :current-page="currentPostsPage"
        :last-page="postsLastPage"
        :total="posts.length"
        :per-page="ITEMS_PER_PAGE"
        item-label="posts"
        :busy="isBusy || postsLoading"
        @page="currentPostsPage = $event"
      />
      </template>
    </BaseCard>



    <dialog
      ref="postDialog"
      class="mentor-dialog"
      aria-labelledby="mentor-post-dialog-title"
      @cancel.prevent
    >
      <section class="dialog-shell" aria-labelledby="mentor-post-dialog-title">
        <FormDialogHeader
          class="dialog-heading"
          eyebrow="MENTOR CENTER · POST"
          :title="postDialogMode === 'edit' ? 'Edit Mentor Post' : 'Create Mentor Post'"
          title-id="mentor-post-dialog-title"
          close-label="Close form"
          :disabled="isBusy"
          @close="closePostDialog"
        />
        <form class="dialog-content" novalidate @submit.prevent="savePost">
          <p v-if="formError || postErrors._form" class="error-message" role="alert">
            {{ formError || postErrors._form }}
          </p>
          <p
            v-if="postDialogMode === 'edit' && reconfirmationWarning"
            class="reconfirmation-warning"
            role="status"
          >
            {{ reconfirmationWarning }}
          </p>
          <p class="sr-only" aria-live="assertive">{{ validationAnnouncement }}</p>

          <section class="form-section" aria-labelledby="post-topic-heading">
            <div class="section-heading">
              <span class="step-number">1</span>
              <h3 id="post-topic-heading">Topic and post details</h3>
            </div>
            <p
              v-if="isTopicChangeLocked"
              class="topic-lock-notice"
              role="status"
            >
              Topic selection is locked while this post has pending or accepted learners.
              You can still edit availability, time, mode, title, description and meeting details.
            </p>

            <div class="topic-source-toggle" role="group" aria-label="Topic source">
              <BaseButton
                size="sm"
                :variant="topicSource === 'subject_offering' ? 'primary' : 'outline'"
                :aria-pressed="topicSource === 'subject_offering'"
                :disabled="isBusy || isTopicChangeLocked"
                @click="selectTopicSource('subject_offering')"
              >
                Official Subject
              </BaseButton>
              <BaseButton
                size="sm"
                :variant="topicSource === 'custom_topic' ? 'primary' : 'outline'"
                :aria-pressed="topicSource === 'custom_topic'"
                :disabled="isBusy || isTopicChangeLocked"
                @click="selectTopicSource('custom_topic')"
              >
                Custom Topic
              </BaseButton>
            </div>

            <KeepAlive>
              <OfficialSubjectPicker
                v-if="topicSource === 'subject_offering'"
                v-model="subjectOfferingId"
                :initial-offering-id="activePost?.subject_offering_id ?? null"
                :disabled="isBusy || isTopicChangeLocked"
                :error="postErrors.subject_offering_id"
                error-id="post-subject-offering-error"
                @blur="markPostFieldTouched('subject_offering_id')"
              />
              <MentorTopicMultiPicker
                v-else
                v-model="customTopicIds"
                :initial-topics="activePost?.custom_topics ?? []"
                :disabled="isBusy || isTopicChangeLocked"
                :error="postErrors.custom_topic_ids"
                error-id="post-custom-topic-error"
                @blur="markPostFieldTouched('custom_topic_ids')"
              />
            </KeepAlive>

            <div class="form-grid">
              <div class="form-field form-field--wide">
                <label class="field-label" for="post-title">Post title <span class="required-mark">*</span></label>
                <input
                  id="post-title"
                  v-model="postTitle"
                  class="field-control"
                  maxlength="200"
                  :disabled="isBusy"
                  :aria-invalid="Boolean(postErrors.title)"
                  :aria-describedby="postErrors.title ? 'post-title-error' : undefined"
                  @blur="markPostFieldTouched('title')"
                />
                <p
                  v-if="postErrors.title"
                  id="post-title-error"
                  class="field-error"
                  role="alert"
                >
                  {{ postErrors.title }}
                </p>
              </div>
              <div class="form-field form-field--wide">
                <label class="field-label" for="post-description">Description <span class="required-mark">*</span></label>
                <textarea
                  id="post-description"
                  v-model="postDescription"
                  class="field-control"
                  rows="4"
                  :disabled="isBusy"
                  :aria-invalid="Boolean(postErrors.description)"
                  :aria-describedby="postErrors.description ? 'post-description-error' : undefined"
                  @blur="markPostFieldTouched('description')"
                />
                <p
                  v-if="postErrors.description"
                  id="post-description-error"
                  class="field-error"
                  role="alert"
                >
                  {{ postErrors.description }}
                </p>
              </div>
              <div class="form-field form-field--wide">
                <label class="field-label" for="teaching-mode">Teaching mode <span class="required-mark">*</span></label>
                <select
                  id="teaching-mode"
                  v-model="teachingMode"
                  class="field-control"
                  :disabled="isBusy"
                  :aria-invalid="Boolean(postErrors.teaching_mode)"
                  :aria-describedby="postErrors.teaching_mode ? 'post-teaching-mode-error' : undefined"
                  @blur="markPostFieldTouched('teaching_mode')"
                >
                  <option value="online">Online</option>
                  <option value="in_person">In person</option>
                  <option value="both">Both</option>
                </select>
                <p
                  v-if="postErrors.teaching_mode"
                  id="post-teaching-mode-error"
                  class="field-error"
                  role="alert"
                >
                  {{ postErrors.teaching_mode }}
                </p>
              </div>
              <div class="form-field form-field--wide">
                <label class="field-label" for="max-participants">Total Participants <span class="required-mark">*</span></label>
                <input
                  id="max-participants"
                  :value="maxParticipantsInput"
                  class="field-control"
                  type="text"
                  inputmode="decimal"
                  :aria-describedby="maxParticipantsDescribedBy"
                  :aria-invalid="Boolean(postErrors.max_participants)"
                  @input="handleMaximumParticipantsInput"
                  @blur="handleMaximumParticipantsBlur"
                  :disabled="isBusy"
                />
                <small id="max-participants-hint" class="field-hint">
                  Capacity (booked / total):
                  {{ activePost?.occupied_participants_count ?? 0 }} /
                  {{ maxParticipantsInput || '—' }} learners.
                  Total must be between 1 and 30.
                </small>
                <p
                  v-if="postErrors.max_participants"
                  id="post-max-participants-error"
                  class="field-error"
                  role="alert"
                >
                  {{ postErrors.max_participants }}
                </p>
                <small
                  id="max-participants-message"
                  class="field-message"
                  :class="{
                    'field-message--warning': maxParticipantsMessageType === 'warning',
                    'field-message--error': maxParticipantsMessageType === 'error',
                  }"
                  :role="maxParticipantsMessageType === 'error' ? 'alert' : 'status'"
                  aria-live="polite"
                >{{ maxParticipantsMessage }}</small>
              </div>
            </div>
  </section>

          <section class="form-section" aria-labelledby="post-meeting-heading">
            <div class="section-heading">
              <span class="step-number">2</span>
              <h3 id="post-meeting-heading">Meeting details</h3>
            </div>
            <div v-if="teachingMode === 'online' || teachingMode === 'both'" class="form-grid">
              <div class="form-field">
                <label class="field-label" for="meeting-platform">Meeting platform <span class="required-mark">*</span></label>
                <select
                  id="meeting-platform"
                  v-model="meetingPlatform"
                  class="field-control"
                  :disabled="isBusy"
                  :aria-invalid="Boolean(postErrors.meeting_platform)"
                  :aria-describedby="postErrors.meeting_platform ? 'post-meeting-platform-error' : undefined"
                  @blur="markPostFieldTouched('meeting_platform')"
                >
                  <option value="">Select platform</option>
                  <option v-for="platform in MENTOR_MEETING_PLATFORMS" :key="platform">
                    {{ platform }}
                  </option>
                </select>
                <p
                  v-if="postErrors.meeting_platform"
                  id="post-meeting-platform-error"
                  class="field-error"
                  role="alert"
                >
                  {{ postErrors.meeting_platform }}
                </p>
              </div>
              <div class="form-field">
                <label class="field-label" for="meeting-url">HTTPS meeting URL <span class="required-mark">*</span></label>
                <input
                  id="meeting-url"
                  v-model="meetingUrl"
                  class="field-control"
                  type="url"
                  placeholder="https://..."
                  :disabled="isBusy"
                  :aria-invalid="Boolean(postErrors.meeting_url)"
                  :aria-describedby="postErrors.meeting_url ? 'post-meeting-url-error' : undefined"
                  @blur="markPostFieldTouched('meeting_url')"
                />
                <p
                  v-if="postErrors.meeting_url"
                  id="post-meeting-url-error"
                  class="field-error"
                  role="alert"
                >
                  {{ postErrors.meeting_url }}
                </p>
              </div>
            </div>
            <p
              v-if="teachingMode === 'online' || teachingMode === 'both'"
              class="field-hint meeting-details-hint"
            >
              Changes to meeting details apply to future bookings only. Existing bookings retain their original meeting details.
            </p>
            <div v-if="teachingMode === 'in_person' || teachingMode === 'both'" class="form-grid">
              <div class="form-field form-field--wide">
                <label class="field-label" for="post-location">Approved campus location <span class="required-mark">*</span></label>
                <select
                  id="post-location"
                  v-model="campusLocationId"
                  class="field-control"
                  :disabled="isBusy"
                  :aria-invalid="Boolean(postErrors.campus_location_id)"
                  :aria-describedby="postErrors.campus_location_id ? 'post-campus-location-error' : undefined"
                  @blur="markPostFieldTouched('campus_location_id')"
                >
                  <option :value="null">Select a campus location</option>
                  <option v-for="location in campusLocations" :key="location.id" :value="location.id">
                    {{ location.display_name || `${location.name} - ${location.building}` }}
                  </option>
                </select>
                <p
                  v-if="postErrors.campus_location_id"
                  id="post-campus-location-error"
                  class="field-error"
                  role="alert"
                >
                  {{ postErrors.campus_location_id }}
                </p>
              </div>
            </div>
  </section>

          <section class="form-section" aria-labelledby="post-slots-heading">
            <div class="section-heading">
              <span class="step-number">3</span>
              <h3 id="post-slots-heading">Availability slots <span class="required-mark">*</span></h3>
            </div>
            <p
              v-if="isAvailabilityChangeLocked"
              class="availability-lock-notice"
              role="status"
            >
              Availability is locked while this post has a proposed or confirmed booking.
              You can still edit meeting details, title, description and other fields.
            </p>
            <p
              v-if="postErrors.availability_slots"
              id="availability-slots-error"
              class="field-error"
              role="alert"
            >
              {{ postErrors.availability_slots }}
            </p>
            <div v-if="availabilitySlots.length" class="slot-list">
              <div v-for="(slot, index) in availabilitySlots" :key="slot.id ?? `new-${index}`" class="slot-row">
                <div class="form-field">
                  <label class="field-label" :for="`slot-start-date-${index}`">Start date</label>
                  <input
                    :id="`slot-start-date-${index}`"
                    v-model="slot.start_date"
                    class="field-control"
                    type="date"
                    :min="todayDate"
                    :disabled="isBusy || isAvailabilityChangeLocked"
                    :aria-invalid="Boolean(slotFieldError(index, 'start_date'))"
                    :aria-describedby="slotFieldError(index, 'start_date')
                      ? `slot-${index}-start-date-error`
                      : undefined"
                    @blur="markPostFieldTouched(`availability_slots.${index}.start_date`)"
                  />
                  <p
                    v-if="slotFieldError(index, 'start_date')"
                    :id="`slot-${index}-start-date-error`"
                    class="field-error"
                    role="alert"
                  >
                    {{ slotFieldError(index, 'start_date') }}
                  </p>
                </div>
                <div class="form-field">
                  <label class="field-label" :for="`slot-end-date-${index}`">End date</label>
                  <input
                    :id="`slot-end-date-${index}`"
                    v-model="slot.end_date"
                    class="field-control"
                    type="date"
                    :min="minimumAvailabilityEndDate(slot.start_date)"
                    :disabled="isBusy || isAvailabilityChangeLocked"
                    :aria-invalid="Boolean(slotFieldError(index, 'end_date'))"
                    :aria-describedby="slotFieldError(index, 'end_date')
                      ? `slot-${index}-end-date-error`
                      : undefined"
                    @blur="markPostFieldTouched(`availability_slots.${index}.end_date`)"
                  />
                  <p
                    v-if="slotFieldError(index, 'end_date')"
                    :id="`slot-${index}-end-date-error`"
                    class="field-error"
                    role="alert"
                  >
                    {{ slotFieldError(index, 'end_date') }}
                  </p>
                </div>
                <div class="form-field">
                  <label class="field-label" :for="`slot-start-time-${index}`">Start time</label>
                  <input
                    :id="`slot-start-time-${index}`"
                    v-model="slot.start_time"
                    class="field-control"
                    type="time"
                    :disabled="isBusy || isAvailabilityChangeLocked"
                    @change="setSlotEndTime(slot)"
                    :aria-invalid="Boolean(slotFieldError(index, 'start_time'))"
                    :aria-describedby="slotFieldError(index, 'start_time')
                      ? `slot-${index}-start-time-error`
                      : undefined"
                    @blur="markPostFieldTouched(`availability_slots.${index}.start_time`)"
                  />
                  <p
                    v-if="slotFieldError(index, 'start_time')"
                    :id="`slot-${index}-start-time-error`"
                    class="field-error"
                    role="alert"
                  >
                    {{ slotFieldError(index, 'start_time') }}
                  </p>
                </div>
                <div class="form-field">
                  <label class="field-label" :for="`slot-end-time-${index}`">End time</label>
                  <input
                    :id="`slot-end-time-${index}`"
                    v-model="slot.end_time"
                    class="field-control"
                    type="time"
                    :min="slot.start_time || undefined"
                    :disabled="isBusy || isAvailabilityChangeLocked"
                    :aria-invalid="Boolean(slotFieldError(index, 'end_time'))"
                    :aria-describedby="slotFieldError(index, 'end_time')
                      ? `slot-${index}-end-time-error`
                      : undefined"
                    @blur="markPostFieldTouched(`availability_slots.${index}.end_time`)"
                  />
                  <p
                    v-if="slotFieldError(index, 'end_time')"
                    :id="`slot-${index}-end-time-error`"
                    class="field-error"
                    role="alert"
                  >
                    {{ slotFieldError(index, 'end_time') }}
                  </p>
                </div>
                <BaseButton
                  variant="danger"
                  size="sm"
                  :disabled="isBusy || isAvailabilityChangeLocked"
                  :aria-label="`Remove availability slot ${index + 1}`"
                  @click="removeSlot(index)"
                >
                  <X :size="15" aria-hidden="true" />
                </BaseButton>
              </div>
            </div>
            <BaseButton
              id="add-slot-button"
              variant="outline"
              :disabled="isBusy || isAvailabilityChangeLocked"
              @click="addSlot"
            >
              <Plus :size="15" aria-hidden="true" />
              Add Time Slot
            </BaseButton>
  </section>

          <div class="dialog-actions">
            <BaseButton type="submit" :disabled="isBusy">
              {{ isBusy ? 'Saving...' : postDialogMode === 'edit' ? 'Save Changes' : 'Create Draft' }}
            </BaseButton>
          </div>
        </form>
  </section>
    </dialog>

    <dialog
      ref="postDetailsDialog"
      class="mentor-dialog"
      aria-labelledby="mentor-post-details-title"
      @close="handlePostDetailsClose"
    >
      <section class="dialog-shell" aria-labelledby="mentor-post-details-title">
        <FormDialogHeader
          class="dialog-heading"
          eyebrow="MENTOR CENTER · POST DETAILS"
          :title="postDetails?.title ?? 'Mentor Post Details'"
          title-id="mentor-post-details-title"
          close-label="Close mentor post details"
          autofocus
          @close="closePostDetails"
        />
        <div class="dialog-content post-detail-content" aria-live="polite">
          <div v-if="postDetailsQuery.isPending.value" class="detail-state" role="status">
            Loading mentor post details...
          </div>
          <div v-else-if="postDetailsQuery.isError.value" class="error-state" role="alert">
            <strong>Mentor post details could not be loaded.</strong>
            <p>{{ getMentorApiError(postDetailsQuery.error.value, 'load this mentor post') }}</p>
            <BaseButton variant="outline" size="sm" @click="postDetailsQuery.refetch()">
              Try again
            </BaseButton>
          </div>
          <div v-else-if="postDetails" class="post-detail">
            <div class="post-detail-heading">
              <span class="post-status" :class="`post-status--${postDetails.status}`">
                {{ postDetails.status }}
              </span>
              <p class="post-detail-description">{{ postDetails.description }}</p>
            </div>
            <dl class="post-detail-grid">
              <div class="post-detail-field">
                <dt>{{ postDetails.custom_topics?.length ? 'Custom Topics' : 'Subject / Topic' }}</dt>
                <dd>
                  <ul v-if="topicChipsFor(postDetails).length" class="post-detail-topics">
                    <li v-for="topic in topicChipsFor(postDetails)" :key="topic.id">
                      {{ topic.title }}
                      <span v-if="topic.subtitle"> — {{ topic.subtitle }}</span>
                    </li>
                  </ul>
                  <span v-else>Not specified</span>
                </dd>
              </div>
              <div class="post-detail-field">
                <dt>Teaching Mode</dt>
                <dd>{{ postDetails.teaching_mode.replace('_', ' ') }}</dd>
              </div>
              <div
                v-if="postDetails.teaching_mode === 'online' || postDetails.teaching_mode === 'both'"
                class="post-detail-field"
              >
                <dt>Meeting Platform</dt>
                <dd>{{ postDetails.meeting_platform || 'Not specified' }}</dd>
              </div>
              <div
                v-if="postDetails.meeting_url"
                class="post-detail-field post-detail-field--wide"
              >
                <dt>Meeting Link <span class="owner-only-label">Owner only</span></dt>
                <dd>
                  <a :href="postDetails.meeting_url" target="_blank" rel="noopener noreferrer">
                    {{ postDetails.meeting_url }}
                  </a>
                </dd>
              </div>
              <div
                v-if="postDetails.teaching_mode === 'in_person' || postDetails.teaching_mode === 'both'"
                class="post-detail-field"
              >
                <dt>Campus Location</dt>
                <dd>{{ formatCampusLocation(postDetails) }}</dd>
              </div>
              <div class="post-detail-field">
                <dt>Capacity (booked / total)</dt>
                <dd>
                  {{ postDetails.occupied_participants_count ?? 0 }} /
                  {{ postDetails.max_participants }} learners
                </dd>
              </div>
              <div class="post-detail-field post-detail-field--wide">
                <dt>Availability Slots</dt>
                <dd>
                  <ul v-if="upcomingDetailSlots.length" class="post-detail-slots">
                    <li
                      v-for="(slot, index) in upcomingDetailSlots"
                      :key="slot.id ?? `${slot.start_date}-${slot.start_time}-${index}`"
                    >
                      <span class="slot-detail-label">Slot {{ index + 1 }}</span>
                      {{ formatSlot(slot) }}
                    </li>
                  </ul>
                  <span v-else>No upcoming availability slots</span>
                  <template v-if="pastDetailSlots.length">
                    <p class="slot-detail-past-heading">Past windows</p>
                    <ul class="post-detail-slots post-detail-slots--muted">
                      <li
                        v-for="(slot, index) in pastDetailSlots"
                        :key="slot.id ?? `past-${slot.start_date}-${slot.start_time}-${index}`"
                      >
                        {{ formatSlot(slot) }}
                      </li>
                    </ul>
                  </template>
                </dd>
              </div>
              <div class="post-detail-field">
                <dt>Created</dt>
                <dd>{{ formatCreatedAt(postDetails.created_at) }}</dd>
              </div>
            </dl>
          </div>
          <div v-else class="detail-state" role="status">
            Select a mentor post to view its details.
          </div>
          <div class="dialog-actions">
            <BaseButton
              v-if="postDetails && postDetails.status !== 'archived'"
              variant="ghost"
              :disabled="postDetails.has_active_booking || postDetails.availability_change_locked"
              :title="postDetails.has_active_booking || postDetails.availability_change_locked ? activeBookingTooltip : undefined"
              @click="editViewedPost"
            >
              <Pencil :size="15" aria-hidden="true" />
              Edit Post
            </BaseButton>
          </div>
        </div>
  </section>
    </dialog>
  </section>
</template>
<style scoped>
        .mentor-center {
          display: grid;
          gap: 18px;
          color: var(--text);
        }

        .mentor-profile-overview {
          display: flex;
          flex-wrap: wrap;
          align-items: flex-start;
          gap: 14px;
          min-width: 0;
        }

        .mentor-profile-overview-icon {
          display: grid;
          flex: none;
          width: 42px;
          height: 42px;
          place-items: center;
          border-radius: 12px;
          background: #f3edff;
          color: var(--purple);
        }

        .mentor-profile-overview-copy {
          flex: 1 1 14rem;
          min-width: 0;
        }

        .mentor-profile-overview-heading {
          display: flex;
          flex-wrap: wrap;
          align-items: center;
          gap: 9px;
        }

        .mentor-profile-overview-heading h2 {
          margin: 0;
          font-size: 17px;
        }

        .mentor-profile-status {
          padding: 3px 8px;
          border-radius: 999px;
          background: #e9f7f1;
          color: #197b5d;
          font-size: 10px;
          font-weight: 750;
        }

        .mentor-profile-status--inactive {
          background: #fff1f3;
          color: #b4233a;
        }

        .mentor-profile-details {
          display: grid;
          grid-template-columns: repeat(2, minmax(0, 1fr));
          gap: 18px;
          margin-top: 10px;
        }

        .mentor-profile-details h3 {
          margin: 0 0 3px;
          color: var(--muted);
          font-size: 11px;
          font-weight: 700;
        }

        .mentor-profile-details p,
        .mentor-profile-state,
        .mentor-profile-error p {
          margin: 0;
          color: var(--text);
          font-size: 12px;
          overflow-wrap: anywhere;
          white-space: pre-wrap;
        }

        .mentor-profile-state {
          margin-top: 8px;
          color: var(--muted);
        }

        .mentor-profile-error {
          display: flex;
          flex-wrap: wrap;
          align-items: center;
          gap: 10px;
          margin-top: 8px;
        }

        .mentor-profile-error p {
          color: var(--danger);
        }

        .mentor-profile-actions {
          display: flex;
          flex-wrap: wrap;
          justify-content: flex-end;
          flex: 0 0 auto;
          gap: 8px;
          max-width: 100%;
          margin-left: auto;
        }

        .mentor-section-tabs {
          position: sticky;
          top: var(--navbar-height, 70px);
          z-index: 8;
          display: flex;
          flex-wrap: wrap;
          align-items: center;
          gap: 8px;
          padding: 8px;
          border: 1px solid var(--border);
          border-radius: 12px;
          background: #fff;
          box-shadow: 0 8px 18px rgb(30 24 65 / 8%);
        }

        .mentor-section-tabs .base-button {
          min-height: 38px;
          gap: 7px;
        }

        .tab-count {
          display: inline-grid;
          min-width: 19px;
          height: 19px;
          place-items: center;
          padding: 0 5px;
          border-radius: 999px;
          background: #fff;
          color: var(--purple);
          font-size: 10px;
        }

        .mentor-section-panel {
          display: grid;
          gap: 12px;
        }

        .panel {
          min-width: 0;
        }

        .panel-heading,
        .posts-toolbar {
          display: flex;
          align-items: center;
          gap: 11px;
        }

        .panel-heading {
          margin-bottom: 17px;
        }

        .posts-toolbar {
          justify-content: space-between;
          margin-bottom: 17px;
        }

        .posts-toolbar .panel-heading {
          min-width: 0;
          margin-bottom: 0;
          margin-right: auto;
        }

        .post-filters {
          display: grid;
          grid-template-columns: minmax(0, 330px) minmax(0, 1fr);
          align-items: start;
          gap: 10px 14px;
          margin: 0;
        }

        .posts-summary {
          display: flex;
          justify-content: flex-end;
          margin: 10px 0 18px;
          color: var(--muted);
          font-size: 12px;
          font-weight: 650;
          text-align: right;
        }

        .post-search-field {
          display: flex;
          width: 100%;
          min-width: 0;
          max-width: 330px;
          min-height: 38px;
          align-items: center;
          gap: 8px;
          padding: 0 11px;
          border: 1px solid #ded8ed;
          border-radius: 9px;
          background: #fff;
          color: var(--muted);
        }

        .post-search-field:focus-within {
          border-color: var(--purple);
          outline: 3px solid rgb(108 45 234 / 12%);
        }

        .post-search-field input {
          width: 100%;
          min-width: 0;
          border: 0;
          outline: 0;
          background: transparent;
          color: var(--text);
          font: inherit;
          font-size: 12px;
        }

        .post-filter-controls {
          display: flex;
          flex-wrap: wrap;
          align-items: center;
          justify-content: flex-end;
          gap: 7px;
          width: 100%;
          min-width: 0;
        }

        .post-filter-field {
          flex: 0 1 145px;
          min-width: 125px;
        }

        .post-filter-field select {
          box-sizing: border-box;
          width: 100%;
          min-width: 125px;
          min-height: 36px;
          padding: 6px 26px 6px 9px;
          border: 1px solid #ded8ed;
          border-radius: 8px;
          background: #fff;
          color: var(--text);
          font: inherit;
          font-size: 12px;
        }

        .post-filter-field select:focus-visible {
          border-color: var(--purple);
          outline: 3px solid rgb(108 45 234 / 12%);
        }

        .post-filter-field select:disabled {
          background: #f7f6fa;
          color: #9691a5;
          cursor: not-allowed;
        }

        .panel-heading h2 {
          margin: 0;
          font-size: 18px;
        }

        .panel-heading p {
          margin: 3px 0 0;
          color: var(--muted);
          font-size: 12px;
        }

        .heading-icon {
          display: grid;
          flex: none;
          width: 40px;
          height: 40px;
          place-items: center;
          border-radius: 12px;
          background: #f3edff;
          color: var(--purple);
        }

        .total-count {
          margin-left: auto;
          padding: 4px 9px;
          border-radius: 999px;
          background: #f6f3ff;
          color: #6541bb;
          font-size: 11px;
          font-weight: 700;
          white-space: nowrap;
        }

        .error-message,
        .error-state {
          margin: 0;
        }

        .reconfirmation-warning {
          margin: 0 0 12px;
          padding: 10px 12px;
          border: 1px solid #f0dcae;
          border-radius: 10px;
          background: #fffaf0;
          color: #8a6100;
          font-size: 12px;
          line-height: 1.5;
        }
        .topic-lock-notice {
          margin: 0 0 12px;
          padding: 10px 12px;
          border: 1px solid #cfd9f2;
          border-radius: 10px;
          background: #f5f8ff;
          color: #40598c;
          font-size: 12px;
          line-height: 1.5;
        }
        .availability-lock-notice {
          margin: 0 0 12px;
          padding: 10px 12px;
          border: 1px solid #f0dcae;
          border-radius: 10px;
          background: #fffaf0;
          color: #8a6100;
          font-size: 12px;
          line-height: 1.5;
        }
        .meeting-details-hint {
          margin: 8px 0 0;
          line-height: 1.5;
        }
        .schedule-notice {
          margin: 0;
          padding: 10px 13px;
          border: 1px solid #ffe1b3;
          border-radius: 11px;
          background: #fff9ef;
          color: #8a5a00;
          font-size: 13px;
          font-weight: 650;
        }

        .error-state,
        .error-message {
          color: var(--danger);
        }

        .error-state p {
          margin: 5px 0 0;
        }

        .post-card-actions,
        .dialog-actions {
          display: flex;
          align-items: center;
          gap: 8px;
        }

        .dialog-actions {
          flex-wrap: wrap;
          justify-content: flex-end;
        }

        .post-card-actions {
          justify-content: space-between;
        }

        .post-status,
        .read-only-label {
          padding: 4px 9px;
          border-radius: 999px;
          background: #e9f7f1;
          color: #197b5d;
          font-size: 11px;
          font-weight: 750;
          text-transform: capitalize;
        }

        .post-list {
          display: grid;
          grid-template-columns: repeat(2, minmax(0, 1fr));
          align-items: stretch;
          gap: 15px;
          margin: 0;
          padding: 0;
          list-style: none;
        }

        .post-list li {
          display: flex;
          flex-direction: column;
          gap: 13px;
          min-width: 0;
          margin: 0;
          padding: 18px;
          box-sizing: border-box;
          border: 1px solid #e9e3f7;
          border-radius: 15px;
          background: linear-gradient(160deg, #fff, #fcfaff);
          box-shadow: 0 7px 20px #2617480a;
        }

        .post-list li:hover {
          transform: translateY(-2px);
          border-color: #cfc4e7;
          box-shadow: 0 5px 14px rgb(25 20 45 / 8%);
        }

        .post-list li.selected {
          border-color: var(--purple);
          box-shadow: 0 0 0 2px rgb(114 70 219 / 12%);
        }


        .post-card-top {
          display: flex;
          align-items: center;
          justify-content: space-between;
          gap: 10px;
        }

        .post-topic-chips {
          display: flex;
          flex-wrap: wrap;
          gap: 6px;
          min-width: 0;
        }

        .topic-chip {
          min-width: 0;
          max-width: 100%;
          padding: 5px 10px;
          overflow-wrap: anywhere;
          border-radius: 999px;
          background: #f1eaff;
          color: #6335c5;
          font-size: 11px;
          font-weight: 750;
          white-space: normal;
        }

        .topic-chip--more {
          background: #f7f5fb;
          color: #817998;
        }

        .availability-warning {
          display: flex;
          flex-wrap: wrap;
          align-items: center;
          gap: 5px 10px;
          padding: 9px 11px;
          border: 1px solid #e8c66d;
          border-radius: 10px;
          background: #fff9e9;
          color: #75570d;
          font-size: 12px;
        }

        .availability-warning span {
          color: #7c6a37;
        }

        .archive-blocker-note {
          display: flex;
          flex-wrap: wrap;
          align-items: center;
          gap: 5px 10px;
          padding: 9px 11px;
          border: 1px solid #efd0d6;
          border-radius: 10px;
          background: #fff5f7;
          color: #a0344a;
          font-size: 12px;
        }

        .archive-blocker-note span {
          color: #8d5563;
        }

        .post-status {
          background: #f3edff;
          color: #6541bb;
        }

        .post-status--published {
          background: #e9f7f1;
          color: #197b5d;
        }

        .post-status--paused {
          background: #fff6df;
          color: #9a7112;
        }

        .post-status--archived {
          background: #f0eff5;
          color: #77718f;
        }

        .post-copy {
          min-width: 0;
          overflow-wrap: anywhere;
        }

        .post-copy h3 {
          margin: 0;
          font-size: 14px;
        }

        .post-copy p {
          display: -webkit-box;
          margin: 6px 0 0;
          overflow: hidden;
          color: var(--muted);
          -webkit-box-orient: vertical;
          -webkit-line-clamp: 3;
          line-clamp: 3;
          line-height: 1.55;
        }

        .post-card-meta {
          display: grid;
          grid-template-columns: repeat(3, minmax(0, 1fr));
          align-items: start;
          gap: 8px;
          width: 100%;
          min-width: 0;
          margin-top: auto;
          padding-top: 12px;
          border-top: 1px solid #f0ecfa;
          color: #716b88;
        }

        .post-meta-item {
          display: flex;
          min-width: 0;
          flex-direction: column;
          align-items: center;
          gap: 5px;
          text-align: center;
        }

        .post-meta-mode-icons {
          display: flex;
          align-items: center;
          justify-content: center;
          gap: 5px;
        }

        .post-meta-icon {
          flex: none;
          color: #7545ce;
        }

        .post-meta-label {
          color: #817998;
          font-size: 9px;
          font-weight: 800;
          letter-spacing: 0.06em;
          line-height: 1.3;
          white-space: nowrap;
        }

        .post-meta-item strong {
          max-width: 100%;
          overflow: hidden;
          color: #37304c;
          font-size: 11px;
          font-weight: 750;
          line-height: 1.4;
          text-overflow: ellipsis;
          white-space: nowrap;
        }

        .post-meta-values {
          display: grid;
          grid-template-rows: repeat(2, 1.4em);
          justify-items: center;
          gap: 3px;
          min-width: 0;
          max-width: 100%;
        }

        .post-meta-values strong {
          width: 100%;
        }

        .post-meta-item .post-meta-empty {
          color: #817998;
          font-size: 10px;
          font-weight: 600;
        }

        .post-meta-extra {
          color: #817998;
          font-size: 10px;
          line-height: 1.4;
          overflow-wrap: anywhere;
        }

        .post-card-actions {
          flex-wrap: wrap;
          margin-top: auto;
          padding-top: 11px;
          border-top: 1px solid #f0ecfa;
        }

        .post-actions-group {
          display: flex;
          flex: 1 1 auto;
          flex-wrap: wrap;
          align-items: center;
          justify-content: flex-end;
          gap: 8px;
        }

        .post-capacity {
          display: inline-flex;
          min-width: 0;
          align-items: center;
          gap: 5px;
          color: #716b88;
          font-size: 11px;
          white-space: nowrap;
        }

        .post-capacity svg {
          flex: none;
          color: #7545ce;
        }

        .post-capacity strong {
          color: #37304c;
          font-weight: 750;
        }

        .read-only-label {
          background: #f0eff5;
          color: #77718f;
        }

        .mentor-dialog {
          position: fixed;
          inset: 0;
          width: min(1120px, calc(100vw - 28px));
          max-width: none;
          max-height: calc(100dvh - 24px);
          margin: auto;
          padding: 0;
          overflow: visible;
          border: 0;
          background: transparent;
        }

        .mentor-dialog::backdrop {
          background: rgb(16 17 50 / 42%);
          backdrop-filter: blur(8px);
        }

        .dialog-shell {
          display: grid;
          grid-template-rows: auto minmax(0, 1fr);
          height: min(860px, calc(100dvh - 24px));
          max-height: calc(100dvh - 24px);
          overflow: hidden;
          border: 1px solid #e7e0f5;
          border-radius: 22px;
          background: linear-gradient(105deg, #f3edff, #e6ddff);
          box-shadow: 0 24px 80px #21134230;
        }

        .dialog-content {
          min-height: 0;
          overflow-y: auto;
          overscroll-behavior: contain;
          padding: 18px 26px 20px;
          background: #fff;
        }

        .dialog-actions {
          margin-top: 18px;
          padding-top: 16px;
          border-top: 1px solid #f0ecf7;
        }

        .form-grid {
          display: grid;
          grid-template-columns: repeat(2, minmax(0, 1fr));
          gap: 14px;
        }

        .form-field {
          display: grid;
          align-content: start;
          gap: 6px;
          min-width: 0;
        }

        .form-field--wide {
          grid-column: 1 / -1;
        }

        .field-label {
          color: var(--text);
          font-size: 13px;
          font-weight: 750;
        }

        .required-mark {
          color: #dc4860;
          font-weight: 800;
        }

        .field-control {
          width: 100%;
          min-height: 42px;
          box-sizing: border-box;
          padding: 9px 11px;
          border: 1px solid #dcd8ef;
          border-radius: 9px;
          background: #fff;
          color: var(--text);
          font: inherit;
          outline: none;
        }

        .field-control:focus {
          border-color: #9271ea;
          box-shadow: 0 0 0 3px #9271ea1f;
        }

        textarea.field-control {
          resize: vertical;
        }

        .field-hint,
        .field-message {
          color: var(--muted);
          font-size: 12px;
        }

        .field-message:empty {
          display: none;
        }

        .field-message--error,
        .field-message--warning {
          color: var(--danger);
        }

        .field-error {
          margin: 0;
          color: var(--danger);
          font-size: 12px;
          font-weight: 500;
          line-height: 1.45;
        }

        .field-control[aria-invalid="true"] {
          border-color: var(--danger);
        }

        .field-control[aria-invalid="true"]:focus {
          border-color: var(--danger);
          box-shadow: 0 0 0 3px #d9405524;
        }

        .post-detail-content {
          display: flex;
          flex-direction: column;
        }

        .post-detail {
          display: grid;
          gap: 20px;
        }

        .post-detail-heading {
          display: grid;
          justify-items: start;
          gap: 12px;
        }

        .post-detail-description {
          margin: 0;
          color: var(--text);
          line-height: 1.65;
          white-space: pre-wrap;
          overflow-wrap: anywhere;
        }

        .post-detail-grid {
          display: grid;
          grid-template-columns: repeat(2, minmax(0, 1fr));
          gap: 14px;
          margin: 0;
        }

        .post-detail-field {
          min-width: 0;
          padding: 13px;
          border: 1px solid #ece7f6;
          border-radius: 12px;
          background: #fdfcff;
        }

        .post-detail-field--wide {
          grid-column: 1 / -1;
        }

        .post-detail-field dt {
          margin-bottom: 7px;
          color: var(--muted);
          font-size: 11px;
          font-weight: 750;
          text-transform: uppercase;
          letter-spacing: 0.04em;
        }

        .post-detail-field dd {
          margin: 0;
          overflow-wrap: anywhere;
          line-height: 1.5;
        }

        .post-detail-field a {
          color: #6335c5;
          overflow-wrap: anywhere;
        }

        .post-detail-topics,
        .post-detail-slots {
          display: grid;
          gap: 7px;
          margin: 0;
          padding-left: 18px;
        }

        .slot-detail-label {
          margin-right: 5px;
          color: var(--muted);
          font-weight: 700;
        }

        .slot-detail-past-heading {
          margin: 10px 0 4px;
          color: var(--muted);
          font-size: 11px;
          font-weight: 700;
        }

        .post-detail-slots--muted {
          color: #8a849b;
        }

        .owner-only-label {
          margin-left: 5px;
          padding: 2px 6px;
          border-radius: 999px;
          background: #f3edff;
          color: #6541bb;
          font-size: 9px;
          white-space: nowrap;
        }

        .detail-state {
          padding: 22px 4px;
          color: var(--muted);
          text-align: center;
        }

        .error-state .BaseButton {
          margin-top: 10px;
        }

        .form-section {
          display: grid;
          gap: 14px;
          margin-bottom: 18px;
          padding: 18px;
          border: 1px solid #ece7f6;
          border-radius: 15px;
          background: #fdfcff;
        }

        .section-heading {
          display: flex;
          align-items: center;
          gap: 9px;
        }

        .section-heading h3 {
          font-size: 15px;
        }

        .section-heading h3 span {
          color: var(--muted);
          font-weight: 500;
        }

        .section-heading h3 .required-mark {
          color: #dc4860;
          font-weight: 800;
        }

        .step-number {
          display: grid;
          width: 29px;
          height: 29px;
          place-items: center;
          border-radius: 50%;
          background: #eee7ff;
          color: #6335c5;
          font-size: 12px;
          font-weight: 800;
        }

        .topic-source-toggle {
          display: grid;
          grid-template-columns: repeat(2, minmax(0, 1fr));
          gap: 6px;
          padding: 5px;
          width: 100%;
          max-width: none;
          box-sizing: border-box;
          border: 1px solid #e9e5f2;
          border-radius: 13px;
          background: #f5f3fa;
        }

        .topic-source-toggle .base-button {
          min-width: 0;
          min-height: 42px;
          padding: 10px 12px;
          font-size: 13px;
          line-height: 1.25;
          text-align: center;
          overflow-wrap: anywhere;
          white-space: normal;
        }

        .slot-list {
          display: grid;
          gap: 10px;
        }

        .slot-row {
          display: grid;
          grid-template-columns: repeat(4, minmax(110px, 1fr)) auto;
          align-items: start;
          gap: 9px;
          padding: 12px;
          border: 1px solid #ece7f6;
          border-radius: 12px;
          background: #fff;
        }

        .slot-row > :last-child {
          align-self: end;
        }

        @media (max-width: 760px) {
          .mentor-profile-overview-copy {
            flex-basis: calc(100% - 58px);
          }

          .mentor-profile-actions {
            justify-content: flex-start;
            flex: 1 1 auto;
            margin-left: 56px;
          }

          .mentor-section-tabs .base-button {
            flex: 1 1 calc(50% - 8px);
          }

          .posts-toolbar {
            align-items: flex-start;
            flex-direction: column;
          }

          .post-filters {
            grid-template-columns: minmax(0, 1fr);
          }

          .post-search-field {
            width: 100%;
            max-width: 330px;
          }

          .post-filter-controls {
            justify-content: flex-start;
          }

          .post-list {
            grid-template-columns: minmax(0, 1fr);
          }

          .dialog-content {
            padding: 18px 16px 16px;
          }

          .form-grid,
          .post-detail-grid,
          .slot-row {
            grid-template-columns: 1fr;
          }

          .form-field--wide {
            grid-column: auto;
          }

          .post-detail-field--wide {
            grid-column: auto;
          }

        }

        @media (max-width: 520px) {
          .mentor-profile-details {
            grid-template-columns: minmax(0, 1fr);
            gap: 10px;
          }

          .topic-source-toggle {
            gap: 4px;
            padding: 4px;
          }

          .topic-source-toggle .base-button {
            min-height: 40px;
            padding: 8px 6px;
            font-size: 12px;
          }
        }
        </style>
