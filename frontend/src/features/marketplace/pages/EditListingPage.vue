<script setup lang="ts">
import { computed, onBeforeUnmount, reactive, ref, watch } from "vue";
import { onBeforeRouteLeave, onBeforeRouteUpdate, useRoute, useRouter } from "vue-router";
import { Lock, Pencil } from "@lucide/vue";
import { isAxiosError } from "axios";
import { isHttpNotFoundError, redirectToNotFound } from "@/router/notFoundHandling";
import { isPositiveSafeIntegerRouteId } from "@/router/routeValidation";

import { requestConfirmation } from "@/composables/useConfirmationDialog";
import { useToast } from "@/composables/useToast";
import PageHero from "@/components/layout/PageHero.vue";
import BaseButton from "@/components/ui/BaseButton.vue";
import MarketplaceListingForm from "../components/MarketplaceListingForm.vue";

import {
  useMarketplaceCategories,
  useMarketplaceListing,
  useUpdateListing,
} from "../composables/useMarketplace";

import type { MarketplaceImage } from "../types/marketplace";

const route = useRoute();
const router = useRouter();
const toast = useToast();

const props = withDefaults(
  defineProps<{
    embedded?: boolean;
    listingId?: number;
    formId?: string;
  }>(),
  { embedded: false },
);

const emit = defineEmits<{
  close: [];
  updated: [];
}>();

const routeListingId = computed(() => isPositiveSafeIntegerRouteId(route.params.id));
const listingId = computed(() => props.listingId ?? routeListingId.value ?? 0);

const {
  data: listingResponse,
  isLoading: listingLoading,
  isError: listingError,
  error: listingErrorValue,
  refetch: refetchListing,
} = useMarketplaceListing(listingId);

// Never edit a cached or mismatched listing from another route id.
const listing = computed(() => {
  const requestedId = listingId.value;
  const loadedListing = listingResponse.value;
  if (requestedId <= 0 || !loadedListing || loadedListing.id !== requestedId) {
    return undefined;
  }
  return loadedListing;
});

const isListingNotFound = computed(() => {
  if (props.embedded) return false;
  if (routeListingId.value === null) return true;
  if (listingLoading.value) return false;
  if (listingError.value) return isHttpNotFoundError(listingErrorValue.value);
  return !listing.value;
});

watch(
  isListingNotFound,
  (notFound) => {
    if (notFound) redirectToNotFound(router);
  },
  { immediate: true },
);

const {
  data: categoriesResponse,
  isLoading: categoriesLoading,
  isError: categoriesError,
} = useMarketplaceCategories();

const categories = computed(() => categoriesResponse.value?.data ?? []);

const updateMutation = useUpdateListing();

const title = ref("");
const description = ref("");
const categoryId = ref("");
const listingType = ref<"sale" | "donation" | "wanted">("sale");
const price = ref<number | null>(null);
const condition = ref("");

// The stored listing type is fixed for the lifetime of the listing, so the edit
// form must not be able to drift from the value loaded from the server.
const originalListingType = ref<"sale" | "donation" | "wanted" | null>(null);

const existingImages = ref<MarketplaceImage[]>([]);
const removedImageIds = ref<number[]>([]);
const selectedImages = ref<File[]>([]);
const imagePreviews = ref<string[]>([]);

const errorMessage = ref("");
const fieldErrors = reactive({ title: "", category_id: "", price: "", images: "" });

function clearFieldErrors() {
  fieldErrors.title = "";
  fieldErrors.category_id = "";
  fieldErrors.price = "";
  fieldErrors.images = "";
}

function clearFieldError(key: keyof typeof fieldErrors) {
  fieldErrors[key] = "";
}

const isSubmitting = computed(() => updateMutation.isPending.value);

// Do not allow editing when the listing has been accepted and scheduled.
const isScheduled = computed(() => listing.value?.status === "reserved");

const canSave = computed(() => Boolean(listing.value && !isScheduled.value && !isSubmitting.value
  && !categoriesLoading.value && categoryId.value));
const currentFields = computed(() => JSON.stringify([title.value, description.value, categoryId.value, listingType.value, price.value, condition.value]));
const savedFields = ref("");
const draftListingId = ref<number>();
const hasChanges = computed(() => draftListingId.value !== undefined && (
  savedFields.value !== currentFields.value || removedImageIds.value.length > 0 || selectedImages.value.length > 0
));

async function confirmDiscard() {
  if (!hasChanges.value) return true;
  if (isSubmitting.value) return false;
  return requestConfirmation({
    title: "Discard unsaved changes?",
    message: "Your changes and photo selections will be lost.",
    confirmLabel: "Discard changes",
    cancelLabel: "Keep editing",
  });
}

async function requestClose() {
  if (!isSubmitting.value && await confirmDiscard()) emit("close");
}

onBeforeRouteLeave(confirmDiscard);
onBeforeRouteUpdate((to, from) => to.params.id !== from.params.id ? confirmDiscard() : true);

function warnBeforeUnload(event: BeforeUnloadEvent) {
  if (!hasChanges.value) return;
  event.preventDefault();
  event.returnValue = "";
}

watch(hasChanges, (dirty) => {
  if (dirty) window.addEventListener("beforeunload", warnBeforeUnload);
  else window.removeEventListener("beforeunload", warnBeforeUnload);
});

defineExpose({ requestClose, canSave, isSubmitting });

// Load existing listing data into form.
watch(
  listing,
  (value) => {
    if (!value || (value.id === draftListingId.value && hasChanges.value)) return;

    if (draftListingId.value !== value.id) clearImageDraft();
    draftListingId.value = value.id;
    title.value = value.title;
    description.value = value.description ?? "";
    categoryId.value = String(value.category.id);
    listingType.value = value.listing_type;
    originalListingType.value = value.listing_type;
    price.value = value.price !== null ? Number(value.price) : null;
    condition.value = value.condition ?? "";

    existingImages.value = [...(value.images ?? [])];
    savedFields.value = currentFields.value;
  },
  { immediate: true },
);

// Image selection.
function handleImageChange(event: Event) {
  const target = event.target as HTMLInputElement;
  const files = Array.from(target.files ?? []);

  errorMessage.value = "";
  fieldErrors.images = "";

  const totalImages =
    existingImages.value.length + selectedImages.value.length + files.length;

  if (totalImages > 5) {
    fieldErrors.images = "You can have a maximum of 5 images.";
    target.value = "";
    return;
  }

  const allowedTypes = ["image/jpeg", "image/png", "image/webp"];

  for (const file of files) {
    if (!allowedTypes.includes(file.type)) {
      fieldErrors.images = "Only JPG, JPEG, PNG and WEBP images are allowed.";
      target.value = "";
      return;
    }

    if (file.size > 5 * 1024 * 1024) {
      fieldErrors.images = "Each image must be smaller than 5 MB.";
      target.value = "";
      return;
    }
  }

  selectedImages.value.push(...files);

  imagePreviews.value.push(...files.map((file) => URL.createObjectURL(file)));

  target.value = "";
}

function removeExistingImage(imageId: number) {
  if (!removedImageIds.value.includes(imageId)) {
    removedImageIds.value.push(imageId);
  }

  existingImages.value = existingImages.value.filter(
    (image) => image.id !== imageId,
  );
  fieldErrors.images = "";
}

function removeNewImage(index: number) {
  const previewUrl = imagePreviews.value[index];

  if (previewUrl) {
    URL.revokeObjectURL(previewUrl);
  }

  selectedImages.value.splice(index, 1);
  imagePreviews.value.splice(index, 1);
  fieldErrors.images = "";
}

function handleListingTypeChange(type: "sale" | "donation" | "wanted") {
  // Listing type is locked in edit mode; ignore any attempted change.
  if (originalListingType.value !== null) return;

  listingType.value = type;

  if (type !== "sale") {
    price.value = null;
    fieldErrors.price = "";
  }
}

function cancelForm() {
  if (props.embedded) {
    void requestClose();
    return;
  }

  router.back();
}

// Submit update.
function submitListing() {
  if (!listing.value || isSubmitting.value) return;
  errorMessage.value = "";
  clearFieldErrors();

  // Extra protection: do not submit scheduled listings.
  if (isScheduled.value) {
    errorMessage.value =
      "This listing cannot be edited because it has already been scheduled with a buyer.";
    return;
  }

  if (!categoryId.value) {
    fieldErrors.category_id = "Please select a category.";
    return;
  }

  if (!title.value.trim()) {
    fieldErrors.title = "Please enter the item title.";
    return;
  }

  // Sale price must be a non-negative whole number.
  if (listingType.value === "sale") {
    if (
      price.value === null ||
      !Number.isInteger(price.value) ||
      price.value < 0
    ) {
      fieldErrors.price = "Please enter a valid whole number price.";
      return;
    }
  }

  if (listingType.value !== "wanted" && existingImages.value.length + selectedImages.value.length === 0) {
    fieldErrors.images = "Please keep or upload at least one image.";
    return;
  }

  const formData = new FormData();

  formData.append("category_id", categoryId.value);
  formData.append("title", title.value.trim());

  // Keep the original listing type. The form never exposes the type picker in
  // edit mode, and any programmatic change is reverted before sending.
  if (
    originalListingType.value !== null
    && listingType.value !== originalListingType.value
  ) {
    listingType.value = originalListingType.value;
  }
  formData.append("listing_type", listingType.value);

  formData.append("description", description.value.trim());

  formData.append(
    "price",
    listingType.value === "sale" && price.value !== null
      ? String(price.value)
      : "",
  );

  formData.append("condition", condition.value);

  // Send IDs of existing images that should be deleted.
  removedImageIds.value.forEach((id) => {
    formData.append("removed_image_ids[]", String(id));
  });

  // Send newly selected images.
  selectedImages.value.forEach((image) => {
    formData.append("images[]", image);
  });

  updateMutation.mutate(
    {
      listingId: listingId.value,
      formData,
    },
    {
      onSuccess: () => {
        toast.success("Marketplace listing updated successfully.");

        savedFields.value = currentFields.value;
        clearImageDraft();

        if (props.embedded) {
          emit("updated");
        } else {
          void router.push({
            name: "seller-requests-list",
          });
        }
      },

      onError: (error) => {
        const response = isAxiosError<{ errors?: Record<string, string[]>; message?: string }>(error)
          ? error.response?.data : undefined;
        if (response?.errors) {
          const fieldMap: Record<string, keyof typeof fieldErrors> = {
            title: "title",
            category_id: "category_id",
            price: "price",
            images: "images",
            "images.0": "images",
          };
          const unassigned: string[] = [];
          for (const [key, messages] of Object.entries(response.errors)) {
            const field = fieldMap[key];
            if (field && messages.length && messages[0]) {
              fieldErrors[field] = messages[0];
            }
            else unassigned.push(...messages);
          }
          errorMessage.value = unassigned.join(" ");
        } else {
          errorMessage.value = response?.message ?? "Failed to update listing. Please try again.";
        }
      },
    },
  );
}

function clearImageDraft() {
  imagePreviews.value.forEach((url) => URL.revokeObjectURL(url));
  imagePreviews.value = [];
  selectedImages.value = [];
  removedImageIds.value = [];
}

onBeforeUnmount(() => {
  window.removeEventListener("beforeunload", warnBeforeUnload);
  clearImageDraft();
});
</script>

<template>
  <div class="create-listing-page" :class="{ 'create-listing-page--modal': embedded }">
    <PageHero
      v-if="!embedded"
      title="Edit Item"
      title-id="edit-listing-title"
      description="Update your item information."
      :icon="Pencil"
    />

    <div v-if="listingLoading" class="alert" role="status">Loading listing...</div>

    <div v-else-if="!listing" class="alert error-alert" role="alert">
      <p>Unable to load this listing.</p>
      <BaseButton variant="outline" size="sm" @click="refetchListing()">Try again</BaseButton>
    </div>

    <div v-else-if="isScheduled" class="scheduled-notice">
      <div class="scheduled-icon"><Lock :size="28" /></div>
      <h2>Listing Cannot Be Edited</h2>
      <p>
        This listing has already been accepted and scheduled with a buyer. You
        cannot edit this listing while the schedule is active.
      </p>
      <BaseButton type="button" variant="outline" @click="cancelForm">Cancel</BaseButton>
    </div>

    <MarketplaceListingForm
      v-else
      v-model:title="title"
      v-model:description="description"
      v-model:category-id="categoryId"
      v-model:listing-type="listingType"
      v-model:price="price"
      v-model:condition="condition"
      :form-id="formId"
      mode="edit"
      :embedded="embedded"
      show-cancel
      :categories="categories"
      :categories-loading="categoriesLoading"
      :categories-error="categoriesError"
      :field-errors="fieldErrors"
      :error-message="errorMessage"
      :is-submitting="isSubmitting"
      :submit-disabled="!canSave"
      :existing-images="existingImages"
      :image-previews="imagePreviews"
      :image-count="existingImages.length + selectedImages.length"
      @clear-error="clearFieldError"
      @image-change="handleImageChange"
      @remove-existing-image="removeExistingImage"
      @remove-new-image="removeNewImage"
      @cancel="cancelForm"
      @submit="submitListing"
    />
  </div>
</template>

<style scoped>
.create-listing-page {
  display: grid;
  gap: 18px;
  max-width: 850px;
  margin: 0 auto;
  padding: 30px;
}

.create-listing-page--modal {
  display: flex;
  flex: 1;
  min-width: 0;
  min-height: 0;
  max-width: none;
  margin: 0;
  padding: 0;
}

.scheduled-notice {
  display: flex;
  flex-direction: column;
  align-items: center;
  gap: 14px;
  padding: 40px 28px;
  border: 1px solid var(--line);
  border-radius: 16px;
  background: #fff;
  text-align: center;
}

.scheduled-icon {
  display: grid;
  width: 64px;
  height: 64px;
  place-items: center;
  border-radius: 50%;
  background: #fff7ed;
  color: #ea580c;
}

.scheduled-notice h2 {
  margin: 0;
  color: var(--text);
  font-size: 20px;
  font-weight: 800;
}

.scheduled-notice p {
  max-width: 460px;
  margin: 0 0 8px;
  color: var(--muted);
  font-size: 13px;
  line-height: 1.7;
}

.alert {
  padding: 12px 14px;
  border-radius: 9px;
  font-size: 13px;
}

.error-alert {
  background: #fef2f2;
  color: #dc2626;
}

@media (max-width: 600px) {
  .create-listing-page:not(.create-listing-page--modal) {
    padding: 16px;
  }
}
</style>
