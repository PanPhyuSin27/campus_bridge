<script setup lang="ts">
import "../styles/listingGrid.css";
import { computed, ref, watch } from "vue";
import { ChevronDown, Pencil, Plus, Search, Store, Trash2 } from "@lucide/vue";
import { useRouter } from "vue-router";
import { useToast } from "@/composables/useToast";
import { requestConfirmation } from "@/composables/useConfirmationDialog";
import { authSession } from "@/modules/auth/authToken";

import PageHero from "@/components/layout/PageHero.vue";
import BaseButton from "@/components/ui/BaseButton.vue";
import BaseCard from "@/components/ui/BaseCard.vue";
import BaseEmptyState from "@/components/ui/BaseEmptyState.vue";
import BaseModal from "@/components/ui/BaseModal.vue";
import BasePagination from "@/components/ui/BasePagination.vue";
import { ITEMS_PER_PAGE } from "@/constants/pagination";

import ListingCard from "../components/ListingCard.vue";
import ListingDetailsModal from "../components/ListingDetailsModal.vue";
import CreateListingView from "./CreateListingView.vue";
import EditListingPage from "./EditListingPage.vue";

import { useDeleteListing, useMyListings } from "../composables/useMarketplace";

import type { MarketplaceListing } from "../types/marketplace";
import { listingManagementRestriction, transactionError } from "../utils/marketplaceTransactionMessages";

const router = useRouter();
const toast = useToast();

const searchQuery = ref("");
const selectedCategory = ref("");
const selectedType = ref("");
const page = ref(1);

const listingFilters = computed(() => ({
  page: page.value,
  search: searchQuery.value.trim(),
  category_id: selectedCategory.value || undefined,
  listing_type: selectedType.value || undefined,
}));

const { data, isLoading, isFetching, isError, error, refetch } =
  useMyListings(listingFilters);

const deleteListingMutation = useDeleteListing();

const isCreateModalOpen = ref(false);
const isEditModalOpen = ref(false);
const isDetailsModalOpen = ref(false);

const editingListingId = ref<number | null>(null);
const selectedListing = ref<MarketplaceListing | null>(null);

watch(
  authSession,
  () => {
    isCreateModalOpen.value = false;
    isEditModalOpen.value = false;
    isDetailsModalOpen.value = false;
    editingListingId.value = null;
    selectedListing.value = null;
    clearFilters();
    deleteListingMutation.reset();
  },
  { flush: "sync" },
);

const listings = computed(() => (data.value?.data ?? []).filter((listing) => listing.status !== "closed"));
const totalListings = computed(() => data.value?.meta.total ?? listings.value.length);
const currentPage = computed(() => data.value?.meta.current_page ?? page.value);
const lastPage = computed(() => data.value?.meta.last_page ?? 1);

const categories = computed(() => {
  const uniqueCategories = new Map<number, string>();

  for (const listing of listings.value) {
    if (listing.category) {
      uniqueCategories.set(listing.category.id, listing.category.name);
    }
  }

  return [...uniqueCategories].map(([id, name]) => ({
    id,
    name,
  }));
});

const hasActiveFilters = computed(() =>
  Boolean(
    searchQuery.value.trim() ||
    selectedCategory.value ||
    selectedType.value,
  ),
);

const filteredListings = computed(() => listings.value.filter((listing) => listing.status !== "closed"));

function clearFilters() {
  searchQuery.value = "";
  selectedCategory.value = "";
  selectedType.value = "";
}

watch([searchQuery, selectedCategory, selectedType], () => {
  page.value = 1;
});

watch(() => data.value?.meta.last_page, (last) => {
  if (typeof last === "number" && page.value > last) page.value = last;
});

function handleListingCreated() {
  isCreateModalOpen.value = false;
  void refetch();
}

function editListing(listing: MarketplaceListing) {
  if (listingManagementRestriction(listing.status)) return;

  editingListingId.value = listing.id;
  isEditModalOpen.value = true;
}

function closeEditModal() {
  isEditModalOpen.value = false;
}

function handleListingUpdated() {
  closeEditModal();
  void refetch();
}

function viewListingDetails(listing: MarketplaceListing) {
  selectedListing.value = listing;
  isDetailsModalOpen.value = true;
}

function closeListingViewMenu(event: MouseEvent) {
  (event.currentTarget as HTMLElement)
    .closest<HTMLElement>(".listing-view-menu")
    ?.hidePopover();
}

function showListingDetailsFromMenu(
  event: MouseEvent,
  listing: MarketplaceListing,
) {
  closeListingViewMenu(event);
  viewListingDetails(listing);
}

function showListingRequestsFromMenu(
  event: MouseEvent,
  listing: MarketplaceListing,
) {
  closeListingViewMenu(event);
  viewRequests(listing);
}

function viewRequests(listing: MarketplaceListing) {
  void router.push({
    name: "seller-requests",
    params: { id: listing.id },
  });
}

function showListingOffersFromMenu(
  event: MouseEvent,
  listing: MarketplaceListing,
) {
  closeListingViewMenu(event);
  void router.push({
    name: "seller-requests",
    params: { id: listing.id },
    query: {
      view:
        listing.listing_type === "wanted"
          ? "received-offers"
          : "sent-offers",
    },
  });
}

async function deleteListing(listing: MarketplaceListing) {
  if (listingManagementRestriction(listing.status) || deleteListingMutation.isPending.value) return;

  const session = authSession.value.version;

  const confirmed = await requestConfirmation({
    title: "Close listing",
    message: `Close "${listing.title}"? Existing request history will be kept.`,
    confirmLabel: "Close listing",
  });

  if (!confirmed || deleteListingMutation.isPending.value || session !== authSession.value.version) return;

  deleteListingMutation.mutate(listing.id, {
    onSuccess: () => {
      if (session !== authSession.value.version) return;
      toast.success("Marketplace listing closed.");
    },
    onError: (mutationError) => {
      if (session !== authSession.value.version) return;
      const feedback = transactionError(mutationError, false, undefined, "Unable to close the listing. Please try again.");
      toast.error(feedback.text);
      if (feedback.refresh) void refetch();
    },
  });
}
</script>

<template>
  <main class="seller-page">
    <PageHero
      title="Manage Listings"
      title-id="seller-requests-title"
      description="Track each post, check its status, and manage interest from other students."
      :icon="Store"
    />

    <BaseCard
      as="section"
      padded
      class="seller-panel"
      aria-label="Your marketplace listings"
    >
      <div
        class="listings-toolbar"
        role="search"
        aria-label="Search your listings"
      >
        <span class="listing-count">
          <strong>{{ totalListings }}</strong>
          {{ totalListings === 1 ? "listing" : "listings" }}
        </span>

        <label class="listing-search">
          <Search :size="17" aria-hidden="true" />
          <span class="sr-only">Search your listings</span>
          <input
            v-model="searchQuery"
            type="search"
            placeholder="Search listings..."
          />
        </label>

        <div class="listings-toolbar-actions">
          <div class="listing-filters">
            <label>
              <span class="sr-only">Listing category</span>
              <select v-model="selectedCategory">
                <option value="">All Categories</option>
                <option
                  v-for="category in categories"
                  :key="category.id"
                  :value="String(category.id)"
                >
                  {{ category.name }}
                </option>
              </select>
            </label>

            <label>
              <span class="sr-only">Listing type</span>
              <select v-model="selectedType">
                <option value="">All Types</option>
                <option value="sale">For Sale</option>
                <option value="donation">Donation</option>
                <option value="wanted">Wanted</option>
              </select>
            </label>

            <BaseButton
              v-if="hasActiveFilters"
              type="button"
              variant="outline"
              size="sm"
              @click="clearFilters"
            >
              Clear Filters
            </BaseButton>
          </div>

          <BaseButton
            type="button"
            class="create-listing-button"
            @click="isCreateModalOpen = true"
          >
            <Plus :size="17" aria-hidden="true" />
            Create Listing
          </BaseButton>
        </div>
      </div>

      <BaseEmptyState
        v-if="isLoading"
        title="Loading your listings..."
        description="Your marketplace listings will appear here."
      >
        <template #icon>
          <Store :size="34" />
        </template>
      </BaseEmptyState>

      <BaseEmptyState
        v-else-if="isError"
        title="Your listings could not be loaded"
        :description="error?.message || 'Please try again in a moment.'"
      >
        <template #icon>
          <Store :size="34" />
        </template>

        <template #action>
          <BaseButton size="sm" @click="refetch()"> Try Again </BaseButton>
        </template>
      </BaseEmptyState>

      <BaseEmptyState
        v-else-if="!filteredListings.length && !hasActiveFilters"
        title="No listings yet"
        description="Create a marketplace listing to receive requests from other students."
      >
        <template #icon>
          <Store :size="34" />
        </template>

        <template #action>
          <BaseButton type="button" @click="isCreateModalOpen = true">
            <Plus :size="17" aria-hidden="true" />
            Create Listing
          </BaseButton>
        </template>
      </BaseEmptyState>

      <BaseEmptyState
        v-else-if="!filteredListings.length"
        title="No matching listings"
        description="Try changing your search or filters, or clear them to see all your listings."
      >
        <template #icon>
          <Search :size="34" />
        </template>

        <template #action>
          <BaseButton
            type="button"
            variant="outline"
            @click="clearFilters"
          >
            Clear Filters
          </BaseButton>
        </template>
      </BaseEmptyState>

      <div v-else class="listing-grid marketplace-card-grid">
        <ListingCard
          v-for="listing in filteredListings"
          :key="listing.id"
          :listing="listing"
          :show-save="false"
          badge-mode="status"
        >
          <template #primary-action>
            <div class="listing-view-dropdown">
              <button
                type="button"
                class="listing-view-trigger"
                :aria-label="'View options for ' + listing.title"
                :popovertarget="`listing-view-menu-${listing.id}`"
              >
                View
                <ChevronDown :size="15" aria-hidden="true" />
              </button>

              <div :id="`listing-view-menu-${listing.id}`" class="listing-view-menu" popover>
                <button
                  type="button"
                  @click.stop="showListingDetailsFromMenu($event, listing)"
                >
                  View Details
                </button>

                <button
                  v-if="listing.listing_type !== 'wanted' || listing.has_legacy_requests"
                  type="button"
                  @click.stop="showListingRequestsFromMenu($event, listing)"
                >
                  View Requests
                </button>

                <button
                  type="button"
                  @click.stop="showListingOffersFromMenu($event, listing)"
                >
                  View Offers
                </button>
              </div>
            </div>
          </template>

          <template #management-actions="{ listing: cardListing }">
            <!-- Edit Button -->
            <BaseButton
              type="button"
              variant="subtle"
              size="sm"
              class="icon-only-action"
              :aria-label="'Edit ' + cardListing.title"
              :disabled="Boolean(listingManagementRestriction(cardListing.status)) || deleteListingMutation.isPending.value"
              :aria-description="listingManagementRestriction(cardListing.status) || undefined"
              :title="listingManagementRestriction(cardListing.status) || 'Edit ' + cardListing.title"
              @click.stop="editListing(cardListing)"
            >
              <Pencil :size="16" aria-hidden="true" />
            </BaseButton>

            <!-- Delete Button -->
            <BaseButton
              type="button"
              variant="danger"
              size="sm"
              class="icon-only-action"
              :aria-label="'Close ' + cardListing.title"
              :aria-description="listingManagementRestriction(cardListing.status) || undefined"
              :title="listingManagementRestriction(cardListing.status) || 'Close ' + cardListing.title"
              :disabled="deleteListingMutation.isPending.value || Boolean(listingManagementRestriction(cardListing.status))"
              @click.stop="deleteListing(cardListing)"
            >
              <Trash2 :size="16" aria-hidden="true" />
            </BaseButton>
          </template>
        </ListingCard>
      </div>

      <BasePagination
        v-if="!isLoading && !isError && totalListings > 0"
        class="seller-pagination"
        label="My listings pagination"
        :current-page="currentPage"
        :last-page="lastPage"
        :per-page="ITEMS_PER_PAGE"
        :total="totalListings"
        item-label="listings"
        :busy="isFetching"
        @page="page = $event"
      />
    </BaseCard>

    <BaseModal
      v-model="isCreateModalOpen"
      eyebrow="CAMPUS MARKETPLACE"
      title="Create marketplace listing"
      subtitle="Share an item with your campus community."
    >
      <CreateListingView
        embedded
        @close="isCreateModalOpen = false"
        @created="handleListingCreated"
      />
    </BaseModal>

    <BaseModal
      v-model="isEditModalOpen"
      title="Edit marketplace listing"
      subtitle="Update your item information and photos."
    >
      <EditListingPage
        v-if="isEditModalOpen && editingListingId !== null"
        embedded
        :listing-id="editingListingId"
        @close="closeEditModal"
        @updated="handleListingUpdated"
      />
    </BaseModal>

    <ListingDetailsModal
      v-model="isDetailsModalOpen"
      :listing="selectedListing"
    />
  </main>
</template>

<style scoped>
.seller-page {
  display: grid;
  max-width: 1400px;
  gap: 18px;
  margin: 0 auto;
}

.seller-panel {
  display: grid;
  gap: 14px;
}

.seller-panel.base-card--padded {
  padding: 16px;
  border-color: #e7e5ed;
  border-radius: 12px;
  box-shadow: 0 1px 4px rgb(25 20 45 / 5%);
}

.listings-toolbar {
  display: flex;
  width: 100%;
  align-items: center;
  gap: 10px;
}

.listing-search {
  display: flex;
  width: min(205px, 21vw);
  min-width: 145px;
  flex: 0 1 205px;
  min-height: 38px;
  align-items: center;
  gap: 9px;
  padding: 0 12px;
  border: 1px solid #ded7f2;
  border-radius: 8px;
  background: #fff;
  color: var(--muted);
}

.listing-filters {
  display: flex;
  min-width: 0;
  align-items: center;
  gap: 8px;
}

.listings-toolbar-actions {
  display: flex;
  min-width: 0;
  align-items: center;
  justify-content: flex-end;
  gap: 8px;
  margin-left: auto;
}

.listing-filters label {
  min-width: 115px;
  flex: 0 1 145px;
}

.listing-filters select {
  width: 100%;
  min-height: 36px;
  padding: 6px 9px;
  border: 1px solid #dcd8ef;
  border-radius: 8px;
  background: #fff;
  color: var(--text);
  font: inherit;
  font-size: 12px;
}

.listing-search:focus-within {
  border-color: var(--purple);
  box-shadow: 0 0 0 3px #7246db1c;
}

.listing-search input {
  width: 100%;
  min-width: 0;
  border: 0;
  outline: 0;
  background: transparent;
  color: var(--text);
  font: inherit;
  font-size: 13px;
}

.sr-only {
  position: absolute;
  width: 1px;
  height: 1px;
  overflow: hidden;
  clip: rect(0, 0, 0, 0);
  white-space: nowrap;
}

.listing-count {
  display: flex;
  flex: none;
  align-items: baseline;
  gap: 5px;
  color: var(--muted);
  font-size: 13px;
  white-space: nowrap;
}

.listing-count strong {
  color: var(--text);
  font-size: 17px;
}

.create-listing-button {
  flex: none;
}

.listing-view-dropdown {
  flex: none;
}

.listing-view-trigger {
  display: flex;
  min-height: 44px;
  align-items: center;
  gap: 6px;
  padding: 0 11px;
  border: 1px solid var(--line);
  border-radius: 9px;
  background: #fff;
  color: var(--purple);
  cursor: pointer;
  font-size: 12px;
  font-weight: 700;
}

.listing-view-trigger:hover,
.listing-view-dropdown:has(:popover-open) .listing-view-trigger {
  border-color: #c9b8f3;
  background: #f8f5ff;
}

.listing-view-trigger:focus-visible,
.listing-view-menu button:focus-visible {
  outline: 3px solid #a98af0;
  outline-offset: 2px;
}

.listing-view-menu {
  position: fixed;
  inset: auto 12px 12px auto;
  width: max-content;
  max-width: calc(100vw - 24px);
  max-height: calc(100dvh - 24px);
  margin: 0;
  overflow-y: auto;
  gap: 3px;
  padding: 5px;
  border: 1px solid var(--line);
  border-radius: 10px;
  background: #fff;
  box-shadow: 0 10px 28px rgb(26 18 54 / 14%);
}

.listing-view-menu:popover-open {
  display: grid;
}

@supports (position-area: top span-left) {
  .listing-view-menu {
    inset: auto;
    margin-block: 6px;
    position-area: top span-left;
    position-try-fallbacks: flip-block, flip-inline, flip-block flip-inline;
  }
}

.listing-view-menu button {
  min-height: 44px;
  padding: 9px 10px;
  border: 0;
  border-radius: 7px;
  background: transparent;
  color: var(--text);
  cursor: pointer;
  font: inherit;
  font-size: 12px;
  text-align: left;
}

.listing-view-menu button:hover {
  background: #f5f0ff;
  color: var(--purple);
}

.listing-grid :deep(.icon-only-action) {
  width: 44px;
  height: 44px;
  justify-content: center;
  padding: 0;
}

@media (max-width: 900px) {
  .listings-toolbar {
    flex-wrap: wrap;
  }

  .listing-search {
    width: min(260px, 100%);
    flex: 1 1 220px;
  }

  .listing-filters {
    display: grid;
    width: 100%;
    grid-template-columns: repeat(2, minmax(0, 1fr));
  }

  .listings-toolbar-actions {
    width: 100%;
    flex-wrap: wrap;
    justify-content: flex-end;
    margin-left: 0;
  }

  .listing-filters label {
    min-width: 0;
  }
}

@media (max-width: 760px) {
  .listings-toolbar {
    align-items: stretch;
  }

  .listing-search {
    width: 100%;
    flex-basis: 100%;
  }

  .listings-toolbar-actions {
    width: 100%;
    flex-wrap: wrap;
    justify-content: flex-end;
  }

  .create-listing-button {
    margin-left: 0;
  }
}

@media (max-width: 480px) {
  .listings-toolbar > .listing-count {
    width: calc(100% - 150px);
  }

  .listing-filters {
    grid-template-columns: 1fr;
  }

  .listings-toolbar-actions {
    display: grid;
    grid-template-columns: 1fr;
  }

  .create-listing-button {
    width: 100%;
    margin-left: 0;
  }
}
</style>
