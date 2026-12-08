import { useMutation } from '@tanstack/vue-query'
import axios from 'axios'
import { authApi } from '../api/authApi'
import { authSession, clearToken, isAuthSessionCurrent } from '../authToken'

export function useLogout() {
  return useMutation({
    mutationFn: () => authApi.logout(),
    onMutate: () => authSession.value.version,
    onSuccess: (_response, _variables, version) => {
      if (version !== undefined && isAuthSessionCurrent(version)) clearToken()
    },
    onError: (error, _variables, version) => {
      if (version !== undefined && isAuthSessionCurrent(version)
        && axios.isAxiosError(error) && error.response?.status === 401) {
        clearToken()
      }
    },
  })
}
