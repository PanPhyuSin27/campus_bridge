import axios, { CanceledError, type InternalAxiosRequestConfig } from 'axios'
import { watch } from 'vue'
import { authSession, clearToken, getToken, isAuthSessionCurrent } from '../modules/auth/authToken'

export const http = axios.create({
  baseURL: import.meta.env.VITE_API_BASE_URL || '/api/v1',

  headers: {
    Accept: 'application/json',
  },
})

const requestSessions = new WeakMap<InternalAxiosRequestConfig, number>()
let sessionRequests = new AbortController()

watch(authSession, () => {
  const previous = sessionRequests
  sessionRequests = new AbortController()
  previous.abort()
}, { flush: 'sync' })

http.interceptors.request.use((config) => {
  const version = authSession.value.version
  if (!isAuthSessionCurrent(version)) throw new CanceledError()
  requestSessions.set(config, version)

  const token = getToken()
  if (token) config.headers.set('Authorization', `Bearer ${token}`)
  if (!config.signal) {
    config.signal = sessionRequests.signal
  } else if (config.signal instanceof AbortSignal && typeof AbortSignal.any === 'function') {
    config.signal = AbortSignal.any([config.signal, sessionRequests.signal])
  }
  return config
}, (error: unknown) => { throw error }, { synchronous: true })

function isCurrentRequest(config: InternalAxiosRequestConfig): boolean {
  const version = requestSessions.get(config)
  return version !== undefined && isAuthSessionCurrent(version)
}

http.interceptors.response.use(
  (response) => {
    if (!isCurrentRequest(response.config)) throw new CanceledError()
    return response
  },
  (error: unknown) => {
    if (axios.isAxiosError(error) && error.config) {
      if (!isCurrentRequest(error.config)) throw new CanceledError()
      if (error.response?.status === 401
        && !error.config.url?.includes('/auth/login')
        && !error.config.url?.includes('/auth/logout')) {
        clearToken(true)
      }
    }
    return Promise.reject(error)
  },
)
