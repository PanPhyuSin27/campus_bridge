<script setup lang="ts">
import { computed, onBeforeUnmount, ref, watch } from "vue";
import { useRoute, useRouter } from "vue-router";
import { Pencil, ShoppingBag, Gift, Search, Lock } from "@lucide/vue";

import { useToast } from "@/composables/useToast";
import PageHero from "@/components/layout/PageHero.vue";
import BaseButton from "@/components/ui/BaseButton.vue";

import {
  useMarketplaceCategories,
  useMarketplaceListing,
  useUpdateListing,
} from "../composables/useMarketplace";

import type {
  MarketplaceImage,
  MarketplaceListing,
} from "../types/marketplace";

const route = useRoute();
const router = useRouter();
const toast = useToast();

const props = withDefaults(
  defineProps<{
    embedded?: boolean;
    listingId?: number;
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
  isError: listingError,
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

const isSubmitting = computed(() => updateMutation.isPending.value);

// Do not allow editing when the listing has been accepted and scheduled.
const isScheduled = computed(() => listing.value?.status === "reserved");

// Listing type display options.
// These are read-only in the Edit Listing page.
const listingTypeOptions = [
  {
    value: "sale",
    label: "For Sale",
    description: "Sell your item",
    icon: ShoppingBag,
  },
  {
    value: "donation",
    label: "Donation",
    description: "Give it for free",
    icon: Gift,
  },
  {
    value: "wanted",
    label: "Wanted",
    description: "Looking for an item",
    icon: Search,
  },
] as const;

// Load existing listing data into form.
watch(
  listing,
  (value) => {
    if (!value) return;

    title.value = value.title;
    description.value = value.description ?? "";
    categoryId.value = String(value.category.id);
    listingType.value = value.listing_type;
    price.value = value.price !== null ? Number(value.price) : null;
    condition.value = value.condition ?? "";

    existingImages.value = [...(value.images ?? [])];
  },
  { immediate: true },
);

// Image selection.
function handleImageChange(event: Event) {
  const target = event.target as HTMLInputElement;
  const files = Array.from(target.files ?? []);

  errorMessage.value = "";

  const totalImages =
    existingImages.value.length + selectedImages.value.length + files.length;

  if (totalImages > 5) {
    errorMessage.value = "You can have a maximum of 5 images.";
    target.value = "";
    return;
  }

  const allowedTypes = ["image/jpeg", "image/png", "image/webp"];

  for (const file of files) {
    if (!allowedTypes.includes(file.type)) {
      errorMessage.value = "Only JPG, JPEG, PNG and WEBP images are allowed.";
      target.value = "";
      return;
    }

    if (file.size > 5 * 1024 * 1024) {
      errorMessage.value = "Each image must be smaller than 5 MB.";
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
    emit("close");
    return;
  }

  router.back();
}

// Submit update.
function submitListing() {
  errorMessage.value = "";

  // Extra protection: do not submit scheduled listings.
  if (isScheduled.value) {
    errorMessage.value =
      "This listing cannot be edited because it has already been scheduled with a buyer.";
    return;
  }

  if (!categoryId.value) {
    errorMessage.value = "Please select a category.";
    return;
  }

  if (!title.value.trim()) {
    errorMessage.value = "Please enter the item title.";
    return;
  }

  // Sale price must be a non-negative whole number.
  if (listingType.value === "sale") {
    if (
      price.value === null ||
      !Number.isInteger(price.value) ||
      price.value < 0
    ) {
      errorMessage.value = "Please enter a valid whole number price.";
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

        imagePreviews.value.forEach((url) => {
          URL.revokeObjectURL(url);
        });

        if (props.embedded) {
          emit("updated");
        } else {
          void router.push({
            name: "seller-requests",
          });
        }
      },

      onError: (error: any) => {
        const errors = error.response?.data?.errors;

        if (errors) {
          errorMessage.value = Object.values(errors).flat().join(" ");
        } else {
          errorMessage.value =
            error.response?.data?.message ??
            "Failed to update listing. Please try again.";
        }
      },
    },
  );
}

onBeforeUnmount(() => {
  imagePreviews.value.forEach((url) => {
    URL.revokeObjectURL(url);
  });
});
</script>

<template>
  <main
    class="create-listing-page"
    :class="{
      'create-listing-page--embedded': embedded,
    }"
  >
    <PageHero
      v-if="!embedded"
      title="Edit listing"
      title-id="edit-listing-title"
      description="Update your item information."
      :icon="Pencil"
    />

    <!-- Loading -->
    <div v-if="listingLoading" class="alert">Loading listing...</div>

    <!-- Listing error -->
    <div v-else-if="listingError || !listing" class="alert error-alert">
      Unable to load this listing. Please try again.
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

      <BaseButton type="button" variant="outline" @click="cancelForm">
        Back
      </BaseButton>
    </div>

    <!-- Edit form -->
    <form v-else class="listing-form" @submit.prevent="submitListing">
      <!-- Error message -->
      <div v-if="errorMessage" class="alert error-alert">
        {{ errorMessage }}
      </div>

      <!-- Listing Type: read-only -->
      <div class="form-group">
        <label>Listing Type</label>

        <div class="listing-type-grid">
          <div
            v-for="option in listingTypeOptions"
            :key="option.value"
            class="listing-type-card"
            :class="{
              'listing-type-card--active': listingType === option.value,
            }"
            :aria-current="listingType === option.value ? 'true' : undefined"
          >
            <component :is="option.icon" :size="22" />

            <strong>{{ option.label }}</strong>

            <small>{{ option.description }}</small>

            <span v-if="listingType === option.value" class="selected-label">
              Current Type
            </span>
          </div>
        </div>

        <small class="field-hint">
          Listing type cannot be changed after creating a post.
        </small>
      </div>

      <!-- Title -->
      <div class="form-group">
        <label for="title">Item Title *</label>

        <input
          id="title"
          v-model="title"
          type="text"
          maxlength="180"
          placeholder="e.g. Scientific Calculator"
          required
        />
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
        <label for="category">Category *</label>

        <select
          id="category"
          v-model="categoryId"
          :disabled="categoriesLoading"
          required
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

        <small v-if="categoriesError" class="field-error">
          Unable to load categories. Please refresh the page.
        </small>
      </div>

      <!-- Price -->
      <div v-if="listingType === 'sale'" class="form-group">
        <label for="price">Price (MMK) *</label>

        <input
          id="price"
          v-model.number="price"
          type="number"
          min="0"
          step="1"
          placeholder="Enter price"
          required
        />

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
        <label>Listing Images</label>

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
          class="file-input"
          type="file"
          accept=".jpg,.jpeg,.png,.webp"
          multiple
          @change="handleImageChange"
        />

        <small>
          {{ existingImages.length + selectedImages.length }}
          / 5 total images
        </small>
      </div>

      <!-- Actions -->
      <div class="form-actions">
        <BaseButton v-if="!embedded" type="button" variant="outline" @click="cancelForm">
          Cancel
        </BaseButton>

        <BaseButton
          type="submit"
          :disabled="isSubmitting || categoriesLoading || !categoryId"
        >
          {{ isSubmitting ? "Updating..." : "Save Changes" }}
        </BaseButton>
      </div>
    </form>
  </main>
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

/* Listing Type */
.listing-type-grid {
  display: grid;
  grid-template-columns: repeat(3, minmax(0, 1fr));
  gap: 12px;
}

.listing-type-card {
  position: relative;
  display: flex;
  min-height: 130px;
  flex-direction: column;
  align-items: center;
  justify-content: center;
  gap: 9px;
  padding: 16px 10px;
  border: 1px solid var(--line);
  border-radius: 12px;
  background: #f8fafc;
  color: var(--muted);
  text-align: center;
  transition: all 0.2s ease;
}

.listing-type-card strong {
  color: var(--text);
  font-size: 13px;
}

.listing-type-card small {
  color: var(--muted);
  font-size: 11px;
}

.listing-type-card--active {
  border: 2px solid var(--purple);
  background: #f2eeff;
  color: var(--purple);
}

.listing-type-card--active strong {
  color: var(--purple);
}

.selected-label {
  padding: 4px 9px;
  border-radius: 20px;
  background: var(--purple);
  color: #fff;
  font-size: 10px;
  font-weight: 700;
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

.file-input {
  display: none;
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

  .listing-form {
    padding: 18px;
  }

  .listing-type-grid {
    gap: 7px;
  }

  .listing-type-card {
    min-height: 120px;
    padding: 12px 5px;
  }

  .listing-type-card strong {
    font-size: 11px;
  }

  .listing-type-card small {
    font-size: 10px;
  }

  .image-grid {
    grid-template-columns: repeat(3, minmax(0, 1fr));
  }
}
</style>
