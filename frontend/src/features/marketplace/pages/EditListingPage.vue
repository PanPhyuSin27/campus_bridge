<script setup lang="ts">
import { computed, nextTick, onBeforeUnmount, reactive, ref, watch } from "vue";
import { onBeforeRouteLeave, onBeforeRouteUpdate, useRoute, useRouter } from "vue-router";
import { Lock, Pencil } from "@lucide/vue";
import { isAxiosError } from "axios";

import { requestConfirmation } from "@/composables/useConfirmationDialog";
import { useToast } from "@/composables/useToast";
import PageHero from "@/components/layout/PageHero.vue";
import BaseButton from "@/components/ui/BaseButton.vue";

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

const listingId = computed(() => props.listingId ?? Number(route.params.id));

const {
  data: listing,
  isLoading: listingLoading,
  refetch: refetchListing,
} = useMarketplaceListing(listingId);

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

const existingImages = ref<MarketplaceImage[]>([]);
const removedImageIds = ref<number[]>([]);
const selectedImages = ref<File[]>([]);
const imagePreviews = ref<string[]>([]);

const errorMessage = ref("");
const errorBanner = ref<HTMLElement>();
const fieldErrors = reactive({ title: "", category_id: "", price: "", images: "" });

function clearFieldErrors() {
  fieldErrors.title = "";
  fieldErrors.category_id = "";
  fieldErrors.price = "";
  fieldErrors.images = "";
}

const isSubmitting = computed(() => updateMutation.isPending.value);

// Do not allow editing when the listing has been accepted and scheduled.
const isScheduled = computed(() => listing.value?.status === "reserved");

const typeLabels = { sale: "For Sale", donation: "Donation", wanted: "Wanted" };
const canSave = computed(() => Boolean(listing.value && !isScheduled.value && !isSubmitting.value
  && !categoriesLoading.value && categoryId.value));
const currentFields = computed(() => JSON.stringify([title.value, description.value, categoryId.value, price.value, condition.value]));
const savedFields = ref("");
const draftListingId = ref<number>();
const hasChanges = computed(() => draftListingId.value !== undefined && (
  savedFields.value !== currentFields.value || removedImageIds.value.length > 0 || selectedImages.value.length > 0
));

watch(errorMessage, async (message) => {
  if (!message) return;
  await nextTick();
  errorBanner.value?.focus({ preventScroll: true });
  errorBanner.value?.scrollIntoView({ block: "nearest" });
});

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
}

function removeNewImage(index: number) {
  const previewUrl = imagePreviews.value[index];

  if (previewUrl) {
    URL.revokeObjectURL(previewUrl);
  }

  selectedImages.value.splice(index, 1);
  imagePreviews.value.splice(index, 1);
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

  const formData = new FormData();

  formData.append("category_id", categoryId.value);
  formData.append("title", title.value.trim());

  // Keep the original listing type.
  // The user cannot change it from this page.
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
  <div
    class="create-listing-page"
    :class="{
      'create-listing-page--embedded': embedded,
    }"
  >
    <PageHero
      v-if="!embedded"
      title="Edit Item"
      title-id="edit-listing-title"
      description="Update your item information."
      :icon="Pencil"
    />

    <!-- Loading -->
    <div v-if="listingLoading" class="alert" role="status">Loading listing...</div>

    <!-- Listing error -->
    <div v-else-if="!listing" class="alert error-alert" role="alert">
      <p>Unable to load this listing.</p>
      <BaseButton variant="outline" size="sm" @click="refetchListing()">Try again</BaseButton>
    </div>

    <!-- Scheduled listing: editing is not allowed -->
    <div v-else-if="isScheduled" class="scheduled-notice">
      <div class="scheduled-icon">
        <Lock :size="28" />
      </div>

      <h2>Listing Cannot Be Edited</h2>

      <p>
        This listing has already been accepted and scheduled with a buyer. You
        cannot edit this listing while the schedule is active.
      </p>

      <BaseButton v-if="!embedded" type="button" variant="outline" @click="cancelForm">
        Back
      </BaseButton>
    </div>

    <!-- Edit form -->
    <form v-else :id="formId" class="listing-form" @submit.prevent="submitListing">
      <!-- Error message -->
      <div v-if="errorMessage" ref="errorBanner" class="alert error-alert" role="alert" tabindex="-1">
        {{ errorMessage }}
      </div>

      <div class="form-group">
        <strong>Listing type</strong>
        <span class="locked-listing-type">
          <Lock :size="14" aria-hidden="true" />
          {{ typeLabels[listingType] }}
        </span>
        <small class="field-hint">Listing type is fixed after posting.</small>
      </div>

      <!-- Title -->
      <div class="form-group">
        <label for="title">Item Title <span class="marketplace-required-mark" aria-hidden="true">*</span></label>

        <input
          id="title"
          v-model="title"
          type="text"
          maxlength="180"
          placeholder="e.g. Scientific Calculator"
          required
          :aria-invalid="Boolean(fieldErrors.title)"
          :aria-describedby="fieldErrors.title ? 'edit-listing-title-error' : undefined"
          @input="fieldErrors.title = ''"
        />
        <small v-if="fieldErrors.title" id="edit-listing-title-error" class="field-error" role="alert">{{ fieldErrors.title }}</small>
      </div>

      <!-- Description -->
      <div class="form-group">
        <label for="description">Description</label>

        <textarea
          id="description"
          v-model="description"
          rows="4"
          placeholder="Describe your item..."
        ></textarea>
      </div>

      <!-- Category -->
      <div class="form-group">
        <label for="category">Category <span class="marketplace-required-mark" aria-hidden="true">*</span></label>

        <select
          id="category"
          v-model="categoryId"
          :disabled="categoriesLoading"
          required
          :aria-invalid="Boolean(fieldErrors.category_id)"
          :aria-describedby="fieldErrors.category_id ? 'edit-listing-category-error' : undefined"
          @change="fieldErrors.category_id = ''"
        >
          <option value="" disabled>
            {{
              categoriesLoading ? "Loading categories..." : "Select category"
            }}
          </option>

          <option
            v-for="category in categories"
            :key="category.id"
            :value="String(category.id)"
          >
            {{ category.name }}
          </option>
        </select>

        <small v-if="fieldErrors.category_id" id="edit-listing-category-error" class="field-error" role="alert">{{ fieldErrors.category_id }}</small>

        <small v-if="categoriesError" class="field-error">
          Unable to load categories. Please refresh the page.
        </small>
      </div>

      <!-- Price -->
      <div v-if="listingType === 'sale'" class="form-group">
        <label for="price">Price (MMK) <span class="marketplace-required-mark" aria-hidden="true">*</span></label>

        <input
          id="price"
          v-model.number="price"
          type="number"
          min="0"
          step="1"
          placeholder="Enter price"
          required
          :aria-invalid="Boolean(fieldErrors.price)"
          :aria-describedby="fieldErrors.price ? 'edit-listing-price-error' : undefined"
          @input="fieldErrors.price = ''"
        />

        <small v-if="fieldErrors.price" id="edit-listing-price-error" class="field-error" role="alert">{{ fieldErrors.price }}</small>

        <small class="field-hint">
          Enter a whole number only. Decimal values are not allowed.
        </small>
      </div>

      <!-- Condition -->
      <div class="form-group">
        <label for="condition">Condition</label>

        <select id="condition" v-model="condition">
          <option value="">Select condition</option>
          <option value="new">New</option>
          <option value="like_new">Like New</option>
          <option value="good">Good</option>
          <option value="fair">Fair</option>
          <option value="poor">Poor</option>
        </select>
      </div>

      <!-- Existing and newly selected images -->
      <div class="form-group">
        <label for="images">Listing Images</label>

        <div
          v-if="existingImages.length || imagePreviews.length"
          class="image-grid"
        >
          <!-- Existing images -->
          <div
            v-for="image in existingImages"
            :key="image.id"
            class="image-preview"
          >
            <img :src="image.url" alt="Current listing image" />

            <button
              type="button"
              class="remove-image"
              aria-label="Remove current image"
              @click="removeExistingImage(image.id)"
            >
              ×
            </button>
          </div>

          <!-- New images -->
          <div
            v-for="(preview, index) in imagePreviews"
            :key="preview"
            class="image-preview"
          >
            <img :src="preview" alt="New selected image" />

            <button
              type="button"
              class="remove-image"
              aria-label="Remove newly selected image"
              @click="removeNewImage(index)"
            >
              ×
            </button>
          </div>
        </div>

        <small v-else> No images added yet. </small>

        <label class="upload-area" for="images">
          <span class="upload-icon">+</span>

          <strong>Add photos</strong>

          <span> JPG, PNG, WEBP · Maximum 5 images · 5 MB each </span>

          <span> New photos are added alongside current images. </span>
        </label>

        <input
          id="images"
          class="sr-only file-input"
          type="file"
          accept=".jpg,.jpeg,.png,.webp"
          multiple
          @change="handleImageChange"
        />

        <small v-if="fieldErrors.images" class="field-error" role="alert">{{ fieldErrors.images }}</small>

        <small>
          {{ existingImages.length + selectedImages.length }}
          / 5 total images
        </small>
      </div>

      <!-- Actions -->
      <div v-if="!embedded" class="form-actions">
        <BaseButton type="button" variant="outline" @click="cancelForm">
          Cancel
        </BaseButton>

        <BaseButton
          type="submit"
          :disabled="!canSave"
        >
          {{ isSubmitting ? "Updating..." : "Save Changes" }}
        </BaseButton>
      </div>
    </form>
  </div>
</template>

<style scoped>
.create-listing-page {
  max-width: 850px;
  margin: 0 auto;
  padding: 30px;
}

.create-listing-page--embedded {
  max-width: none;
  margin: 0;
  padding: 0;
}

.create-listing-page--embedded .listing-form {
  padding: 0;
  border: 0;
  border-radius: 0;
}

.listing-form {
  display: flex;
  flex-direction: column;
  gap: 20px;
  padding: 28px;
  border: 1px solid var(--line);
  border-radius: 16px;
  background: #fff;
}

/* Form fields */
.form-group {
  display: flex;
  flex-direction: column;
  gap: 9px;
}

.form-group > label:not(.upload-area) {
  color: var(--text);
  font-size: 13px;
  font-weight: 700;
}

.form-group label .marketplace-required-mark {
  color: #d94055 !important;
}

.form-group input:not([type="file"]),
.form-group select,
.form-group textarea {
  width: 100%;
  box-sizing: border-box;
  padding: 12px 14px;
  border: 1px solid var(--line);
  border-radius: 9px;
  outline: none;
  background: #f8fafc;
  color: var(--text);
  font-size: 13px;
}

.form-group input:focus,
.form-group select:focus,
.form-group textarea:focus {
  border-color: var(--purple);
  background: #fff;
}

.form-group textarea {
  resize: vertical;
}

.field-hint {
  color: var(--muted);
  font-size: 11px;
}

.locked-listing-type {
  display: inline-flex;
  width: fit-content;
  align-items: center;
  gap: 6px;
  padding: 4px 10px;
  border: 1px solid var(--line);
  border-radius: 20px;
  background: #f2eeff;
  color: #5736a4;
  font-size: 13px;
  font-weight: 750;
}

/* Scheduled notice */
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

/* Image upload */
.upload-area {
  display: flex;
  flex-direction: column;
  align-items: center;
  gap: 8px;
  padding: 28px;
  border: 2px dashed #cbd5e1;
  border-radius: 12px;
  background: #f8fafc;
  cursor: pointer;
  text-align: center;
}

.upload-area:hover {
  border-color: var(--purple);
  background: #f2eeff;
}

.upload-icon {
  color: var(--purple);
  font-size: 30px;
}

.upload-area strong {
  color: var(--text);
  font-size: 13px;
}

.upload-area span:last-child {
  color: var(--muted);
  font-size: 11px;
}

.form-group:has(.file-input:focus-visible) .upload-area {
  outline: 2px solid var(--purple);
  outline-offset: 2px;
}

.image-grid {
  display: grid;
  grid-template-columns: repeat(5, minmax(0, 1fr));
  gap: 12px;
}

.image-preview {
  position: relative;
  display: grid;
  aspect-ratio: 1;
  place-items: center;
  overflow: hidden;
  border-radius: 9px;
  background: #f3f3f5;
}

.image-preview img {
  display: block;
  width: 100%;
  height: 100%;
  object-fit: contain;
  object-position: center;
}

.remove-image {
  position: absolute;
  top: 5px;
  right: 5px;
  width: 25px;
  height: 25px;
  border: none;
  border-radius: 50%;
  background: #dc2626;
  color: #fff;
  font-size: 18px;
  cursor: pointer;
}

/* Alerts */
.alert {
  padding: 12px 14px;
  border-radius: 9px;
  font-size: 13px;
}

.error-alert {
  background: #fef2f2;
  color: #dc2626;
}

.field-error {
  color: #dc2626 !important;
}

.form-group small {
  color: var(--muted);
  font-size: 11px;
}

/* Actions */
.form-actions {
  display: flex;
  justify-content: flex-end;
  gap: 12px;
  padding-top: 12px;
  border-top: 1px solid var(--line);
}

/* Responsive */
@media (max-width: 600px) {
  .create-listing-page {
    padding: 16px;
  }

  .create-listing-page--embedded {
    padding: 0;
  }

  .listing-form {
    padding: 18px;
  }

  .image-grid {
    grid-template-columns: repeat(3, minmax(0, 1fr));
  }
}
</style>
