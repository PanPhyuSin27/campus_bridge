<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import { PackageSearch, RefreshCw } from '@lucide/vue'
import { RouterLink, useRoute, useRouter } from 'vue-router'
import PageHero from '@/components/layout/PageHero.vue'
import BaseButton from '@/components/ui/BaseButton.vue'
import BaseCard from '@/components/ui/BaseCard.vue'
import BaseEmptyState from '@/components/ui/BaseEmptyState.vue'
import BasePagination from '@/components/ui/BasePagination.vue'
import { authSession } from '@/modules/auth/authToken'
import ListingDetailsModal from '../components/ListingDetailsModal.vue'
import MatchedTransactionDialog from '../components/MatchedTransactionDialog.vue'
import MarketplaceMatchGroup from '../components/MarketplaceMatchGroup.vue'
import { useMarketplaceMatchDetails, useMarketplaceMatches } from '../composables/useMarketplaceMatches'
import { useMatchedSubmission } from '../composables/useMatchedSubmission'
import type { MarketplaceMatchContext, MarketplaceMatchDirection, MarketplaceMatchListing } from '../types/marketplaceMatches'
import { canRetryMarketplaceMatch, isMarketplaceMatchAccessError, marketplaceMatchErrorMessage } from '../utils/marketplaceMatchErrors'

const tabs = [
  {
    id: 'items',
    label: 'Matching Items',
    resultLabel: 'matching item',
    emptyTitle: 'No Wanted listings yet',
    emptyDescription: 'Create a Wanted listing to discover matching items from other students.',
  },
  {
    id: 'wanted',
    label: 'Matching Wanted Posts',
    resultLabel: 'matching Wanted post',
    emptyTitle: 'No Sale or Donation listings yet',
    emptyDescription: 'Post an item for sale or donation to find students looking for similar items.',
  },
] satisfies { id: MarketplaceMatchDirection; label: string; resultLabel: string; emptyTitle: string; emptyDescription: string }[]

const route = useRoute()
const router = useRouter()
const activeTab = computed<MarketplaceMatchDirection>(() => route.query.direction === 'wanted' ? 'wanted' : 'items')
const selectedMatch = ref<{ context: MarketplaceMatchContext; listing: MarketplaceMatchListing } | null>(null)

const {
  data,
  error,
  fetchNextPage,
  hasNextPage,
  isError,
  isFetching,
  isFetchingNextPage,
  isFetchNextPageError,
  isPending,
  isRefetchError,
  refetch,
} = useMarketplaceMatches(activeTab)

const canCreate = computed(() => data.value?.pages[0]?.meta.matched_creation_enabled === true && !isRefetchError.value)
const {
  draft, pair, attempt, unresolved, message, error: submissionError, loading, saving, reviewAgain,
  open: openTransaction, close: closeTransaction, resume, load: loadPair, submit,
} = useMatchedSubmission(() => canCreate.value)

const groups = computed(() => {
  const seen = new Set<number>()
  return (data.value?.pages.flatMap((page) => page.data) ?? []).filter((group) => {
    if (seen.has(group.source_listing.id)) return false
    seen.add(group.source_listing.id)
    return true
  })
})

const allGroupsEmpty = computed(() => groups.value.length > 0 && groups.value.every((group) => !group.matches.length))
const {
  data: detail,
  error: detailError,
  isFetching: loadingDetails,
  refetch: retryDetail,
} = useMarketplaceMatchDetails(() => selectedMatch.value?.context.candidateListingId ?? null)

watch(authSession, () => {
  selectedMatch.value = null
}, { flush: 'sync' })

function selectTab(direction: MarketplaceMatchDirection) {
  void router.replace({ query: { ...route.query, direction } })
}

function moveTabFocus(event: KeyboardEvent, index: number) {
  const offsets: Record<string, number> = { ArrowRight: 1, ArrowLeft: -1, Home: -index, End: tabs.length - 1 - index }
  const offset = offsets[event.key]
  if (offset === undefined || !(event.currentTarget instanceof HTMLElement)) return

  event.preventDefault()
  const next = (index + offset + tabs.length) % tabs.length
  event.currentTarget.parentElement?.querySelectorAll<HTMLButtonElement>('[role="tab"]')[next]?.focus()
}

function loadMore() {
  if (hasNextPage.value && !isFetching.value) void fetchNextPage({ cancelRefetch: false })
}

function openDetails(context: MarketplaceMatchContext, listing: MarketplaceMatchListing) {
  selectedMatch.value = { context, listing }
}
</script>

<template>
  <section class="matched-items-page" aria-labelledby="matched-items-title">
    <PageHero
      title="Find Matches"
      title-id="matched-items-title"
      description="Discover relevant listings based on your Wanted, Sale, and Donation posts."
      :icon="PackageSearch"
    />

    <BaseCard class="match-controls">
      <div class="match-tabs" role="tablist" aria-label="Marketplace recommendations">
        <button
          v-for="(tab, index) in tabs"
          :id="`matches-tab-${tab.id}`"
          :key="tab.id"
          type="button"
          role="tab"
          :aria-controls="`matches-panel-${tab.id}`"
          :aria-selected="activeTab === tab.id"
          :tabindex="activeTab === tab.id ? 0 : -1"
          @click="selectTab(tab.id)"
          @keydown="moveTabFocus($event, index)"
        >
          {{ tab.label }}
        </button>
      </div>

      <BaseButton variant="outline" size="sm" :disabled="isFetching || !authSession.authenticated" @click="refetch()">
        <RefreshCw :size="14" aria-hidden="true" />
        Refresh
      </BaseButton>
    </BaseCard>

    <div v-for="submission in unresolved" v-show="!draft" :key="submission.key" class="match-message">
      <p>Pending submission check for {{ submission.pair.target.title }}.</p>
      <BaseButton v-if="canCreate" variant="outline" size="sm" @click="resume(submission)">Review and retry</BaseButton>
      <RouterLink
        v-if="submission.draft.intent === 'matched_offer'"
        :to="{ name: 'seller-requests-list', query: { tab: 'offers', direction: 'sent', item: String(submission.payload.source_listing_id) } }"
        class="match-link"
      >Check My Posts → Offers → Sent</RouterLink>
      <RouterLink v-else :to="{ name: 'my-requests' }" class="match-link">Check Sent Requests</RouterLink>
    </div>

    <section
      v-for="tab in tabs"
      v-show="activeTab === tab.id"
      :id="`matches-panel-${tab.id}`"
      :key="tab.id"
      class="match-panel"
      role="tabpanel"
      :aria-labelledby="`matches-tab-${tab.id}`"
      tabindex="0"
    >
      <template v-if="activeTab === tab.id">
        <BaseCard v-if="isPending || !authSession.authenticated" class="match-loading" padded>
          <p role="status">{{ authSession.authenticated ? 'Loading recommendations…' : 'Sign in to view your matches.' }}</p>
          <div v-if="authSession.authenticated" class="loading-preview" aria-hidden="true">
            <span v-for="placeholder in 3" :key="placeholder" />
          </div>
        </BaseCard>

        <div v-else-if="isError && (!data || isMarketplaceMatchAccessError(error))" class="match-message match-error" role="alert">
          <p>{{ marketplaceMatchErrorMessage(error) }}</p>
          <BaseButton v-if="canRetryMarketplaceMatch(error)" variant="outline" size="sm" @click="refetch()">Retry</BaseButton>
        </div>

        <template v-else>
          <div class="match-summary" role="status">
            {{ groups.length }} {{ groups.length === 1 ? 'source listing' : 'source listings' }} shown
            <span v-if="isFetching && !isFetchingNextPage"> · Refreshing…</span>
          </div>
          <div v-if="isRefetchError" class="match-message match-error" role="alert">
            <p>{{ marketplaceMatchErrorMessage(error) }}</p>
            <BaseButton v-if="canRetryMarketplaceMatch(error)" variant="outline" size="sm" @click="refetch()">Retry refresh</BaseButton>
          </div>

          <BaseEmptyState
            v-if="!groups.length && !hasNextPage"
            :title="tab.emptyTitle"
            :description="tab.emptyDescription"
          >
            <template #icon><PackageSearch :size="25" /></template>
            <template #action>
              <RouterLink :to="{ name: 'marketplace-create' }" class="match-link">Create a listing</RouterLink>
            </template>
          </BaseEmptyState>
          <div v-else-if="allGroupsEmpty" class="match-message">
            <p>Your source listings are shown below. Check back as other students post new listings.</p>
            <RouterLink :to="{ name: 'marketplace' }" class="match-link">Explore Marketplace</RouterLink>
          </div>

          <MarketplaceMatchGroup
            v-for="group in groups"
            :key="group.source_listing.id"
            :group="group"
            :result-label="tab.resultLabel"
            :can-create="canCreate"
            @view-details="openDetails"
            @start-transaction="openTransaction($event, tab.id === 'items' ? 'matched_request' : 'matched_offer')"
          />

          <BasePagination
            v-if="hasNextPage"
            class="match-pagination"
            mode="load-more"
            label="Matching listings pagination"
            button-size="default"
            :busy="isFetching"
            @more="loadMore"
          >
            <p v-if="isFetchNextPageError" class="match-pagination-error" role="alert">
              Couldn’t load more sources. Your current results are still available.
            </p>
            <template #more>
              {{ isFetchingNextPage ? 'Loading more sources…' : isFetchNextPageError ? 'Retry loading sources' : 'Load more sources' }}
            </template>
          </BasePagination>
        </template>
      </template>
    </section>

    <ListingDetailsModal
      v-if="selectedMatch"
      :model-value="selectedMatch !== null"
      :listing="detail ?? selectedMatch?.listing ?? null"
      read-only
      :loading="loadingDetails && !detail"
      :error-message="detailError ? marketplaceMatchErrorMessage(detailError, true) : undefined"
      :retryable="canRetryMarketplaceMatch(detailError)"
      @retry="retryDetail()"
      @update:model-value="(open) => { if (!open) selectedMatch = null }"
    />
    <MatchedTransactionDialog
      v-if="draft"
      v-model:message="message"
      :intent="draft.intent"
      :pair="pair"
      :saving="saving"
      :loading="loading"
      :uncertain="attempt !== null"
      :error="submissionError"
      :review-again="reviewAgain"
      @close="closeTransaction"
      @reload="loadPair"
      @submit="submit"
    />
  </section>
</template>

<style scoped>
.matched-items-page,
.match-panel {
  display: grid;
  min-width: 0;
  gap: 15px;
}

.matched-items-page {
  width: 100%;
  max-width: 1400px;
  margin: 0 auto;
}

.match-controls {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  justify-content: space-between;
  gap: 10px 16px;
  overflow: visible;
  padding: 10px;
}

.match-tabs {
  display: inline-flex;
  max-width: 100%;
  gap: 5px;
  padding: 4px;
  border-radius: 11px;
  background: #f3eefb;
}

.match-tabs button {
  padding: 9px 13px;
  border: 1px solid transparent;
  border-radius: 8px;
  background: transparent;
  color: #554667;
  font: inherit;
  font-size: 13px;
  font-weight: 700;
  line-height: 1.25;
  text-align: center;
  white-space: nowrap;
  cursor: pointer;
}

.match-tabs button[aria-selected='true'] {
  border-color: #e4d9fa;
  background: #fff;
  color: #6134aa;
  box-shadow: 0 1px 3px #46307813;
}

.match-tabs button:hover {
  color: #6134aa;
}

.match-tabs button:focus-visible,
.match-link:focus-visible,
.match-panel:focus-visible {
  outline: 2px solid var(--purple);
  outline-offset: 2px;
}

.match-summary {
  padding-inline: 4px;
  color: var(--muted);
  font-size: 13px;
}

.match-loading p,
.match-message p,
.match-pagination p {
  margin: 0;
}

.match-loading,
.match-message,
.match-pagination {
  font-size: 13px;
}

.loading-preview {
  display: flex;
  gap: 12px;
  margin-top: 14px;
}

.loading-preview span {
  flex: 1;
  height: 106px;
  border-radius: 10px;
  background: #f2edf9;
}

.match-message {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  justify-content: space-between;
  gap: 8px 12px;
  padding: 12px 15px;
  border: 1px solid var(--line);
  border-radius: 11px;
  background: #fbf8ff;
  color: var(--text);
}

.match-error {
  border-color: #ffc8ce;
  background: #fff4f4;
  color: #92283e;
}

.match-link {
  color: #5927bd;
  font-weight: 700;
  text-underline-offset: 3px;
}

.match-pagination {
  display: grid;
  justify-items: center;
  gap: 8px;
  padding: 4px 0;
}

.match-pagination-error {
  color: #92283e;
  text-align: center;
}

@media (max-width: 450px) {
  .match-tabs {
    width: 100%;
  }

  .match-tabs button {
    flex: 1;
    padding-inline: 8px;
    white-space: normal;
  }

  .loading-preview span:nth-child(n + 2) {
    display: none;
  }
}
</style>
