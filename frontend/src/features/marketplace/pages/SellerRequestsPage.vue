<script setup lang="ts">
import "../styles/listingGrid.css";
import { computed, ref, useId, useTemplateRef, watch } from "vue";
import { Handshake, Inbox, Package, Pencil, Plus, Search, Store, Trash2 } from "@lucide/vue";
import { useRoute, useRouter, type LocationQueryRaw } from "vue-router";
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
import MyItemRequestsPanel from "../components/MyItemRequestsPanel.vue";
import MyItemHistoryPanel from "../components/MyItemHistoryPanel.vue";
import CreateListingView from "./CreateListingView.vue";
import EditListingPage from "./EditListingPage.vue";

import { useDeleteListing, useMyListings } from "../composables/useMarketplace";

import type { MarketplaceListing } from "../types/marketplace";
import { listingManagementRestriction, transactionError } from "../utils/marketplaceTransactionMessages";

const route = useRoute();
const router = useRouter();
const toast = useToast();

const tabs = [
  { id: "items", label: "My Posts", icon: Package },
  { id: "requests", label: "Incoming Requests", icon: Inbox },
  { id: "offers", label: "Offers", icon: Handshake },
] as const;
type ListingTab = (typeof tabs)[number]["id"];
type HistoryTab = Exclude<ListingTab, "items">;

const activeTab = computed(() => tabs.find((tab) => tab.id === route.query.tab)?.id ?? "items");
const historyScopes: Partial<Record<HistoryTab, LocationQueryRaw>> = {};

watch(
  () => ({
    tab: activeTab.value, direction: route.query.direction, item: route.query.item,
    search: route.query.search, status: route.query.status, page: route.query.page,
  }),
  ({ tab, ...scope }) => {
    if (tab !== "items") historyScopes[tab] = scope;
  },
  { immediate: true },
);

watch(activeTab, (tab) => {
  if (tab !== "items") window.scrollTo({ top: 0 });
}, { flush: "post" });

function tabLocation(tab: ListingTab, scope?: LocationQueryRaw) {
  const { request, transaction, direction, item, search, status, page, ...query } = route.query;
  return { query: { ...query, ...scope, tab }, hash: route.hash };
}

function selectTab(tab: ListingTab) {
  if (tab === activeTab.value) return;
  void router.push(tabLocation(tab, tab === "items" ? undefined : historyScopes[tab]));
}

function moveTabFocus(event: KeyboardEvent, index: number) {
  const offsets: Record<string, number> = {
    ArrowRight: 1,
    ArrowLeft: -1,
    Home: -index,
    End: tabs.length - 1 - index,
  };
  const offset = offsets[event.key];
  if (offset === undefined || !(event.currentTarget instanceof HTMLButtonElement)) return;

  event.preventDefault();
  const next = (index + offset + tabs.length) % tabs.length;
  event.currentTarget.parentElement?.querySelectorAll<HTMLButtonElement>('[role="tab"]')[next]?.focus();
}

const searchQuery = ref("");
const selectedCategory = ref("");
const selectedType = ref("");
const page = ref(1);

const listingFilters = computed(() => ({
  page: page.value,
  exclude_closed: true,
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
const editFormId = useId();
const editForm = useTemplateRef<InstanceType<typeof EditListingPage>>("edit-form");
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
}

function viewListingDetails(listing: MarketplaceListing) {
  selectedListing.value = listing;
  isDetailsModalOpen.value = true;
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
      title="Manage My Posts"
      title-id="seller-requests-title"
      description="Track each post, check its status, and manage interest from other students."
      :icon="Store"
    />

    <div class="listing-tabs" role="tablist" aria-label="My Posts views">
      <button
        v-for="(tab, index) in tabs"
        :id="`my-item-tab-${tab.id}`"
        :key="tab.id"
        type="button"
        role="tab"
        :aria-controls="`my-item-panel-${tab.id}`"
        :aria-selected="activeTab === tab.id"
        :tabindex="activeTab === tab.id ? 0 : -1"
        @click="selectTab(tab.id)"
        @keydown="moveTabFocus($event, index)"
      >
        <component :is="tab.icon" :size="16" aria-hidden="true" />
        {{ tab.label }}
      </button>
    </div>

    <BaseCard
      v-show="activeTab === 'items'"
      id="my-item-panel-items"
      as="section"
      padded
      class="seller-panel"
      role="tabpanel"
      aria-labelledby="my-item-tab-items"
      tabindex="0"
    >
      <div
        class="listings-toolbar"
        role="search"
        aria-label="Search My Posts"
      >
        <span class="listing-count">
          <strong>{{ totalListings }}</strong>
          {{ totalListings === 1 ? "listing" : "listings" }}
        </span>

        <label class="listing-search">
          <Search :size="17" aria-hidden="true" />
          <span class="sr-only">Search My Posts</span>
          <input
            v-model="searchQuery"
            type="search"
            placeholder="Search My Posts..."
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
            Create Item
          </BaseButton>
        </div>
      </div>

      <BaseEmptyState
        v-if="isLoading"
        title="Loading your posts..."
        description="Your Marketplace posts will appear here."
      >
        <template #icon>
          <Store :size="34" />
        </template>
      </BaseEmptyState>

      <BaseEmptyState
        v-else-if="isError"
        title="Your posts could not be loaded"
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
        v-else-if="!listings.length && !hasActiveFilters"
        title="No posts yet"
        description="Create a Marketplace post to receive requests from other students."
      >
        <template #icon>
          <Store :size="34" />
        </template>

        <template #action>
          <BaseButton type="button" @click="isCreateModalOpen = true">
            <Plus :size="17" aria-hidden="true" />
            Create Item
          </BaseButton>
        </template>
      </BaseEmptyState>

      <BaseEmptyState
        v-else-if="!listings.length"
        title="No matching posts"
        description="Change or clear your filters to see your posts."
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
          v-for="listing in listings"
          :key="listing.id"
          :listing="listing"
          :show-save="false"
          badge-mode="status"
          @view-details="viewListingDetails"
        >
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
        label="My Posts pagination"
        :current-page="currentPage"
        :last-page="lastPage"
        :per-page="data?.meta.per_page ?? ITEMS_PER_PAGE"
        :visible-count="listings.length"
        :total="totalListings"
        item-label="listings"
        :busy="isFetching"
        @page="page = $event"
      />
    </BaseCard>

    <section
      v-show="activeTab === 'requests'"
      id="my-item-panel-requests"
      class="listing-history-panel"
      role="tabpanel"
      aria-labelledby="my-item-tab-requests"
      tabindex="0"
    >
      <MyItemRequestsPanel v-if="activeTab === 'requests'" />
    </section>

    <section
      v-show="activeTab === 'offers'"
      id="my-item-panel-offers"
      class="listing-history-panel"
      role="tabpanel"
      aria-labelledby="my-item-tab-offers"
      tabindex="0"
    >
      <MyItemHistoryPanel v-if="activeTab === 'offers'" kind="offers" />
    </section>

    <BaseModal
      v-model="isCreateModalOpen"
      eyebrow="My Posts"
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
      :model-value="isEditModalOpen"
      title="Edit Item"
      subtitle="Update your item information and photos."
      manage-focus
      close-on-escape
      :dismissible="!editForm?.isSubmitting"
      @close="editForm?.requestClose()"
    >
      <EditListingPage
        v-if="isEditModalOpen && editingListingId !== null"
        ref="edit-form"
        embedded
        :form-id="editFormId"
        :listing-id="editingListingId"
        @close="closeEditModal"
        @updated="handleListingUpdated"
      />
      <template #footer>
        <BaseButton variant="outline" :disabled="editForm?.isSubmitting" @click="editForm?.requestClose()">Cancel</BaseButton>
        <BaseButton type="submit" :form="editFormId" :disabled="!editForm?.canSave">
          {{ editForm?.isSubmitting ? "Saving…" : "Save Changes" }}
        </BaseButton>
      </template>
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

.listing-tabs {
  display: grid;
  grid-template-columns: repeat(3, max-content);
  align-items: center;
  gap: 4px;
  padding: 4px;
  border: 1px solid var(--border, var(--line));
  border-radius: 12px;
  background: #fff;
}

.listing-tabs button {
  display: inline-flex;
  min-height: 38px;
  align-items: center;
  justify-content: center;
  gap: 7px;
  padding: 7px 11px;
  border: 1px solid transparent;
  border-radius: 8px;
  background: transparent;
  color: var(--muted);
  font: inherit;
  font-size: 12px;
  font-weight: 700;
  cursor: pointer;
}

.listing-tabs button:hover {
  background: #f8f5ff;
  color: var(--purple);
}

.listing-tabs button[aria-selected="true"] {
  border-color: #e5dcf8;
  background: #f3edff;
  color: #6034bd;
}

.listing-tabs button:focus-visible,
[role="tabpanel"]:focus-visible {
  outline: 2px solid var(--purple);
  outline-offset: 2px;
}

.listing-history-panel {
  min-width: 0;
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
  .listing-tabs {
    grid-template-columns: repeat(3, minmax(0, 1fr));
  }

  .listing-tabs button {
    gap: 4px;
    padding-inline: 3px;
    text-align: center;
  }

  .listing-tabs button svg {
    flex-shrink: 0;
  }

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
