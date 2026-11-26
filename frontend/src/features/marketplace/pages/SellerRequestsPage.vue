<script setup lang="ts">
import { computed, ref } from "vue";
import { Pencil, Plus, Store, Trash2 } from "@lucide/vue";
import { useRouter } from "vue-router";

import PageHero from "@/components/layout/PageHero.vue";
import BaseButton from "@/components/ui/BaseButton.vue";
import BaseCard from "@/components/ui/BaseCard.vue";
import BaseEmptyState from "@/components/ui/BaseEmptyState.vue";
import BaseModal from "@/components/ui/BaseModal.vue";

import ListingCard from "../components/ListingCard.vue";
import CreateListingView from "./CreateListingView.vue";

import {
  useDeleteListing,
  useMyListings,
} from "../composables/useMarketplace";

import type { MarketplaceListing } from "../types/marketplace";

const router = useRouter();

const {
  data,
  isLoading,
  isError,
  error,
  refetch,
} = useMyListings();

const deleteListingMutation = useDeleteListing();

const deleteError = ref("");
const isCreateModalOpen = ref(false);

const listings = computed(() => data.value?.data ?? []);

function handleListingCreated() {
  isCreateModalOpen.value = false;
  void refetch();
}

function editListing(listing: MarketplaceListing) {
  void router.push({
    name: "marketplace-edit",
    params: { id: listing.id },
  });
}

function viewRequests(listing: MarketplaceListing) {
  void router.push({
    name: "seller-requests",
    params: { id: listing.id },
  });
}

function deleteListing(listing: MarketplaceListing) {
  if (["reserved", "sold"].includes(listing.status)) {
    return;
  }

  if (
    !window.confirm(
      'Delete "' + listing.title + '"? This action cannot be undone.',
    )
  ) {
    return;
  }

  deleteError.value = "";

  deleteListingMutation.mutate(listing.id, {
    onSuccess: () => {
      void refetch();
    },
    onError: (mutationError) => {
      deleteError.value =
        mutationError instanceof Error
          ? mutationError.message
          : "The listing could not be deleted. Please try again.";
    },
  });
}
</script>

<template>
  <main class="seller-page">
    <PageHero
      eyebrow="CAMPUS MARKETPLACE"
      title="My Listings"
      title-id="seller-requests-title"
      description="Manage your marketplace listings and review requests from students."
      :icon="Store"
    />

    <BaseCard
      as="section"
      padded
      class="seller-panel"
      aria-labelledby="my-listings-heading"
    >
      <header class="panel-heading">
        <div class="heading-icon" aria-hidden="true">
          <Store :size="20" />
        </div>

        <div class="heading-copy">
          <h2 id="my-listings-heading">My Listings</h2>
          <p>Manage your listings and view incoming requests.</p>
        </div>

        <span class="listing-count">
          <strong>{{ listings.length }}</strong>
          {{ listings.length === 1 ? "listing" : "listings" }}
        </span>

        <BaseButton
          type="button"
          class="create-listing-button"
          @click="isCreateModalOpen = true"
        >
          <Plus :size="17" aria-hidden="true" />
          Create Listing
        </BaseButton>
      </header>

      <p v-if="deleteError" class="delete-error" role="alert">
        {{ deleteError }}
      </p>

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
          <BaseButton size="sm" @click="refetch()">
            Try Again
          </BaseButton>
        </template>
      </BaseEmptyState>

      <BaseEmptyState
        v-else-if="!listings.length"
        title="No listings yet"
        description="Create a marketplace listing to receive requests from other students."
      >
        <template #icon>
          <Store :size="34" />
        </template>

        <template #action>
          <BaseButton
            type="button"
            @click="isCreateModalOpen = true"
          >
            <Plus :size="17" aria-hidden="true" />
            Create Listing
          </BaseButton>
        </template>
      </BaseEmptyState>

      <div v-else class="listing-grid">
        <ListingCard
          v-for="listing in listings"
          :key="listing.id"
          :listing="listing"
          :show-save="false"
          badge-mode="status"
        >
          <template #primary-action>
            <BaseButton
              type="button"
              variant="outline"
              size="sm"
              @click.stop="viewRequests(listing)"
            >
              View Requests
            </BaseButton>
          </template>

          <template #management-actions="{ listing: cardListing }">
            <BaseButton
              type="button"
              variant="ghost"
              size="sm"
              class="icon-only-action"
              :aria-label="'Edit ' + cardListing.title"
              :title="'Edit ' + cardListing.title"
              @click.stop="editListing(cardListing)"
            >
              <Pencil :size="16" aria-hidden="true" />
            </BaseButton>

            <BaseButton
              type="button"
              variant="danger"
              size="sm"
              class="icon-only-action"
              :aria-label="'Delete ' + cardListing.title"
              :title="'Delete ' + cardListing.title"
              :disabled="
                deleteListingMutation.isPending.value ||
                ['reserved', 'sold'].includes(cardListing.status)
              "
              @click.stop="deleteListing(cardListing)"
            >
              <Trash2 :size="16" aria-hidden="true" />
            </BaseButton>
          </template>
        </ListingCard>
      </div>
    </BaseCard>

    <BaseModal
      v-model="isCreateModalOpen"
      title="Create marketplace listing"
      subtitle="Share an item with your campus community."
    >
      <CreateListingView
        embedded
        @close="isCreateModalOpen = false"
        @created="handleListingCreated"
      />
    </BaseModal>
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
  gap: 20px;
}

.panel-heading {
  display: flex;
  min-width: 0;
  align-items: center;
  gap: 13px;
}

.heading-icon {
  display: grid;
  width: 46px;
  height: 46px;
  flex: none;
  place-items: center;
  border-radius: 13px;
  background: #f1eaff;
  color: var(--purple);
}

.heading-copy {
  min-width: 0;
}

.heading-copy h2 {
  margin: 0;
  color: var(--text);
  font-size: 19px;
}

.heading-copy p {
  margin: 5px 0 0;
  color: var(--muted);
  font-size: 13px;
}

.listing-count {
  display: flex;
  align-items: baseline;
  gap: 5px;
  margin-left: auto;
  color: var(--muted);
  font-size: 13px;
  white-space: nowrap;
}

.listing-count strong {
  color: var(--text);
  font-size: 17px;
}

.listing-grid {
  display: grid;
  grid-template-columns: repeat(3, minmax(0, 1fr));
  align-items: stretch;
  gap: 20px;
}

.delete-error {
  margin: 0;
  color: var(--danger);
  font-size: 13px;
}

.listing-grid :deep(.icon-only-action) {
  width: 34px;
  height: 34px;
  justify-content: center;
  padding: 0;
}

@media (max-width: 1050px) {
  .listing-grid {
    grid-template-columns: repeat(2, minmax(0, 1fr));
  }
}

@media (max-width: 760px) {
  .listing-grid {
    grid-template-columns: 1fr;
  }

  .panel-heading {
    flex-wrap: wrap;
  }

  .listing-count {
    margin-left: auto;
  }
}
</style>
