import { ref } from 'vue'

type ConfirmationVariant = 'primary' | 'outline' | 'danger' | 'ghost'

type ConfirmationOptions = {
  title: string
  message: string
  confirmLabel?: string
  cancelLabel?: string
  confirmVariant?: ConfirmationVariant
}

const isOpen = ref(false)
const title = ref('Confirm action')
const message = ref('Are you sure you want to continue?')
const confirmLabel = ref('Confirm')
const cancelLabel = ref('Cancel')
const confirmVariant = ref<ConfirmationVariant>('danger')

let resolveDecision: ((confirmed: boolean) => void) | null = null

function close(confirmed: boolean): void {
  isOpen.value = false
  const resolve = resolveDecision
  resolveDecision = null
  resolve?.(confirmed)
}

export function requestConfirmation(options: ConfirmationOptions): Promise<boolean> {
  // There is one app-wide dialog. If a second request arrives, cancel the first safely.
  close(false)
  title.value = options.title
  message.value = options.message
  confirmLabel.value = options.confirmLabel ?? 'Confirm'
  cancelLabel.value = options.cancelLabel ?? 'Cancel'
  confirmVariant.value = options.confirmVariant ?? 'danger'
  isOpen.value = true

  return new Promise((resolve) => {
    resolveDecision = resolve
  })
}

export function useConfirmationDialog() {
  return {
    isOpen,
    title,
    message,
    confirmLabel,
    cancelLabel,
    confirmVariant,
    accept: () => close(true),
    cancel: () => close(false),
  }
}
