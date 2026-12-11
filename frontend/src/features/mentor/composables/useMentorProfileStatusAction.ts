import { computed, onScopeDispose, ref, type Ref } from 'vue'
import { requestConfirmation } from '@/composables/useConfirmationDialog'
import { useToast } from '@/composables/useToast'
import { authSession, isAuthSessionCurrent } from '@/modules/auth/authToken'
import type { MentorProfile } from '../interfaces/mentor.interface'
import { useMentorProfileStatus } from '../queries/useMentor'
import { getMentorApiError } from '../utils/apiErrorMessage'

export function useMentorProfileStatusAction(profile: Readonly<Ref<MentorProfile | null>>) {
  const status = useMentorProfileStatus()
  const toast = useToast()
  const confirming = ref(false)
  const busy = computed(() => confirming.value || status.isPending.value)
  const label = computed(() => {
    if (status.isPending.value) return status.variables.value ? 'Reactivating…' : 'Deactivating…'
    return profile.value?.is_active ? 'Deactivate Profile' : 'Reactivate Profile'
  })
  let disposed = false
  onScopeDispose(() => { disposed = true })

  async function changeStatus(): Promise<void> {
    const current = profile.value
    const version = authSession.value.version
    if (!current || busy.value || !isAuthSessionCurrent(version)) return

    const activate = !current.is_active
    if (!activate) {
      confirming.value = true
      const confirmed = await requestConfirmation({
        title: 'Deactivate Mentor Profile?',
        message: 'You’ll lose access to the Learning Needs Feed. Published posts will be hidden from mentor discovery, and learners won’t be able to send new requests for them. You can still manage pending requests and existing bookings.',
        confirmLabel: 'Deactivate Profile',
      })
      confirming.value = false

      if (!confirmed || disposed || !isAuthSessionCurrent(version)
        || profile.value?.id !== current.id || !profile.value.is_active) return
    }

    status.mutate(activate, {
      onSuccess: () => toast.success(activate ? 'Mentor profile reactivated.' : 'Mentor profile deactivated.'),
      onError: (error) => toast.error(getMentorApiError(error, 'change the mentor profile status')),
    })
  }

  return { changeStatus, busy, label, isPending: status.isPending }
}
