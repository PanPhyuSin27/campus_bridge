import { onScopeDispose, watch } from 'vue'
import { useQueryClient } from '@tanstack/vue-query'
import { useToast } from '@/composables/useToast'
import { authSession } from '@/modules/auth/authToken'
import { notificationQueryKeys } from '@/features/notifications/queries/notificationQueryKeys'
import { connectNotificationSocket } from '@/features/notifications/realtime/notificationSocket'

function getIncomingNotificationMessage(payload: unknown): string {
  if (!payload || typeof payload !== 'object') return 'You have a new notification.'

  const notification = payload as Record<string, unknown>
  const data = notification.data && typeof notification.data === 'object'
    ? notification.data as Record<string, unknown>
    : notification

  if (typeof data.message === 'string' && data.message.trim()) return data.message
  if (typeof data.title === 'string' && data.title.trim()) return data.title

  const marketplaceMessages: Record<string, string> = {
    offer_created: 'Someone sent you an item offer.',
    request_created: 'Someone requested one of your marketplace items.',
    listing_changed: 'A marketplace listing in your transaction was updated.',
    buyer_confirmed: 'The buyer confirmed the marketplace arrangement.',
    scheduled: 'A marketplace meeting was scheduled.',
    completed: 'A marketplace transaction was marked complete.',
    schedule_released: 'A marketplace reservation was released.',
    cancelled: 'A marketplace transaction was cancelled.',
    rejected: 'A marketplace request was declined.',
  }

  const event = typeof data.event === 'string' ? data.event : ''
  if (notification.type === 'marketplace_transaction' || event.startsWith('marketplace_transaction')) {
    const marketplaceEvent = event.replace(/^marketplace_transaction[.:]?/, '')

    return marketplaceMessages[marketplaceEvent] ?? 'You have a new marketplace update.'
  }

  return 'You have a new notification.'
}


export function useNotificationRealtime() {
  const client = useQueryClient()
  const toast = useToast()
  let disconnect: (() => void) | undefined

  function stop() {
    disconnect?.()
    disconnect = undefined
  }

  watch(authSession, stop, { flush: 'sync' })
  onScopeDispose(stop)

  return (userId: number) => {
    stop()
    disconnect = connectNotificationSocket(userId, (payload) => {
      toast.info(getIncomingNotificationMessage(payload), { duration: 5000 })
      void client.invalidateQueries({ queryKey: notificationQueryKeys.all })
    })
  }
}
