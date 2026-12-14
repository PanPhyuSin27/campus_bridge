import axios from 'axios'
import { onScopeDispose, watch } from 'vue'

import { authApi } from '../api/authApi'
import { authSession, isAuthSessionCurrent } from '../authToken'

/**
 * Normal activity is coalesced so a burst of clicks cannot become a burst of
 * requests: at most one `POST /auth/activity` per minute per tab.
 */
export const ACTIVITY_THROTTLE_MS = 60_000

/**
 * When the last successful ping is this close to the backend's five-hour
 * boundary, the next genuine event bypasses the throttle. Otherwise a user who
 * was active at 4h59m could be rejected while a throttled ping was still
 * waiting, which looks like a premature logout.
 */
export const ACTIVITY_BOUNDARY_GUARD_MS = 30_000

/** Must match `config('sanctum.login_inactivity')` (300 minutes). */
export const LOGIN_INACTIVITY_MS = 300 * 60_000

/** A shared claim older than this is a crashed tab and is ignored. */
export const TAB_STALE_LOCK_MS = 15_000

/** Two tabs never release within this gap of each other's claim. */
export const TAB_MIN_GAP_MS = 5_000

const LOCK_KEY = 'campusbridge_activity_lock'
const LAST_SENT_KEY = 'campusbridge_activity_sent'

/**
 * Real user intent only. No `mousemove`/`mousemove`-like noise, no
 * `visibilitychange`, no socket events, no polling.
 */
const MONITORED_EVENTS = ['click', 'keydown', 'wheel', 'scroll', 'touchstart'] as const

type MonitorMode = 'listeners' | 'virtual'
type Claim = { at: number; tab: string }

interface SessionActivityOptions {
  /** `virtual` skips DOM listeners; unit tests drive activity by hand. */
  monitor?: MonitorMode
  now?: () => number
  /** Override the backend inactivity window (tests only). */
  inactivityMs?: number
}

interface Tracker {
  /** Treat this moment as genuine user activity. */
  observe: () => void
  /** Release now, bypassing the throttle (activity endpoint only). */
  flush: () => void
  stop: () => void
}

/**
 * Slides the backend inactivity window using genuine user activity only.
 *
 * - There is no timer and no keepalive: an idle tab simply expires.
 * - Background polling, retries and WebSocket traffic never call this module.
 * - `visibilitychange` is not activity; it only clears local state.
 * - One localStorage claim per window keeps tabs from duplicating requests.
 * - Every send is bound to the session version captured when it started, so a
 *   late response from an old session cannot mark a new login as active.
 */
export function useSessionActivity(options: SessionActivityOptions = {}): Tracker {
  const monitor: MonitorMode = options.monitor ?? 'listeners'
  const now = options.now ?? (() => Date.now())
  const inactivityMs = options.inactivityMs ?? LOGIN_INACTIVITY_MS
  const tab = `${now().toString(36)}-${Math.random().toString(36).slice(2, 10)}`
  const hasDom = typeof window !== 'undefined' && typeof document !== 'undefined'

  let active = false
  let visible = hasDom ? document.visibilityState === 'visible' : true
  let lastSentAt: number | null = null
  let inFlight = false
  let disposed = false

  function storage(): Storage | undefined {
    try {
      return hasDom ? window.localStorage : undefined
    } catch {
      return undefined
    }
  }

  function readClaim(key: string): Claim | null {
    try {
      const raw = storage()?.getItem(key)
      if (!raw) return null
      const parsed = JSON.parse(raw) as Partial<Claim>
      return typeof parsed.at === 'number' && typeof parsed.tab === 'string'
        ? { at: parsed.at, tab: parsed.tab }
        : null
    } catch {
      return null
    }
  }

  function writeClaim(key: string, at: number): void {
    try {
      storage()?.setItem(key, JSON.stringify({ at, tab }))
    } catch {
      // Locking is best effort: a blocked storage just means tabs may overlap.
    }
  }

  function isCurrent(version: number): boolean {
    return active && !disposed && authSession.value.version === version && isAuthSessionCurrent(version)
  }

  function isNearBoundary(): boolean {
    return lastSentAt !== null && now() - lastSentAt >= inactivityMs - ACTIVITY_BOUNDARY_GUARD_MS
  }

  /** Another tab in the same browser just released a request. */
  function peerReleasedRecently(at: number): boolean {
    const shared = readClaim(LAST_SENT_KEY)
    return shared !== null && shared.tab !== tab && at >= shared.at && at - shared.at < TAB_MIN_GAP_MS
  }

  /** A live lock held by another tab, ignoring claims from a crashed one. */
  function peerHoldsLock(at: number): boolean {
    const lock = readClaim(LOCK_KEY)
    return lock !== null && lock.tab !== tab && at >= lock.at && at - lock.at < TAB_STALE_LOCK_MS
  }

  function release(): void {
    if (!active || disposed || !visible || inFlight) return
    void send()
  }

  async function send(): Promise<void> {
    if (!active || disposed || inFlight || !visible) return

    const version = authSession.value.version
    if (!isAuthSessionCurrent(version)) return

    const at = now()
    if (!isNearBoundary() && peerReleasedRecently(at)) return
    if (peerHoldsLock(at)) return

    inFlight = true
    writeClaim(LOCK_KEY, at)
    writeClaim(LAST_SENT_KEY, at)
    let expired = false
    try {
      await authApi.activity()
    } catch (error) {
      if (!isCurrent(version)) return
      if (axios.isAxiosError(error) && error.response?.status === 401) {
        // Already expired: the HTTP layer clears the session. Never retry and
        // never write a fresh timestamp, because expired tokens cannot revive.
        expired = true
        return
      }
      // Transient failure: the next genuine event retries. No timer is armed.
      return
    } finally {
      inFlight = false
    }

    if (expired || !isCurrent(version)) return
    lastSentAt = at
  }

  function observe(): void {
    if (!active || disposed || !visible || inFlight) return
    if (lastSentAt === null || isNearBoundary()) {
      release()
      return
    }
    if (now() - lastSentAt >= ACTIVITY_THROTTLE_MS) release()
  }

  function handleActivity(): void {
    if (!active || disposed) return
    if (!visible) return
    observe()
  }

  function handleVisibilityChange(): void {
    visible = document.visibilityState === 'visible'
    // Becoming visible is not activity and must not release a request; nothing
    // is queued while hidden, so there is also nothing to clear.
  }

  function handlePeerActivity(event: StorageEvent): void {
    if (!active || disposed) return
    if (event.key !== null && event.key !== LAST_SENT_KEY && event.key !== LOCK_KEY) return
    const shared = readClaim(LAST_SENT_KEY)
    if (!shared || shared.tab === tab) return
    // Another tab proved the user is active; this tab is not idle either.
    // Deliberately no request is released here.
    if (lastSentAt !== null && shared.at > lastSentAt) lastSentAt = shared.at
  }

  function start(): void {
    if (disposed || !authSession.value.authenticated) return
    active = true
    lastSentAt = null
    inFlight = false
    visible = hasDom ? document.visibilityState === 'visible' : true
    if (monitor !== 'listeners' || !hasDom) return
    window.addEventListener('storage', handlePeerActivity)
    document.addEventListener('visibilitychange', handleVisibilityChange)
    for (const event of MONITORED_EVENTS) {
      window.addEventListener(event, handleActivity, { capture: true, passive: true })
    }
  }

  function stop(): void {
    if (hasDom) {
      window.removeEventListener('storage', handlePeerActivity)
      document.removeEventListener('visibilitychange', handleVisibilityChange)
      for (const event of MONITORED_EVENTS) {
        window.removeEventListener(event, handleActivity, { capture: true })
      }
    }
    active = false
    inFlight = false
    lastSentAt = null
  }

  // Logout stops tracking; a new login starts with a fresh window so a request
  // that belonged to the previous session cannot extend the new one.
  watch(authSession, (session) => {
    if (disposed) return
    stop()
    if (session.authenticated) start()
  })

  if (authSession.value.authenticated) start()

  onScopeDispose(() => {
    disposed = true
    stop()
  })

  return { observe, flush: release, stop }
}
