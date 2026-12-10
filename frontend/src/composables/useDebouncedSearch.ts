import { onBeforeUnmount, ref, watch } from 'vue'

export const SEARCH_DEBOUNCE_MS = 1000

export function useDebouncedSearch(initialValue = '') {
  const searchInput = ref(initialValue)
  const searchTerm = ref(initialValue)
  let timeout: ReturnType<typeof setTimeout> | undefined

  watch(searchInput, (value) => {
    if (timeout) clearTimeout(timeout)

    timeout = setTimeout(() => {
      searchTerm.value = value.trim()
      timeout = undefined
    }, SEARCH_DEBOUNCE_MS)
  })

  function clearSearch(): void {
    if (timeout) clearTimeout(timeout)
    timeout = undefined
    searchInput.value = ''
    searchTerm.value = ''
  }

  onBeforeUnmount(() => {
    if (timeout) clearTimeout(timeout)
  })

  return { searchInput, searchTerm, clearSearch }
}
