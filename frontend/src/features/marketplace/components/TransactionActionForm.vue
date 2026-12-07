<script setup lang="ts">
import { computed, onMounted, ref, useTemplateRef } from 'vue'
import BaseButton from '@/components/ui/BaseButton.vue'
import { parseCampusMeeting } from '../utils/marketplaceTransactionMessages'
import { useCampusLocations } from '../composables/useMarketplace'
import type { MarketplaceTransaction, TransactionAction, TransactionActionPayload } from '../types/marketplaceTransactions'

const props = defineProps<{ transaction: MarketplaceTransaction; action: TransactionAction; saving: boolean; error: string }>()
const emit = defineEmits<{ back: []; submit: [payload: TransactionActionPayload] }>()
const { data: locations, isError: locationError, isPending: loadingLocations, refetch } =
  useCampusLocations(() => props.action === 'accept')
const locationId = ref(0)
const meeting = ref('')
const phone = ref('')
const note = ref('')
const validation = ref('')
const form = useTemplateRef<HTMLFormElement>('form')

onMounted(() => {
  form.value?.querySelector<HTMLElement>(props.action === 'accept' ? 'input[type="datetime-local"]' : 'button')?.focus()
})

const explanation = computed(() => {
  switch (props.action) {
    case 'confirm':
      return props.transaction.intent === 'matched_offer'
        ? 'Confirm the listing terms so the provider can schedule a meeting.'
        : 'Confirm the reviewed listing details so the provider can schedule a meeting.'
    case 'accept':
      return props.transaction.source_listing
        ? 'Scheduling reserves both listings and closes competing requests.'
        : 'Scheduling reserves this item. Other Browse requests stay in the waiting queue.'
    case 'cancel':
      return props.transaction.status === 'accepted' && props.transaction.source_listing
        ? 'Cancel the meeting and release both listings reserved by this transaction. Eligible listings will reopen.'
        : 'Cancel this transaction. It will remain in your request history.'
    case 'release':
      return 'Release this reservation and make the item available for the next eligible request.'
    case 'complete':
      return 'Record that the handover is complete. CampusBridge records your confirmation.'
    case 'reject':
      return 'Decline this transaction. It will remain in both participants’ histories.'
  }
})

function submit() {
  if (props.saving) return
  const revision = { expected_state_version: props.transaction.state_version }
  if (props.action === 'accept') {
    const date = parseCampusMeeting(meeting.value)
    if (!Number.isFinite(date.getTime()) || date.getTime() <= Date.now()) {
      validation.value = 'Choose a future meeting date and time.'
      return
    }
    emit('submit', {
      ...revision, meeting_at: date.toISOString(), campus_location_id: locationId.value,
      seller_phone: phone.value.trim(), seller_message: note.value.trim(),
    })
  } else if (props.action === 'confirm' && props.transaction.source_listing) {
    emit('submit', {
      ...revision,
      source_terms_version: props.transaction.source_listing.terms_version,
      target_terms_version: props.transaction.target_listing.terms_version,
    })
  } else {
    emit('submit', revision)
  }
}
</script>

<template>
  <form ref="form" class="transaction-dialog" @submit.prevent="submit">
    <p>{{ explanation }}</p>
    <template v-if="action === 'accept'">
      <label class="transaction-field">
        <span>Campus meeting location</span>
        <select v-model.number="locationId" required :disabled="saving || loadingLocations">
          <option :value="0" disabled>Choose a location</option>
          <option v-for="location in (locations?.data ?? []).filter((entry) => entry.is_active)" :key="location.id" :value="location.id">
            {{ location.display_name || location.name }}
          </option>
        </select>
      </label>
      <p v-if="loadingLocations" role="status">Loading campus locations…</p>
      <div v-else-if="locationError" role="alert">
        Couldn’t load campus locations.
        <BaseButton variant="outline" size="sm" @click="refetch()">Retry</BaseButton>
      </div>
      <label class="transaction-field">
        <span>Meeting date and time (Yangon time)</span>
        <input v-model="meeting" type="datetime-local" required :disabled="saving" @change="validation = ''" />
      </label>
      <label class="transaction-field">
        <span>Your phone number</span>
        <input v-model="phone" type="tel" maxlength="30" required :disabled="saving" />
      </label>
      <label class="transaction-field">
        <span>Meeting note (optional)</span>
        <textarea v-model="note" rows="2" maxlength="2000" :disabled="saving" />
      </label>
    </template>
    <p v-if="error || validation" class="transaction-error" role="alert">{{ error || validation }}</p>
    <div class="transaction-buttons">
      <BaseButton variant="outline" :disabled="saving" @click="emit('back')">Back</BaseButton>
      <BaseButton
        type="submit"
        :variant="action === 'cancel' || action === 'reject' ? 'danger' : 'primary'"
        :disabled="saving || (action === 'accept' && !locationId)"
      >{{ saving ? 'Saving…' : action === 'accept' ? 'Confirm schedule' : 'Confirm action' }}</BaseButton>
    </div>
  </form>
</template>

<style scoped src="../styles/transactionDialog.css"></style>
