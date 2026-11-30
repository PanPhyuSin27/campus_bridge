<script setup lang="ts">
import { ref } from "vue";
import { MessageCircle } from "@lucide/vue";
import { useToast } from "@/composables/useToast";
import BaseButton from "@/components/ui/BaseButton.vue";
import BaseCard from "@/components/ui/BaseCard.vue";
import { useSendListingRequest } from "../composables/useMarketplace";

const props = defineProps<{ listingId: number }>();
const toast = useToast();
const message = ref("");
const { mutate, isPending, isSuccess, isError, error, reset } =
  useSendListingRequest(props.listingId);

function submitRequest() {
  reset();
  mutate(
    { message: message.value.trim() },
    {
      onError: () => toast.error("The marketplace request could not be sent."),
    },
  );
}
</script>

<template>
  <BaseCard class="request-card" padded>
    <div class="request-header">
      <div class="request-icon"><MessageCircle :size="20" aria-hidden="true" /></div>
      <div>
        <h3>Interested in this item?</h3>
        <p>Send a request to the seller.</p>
      </div>
    </div>

    <form @submit.prevent="submitRequest">
      <label for="request-message">Message <span>(Optional)</span></label>
      <textarea
        id="request-message"
        v-model="message"
        maxlength="1000"
        placeholder="Hello, I am interested in this item..."
        rows="4"
        :disabled="isPending || isSuccess"
      />
      <div class="character-count">{{ message.length }}/1000</div>
      <BaseButton type="submit" :disabled="isPending || isSuccess">
        {{ isPending ? "Sending..." : "Send Request" }}
      </BaseButton>
      <p v-if="isError" class="error-message">{{ error?.message || "Unable to send request." }}</p>
    </form>
  </BaseCard>
</template>

<style scoped>
.request-card { display: grid; gap: 18px; }
.request-header { display: flex; align-items: center; gap: 13px; }
.request-icon { display: grid; width: 45px; height: 45px; flex: none; place-items: center; border-radius: 12px; background: #f2eeff; color: var(--purple); }
.request-header h3 { margin: 0 0 5px; color: var(--text); font-size: 17px; }
.request-header p { margin: 0; color: var(--muted); font-size: 13px; }
.request-card form { display: grid; gap: 10px; }
.request-card label { color: var(--text); font-size: 13px; font-weight: 700; }
.request-card label span { color: var(--muted); font-weight: 400; }
.request-card textarea { box-sizing: border-box; width: 100%; padding: 13px; border: 1px solid var(--line); border-radius: 10px; outline: none; resize: vertical; color: var(--text); font: inherit; }
.request-card textarea:focus { border-color: var(--purple); box-shadow: 0 0 0 3px #7246db1c; }
.character-count { color: var(--muted); font-size: 11px; text-align: right; }
.request-card :deep(button[type="submit"]) { width: 100%; margin-top: 5px; }
.error-message { margin: 0; font-size: 13px; color: var(--danger); }
</style>
