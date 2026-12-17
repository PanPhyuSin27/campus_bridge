import Echo from 'laravel-echo'
import Pusher from 'pusher-js'
import { authApi } from '@/modules/auth/api/authApi'
import { authSession, getToken, isAuthSessionCurrent } from '@/modules/auth/authToken'

let echo: Echo<'reverb'> | null = null
let disconnectCurrent: (() => void) | undefined
const seenNotificationIds = new Set<string>()
let seenSessionVersion: number | undefined
const maxSeenNotifications = 250

export function connectNotificationSocket(
  userId: number,
  refreshNotifications: (refreshMarketplace: boolean, refreshPeerLearning: boolean) => void,
): (() => void) | undefined {
  const version = authSession.value.version
  const token = getToken()

  if (!token || !isAuthSessionCurrent(version) || !import.meta.env.VITE_REVERB_APP_KEY) return

  disconnectCurrent?.()
  if (seenSessionVersion !== version) {
    seenNotificationIds.clear()
    seenSessionVersion = version
  }

  ;(window as Window & { Pusher?: typeof Pusher }).Pusher = Pusher

  const scheme = import.meta.env.VITE_REVERB_SCHEME || 'http'
  const port = Number(import.meta.env.VITE_REVERB_PORT || 8080)
  const authEndpoint = `${(
    import.meta.env.VITE_BACKEND_URL || 'http://127.0.0.1:8000'
  ).replace(/\/$/, '')}/api/broadcasting/auth`
  const headers = { Authorization: `Bearer ${token}`, Accept: 'application/json' }
  const authorization = new AbortController()
  const channelName = `App.Models.User.${userId}`

  const socket: Echo<'reverb'> = new Echo({
    broadcaster: 'reverb',
    key: import.meta.env.VITE_REVERB_APP_KEY,
    wsHost: import.meta.env.VITE_REVERB_HOST || '127.0.0.1',
    wsPort: port,
    wssPort: port,
    forceTLS: scheme === 'https',
    enabledTransports: ['ws', 'wss'],
    authEndpoint,
    auth: { headers },
    channelAuthorization: {
      async customHandler({ socketId, channelName }, callback) {
        if (!isCurrent()) return

        try {
          const response = await fetch(authEndpoint, {
            method: 'POST',
            headers,
            body: new URLSearchParams({ socket_id: socketId, channel_name: channelName }),
            signal: authorization.signal,
            redirect: 'error',
          })
          if (!isCurrent()) return

          if (response.status === 401) {
            // Let the session-aware API confirm expiry when the broadcast endpoint disagrees.
            await authApi.me()
            if (!isCurrent()) return
          }
          if (!response.ok) throw new Error(`Broadcast authorization failed (${response.status})`)

          const data = await response.json()
          if (isCurrent()) callback(null, data)
        } catch (error) {
          if (isCurrent()) {
            callback(error instanceof Error ? error : new Error('Broadcast authorization failed'), null)
          }
        }
      },
    },
  })

  function isCurrent() {
    return echo === socket && isAuthSessionCurrent(version)
  }

  function disconnect() {
    if (echo !== socket) return
    echo = null
    disconnectCurrent = undefined
    authorization.abort()
    socket.leave(channelName)
    socket.disconnect()
  }

  echo = socket
  disconnectCurrent = disconnect
  try {
    const channel = socket.private(channelName)
    channel.subscribed(() => {
      // Catch up on notifications saved while the socket was disconnected.
      if (isCurrent()) refreshNotifications(true, true)
    })
    channel.notification((payload: unknown) => {
      if (!isCurrent() || !payload || typeof payload !== 'object' || !('id' in payload)) return
      const id = payload.id
      if (typeof id !== 'string' || !id || seenNotificationIds.has(id)) return

      seenNotificationIds.add(id)
      if (seenNotificationIds.size > maxSeenNotifications) {
        const oldest = seenNotificationIds.values().next().value
        if (oldest !== undefined) seenNotificationIds.delete(oldest)
      }
      const type = 'type' in payload ? payload.type : null
      const event = 'event' in payload ? payload.event : null
      refreshNotifications(
        type === 'marketplace_transaction' ||
          type === 'marketplace_matching_item_found' ||
          type === 'marketplace_matching_wanted_found',
        type === 'App\\Notifications\\PeerLearning\\LearnerMentorPostMatched' ||
          event === 'peer_learning.mentor_post_match_found',
      )
    })
  } catch (error) {
    disconnect()
    throw error
  }
  return disconnect
}

function getEchoDebugInfo() {
  const pusher = echo?.connector?.pusher
  if (!pusher) return null

  return {
    connectionState: pusher.connection.state,
    channels: pusher.allChannels().map(({ name, subscribed }) => ({ name, subscribed })),
  }
}

if (import.meta.env.DEV) {
  const debugWindow = window as Window & { getEchoDebugInfo?: typeof getEchoDebugInfo }
  debugWindow.getEchoDebugInfo = getEchoDebugInfo
}
