import { onScopeDispose, toValue, watch, type MaybeRefOrGetter, ref } from 'vue'

export const isLoadingOverlayActive = ref(false)

const activeActivities = new Set<symbol>()
const SHOW_DELAY_MS = 180
const MINIMUM_VISIBLE_MS = 300

let showTimer: ReturnType<typeof setTimeout> | undefined
let hideTimer: ReturnType<typeof setTimeout> | undefined
let visibleSince = 0

export function beginLoadingActivity(): () => void {
  const activity = Symbol()
  activeActivities.add(activity)

  if (activeActivities.size === 1) {
    if (hideTimer) clearTimeout(hideTimer)
    hideTimer = undefined
    showTimer = setTimeout(() => {
      showTimer = undefined
      if (activeActivities.size === 0) return

      visibleSince = Date.now()
      isLoadingOverlayActive.value = true
    }, SHOW_DELAY_MS)
  }

  let ended = false

  return () => {
    if (ended) return
    ended = true
    activeActivities.delete(activity)

    if (activeActivities.size > 0) return

    if (showTimer) clearTimeout(showTimer)
    showTimer = undefined

    if (!isLoadingOverlayActive.value) return

    const remainingVisibleTime = Math.max(
      0,
      MINIMUM_VISIBLE_MS - (Date.now() - visibleSince),
    )
    hideTimer = setTimeout(() => {
      hideTimer = undefined
      if (activeActivities.size === 0) isLoadingOverlayActive.value = false
    }, remainingVisibleTime)
  }
}

export function useInitialLoadingOverlay(
  isLoading: MaybeRefOrGetter<boolean>,
): void {
  let initialLoadComplete = false
  let initialLoadStarted = false
  let finishActivity: (() => void) | undefined

  const stopWatching = watch(
    () => toValue(isLoading),
    (loading) => {
      if (initialLoadComplete) return

      if (loading) {
        initialLoadStarted = true
        finishActivity ??= beginLoadingActivity()
        return
      }

      // A query can start disabled and remain idle with no data. Do not
      // treat that idle state as a completed request or show the overlay.
      if (!initialLoadStarted) return

      initialLoadComplete = true
      finishActivity?.()
      finishActivity = undefined
    },
    { immediate: true },
  )

  onScopeDispose(() => {
    stopWatching()
    finishActivity?.()
  })
}
