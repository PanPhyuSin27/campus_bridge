<script setup lang="ts">
import { RouterLink } from "vue-router";
import BaseButton from "@/components/ui/BaseButton.vue";
import BaseEmptyState from "@/components/ui/BaseEmptyState.vue";
</script>

<template>
  <BaseEmptyState role="alert" title="Marketplace history link is unavailable" description="Open My Posts to select an item and view its history.">
    <template #action>
      <RouterLink :to="{ name: 'seller-requests-list' }" custom v-slot="{ navigate }">
        <BaseButton variant="outline" @click="navigate">Back to My Posts</BaseButton>
      </RouterLink>
    </template>
<<<<<<< HEAD
  </BaseEmptyState>
=======

    <MarketplaceHistoryTable
      :rows="requestList"
      :box="sentOffers ? 'outgoing' : 'incoming'"
      browse-row-prefix="browse-request"
    >
      <template #actions="{ request }">
        <template v-if="canActOnSchedule(request, 'release') || canActOnSchedule(request, 'complete')">
          <div class="history-actions">
            <MarketplaceHistoryAction
              v-if="canActOnSchedule(request, 'release')"
              variant="warning"
              :disabled="isSubmitting"
              @click="actOnSchedule(request, 'release')"
            >
              {{ pendingScheduleAction?.id === request.id && pendingScheduleAction.action === 'release' ? "Releasing…" : "Release Schedule" }}
            </MarketplaceHistoryAction>
            <MarketplaceHistoryAction
              v-if="canActOnSchedule(request, 'complete')"
              variant="green"
              :disabled="isSubmitting || Boolean(completionRestriction(request))"
              :aria-describedby="completionRestriction(request) ? `completion-hint-${request.id}` : undefined"
              @click="actOnSchedule(request, 'complete')"
            >
              {{ pendingScheduleAction?.id === request.id && pendingScheduleAction.action === 'complete' ? "Completing…" : "Mark as Done" }}
            </MarketplaceHistoryAction>
          </div>
          <p v-if="completionRestriction(request)" :id="`completion-hint-${request.id}`" class="action-hint">
            {{ completionRestriction(request) }}
          </p>
        </template>
        <div v-else-if="request.intent !== 'browse_request'" class="history-actions">
          <MarketplaceHistoryAction view @click="openTransaction(request.id)">
            {{ request.status === "accepted" ? "View Schedule" : offerView ? "View Offer" : "View Request" }}
          </MarketplaceHistoryAction>
        </div>
        <span
          v-else-if="request.status === 'pending' && !request.confirmation"
          class="seller-confirmation-hourglass"
          role="img"
          aria-label="Waiting for requester to confirm the updated listing"
          title="Waiting for requester to confirm the updated listing"
        >
          <Hourglass :size="19" aria-hidden="true" />
        </span>
        <div v-else-if="request.status === 'pending' && request.confirmation" class="history-actions">
          <MarketplaceHistoryAction
            variant="primary"
            :disabled="isSubmitting || Boolean(listingManagementRestriction(request.listing.status))"
            @click="openScheduleModal(request)"
          >
            Accept &amp; Schedule
          </MarketplaceHistoryAction>
          <MarketplaceHistoryAction variant="danger" :disabled="isSubmitting" @click="rejectRequest(request)">
            {{ statusMutation.isPending.value && statusMutation.variables.value?.requestId === request.id ? "Rejecting…" : "Reject" }}
          </MarketplaceHistoryAction>
        </div>
        <span v-else class="action-hint action-hint--empty">—</span>
      </template>
    </MarketplaceHistoryTable>
  </MarketplaceHistoryFrame>

  <MatchedRequestDialog
    v-if="linkedTransactionId !== null && providerTransactionId === null"
    :key="`${listingId}:${offerView}:${linkedTransactionId}`"
    :transaction-id="linkedTransactionId"
    :listing-id="listingId"
    :intent="offerView ? 'matched_offer' : 'matched_request'"
    :box="sentOffers ? 'outgoing' : 'incoming'"
    reveal-provider-actions
    @close="closeTransaction"
    @reveal="revealProviderTransaction"
  />

  <BaseModal
    v-if="selectedRequest"
    :model-value="showScheduleModal"
    title="Schedule Meeting"
    :subtitle="`Arrange a meeting with ${selectedRequest?.requester?.name || 'the buyer'}.`"
    manage-focus
    :dismissible="!acceptMutation.isPending.value"
    @close="closeScheduleModal"
  >
    <form class="schedule-form" @submit.prevent="submitSchedule">
      <!-- PHONE -->
      <div class="form-group">
        <label for="seller-phone"> Phone Number * </label>

        <input
          id="seller-phone"
          v-model="sellerPhone"
          type="tel"
          maxlength="30"
          placeholder="09xxxxxxxxx"
          required
        />
      </div>

      <!-- CAMPUS LOCATION -->
      <div class="form-group">
        <label for="campus-location"> Campus Location * </label>

        <select
          id="campus-location"
          v-model="campusLocationId"
          required
          :disabled="isLocationsLoading || isLocationsError"
        >
          <option value="" disabled>
            {{
              isLocationsLoading
                ? "Loading locations..."
                : "Select campus location"
            }}
          </option>

          <option
            v-for="location in activeLocations"
            :key="location.id"
            :value="location.id"
          >
            {{ location.display_name }}
          </option>
        </select>

        <p v-if="isLocationsError" class="field-error">
          Failed to load campus locations.
        </p>

        <p
          v-else-if="!isLocationsLoading && activeLocations.length === 0"
          class="field-error"
        >
          No active campus locations available.
        </p>
      </div>

      <!-- SELLER MESSAGE -->
      <div class="form-group">
        <label for="seller-message"> Message to Buyer </label>

        <textarea
          id="seller-message"
          v-model="sellerMessage"
          rows="3"
          maxlength="2000"
          placeholder="Please meet me near the main entrance."
        />
      </div>

      <!-- MEETING DATE -->
      <div class="form-group">
        <label for="meeting-date"> Meeting Date * </label>

        <input
          id="meeting-date"
          v-model="meetingDate"
          type="date"
          :min="today"
          required
        />
      </div>

      <!-- MEETING TIME -->
      <div class="form-group">
        <label for="meeting-time"> Meeting Time (Myanmar time) * </label>

        <input
          id="meeting-time"
          v-model="meetingTime"
          type="time"
          required
        />
      </div>

      <!-- MODAL ACTIONS -->
      <div class="modal-actions">
        <MarketplaceHistoryAction
          type="submit"
          variant="primary"
          :disabled="
            acceptMutation.isPending.value ||
            isLocationsLoading ||
            isLocationsError ||
            activeLocations.length === 0
          "
        >
          {{
            acceptMutation.isPending.value
              ? "Scheduling..."
              : "Confirm Schedule"
          }}
        </MarketplaceHistoryAction>
      </div>
    </form>
  </BaseModal>
>>>>>>> origin/develop
</template>
