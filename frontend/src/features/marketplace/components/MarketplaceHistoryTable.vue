<script setup lang="ts">
import { computed } from "vue";
import { RouterLink } from "vue-router";
import MarketplaceHistoryStatus from "./MarketplaceHistoryStatus.vue";
import type { MarketplaceHistoryRow } from "../types/marketplace";
import type { TransactionBox } from "../types/marketplaceTransactions";
import { formatTransactionDate, historyStatus, needsListingReview, transactionIntentLabels } from "../utils/marketplaceTransactionMessages";

const props = defineProps<{
  rows: MarketplaceHistoryRow[];
  box: TransactionBox;
  browseRowPrefix: string;
}>();

defineSlots<{ actions(props: { request: MarketplaceHistoryRow }): unknown }>();

const columns = ["ID", "Listing", "Student", "Message", "Type", "Price", "Status", "Date", "Actions"];
const listingTypes = { sale: "Sale", donation: "Donation", wanted: "Wanted" };
const priceFormat = new Intl.NumberFormat("en-US", { maximumFractionDigits: 2 });
const tableRows = computed(() => props.rows.map((request) => ({
  request,
  listing: supplyListing(request),
  student: studentName(request),
})));

function supplyListing(request: MarketplaceHistoryRow) {
  if (request.intent === "browse_request") return request.listing;
  return request.intent === "matched_offer" ? request.source_listing : request.target_listing;
}

function studentName(request: MarketplaceHistoryRow) {
  if (request.intent === "browse_request") {
    return props.box === "incoming" ? request.requester?.name : request.listing?.user?.name;
  }
  return (props.box === "incoming" ? request.initiator : request.recipient).name;
}

function priceText(listing: ReturnType<typeof supplyListing>): string {
  if (listing?.listing_type === "donation") return "Free";
  if (listing?.listing_type !== "sale" || listing.price === null || String(listing.price).trim() === "") return "—";

  const price = Number(listing.price);
  return Number.isFinite(price) ? `${priceFormat.format(price)} MMK` : "—";
}
</script>

<template>
  <div class="app-table-wrapper requests-table-wrapper">
    <div class="app-table-scroll">
      <table class="app-table requests-table">
        <caption class="sr-only">Marketplace transaction history</caption>
      <colgroup>
        <col class="id-column" />
        <col class="listing-column" />
        <col class="student-column" />
        <col class="message-column" />
        <col class="type-column" />
        <col class="price-column" />
        <col class="status-column" />
        <col class="date-column" />
        <col class="actions-column" />
      </colgroup>
        <thead>
          <tr>
            <th
              v-for="column in columns"
              :key="column"
              scope="col"
              :class="{ 'actions-column': column === 'Actions' }"
            >{{ column }}</th>
          </tr>
        </thead>
        <tbody>
          <tr
            v-for="{ request, listing, student } in tableRows"
            :id="request.intent === 'browse_request' ? `${browseRowPrefix}-${request.id}` : `transaction-${request.id}`"
            :key="request.id"
            :class="{ 'review-row': needsListingReview(request, box) }"
          >
        <td><span class="id-badge">{{ request.id }}</span></td>
        <td>
          <RouterLink v-if="listing" :to="`/marketplace/${listing.id}`" class="listing-title-link">{{ listing.title }}</RouterLink>
          <span v-else>—</span>
          <span class="request-origin">{{ transactionIntentLabels[request.intent] }}</span>
        </td>
        <td><span class="student-name">{{ student || "—" }}</span></td>
        <td class="message-cell">{{ request.message || "—" }}</td>
        <td>
          <span v-if="listing" class="listing-type-badge" :data-type="listing.listing_type">{{ listingTypes[listing.listing_type] }}</span>
          <span v-else>—</span>
        </td>
        <td class="price-cell">{{ priceText(listing) }}</td>
        <td><MarketplaceHistoryStatus :status="historyStatus(request)" /></td>
        <td class="date-cell"><time v-if="request.created_at" :datetime="request.created_at">{{ formatTransactionDate(request.created_at) }}</time><span v-else>—</span></td>
        <td class="actions-column"><slot name="actions" :request="request" /></td>
          </tr>
        </tbody>
      </table>
    </div>
  </div>
</template>

<style scoped>
.requests-table-wrapper {
  min-width: 1110px;
}

.requests-table-wrapper :deep(.app-table-scroll) {
  overflow: visible;
}

.requests-table {
  width: 100%;
  min-width: 1110px;
  table-layout: fixed;
  border-collapse: collapse;
}

.requests-table .actions-column,
.requests-table td.actions-column {
  text-align: center;
  vertical-align: middle;
}

.id-column { width: 5%; }
.listing-column { width: 13%; }
.student-column { width: 9%; }
.message-column { width: 10%; }
.type-column { width: 8%; }
.price-column { width: 8%; }
.status-column { width: 13%; }
.date-column { width: 10%; }
.actions-column { width: 24%; }

.requests-table :deep(thead) {
  background: #f8f6ff;
}

.requests-table :deep(th),
td {
  padding: 14px 12px;
  border-bottom: 1px solid #eeebf5;
  color: #44445a;
  font-size: 13px;
  text-align: start;
  vertical-align: middle;
  overflow-wrap: anywhere;
}

.requests-table :deep(th) {
  color: #172244;
  font-weight: 750;
}

td {
  height: 92px;
}

tbody tr:last-child td {
  border-bottom: 0;
}

tbody tr:hover {
  background: #fcfbff;
}

.id-badge,
.listing-type-badge {
  display: inline-block;
  padding: 4px 7px;
  border: 1px solid #e2d5ff;
  border-radius: 7px;
  background: #f4efff;
  color: #5832a9;
  font-size: 12px;
  font-weight: 750;
  white-space: nowrap;
}

.id-badge,
.price-cell {
  font-variant-numeric: tabular-nums;
}

tbody tr.review-row,
tbody tr.review-row:hover {
  background: #fffbeb;
}

tbody tr.review-row > td {
  background: #fffbeb;
}

tbody tr.review-row:hover > td {
  background: #fef3c7;
}

.listing-type-badge[data-type="donation"] {
  border-color: #bfe8d7;
  background: #eef9f4;
  color: #19624a;
}

.listing-title-link,
.student-name {
  color: #172244;
  font-weight: 750;
}

.listing-title-link:hover {
  color: #6427d4;
}

.request-origin {
  display: block;
  margin-top: 4px;
  color: #625b7c;
  font-size: 12px;
}

.message-cell {
  white-space: pre-wrap;
}

.date-cell {
  color: #625b7c;
}
</style>
