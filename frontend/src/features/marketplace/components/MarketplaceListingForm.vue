<script setup lang="ts">
import { computed, nextTick, ref, watch } from "vue";
import BaseButton from "@/components/ui/BaseButton.vue";
import type { MarketplaceImage } from "../types/marketplace";

type ListingType = "sale" | "donation" | "wanted";
type FieldErrorKey = "title" | "category_id" | "price" | "images";
type TypeOption = { value: ListingType; label: string };

const LISTING_TYPE_OPTIONS: TypeOption[] = [
  { value: "sale", label: "For Sale" },
  { value: "donation", label: "Donation" },
  { value: "wanted", label: "Needed" },
];

const LISTING_TYPE_LABELS: Record<ListingType, string> = {
  sale: "For Sale",
  donation: "Donation",
  wanted: "Needed",
};

const props = withDefaults(defineProps<{
  mode: "create" | "edit";
  /** Set when the listing type is fixed (edit mode) and cannot be changed. */
  typeLocked?: boolean;
  formId?: string;
  embedded?: boolean;
  showCancel?: boolean;
  categories: { id: number; name: string }[];
  categoriesLoading: boolean;
  categoriesError: boolean;
  fieldErrors: Record<FieldErrorKey, string>;
  errorMessage: string;
  isSubmitting: boolean;
  submitDisabled: boolean;
  existingImages?: MarketplaceImage[];
  imagePreviews?: string[];
  imageCount: number;
}>(), {
  typeLocked: false,
  embedded: false,
  showCancel: false,
  existingImages: () => [],
  imagePreviews: () => [],
});

const title = defineModel<string>("title", { required: true });
const description = defineModel<string>("description", { required: true });
const categoryId = defineModel<string>("categoryId", { required: true });
const listingType = defineModel<ListingType>("listingType", { required: true });
const price = defineModel<number | null>("price", { required: true });
const condition = defineModel<string>("condition", { required: true });

const emit = defineEmits<{
  submit: [];
  cancel: [];
  "clear-error": [key: FieldErrorKey];
  "image-change": [event: Event];
  "remove-existing-image": [imageId: number];
  "remove-new-image": [index: number];
}>();

const fields = ref<HTMLElement>();
const errorAlert = ref<HTMLElement>();

// A listing's type cannot be changed after it was posted. In edit mode the type
// toggle stays visible in its locked state, with only the stored type active.
const isTypeLocked = computed(() => props.mode === "edit" || props.typeLocked);
const listingTypeGroupLabel = computed(() =>
  isTypeLocked.value
    ? `Listing type (locked): ${LISTING_TYPE_LABELS[listingType.value]}`
    : "Listing type",
);

function isTypeOptionLocked(option: ListingType): boolean {
  return isTypeLocked.value && option !== listingType.value;
}

function handleListingTypeChange(type: ListingType) {
  if (isTypeLocked.value) return;
  listingType.value = type;
  if (type !== "sale") {
    price.value = null;
    emit("clear-error", "price");
  }
}

watch(() => props.errorMessage, async (message) => {
  if (!message || !props.embedded) return;
  await nextTick();
  fields.value?.scrollTo({ top: 0 });
  errorAlert.value?.focus({ preventScroll: true });
});
</script>

<template>
  <form
    :id="formId"
    class="listing-form"
    :class="{ 'listing-form--embedded': embedded }"
    @submit.prevent="emit('submit')"
  >
    <div ref="fields" class="listing-fields" :class="{ 'listing-fields--embedded': embedded }">
      <div v-if="errorMessage" ref="errorAlert" class="alert error-alert" role="alert" tabindex="-1">
        {{ errorMessage }}
      </div>

      <div class="listing-type-section">
        <div class="listing-type-heading">
          <div>
            <label>{{ isTypeLocked ? "Item type" : "What would you like to do?" }}</label>
            <p>
              {{ isTypeLocked
                ? "Item type is fixed after posting."
                : "Choose your item type to get started." }}
            </p>
          </div>
        </div>

        <div
          class="listing-type-toggle"
          :class="{ 'listing-type-toggle--locked': isTypeLocked }"
          role="group"
          :aria-label="listingTypeGroupLabel"
        >
          <BaseButton
            v-for="option in LISTING_TYPE_OPTIONS"
            :key="option.value"
            size="sm"
            :variant="listingType === option.value ? 'primary' : 'outline'"
            class="listing-type-tab"
            :aria-pressed="listingType === option.value"
            :aria-disabled="isTypeOptionLocked(option.value) ? 'true' : undefined"
            :title="isTypeOptionLocked(option.value) ? 'Item type cannot be changed after posting.' : undefined"
            @click="handleListingTypeChange(option.value)"
          >{{ option.label }}</BaseButton>
        </div>
      </div>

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
          @input="emit('clear-error', 'title')"
        />
        <small v-if="fieldErrors.title" id="listing-title-error" class="field-error" role="alert">{{ fieldErrors.title }}</small>
      </div>

      <div class="form-group">
        <label for="description">Description</label>
        <textarea
          id="description"
          v-model="description"
          rows="4"
          placeholder="Describe your item..."
        />
      </div>

      <div class="form-group">
        <label for="category">Category <span class="marketplace-required-mark" aria-hidden="true">*</span></label>
        <select
          id="category"
          v-model="categoryId"
          :disabled="categoriesLoading"
          required
          :aria-invalid="Boolean(fieldErrors.category_id)"
          :aria-describedby="fieldErrors.category_id ? 'listing-category-error' : undefined"
          @change="emit('clear-error', 'category_id')"
        >
          <option value="" disabled>{{ categoriesLoading ? "Loading categories..." : "Select category" }}</option>
          <option v-for="category in categories" :key="category.id" :value="String(category.id)">
            {{ category.name }}
          </option>
        </select>
        <small v-if="fieldErrors.category_id" id="listing-category-error" class="field-error" role="alert">{{ fieldErrors.category_id }}</small>
        <small v-if="categoriesError" class="field-error">Unable to load categories. Please refresh the page.</small>
      </div>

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
          @input="emit('clear-error', 'price')"
        />
        <small v-if="fieldErrors.price" id="listing-price-error" class="field-error" role="alert">{{ fieldErrors.price }}</small>
      </div>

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

      <div class="form-group">
        <label for="images">
          Item Images
          <span v-if="listingType === 'wanted'">(Optional)</span>
          <span v-else class="marketplace-required-mark" aria-hidden="true">*</span>
        </label>

        <label class="upload-area" for="images">
          <span class="upload-icon">+</span>
          <strong>Click to upload images</strong>
          <span>JPG, PNG, WEBP · Maximum 5 images · 5 MB each</span>
          <span v-if="listingType === 'wanted'">Photos are optional for needed listings.</span>
          <span v-else-if="mode === 'edit'">New photos are added alongside current images.</span>
        </label>

        <input
          id="images"
          class="file-input"
          type="file"
          accept=".jpg,.jpeg,.png,.webp"
          multiple
          @change="emit('image-change', $event)"
        />

        <small v-if="fieldErrors.images" class="field-error" role="alert">{{ fieldErrors.images }}</small>

        <div v-if="existingImages.length || imagePreviews.length" class="image-grid">
          <div v-for="image in existingImages" :key="`existing-${image.id}`" class="image-preview">
            <img :src="image.url" alt="Current listing image" />
            <button type="button" class="remove-image" aria-label="Remove current image" @click="emit('remove-existing-image', image.id)">×</button>
          </div>
          <div v-for="(preview, index) in imagePreviews" :key="preview" class="image-preview">
            <img :src="preview" :alt="mode === 'edit' ? 'New selected image' : 'Selected item image'" />
            <button type="button" class="remove-image" aria-label="Remove image" @click="emit('remove-new-image', index)">×</button>
          </div>
        </div>

        <small>{{ imageCount }} / 5 images selected</small>
      </div>
    </div>

    <div class="form-actions" :class="{ 'form-actions--embedded': embedded }">
      <BaseButton type="submit" :disabled="submitDisabled">
        {{ isSubmitting ? (mode === 'edit' ? 'Saving...' : 'Creating...') : (mode === 'edit' ? 'Save Changes' : 'Create Item') }}
      </BaseButton>
    </div>
  </form>
</template>

<style scoped>
.listing-form {
  display: flex;
  flex-direction: column;
  gap: 22px;
  padding: 28px;
  border: 1px solid var(--line);
  border-radius: 16px;
  background: #fff;
}

.listing-form--embedded {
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

.listing-fields--embedded {
  flex: 1 1 auto;
  min-height: 0;
  padding: 22px;
  overflow-y: auto;
  overscroll-behavior-y: contain;
  scrollbar-gutter: stable;
}

.listing-fields--embedded:focus-visible {
  outline: 2px solid var(--purple);
  outline-offset: -2px;
}

:global(.modal-body:has(> .create-listing-page--modal)) {
  display: flex;
  padding: 0;
  overflow: hidden;
}

:global(.modal-container:has(.create-listing-page--modal)) {
  max-height: calc(100dvh - 40px);
}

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
  width: 100%;
  box-sizing: border-box;
  padding: 5px;
  border: 1px solid #e9e5f2;
  border-radius: 13px;
  background: #f5f3fa;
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

.listing-type-toggle--locked {
  background: #f7f6fb;
}

.listing-type-toggle--locked .listing-type-tab {
  cursor: not-allowed;
  opacity: 0.55;
}

.listing-type-toggle--locked .listing-type-tab:not([aria-pressed="true"]):hover {
  filter: none;
}

.listing-type-toggle--locked .listing-type-tab[aria-pressed="true"] {
  cursor: default;
  opacity: 1;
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
  font-size: 13px;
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

.upload-area span:last-child,
.form-group small {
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
  display: flex;
  width: 25px;
  height: 25px;
  align-items: center;
  justify-content: center;
  border: 0;
  border-radius: 50%;
  background: #dc2626;
  color: #fff;
  font-size: 18px;
  cursor: pointer;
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

.field-error {
  color: #dc2626 !important;
}

.form-actions {
  display: flex;
  justify-content: flex-end;
  gap: 12px;
  padding-top: 12px;
  border-top: 1px solid var(--line);
}

.form-actions--embedded {
  flex-shrink: 0;
  padding: 12px 22px;
}

@media (max-width: 600px) {
  .listing-form:not(.listing-form--embedded) {
    padding: 18px;
  }

  .listing-fields--embedded {
    padding: 16px;
  }

  .form-actions--embedded {
    padding-inline: 16px;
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

  :global(.modal-container:has(.create-listing-page--modal)) {
    max-height: calc(100dvh - 24px);
  }
}
</style>
