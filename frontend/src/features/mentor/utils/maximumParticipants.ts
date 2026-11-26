export interface MaximumParticipantsInput {
  value: string
  message: string
  messageType: 'warning' | null
}

export function normalizeMaximumParticipantsInput(
  input: string,
): MaximumParticipantsInput {
  const trimmedInput = input.trim()
  if (!trimmedInput) {
    return { value: '', message: '', messageType: null }
  }

  const parsedValue = Number(trimmedInput)
  if (!Number.isFinite(parsedValue)) {
    return {
      value: '',
      message: 'Enter a whole number.',
      messageType: 'warning',
    }
  }

  if (parsedValue > 30) {
    return {
      value: '30',
      message: 'Maximum is 30 participants. Your value was automatically adjusted to 30.',
      messageType: 'warning',
    }
  }

  if (parsedValue < 1) {
    return {
      value: '1',
      message: 'Minimum is 1 participant. Your value was automatically adjusted to 1.',
      messageType: 'warning',
    }
  }

  const wholeValue = Math.trunc(parsedValue)
  if (wholeValue !== parsedValue) {
    return {
      value: String(wholeValue),
      message: `Enter a whole number. Your value was adjusted to ${wholeValue}.`,
      messageType: 'warning',
    }
  }

  return { value: String(wholeValue), message: '', messageType: null }
}
