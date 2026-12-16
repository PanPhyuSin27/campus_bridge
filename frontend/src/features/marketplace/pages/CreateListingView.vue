<script setup lang="ts">
import { computed, nextTick, onBeforeUnmount, reactive, ref, useTemplateRef } from "vue";
import { useRouter } from "vue-router";
import { PackagePlus } from "@lucide/vue";
import { useToast } from "@/composables/useToast";
import PageHero from "@/components/layout/PageHero.vue";
import BaseButton from "@/components/ui/BaseButton.vue";
import {
  useMarketplaceCategories,
  useCreateListing,
} from "../composables/useMarketplace";

const router = useRouter();
const toast = useToast();

const props = withDefaults(defineProps<{ embedded?: boolean }>(), {
  embedded: false,
});

const emit = defineEmits<{
  close: [];
  created: [];
}>();

// Fetch categories
const {
  data: categoriesResponse,
  isLoading: categoriesLoading,
  isError: categoriesError,
} = useMarketplaceCategories();

const categories = computed(() => categoriesResponse.value?.data ?? []);

// Create listing mutation
const createMutation = useCreateListing();

// Form fields
const title = ref("");
const description = ref("");
const categoryId = ref("");
const listingType = ref<"sale" | "donation" | "wanted">("sale");
const price = ref<number | null>(null);
const condition = ref("");

const selectedImages = ref<File[]>([]);
const imagePreviews = ref<string[]>([]);

const errorMessage = ref("");
const fieldErrors = reactive({
  title: "",
  category_id: "",
  price: "",
  images: "",
});
const listingFields = useTemplateRef<HTMLElement>("listing-fields");
const errorAlert = useTemplateRef<HTMLElement>("error-alert");

function clearFieldErrors() {
  Object.keys(fieldErrors).forEach((key) => {
    fieldErrors[key as keyof typeof fieldErrors] = "";
  });
}

function showError(message: string) {
  errorMessage.value = message;

  if (props.embedded) {
    void nextTick(() => {
      listingFields.value?.scrollTo({ top: 0 });
      errorAlert.value?.focus({ preventScroll: true });
    });
  }
}

const isSubmitting = computed(() => createMutation.isPending.value);

// Image selection
function handleImageChange(event: Event) {
  const target = event.target as HTMLInputElement;
  const files = Array.from(target.files ?? []);

  errorMessage.value = "";
  fieldErrors.images = "";

  if (selectedImages.value.length + files.length > 5) {
    fieldErrors.images = "You can upload a maximum of 5 images.";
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

  const newPreviews = files.map((file) => URL.createObjectURL(file));

  imagePreviews.value.push(...newPreviews);

  target.value = "";
}

// Remove image
function removeImage(index: number) {
  URL.revokeObjectURL(imagePreviews.value[index] || "");

  selectedImages.value.splice(index, 1);
  imagePreviews.value.splice(index, 1);
}

// Change listing type
function handleListingTypeChange(type: "sale" | "donation" | "wanted") {
  listingType.value = type;

  if (type !== "sale") {
    price.value = null;
  }
}

// Cancel form
function cancelForm() {
  if (props.embedded) {
    emit("close");
    return;
  }

  router.back();
}

// Submit form
function submitListing() {
  errorMessage.value = "";
  clearFieldErrors();

  if (!categoryId.value) {
    fieldErrors.category_id = "Please select a category.";
    return;
  }

  if (!title.value.trim()) {
    fieldErrors.title = "Please enter the item title.";
    return;
  }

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

  if (listingType.value !== "wanted" && selectedImages.value.length === 0) {
    fieldErrors.images = "Please upload at least one image.";
    return;
  }

  const formData = new FormData();

  formData.append("category_id", categoryId.value);
  formData.append("title", title.value.trim());
  formData.append("listing_type", listingType.value);

  if (description.value.trim()) {
    formData.append("description", description.value.trim());
  }

  if (listingType.value === "sale") {
    formData.append("price", String(price.value));
  }

  if (condition.value) {
    formData.append("condition", condition.value);
  }

  selectedImages.value.forEach((image) => {
    formData.append("images[]", image);
  });

  createMutation.mutate(formData, {
    onSuccess: () => {
      toast.success("Marketplace listing created successfully.");

      imagePreviews.value.forEach((url) => URL.revokeObjectURL(url));

      if (props.embedded) {
        emit("created");
      } else {
        router.push("/marketplace");
      }
    },

    onError: (error: any) => {
      const errors = error.response?.data?.errors;

      if (errors) {
        const fieldMap: Record<string, keyof typeof fieldErrors> = {
          title: "title",
          category_id: "category_id",
          price: "price",
          images: "images",
          "images.0": "images",
        };
        const unassigned: string[] = [];
        for (const [key, messages] of Object.entries(errors as Record<string, string | string[]>)) {
          const field = fieldMap[key];
          const firstMessage = Array.isArray(messages) ? messages[0] : messages;
          const message = typeof firstMessage === "string" ? firstMessage : "";
          if (field && message) fieldErrors[field] = message;
          else if (message) unassigned.push(message);
        }
        if (unassigned.length) showError(unassigned.join(" "));
      } else {
        showError(
          error.response?.data?.message ??
          "Failed to create item. Please try again.",
        );
      }
    },
  });
}

// Cleanup image previews
onBeforeUnmount(() => {
  imagePreviews.value.forEach((url) => URL.revokeObjectURL(url));
});
</script>

<template>
  <main
    class="create-listing-page"
    :class="{ 'create-listing-page--modal': embedded }"
  >
    <PageHero
      v-if="!embedded"
      title="Create Item"
      title-id="create-listing-title"
      description="Share your items with other students on campus."
      :icon="PackagePlus"
    />

    <form class="listing-form" @submit.prevent="submitListing">
      <div
        ref="listing-fields"
        class="listing-fields"
        :tabindex="embedded ? 0 : undefined"
        :role="embedded ? 'region' : undefined"
        :aria-label="embedded ? 'Listing fields' : undefined"
      >
        <!-- Error Message -->
        <div v-if="errorMessage" ref="error-alert" class="alert error-alert" role="alert" tabindex="-1">
          {{ errorMessage }}
        </div>

        <!-- Listing Type - TOP -->
        <div class="listing-type-section">
          <div class="listing-type-heading">
            <div>
              <label>What would you like to do?</label>
              <p>Choose your listing type to get started.</p>
            </div>
          </div>

          <div class="listing-type-toggle" role="group" aria-label="Listing type">
            <BaseButton
              size="sm"
              :variant="listingType === 'sale' ? 'primary' : 'outline'"
              class="listing-type-tab"
              :aria-pressed="listingType === 'sale'"
              @click="handleListingTypeChange('sale')"
            >
              For Sale
            </BaseButton>

            <BaseButton
              size="sm"
              :variant="listingType === 'donation' ? 'primary' : 'outline'"
              class="listing-type-tab"
              :aria-pressed="listingType === 'donation'"
              @click="handleListingTypeChange('donation')"
            >
              Donation
            </BaseButton>

            <BaseButton
              size="sm"
              :variant="listingType === 'wanted' ? 'primary' : 'outline'"
              class="listing-type-tab"
              :aria-pressed="listingType === 'wanted'"
              @click="handleListingTypeChange('wanted')"
            >
              Wanted
            </BaseButton>
          </div>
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
            :aria-describedby="fieldErrors.title ? 'listing-title-error' : undefined"
            @input="fieldErrors.title = ''"
          />
          <small v-if="fieldErrors.title" id="listing-title-error" class="field-error" role="alert">{{ fieldErrors.title }}</small>
        </div>

        <!-- Description -->
        <div class="form-group">
          <label for="description">Description</label>

          <textarea
            id="description"
            v-model="description"
            rows="4"
            placeholder="Describe your item..."
          />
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
            :aria-describedby="fieldErrors.category_id ? 'listing-category-error' : undefined"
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

          <small v-if="fieldErrors.category_id" id="listing-category-error" class="field-error" role="alert">{{ fieldErrors.category_id }}</small>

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
            placeholder="Enter price (MMK)"
            required
            :aria-invalid="Boolean(fieldErrors.price)"
            :aria-describedby="fieldErrors.price ? 'listing-price-error' : undefined"
            @input="fieldErrors.price = ''"
          />
          <small v-if="fieldErrors.price" id="listing-price-error" class="field-error" role="alert">{{ fieldErrors.price }}</small>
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

        <!-- Images -->
        <div class="form-group">
          <label for="images">
            Item Images
            <span v-if="listingType === 'wanted'">(Optional)</span>
            <span v-else class="marketplace-required-mark" aria-hidden="true">*</span>
          </label>

          <label class="upload-area" for="images">
            <span class="upload-icon">＋</span>

            <strong>Click to upload images</strong>

            <span> JPG, PNG, WEBP · Maximum 5 images · 5 MB each </span>

            <span v-if="listingType === 'wanted'">
              Photos are optional for wanted listings.
            </span>
          </label>

          <input
            id="images"
            class="file-input"
            type="file"
            accept=".jpg,.jpeg,.png,.webp"
            multiple
            @change="handleImageChange"
          />

        <small v-if="fieldErrors.images" class="field-error" role="alert">{{ fieldErrors.images }}</small>

          <div v-if="imagePreviews.length" class="image-grid">
            <div
              v-for="(preview, index) in imagePreviews"
              :key="preview"
              class="image-preview"
            >
              <img :src="preview" alt="Selected item image" />

              <button
                type="button"
                class="remove-image"
                aria-label="Remove image"
                @click="removeImage(index)"
              >
                ×
              </button>
            </div>
          </div>

          <small> {{ selectedImages.length }} / 5 images selected </small>
        </div>
      </div>

      <!-- Submit -->
      <div class="form-actions">
        <BaseButton v-if="!embedded" type="button" variant="outline" @click="cancelForm">
          Cancel
        </BaseButton>

        <BaseButton type="submit" :disabled="isSubmitting || categoriesLoading">
          {{ isSubmitting ? "Creating..." : "Create Listing" }}
        </BaseButton>
      </div>
    </form>
  </main>
</template>

<style scoped>
.create-listing-page {
  display: grid;
  gap: 18px;
  max-width: 850px;
  margin: 0 auto;
}

/* The embedded form owns scrolling so the actions can stay outside the scroll area. */
:global(.modal-body:has(> .create-listing-page--modal)) {
  display: flex;
  padding: 0;
  overflow: hidden;
}

:global(.modal-container:has(.create-listing-page--modal)) {
  max-height: calc(100dvh - 40px);
}

.create-listing-page--modal {
  display: flex;
  flex: 1;
  min-width: 0;
  min-height: 0;
  max-width: none;
  margin: 0;
}

.create-listing-page--modal .listing-form {
  flex: 1;
  min-width: 0;
  min-height: 0;
  gap: 0;
  padding: 0;
  border: 0;
  border-radius: 0;
  background: transparent;
}

.listing-fields {
  display: flex;
  flex-direction: column;
  gap: 22px;
}

.create-listing-page--modal .listing-fields {
  flex: 1 1 auto;
  min-height: 0;
  padding: 22px;
  overflow-y: auto;
  overscroll-behavior-y: contain;
  scrollbar-gutter: stable;
}

.create-listing-page--modal .listing-fields:focus-visible {
  outline: 2px solid var(--purple);
  outline-offset: -2px;
}

.create-listing-page--modal .form-actions {
  flex-shrink: 0;
  padding: 12px 22px;
}

@media (max-width: 540px) {
  :global(.modal-container:has(.create-listing-page--modal)) {
    max-height: calc(100dvh - 24px);
  }

  .create-listing-page--modal .listing-fields {
    padding: 16px;
  }

  .create-listing-page--modal .form-actions {
    padding-inline: 16px;
  }
}

/* Form */
.listing-form {
  display: flex;
  flex-direction: column;
  gap: 22px;
  padding: 28px;
  border: 1px solid var(--line);
  border-radius: 16px;
  background: #fff;
}

/* Listing Type */
.listing-type-section {
  display: flex;
  flex-direction: column;
  gap: 13px;
  padding-bottom: 22px;
  border-bottom: 1px solid var(--line);
}

.listing-type-heading label {
  color: var(--text);
  font-size: 15px;
  font-weight: 800;
}

.listing-type-heading p {
  margin: 5px 0 0;
  color: var(--muted);
  font-size: 12px;
}

.listing-type-toggle {
  display: grid;
  grid-template-columns: repeat(3, minmax(0, 1fr));
  gap: 6px;
  padding: 5px;
  width: 100%;
  box-sizing: border-box;
  background: #f5f3fa;
  border: 1px solid #e9e5f2;
  border-radius: 13px;
}

.listing-type-toggle .listing-type-tab {
  min-width: 0;
  min-height: 42px;
  padding: 10px 12px;
  font-size: 13px;
  line-height: 1.25;
  text-align: center;
  overflow-wrap: anywhere;
  white-space: normal;
}

/* Form Groups */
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
  background: #fff;
  color: var(--text);
  font: inherit;
}

.form-group input:focus,
.form-group select:focus,
.form-group textarea:focus {
  border-color: var(--purple);
  box-shadow: 0 0 0 3px #7246db1c;
}

.form-group textarea {
  resize: vertical;
}

/* Upload */
.upload-area {
  display: flex;
  flex-direction: column;
  align-items: center;
  gap: 8px;
  padding: 28px;
  border: 2px dashed var(--line);
  border-radius: 12px;
  background: var(--page-background);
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

/* Image Preview */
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

/* Messages */
.form-group small {
  color: var(--muted);
  font-size: 11px;
}

.field-error {
  color: #dc2626 !important;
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
  .listing-form {
    padding: 18px;
  }

  .image-grid {
    grid-template-columns: repeat(3, minmax(0, 1fr));
  }

  .listing-type-toggle {
    gap: 4px;
    padding: 4px;
  }

  .listing-type-toggle .listing-type-tab {
    min-height: 40px;
    padding: 8px 6px;
    font-size: 12px;
  }

  .listing-type-section {
    gap: 11px;
  }
}
</style>
