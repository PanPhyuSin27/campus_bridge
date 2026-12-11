import { readonly, shallowRef } from 'vue'

const TOKEN_KEY = 'campusbridge_token'

let sessionToken = typeof window === 'undefined' ? null : getToken()
const session = shallowRef({ version: 0, authenticated: sessionToken !== null, expired: false })
export const authSession = readonly(session)

function syncSession(token: string | null, expired = false): void {
  if (token === sessionToken) return

  sessionToken = token
  session.value = { version: session.value.version + 1, authenticated: token !== null, expired }
}

if (typeof window !== 'undefined') {
  window.addEventListener('storage', (event) => {
    if (event.storageArea === localStorage && (event.key === TOKEN_KEY || event.key === null)) {
      syncSession(getToken())
    }
  })
}

export function saveToken(token: string): void {
  localStorage.setItem(TOKEN_KEY, token)
  syncSession(token)
}

export function getToken(): string | null {
  return localStorage.getItem(TOKEN_KEY)
}

export function isAuthSessionCurrent(version: number): boolean {
  return version === session.value.version && sessionToken === getToken()
}

export function clearToken(expired = false): void {
  localStorage.removeItem(TOKEN_KEY)
  syncSession(null, expired)
}
