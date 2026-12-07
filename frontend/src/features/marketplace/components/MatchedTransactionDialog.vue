<script setup lang="ts">
import BaseButton from '@/components/ui/BaseButton.vue'
import BaseModal from '@/components/ui/BaseModal.vue'
import TransactionListingSummary from './TransactionListingSummary.vue'
import type { MarketplaceMatchDetails } from '../types/marketplaceMatches'
import type { MatchedIntent } from '../types/marketplaceTransactions'

defineProps<{
  intent: MatchedIntent
  pair: { source: MarketplaceMatchDetails; target: MarketplaceMatchDetails } | null
  loading: boolean
  saving: boolean
  uncertain: boolean
  error: string
  reviewAgain: boolean
}>()
const message = defineModel<string>('message', { required: true })
defineEmits<{ close: []; submit: []; reload: [] }>()
</script>

<template>
  <BaseModal
    :model-value="true"
    :title="intent === 'matched_request' ? 'Request Item' : 'Offer Item'"
    :dismissible="!saving"
    manage-focus
    @close="$emit('close')"
  >
    <form class="transaction-dialog" @submit.prevent="$emit('submit')">
      <p v-if="loading" role="status">Loading current listing details…</p>
      <template v-if="pair">
        <p v-if="intent === 'matched_request'">
          Request this item from <strong>{{ pair.target.user.name || 'another student' }}</strong> using your Wanted listing.
        </p>
        <p v-else>
          Offer your item to <strong>{{ pair.target.user.name || 'another student' }}</strong>. They can confirm the offer before you schedule a meeting.
        </p>

        <TransactionListingSummary :listing="pair.source" label="My source listing" :image="pair.source.images[0]?.url" show-image />
        <TransactionListingSummary :listing="pair.target" label="Recommended listing" :image="pair.target.images[0]?.url" show-image />

        <label class="transaction-field">
          <span>Message (optional)</span>
          <textarea v-model="message" rows="3" maxlength="1000" :disabled="saving || uncertain" />
        </label>
      </template>

      <p v-if="error" class="transaction-error" role="alert">{{ error }}</p>
      <div class="transaction-buttons">
        <BaseButton variant="outline" :disabled="saving" @click="$emit('close')">{{ uncertain ? 'Close' : 'Cancel' }}</BaseButton>
        <BaseButton v-if="reviewAgain" :disabled="loading" @click="$emit('reload')">Review latest listings</BaseButton>
        <BaseButton v-else-if="pair" type="submit" :disabled="loading || saving">
          {{ saving ? 'Sending…' : uncertain ? 'Retry same submission' : intent === 'matched_request' ? 'Confirm request' : 'Confirm offer' }}
        </BaseButton>
      </div>
    </form>
  </BaseModal>
</template>

<style scoped src="../styles/transactionDialog.css"></style>
