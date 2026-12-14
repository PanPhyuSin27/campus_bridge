// Stand-in for `axios` in the tracker unit test. Vite aliases the package to
// this file so every request the tracker makes is observable and controllable.
export const activityCalls = []

let nextStatus = 204

export function setNextStatus(status) {
  nextStatus = status
}

export function resetCalls() {
  activityCalls.length = 0
  nextStatus = 204
}

class StubError extends Error {
  isAxiosError = true

  constructor(message, status) {
    super(message)
    this.response = { status }
  }
}

function handle(method, url) {
  activityCalls.push({ method, url })
  if (nextStatus >= 400) throw new StubError('request failed', nextStatus)
  return { data: null, status: nextStatus, headers: {}, config: {} }
}

export class CanceledError extends Error {}

export function isAxiosError(error) {
  return Boolean(error?.isAxiosError)
}

const instance = {
  interceptors: {
    request: { use() { } },
    response: { use() { } },
  },
  get: async (url) => handle('get', url),
  post: async (url) => handle('post', url),
  delete: async (url) => handle('delete', url),
}

const axios = {
  create: () => instance,
  isAxiosError,
  CanceledError,
}

export default axios
