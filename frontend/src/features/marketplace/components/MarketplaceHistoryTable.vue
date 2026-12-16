<script setup lang="ts">
import { computed } from "vue";
import BaseTable from "@/components/ui/BaseTable.vue";
import MarketplaceHistoryStatus from "./MarketplaceHistoryStatus.vue";
import type { MarketplaceHistoryRow, PaginationMeta } from "../types/marketplace";
import type { TransactionBox } from "../types/marketplaceTransactions";
import { formatTransactionDate, historyStatus, needsListingReview, transactionIntentLabels } from "../utils/marketplaceTransactionMessages";

const props = defineProps<{
  rows: MarketplaceHistoryRow[];
  pagination: Pick<PaginationMeta, "current_page" | "per_page"> | undefined;
  box: TransactionBox;
  browseRowPrefix: string;
  showRelatedListing?: boolean;
}>();

const emit = defineEmits<{
  viewListing: [listingId: number]
}>();

defineSlots<{ actions(props: { request: MarketplaceHistoryRow }): unknown }>();

const columns = ["No.", "Listing", "Student", "Message", "Type", "Price", "Status", "Date", "Actions"];
const columnClasses = ["number-column"] as const;
const listingTypes = { sale: "Sale", donation: "Donation", wanted: "Wanted" };
const priceFormat = new Intl.NumberFormat("en-US", { maximumFractionDigits: 2 });
const rowOffset = computed(() => {
  const { pagination } = props;
  return pagination ? (pagination.current_page - 1) * pagination.per_page : 0;
});
const tableRows = computed(() => props.rows.map((request) => {
  const browse = request.intent === "browse_request";
  const target = browse ? request.listing : request.target_listing;
  const source = browse ? null : request.source_listing;
  const listing = request.intent === "matched_offer" ? source : target;
  const related = props.showRelatedListing && !browse
    ? (request.intent === "matched_offer" ? target : source)
    : null;
  const student = browse
    ? (props.box === "incoming" ? request.requester?.name : request.listing?.user?.name)
    : (props.box === "incoming" ? request.initiator.name : request.recipient.name);

  return { request, listing, related, student };
}));

function priceText(listing: (typeof tableRows.value)[number]["listing"]): string {
  if (listing?.listing_type === "donation") return "Free";
  if (listing?.listing_type !== "sale" || listing.price === null || String(listing.price).trim() === "") return "—";

  const price = Number(listing.price);
  return Number.isFinite(price) ? `${priceFormat.format(price)} MMK` : "—";
}
</script>

<template>
  <div class="app-table-wrapper">
    <BaseTable
      class="app-table requests-table"
      :columns="columns"
      :column-classes="columnClasses"
      caption="Marketplace transaction history"
    >
        <template #colgroup>
          <colgroup>
            <col style="width: 4%" />
            <col style="width: 12%" />
            <col style="width: 10%" />
            <col style="width: 14%" />
            <col style="width: 7%" />
            <col style="width: 9%" />
            <col style="width: 8%" />
            <col style="width: 16%" />
            <col style="width: 20%" />
          </colgroup>
        </template>
        <tbody>
          <tr
            v-for="({ request, listing, related, student }, index) in tableRows"
            :id="request.intent === 'browse_request' ? `${browseRowPrefix}-${request.id}` : `transaction-${request.id}`"
            :key="request.intent + ':' + request.id"
            :class="{ 'review-row': needsListingReview(request, box) }"
          >
            <td class="number-cell">{{ rowOffset + index + 1 }}</td>
            <td>
              <button
                v-if="listing"
                type="button"
                class="listing-title-link"
                @click="emit('viewListing', listing.id)"
              >{{ listing.title }}</button>
              <span v-else>—</span>
              <span class="request-origin">{{ transactionIntentLabels[request.intent] }}</span>
              <span v-if="related && related.id !== listing?.id" class="request-origin">
                {{ request.intent === "matched_offer" && box === "incoming" ? "My Item" : "Matched Item" }} ·
                <button
                  type="button"
                  class="listing-title-link"
                  @click="emit('viewListing', related.id)"
                >{{ related.title }}</button>
              </span>
            </td>
            <td><span class="student-name">{{ student || "—" }}</span></td>
            <td class="message-cell">{{ request.message || "—" }}</td>
            <td>
              <span v-if="listing" class="listing-type-badge" :data-type="listing.listing_type">{{ listingTypes[listing.listing_type] }}</span>
              <span v-else>—</span>
            </td>
            <td class="price-cell">{{ priceText(listing) }}</td>
            <td class="status-cell"><MarketplaceHistoryStatus :status="historyStatus(request)" /></td>
            <td class="date-cell"><time v-if="request.created_at" :datetime="request.created_at">{{ formatTransactionDate(request.created_at) }}</time><span v-else>—</span></td>
            <td class="actions-column"><slot name="actions" :request="request" /></td>
          </tr>
        </tbody>
    </BaseTable>
  </div>
</template>

<style scoped>
.requests-table {
  min-width: 1110px;
  table-layout: fixed;
}

.requests-table :deep(th:last-child),
.requests-table :deep(td.actions-column) {
  text-align: left;
  vertical-align: middle;
}

.requests-table :deep(td) {
  overflow-wrap: anywhere;
}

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

.price-cell {
  font-variant-numeric: tabular-nums;
}

.requests-table :deep(tbody tr.review-row),
.requests-table :deep(tbody tr.review-row:hover) {
  background: #fffbeb;
}

.requests-table :deep(tbody tr.review-row > td) {
  background: #fffbeb;
}

.requests-table :deep(tbody tr.review-row:hover > td) {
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

.listing-title-link {
  padding: 0;
  border: 0;
  background: transparent;
  font: inherit;
  text-align: left;
  text-decoration: underline;
  text-underline-offset: 2px;
  cursor: pointer;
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

.status-cell,
.price-cell,
.date-cell {
  white-space: nowrap;
}

.date-cell {
  color: #625b7c;
}
</style>
