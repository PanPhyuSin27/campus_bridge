import { ref } from 'vue'
import { authSession, isAuthSessionCurrent } from '@/modules/auth/authToken'

export type ToastType = 'success' | 'error' | 'warning' | 'info'

export interface ToastItem {
  id: number
  type: ToastType
  message: string
  duration: number
  title?: string
}

export interface ToastOptions {
  duration?: number
  title?: string
}

const DEFAULT_TOAST_DURATION = 3000
const MAX_VISIBLE_TOASTS = 3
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
  // Vue Query calls each hook's onSuccess once per hook instance. Several
  // components create the same mutation hook, so one action can report success
  // several times. Collapse identical active toasts into one and restart its
  // timer instead of stacking duplicates on screen.
  const duplicate = toasts.value.find(
    (toast) => toast.type === type
      && toast.message === message
      && toast.title === options.title,
  )

  if (duplicate !== undefined) {
    const existingTimer = timers.get(duplicate.id)
    if (existingTimer !== undefined) clearTimeout(existingTimer)
    timers.set(duplicate.id, setTimeout(() => dismiss(duplicate.id), duration))

    return duplicate.id
  }

  const oldest = toasts.value[0]
  if (toasts.value.length >= MAX_VISIBLE_TOASTS && oldest) dismiss(oldest.id)

  const id = ++nextToastId
  toasts.value = [...toasts.value, { ...options, id, type, message, duration }]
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
