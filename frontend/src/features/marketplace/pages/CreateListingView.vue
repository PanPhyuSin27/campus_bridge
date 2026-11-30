<script setup lang="ts">
import { computed, onBeforeUnmount, ref } from "vue";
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

const isSubmitting = computed(() => createMutation.isPending.value);

// Image selection
function handleImageChange(event: Event) {
  const target = event.target as HTMLInputElement;
  const files = Array.from(target.files ?? []);

  errorMessage.value = "";

  if (selectedImages.value.length + files.length > 5) {
    errorMessage.value = "You can upload a maximum of 5 images.";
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

  // Add new images without removing previous images
  selectedImages.value.push(...files);

  // Generate previews for newly selected images
  const newPreviews = files.map((file) => URL.createObjectURL(file));

  imagePreviews.value.push(...newPreviews);

  // Allow selecting the same file again if needed
  target.value = "";
}

function removeImage(index: number) {
  URL.revokeObjectURL(imagePreviews.value[index] || "");

  selectedImages.value.splice(index, 1);
  imagePreviews.value.splice(index, 1);
}

// Change listing type
function handleListingTypeChange() {
  if (listingType.value !== "sale") {
    price.value = null;
  }
}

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

  if (!categoryId.value) {
    errorMessage.value = "Please select a category.";
    return;
  }

  if (!title.value.trim()) {
    errorMessage.value = "Please enter the item title.";
    return;
  }

  if (listingType.value === "sale") {
    if (price.value === null || price.value < 0) {
      errorMessage.value = "Please enter a valid price for sale listings.";
      return;
    }
  }

  if (listingType.value !== "wanted" && selectedImages.value.length === 0) {
    errorMessage.value = "Please upload at least one image.";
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
        errorMessage.value = Object.values(errors).flat().join(" ");
      } else {
        errorMessage.value =
          error.response?.data?.message ??
          "Failed to create listing. Please try again.";
      }
    },
  });
}

onBeforeUnmount(() => {
  imagePreviews.value.forEach((url) => URL.revokeObjectURL(url));
});
</script>

<template>
  <main class="create-listing-page" :class="{ 'create-listing-page--modal': embedded }">
    <PageHero
      v-if="!embedded"
      title="Create a listing"
      title-id="create-listing-title"
      description="Share your items with other students on campus."
      :icon="PackagePlus"
    />

    <form class="listing-form" @submit.prevent="submitListing">
      <!-- Error Message -->
      <div v-if="errorMessage" class="alert error-alert">
        {{ errorMessage }}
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
        />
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

      <!-- Listing Type -->
      <div class="form-group">
        <label for="listingType">Listing Type *</label>

        <select
          id="listingType"
          v-model="listingType"
          required
          @change="handleListingTypeChange"
        >
          <option value="sale">For Sale</option>
          <option value="donation">Donation</option>
          <option value="wanted">Wanted</option>
        </select>
      </div>

      <!-- Price -->
      <div v-if="listingType === 'sale'" class="form-group">
        <label for="price">Price (MMK) *</label>

        <input
          id="price"
          v-model.number="price"
          type="number"
          min="0"
          step="0.01"
          placeholder="Enter price"
          required
        />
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
          Item Images {{ listingType === "wanted" ? "(Optional)" : "*" }}
        </label>

        <label class="upload-area" for="images">
          <span class="upload-icon">＋</span>
          <strong>Click to upload images</strong>
          <span>JPG, PNG, WEBP · Maximum 5 images · 5 MB each</span>
          <span v-if="listingType === 'wanted'">Photos are optional for wanted listings.</span>
        </label>

        <input
          id="images"
          class="file-input"
          type="file"
          accept=".jpg,.jpeg,.png,.webp"
          multiple
          @change="handleImageChange"
        />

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

        <small>{{ selectedImages.length }} / 5 images selected</small>
      </div>

      <!-- Submit -->
      <div class="form-actions">
        <BaseButton type="button" variant="outline" @click="cancelForm">Cancel</BaseButton>

        <BaseButton
          type="submit"
          :disabled="isSubmitting || categoriesLoading"
        >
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

.create-listing-page--modal {
  max-width: none;
  margin: 0;
}

.create-listing-page--modal .listing-form {
  padding: 0;
  border: 0;
  border-radius: 0;
  background: transparent;
}

.page-header {
  margin-bottom: 25px;
}

.eyebrow {
  color: var(--purple);
  font-size: 11px;
  font-weight: 800;
  letter-spacing: 2px;
}

.page-header h1 {
  margin: 9px 0;
  color: var(--text);
  font-size: 28px;
  font-weight: 800;
}

.page-header p {
  color: var(--muted);
  font-size: 14px;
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
  background: #fff;
  color: var(--text);
  font: inherit;
}

.form-group input:focus,
.form-group select:focus,
.form-group textarea:focus {
  border-color: var(--purple);
  box-shadow: 0 0 0 3px #7246db1c;
  outline: none;
  background: #fff;
}

.form-group textarea {
  resize: vertical;
}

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

.success-alert {
  background: #f0fdf4;
  color: #15803d;
}

.form-actions {
  display: flex;
  justify-content: flex-end;
  gap: 12px;
  padding-top: 12px;
  border-top: 1px solid var(--line);
}

.cancel-button,
.submit-button {
  padding: 12px 20px;
  border-radius: 9px;
  font-size: 13px;
  font-weight: 700;
  cursor: pointer;
}

.cancel-button {
  border: 1px solid var(--line);
  background: #fff;
  color: var(--muted);
}

.submit-button {
  border: none;
  background: var(--purple);
  color: #fff;
}

.submit-button:disabled {
  opacity: 0.6;
  cursor: not-allowed;
}

@media (max-width: 600px) {
  .listing-form {
    padding: 18px;
  }

  .image-grid {
    grid-template-columns: repeat(3, minmax(0, 1fr));
  }
}
</style>
