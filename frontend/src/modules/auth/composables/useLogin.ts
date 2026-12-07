import { useMutation } from "@tanstack/vue-query";

import { authApi } from "../api/authApi";
import { saveToken } from "../authToken";

import { connectEcho } from "../../../services/echo";

export function useLogin() {
  return useMutation({
    mutationFn: authApi.login,

    onSuccess: (response) => {
      saveToken(response.token);
      connectEcho(response.user.id);
    },
  });
}
