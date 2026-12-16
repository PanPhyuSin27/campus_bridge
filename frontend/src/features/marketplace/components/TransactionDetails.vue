<script setup lang="ts">
import { computed } from "vue";
import TransactionListingSummary from "./TransactionListingSummary.vue";
import type { MarketplaceTransaction } from "../types/marketplaceTransactions";
import { formatTransactionDate } from "../utils/marketplaceTransactionMessages";

const props = defineProps<{ transaction: MarketplaceTransaction }>();
const emit = defineEmits<{
  viewListing: [listingId: number]
}>();

const reasonLabels: Record<string, string> = {
  listing_changed: "A participant changed the listing terms.",
  listing_allocated: "Another transaction reserved one of the listings.",
  listing_withdrawn: "A participant withdrew a listing.",
  participant_unavailable: "A participant is unavailable.",
  recipient_declined: "The recipient declined this transaction.",
};

const reason = computed(() => reasonLabels[props.transaction.reason ?? ""]);
const meeting = computed(() => {
  const { schedule, status } = props.transaction;
  return status === "accepted" || status === "completed" ? schedule : null;
});
</script>

<template>
  <div class="transaction-details">
    <div class="transaction-pair">
      <TransactionListingSummary
        v-if="transaction.source_listing"
        :listing="transaction.source_listing"
        :listing-id="transaction.source_listing.id"
        :label="transaction.viewer_side === 'outgoing' ? 'My source listing' : 'Their source listing'"
        @view-listing="emit('viewListing', $event)"
      />
      <TransactionListingSummary
        :listing="transaction.target_listing"
        :listing-id="transaction.target_listing.id"
        :label="transaction.viewer_side === 'incoming' ? 'My listing' : 'Their listing'"
        @view-listing="emit('viewListing', $event)"
      />
    </div>
    <p v-if="transaction.message"><strong>Message</strong> {{ transaction.message }}</p>
    <p v-if="reason">{{ reason }}</p>
    <dl v-if="meeting" class="transaction-schedule">
      <template v-if="meeting.meeting_at">
        <dt>Meeting</dt>
        <dd>{{ formatTransactionDate(meeting.meeting_at) }}</dd>
      </template>
      <template v-if="meeting.campus_location">
        <dt>Location</dt>
        <dd>{{ meeting.campus_location.name }}</dd>
      </template>
      <template v-if="transaction.status === 'accepted' && meeting.seller_phone">
        <dt>Provider phone</dt>
        <dd>{{ meeting.seller_phone }}</dd>
      </template>
      <template v-if="transaction.status === 'accepted' && meeting.seller_message">
        <dt>Meeting note</dt>
        <dd>{{ meeting.seller_message }}</dd>
      </template>
      <template v-if="transaction.completed_at">
        <dt>Completion recorded</dt>
        <dd>{{ formatTransactionDate(transaction.completed_at) }}</dd>
      </template>
    </dl>
  </div>
</template>

<style scoped>
.transaction-details { display: grid; gap: 10px; min-width: 0; }
.transaction-details p { margin: 0; overflow-wrap: anywhere; white-space: pre-wrap; }
.transaction-pair { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(205px, 100%), 1fr)); gap: 8px; }
.transaction-schedule { display: grid; grid-template-columns: auto minmax(0, 1fr); gap: 5px 12px; margin: 0; }
.transaction-schedule dt { color: var(--muted); }
.transaction-schedule dd { margin: 0; overflow-wrap: anywhere; white-space: pre-wrap; }
</style>
