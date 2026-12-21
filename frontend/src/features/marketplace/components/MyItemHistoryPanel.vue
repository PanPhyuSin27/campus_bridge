<script setup lang="ts">
import { computed, watch } from "vue";
import { useRoute, useRouter } from "vue-router";
import BaseButton from "@/components/ui/BaseButton.vue";
import MarketplaceListingHistory from "./MarketplaceListingHistory.vue";
import { useOwnedItemsForHistory } from "../composables/useMarketplace";
import type { MarketplaceListing } from "../types/marketplace";
import { requestLinkId } from "../utils/marketplaceTransactionMessages";
import { redirectToNotFound } from "@/router/notFoundHandling";

const props = defineProps<{ kind: "requests" | "offers" }>();
const views = {
  requests: [
    { direction: "incoming", label: "Received", accessibleLabel: "Received Requests", mode: "incoming-requests", description: "Requests from other students for your items." },
  ],
  offers: [
    { direction: "sent", label: "Sent", accessibleLabel: "Sent Offers", mode: "sent-offers", description: "Offers you sent for other students’ Needed items." },
    { direction: "received", label: "Received", accessibleLabel: "Received Offers", mode: "received-offers", description: "Offers from other students for your Needed items." },
  ],
} as const;
type HistoryView = (typeof views)[keyof typeof views][number];

const route = useRoute();
const router = useRouter();
const directionOptions = computed(() => views[props.kind]);
const selectedDirection = computed(() => directionOptions.value.find(({ direction }) => direction === route.query.direction));
const view = computed(() => selectedDirection.value ?? directionOptions.value[0]);
const hasItemScope = computed(() => route.query.item !== undefined);
const itemId = computed(() => requestLinkId(route.query.item));
const catalog = useOwnedItemsForHistory();

function isEligible(listing: MarketplaceListing, mode: HistoryView["mode"]) {
  const wanted = listing.listing_type === "wanted";
  if (mode === "received-offers") return wanted;

  return !wanted || (mode === "incoming-requests" && listing.has_legacy_requests === true);
}

const allOwnedItems = computed(() => catalog.data.value ?? []);
const ownedItem = computed(() => allOwnedItems.value.find((item) => item.id === itemId.value));
const eligibleItems = computed(() => allOwnedItems.value.filter((item) => isEligible(item, view.value.mode)));
const selectedItem = computed(() => eligibleItems.value.find((item) => item.id === itemId.value));
const missingOwnedItem = computed(() => {
  if (!hasItemScope.value) return false;
  if (itemId.value === null) return true;
  return catalog.isSuccess.value && !catalog.isFetching.value && !ownedItem.value;
});

// Only a successfully loaded catalog proves an owned item does not exist.
// Catalog 401/403/network errors keep their retryable scope-error state.
watch(
  missingOwnedItem,
  (missing) => {
    if (missing) redirectToNotFound(router);
  },
  { immediate: true },
);

const itemUnavailable = computed(() => hasItemScope.value && !selectedItem.value && ownedItem.value !== undefined);
const scopeState = computed(() => {
  if (props.kind === "offers" && route.query.direction !== undefined && !selectedDirection.value) return "error";
  if (!hasItemScope.value || selectedItem.value) return "ready";
  if (missingOwnedItem.value) return "loading";
  return catalog.isError.value || itemUnavailable.value ? "error" : "loading";
});
function changeScope(next: HistoryView["direction"], item: number | null) {
  const { request, transaction, direction, page, ...query } = route.query;
  void router.push({
    query: { ...query, direction: props.kind === "offers" ? next : undefined, item: item === null ? undefined : String(item) },
    hash: route.hash,
  });
}

function changeDirection(next: HistoryView) {
  if (next === selectedDirection.value || (route.query.direction === undefined && next === view.value)) return;

  const item = selectedItem.value;
  changeScope(next.direction, item && isEligible(item, next.mode) ? item.id : null);
}
</script>

<template>
  <MarketplaceListingHistory
    :listing-id="selectedItem?.id ?? null"
    :mode="view.mode"
    :scope-state="scopeState"
    :context-description="view.description"
    embedded
    @retry-scope="catalog.refetch()"
  >
    <template v-if="kind === 'offers'" #navigation>
      <div class="history-directions" role="group" aria-label="Offer direction">
        <BaseButton
          v-for="option in directionOptions"
          :key="option.direction"
          :variant="option === view ? 'primary' : 'ghost'"
          :aria-pressed="option === view"
          :aria-label="option.accessibleLabel"
          :data-direction="option.direction"
          @click="changeDirection(option)"
        >
          {{ option.label }}
        </BaseButton>
      </div>
    </template>
  </MarketplaceListingHistory>
</template>

<style scoped>
.history-directions {
  display: inline-flex;
  justify-self: start;
  max-width: 100%;
  gap: 3px;
  padding: 2px;
  border: 1px solid #e6e2f1;
  border-radius: 11px;
  background: #f2eeff;
}

.history-directions button {
  min-height: 34px;
  padding: 5px 12px;
  border-radius: 8px;
  font-size: 13px;
  white-space: normal;
}

.history-directions button[aria-pressed="false"]:hover {
  background: #e9e0fd;
}
</style>
