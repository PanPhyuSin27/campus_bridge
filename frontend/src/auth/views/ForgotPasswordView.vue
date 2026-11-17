<script setup lang="ts">
import { ref } from "vue";
import axios from "axios";

import BaseButton from "../../components/ui/BaseButton.vue";
import {
  forgotPasswordApi,
  verifyOtpApi,
  resetPasswordApi,
} from "../api/passwordResetApi";

type ResetStep = "email" | "otp" | "password" | "success";

const currentStep = ref<ResetStep>("email");

const email = ref("");
const otp = ref("");
const password = ref("");
const passwordConfirmation = ref("");

const isLoading = ref(false);
const errorMessage = ref("");
const successMessage = ref("");

// Step 1: Send OTP
const handleSendOtp = async () => {
  try {
    isLoading.value = true;
    errorMessage.value = "";

    await forgotPasswordApi({
      email: email.value,
    });

    currentStep.value = "otp";

    successMessage.value = "OTP has been sent to your email.";
  } catch (error) {
    errorMessage.value = getErrorMessage(error);
  } finally {
    isLoading.value = false;
  }
};

// Step 2: Verify OTP
const handleVerifyOtp = async () => {
  try {
    isLoading.value = true;
    errorMessage.value = "";

    const response = await verifyOtpApi({
      email: email.value,
      otp: otp.value,
    });

    if (response.verified === true) {
      currentStep.value = "password";
      successMessage.value = "";
    }
  } catch (error) {
    errorMessage.value = getErrorMessage(error);
  } finally {
    isLoading.value = false;
  }
};

// Step 3: Reset Password
const handleResetPassword = async () => {
  try {
    isLoading.value = true;
    errorMessage.value = "";

    if (password.value !== passwordConfirmation.value) {
      errorMessage.value = "Passwords do not match.";
      return;
    }

    await resetPasswordApi({
      email: email.value,
      otp: otp.value,
      password: password.value,
      password_confirmation: passwordConfirmation.value,
    });

    currentStep.value = "success";
    successMessage.value = "Your password has been updated successfully.";
  } catch (error) {
    errorMessage.value = getErrorMessage(error);
  } finally {
    isLoading.value = false;
  }
};

// Handle API errors
const getErrorMessage = (error: unknown): string => {
  if (axios.isAxiosError(error)) {
    const errors = error.response?.data?.errors;

    if (errors) {
      const firstError = Object.values(errors).flat()[0];
      if (typeof firstError === "string") {
        return firstError;
      }
    }

    return error.response?.data?.message ?? "Something went wrong.";
  }

  return "An unexpected error occurred.";
};
</script>

<template>
  <div class="forgot-password-container">
    <!-- Step 1: Email -->
    <form v-if="currentStep === 'email'" @submit.prevent="handleSendOtp">
      <h2>Forgot Password</h2>

      <p>Enter your email address to receive an OTP.</p>

      <input
        v-model="email"
        type="email"
        placeholder="Enter your email"
        required
      />

      <BaseButton type="submit" :disabled="isLoading">
        {{ isLoading ? "Sending OTP..." : "Send OTP" }}
      </BaseButton>
    </form>

    <!-- Step 2: Verify OTP -->
    <form v-else-if="currentStep === 'otp'" @submit.prevent="handleVerifyOtp">
      <h2>Verify OTP</h2>

      <p>Enter the OTP sent to {{ email }}</p>

      <input
        v-model="otp"
        type="text"
        inputmode="numeric"
        maxlength="6"
        placeholder="Enter 6-digit OTP"
        required
      />

      <BaseButton type="submit" :disabled="isLoading || otp.length !== 6">
        {{ isLoading ? "Verifying..." : "Verify OTP" }}
      </BaseButton>
    </form>

    <!-- Step 3: Update Password -->
    <form
      v-else-if="currentStep === 'password'"
      @submit.prevent="handleResetPassword"
    >
      <h2>Update Password</h2>

      <p>OTP verified. Please enter your new password.</p>

      <input
        v-model="password"
        type="password"
        placeholder="New Password"
        minlength="8"
        required
      />

      <input
        v-model="passwordConfirmation"
        type="password"
        placeholder="Confirm New Password"
        minlength="8"
        required
      />

      <BaseButton type="submit" :disabled="isLoading">
        {{ isLoading ? "Updating..." : "Reset Password" }}
      </BaseButton>
    </form>

    <!-- Step 4: Success -->
    <div v-else-if="currentStep === 'success'">
      <h2>Password Updated!</h2>

      <p>{{ successMessage }}</p>

      <RouterLink to="/login"> Back to Login </RouterLink>
    </div>

    <!-- Error Message -->
    <p v-if="errorMessage" class="error-message">
      {{ errorMessage }}
    </p>

    <!-- Success Message -->
    <p
      v-if="successMessage && currentStep !== 'success'"
      class="success-message"
    >
      {{ successMessage }}
    </p>
  </div>
</template>

<style scoped>
.forgot-password-page {
  min-height: 100vh;
  display: grid;
  place-items: center;
  padding: 24px;
  background: #f8f7fc;
}

.forgot-card {
  width: 100%;
  max-width: 440px;
  padding: 36px;
  border: 1px solid #ece9f5;
  border-radius: 18px;
  background: #fff;
  box-shadow: 0 10px 35px rgba(40, 25, 80, 0.07);
}

.step-icon {
  width: 58px;
  height: 58px;
  display: grid;
  place-items: center;
  margin: 0 auto 20px;
  border-radius: 16px;
  background: #f1eaff;
  color: #7652c9;
  font-size: 28px;
}

.success-icon {
  background: #e8f8ef;
  color: #16864b;
}

h1 {
  margin: 0;
  color: #28233a;
  font-size: 25px;
  text-align: center;
}

.description {
  margin: 12px 0 26px;
  color: #777487;
  font-size: 14px;
  line-height: 1.7;
  text-align: center;
  overflow-wrap: anywhere;
}

.form-field {
  margin-bottom: 19px;
}

.form-field label {
  display: block;
  margin-bottom: 8px;
  color: #393449;
  font-size: 13px;
  font-weight: 700;
}

.input-wrap {
  min-height: 48px;
  display: flex;
  align-items: center;
  gap: 11px;
  padding: 0 13px;
  border: 1px solid #dcd9ed;
  border-radius: 10px;
  color: #858096;
}

.input-wrap:focus-within {
  border-color: #9a68ed;
  box-shadow: 0 0 0 3px #ece4ff;
}

.input-wrap.invalid {
  border-color: #dc3545;
}

.input-wrap input {
  width: 100%;
  min-width: 0;
  padding: 12px 0;
  border: 0;
  outline: 0;
  background: transparent;
  color: #28233a;
}

.input-wrap input::placeholder {
  color: #9999ae;
}

.password-toggle {
  display: grid;
  place-items: center;
  flex: none;
  width: 34px;
  height: 34px;
  border: 0;
  border-radius: 8px;
  background: transparent;
  color: #858096;
  cursor: pointer;
}

.field-error {
  margin: 6px 0 0;
  color: #dc3545;
  font-size: 12px;
}

.timer-container {
  margin-bottom: 24px;
  padding: 14px;
  border-radius: 12px;
  background: #f7f2ff;
  text-align: center;
}

.timer-container p {
  margin: 0;
  color: #777487;
  font-size: 12px;
}

.timer-container h2 {
  margin: 5px 0;
  color: #7652c9;
  font-size: 28px;
  font-variant-numeric: tabular-nums;
}

.timer-container h2.expired {
  color: #dc3545;
}

.auth-status {
  margin: 0 0 16px;
  padding: 12px;
  border-radius: 9px;
  font-size: 12px;
  line-height: 1.6;
}

.auth-status.success {
  background: #e8f8ef;
  color: #16864b;
}

.auth-status.error {
  background: #fff0f0;
  color: #c62828;
}

.submit-button {
  width: 100%;
  min-height: 48px;
}

.resend-container {
  display: flex;
  justify-content: center;
  flex-wrap: wrap;
  gap: 5px;
  margin-top: 20px;
  color: #777487;
  font-size: 12px;
}

.resend-container button,
.back-button {
  border: 0;
  background: transparent;
  color: #7652c9;
  font-weight: 700;
  cursor: pointer;
}

.resend-container button:disabled {
  opacity: 0.5;
  cursor: not-allowed;
}

.back-button {
  display: flex;
  align-items: center;
  justify-content: center;
  gap: 7px;
  margin: 22px auto 0;
  font-size: 13px;
}

@media (max-width: 480px) {
  .forgot-card {
    padding: 25px 20px;
  }
}
</style>
