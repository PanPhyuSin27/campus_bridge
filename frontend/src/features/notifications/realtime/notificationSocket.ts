import Echo from 'laravel-echo'
import Pusher from 'pusher-js'
import { authSession, getToken, isAuthSessionCurrent } from '@/modules/auth/authToken'

type BroadcastNotificationHandler = (payload: unknown) => void

let echo: Echo<'reverb'> | null = null
let subscribedUserId: number | null = null

export function connectNotificationSocket(
  userId: number,
  onNotification: BroadcastNotificationHandler,
): void {
  const version = authSession.value.version
  const token = getToken()

  if (!token || !isAuthSessionCurrent(version) || !import.meta.env.VITE_REVERB_APP_KEY) return

  disconnectNotificationSocket()

  ;(window as Window & { Pusher?: typeof Pusher }).Pusher = Pusher

  const scheme = import.meta.env.VITE_REVERB_SCHEME || 'http'
  const port = Number(import.meta.env.VITE_REVERB_PORT || 8080)

  const socket = new Echo({
    broadcaster: 'reverb',
    key: import.meta.env.VITE_REVERB_APP_KEY,
    wsHost: import.meta.env.VITE_REVERB_HOST || '127.0.0.1',
    wsPort: port,
    wssPort: port,
    forceTLS: scheme === 'https',
    enabledTransports: ['ws', 'wss'],
    authEndpoint:
      import.meta.env.VITE_BROADCAST_AUTH_ENDPOINT || '/api/broadcasting/auth',
    auth: {
      headers: {
        Authorization: `Bearer ${token}`,
        Accept: 'application/json',
      },
    },
  })

  echo = socket
  subscribedUserId = userId
  socket
    .private(`App.Models.User.${userId}`)
    .notification((payload: unknown) => {
      if (echo === socket && isAuthSessionCurrent(version)) onNotification(payload)
    })
}

export function disconnectNotificationSocket(): void {
  if (echo) {
    if (subscribedUserId !== null) {
      echo.leave(`App.Models.User.${subscribedUserId}`)
    }

    echo.disconnect()
  }

  echo = null
  subscribedUserId = null
}
