import { useMutation } from "@tanstack/vue-query";
import { useToast } from "@/composables/useToast";

import { authApi } from "../api/authApi";
import { saveToken } from "../authToken";

export function useLogin() {
  return useMutation({
    mutationFn: authApi.login,

    onSuccess: (response) => {
      saveToken(response.token);
      useToast().success("You have successfully signed in.", {
        title: `Welcome back, ${response.user.name}!`,
        duration: 3000,
      });
    },
  });
}
