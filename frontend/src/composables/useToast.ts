import { ref } from 'vue'
import { authSession, isAuthSessionCurrent } from '@/modules/auth/authToken'

export type ToastType = 'success' | 'error' | 'warning' | 'info'

export interface ToastItem {
  id: number
  type: ToastType
  message: string
  duration: number
}

export interface ToastOptions {
  duration?: number
}

const DEFAULT_TOAST_DURATION = 3000
const toasts = ref<ToastItem[]>([])
const timers = new Map<number, ReturnType<typeof setTimeout>>()
let nextToastId = 0

function dismiss(id: number): void {
  const timer = timers.get(id)

  if (timer !== undefined) {
    clearTimeout(timer)
    timers.delete(id)
  }

  toasts.value = toasts.value.filter((toast) => toast.id !== id)
}

function clearAll(): void {
  timers.forEach((timer) => clearTimeout(timer))
  timers.clear()
  toasts.value = []
}

function show(type: ToastType, message: string, options: ToastOptions = {}): number {
  const requestedDuration = options.duration ?? DEFAULT_TOAST_DURATION
  const duration = Number.isFinite(requestedDuration)
    ? Math.max(0, requestedDuration)
    : DEFAULT_TOAST_DURATION
  const id = ++nextToastId

  // Vue Query calls each hook's onSuccess once per hook instance. Several
  // components create the same mutation hook, so one action can report success
  // several times. Collapse identical active toasts into one and restart its
  // timer instead of stacking duplicates on screen.
  const duplicate = toasts.value.find(
    (toast) => toast.type === type && toast.message === message,
  )

  if (duplicate !== undefined) {
    const existingTimer = timers.get(duplicate.id)
    if (existingTimer !== undefined) clearTimeout(existingTimer)
    timers.set(duplicate.id, setTimeout(() => dismiss(duplicate.id), duration))

    return duplicate.id
  }

  toasts.value = [...toasts.value, { id, type, message, duration }]
  timers.set(
    id,
    setTimeout(() => dismiss(id), duration),
  )

  return id
}

export function useToast() {
  const version = authSession.value.version
  function showForSession(type: ToastType, message: string, options?: ToastOptions): number | undefined {
    if (isAuthSessionCurrent(version)) return show(type, message, options)
  }

  return {
    toasts,
    success: (message: string, options?: ToastOptions) => showForSession('success', message, options),
    error: (message: string, options?: ToastOptions) => showForSession('error', message, options),
    warning: (message: string, options?: ToastOptions) => showForSession('warning', message, options),
    info: (message: string, options?: ToastOptions) => showForSession('info', message, options),
    dismiss,
    clearAll,
  }
}
