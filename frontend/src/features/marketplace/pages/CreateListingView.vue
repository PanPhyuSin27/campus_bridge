<script setup lang="ts">
import { computed, onBeforeUnmount, reactive, ref } from "vue";
import { useRouter } from "vue-router";
import { PackagePlus } from "@lucide/vue";
import { useToast } from "@/composables/useToast";
import PageHero from "@/components/layout/PageHero.vue";
import MarketplaceListingForm from "../components/MarketplaceListingForm.vue";
import {
  useMarketplaceCategories,
  useCreateListing,
} from "../composables/useMarketplace";

const router = useRouter();
const toast = useToast();
const props = withDefaults(defineProps<{ embedded?: boolean }>(), { embedded: false });
const emit = defineEmits<{ close: []; created: [] }>();

const { data: categoriesResponse, isLoading: categoriesLoading, isError: categoriesError } = useMarketplaceCategories();
const categories = computed(() => categoriesResponse.value?.data ?? []);
const createMutation = useCreateListing();

const title = ref("");
const description = ref("");
const categoryId = ref("");
const listingType = ref<"sale" | "donation" | "wanted">("sale");
const price = ref<number | null>(null);
const condition = ref("");
const selectedImages = ref<File[]>([]);
const imagePreviews = ref<string[]>([]);
const errorMessage = ref("");
const fieldErrors = reactive({ title: "", category_id: "", price: "", images: "" });

const isSubmitting = computed(() => createMutation.isPending.value);

function clearFieldError(key: keyof typeof fieldErrors) {
  fieldErrors[key] = "";
}

function clearFieldErrors() {
  Object.keys(fieldErrors).forEach((key) => clearFieldError(key as keyof typeof fieldErrors));
}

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

  for (const file of files) {
    if (!["image/jpeg", "image/png", "image/webp"].includes(file.type)) {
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

function removeImage(index: number) {
  const previewUrl = imagePreviews.value[index];
  if (previewUrl) URL.revokeObjectURL(previewUrl);
  selectedImages.value.splice(index, 1);
  imagePreviews.value.splice(index, 1);
  fieldErrors.images = "";
}

function cancelForm() {
  if (props.embedded) {
    emit("close");
    return;
  }
  router.back();
}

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
  if (listingType.value === "sale" && (
    price.value === null || !Number.isInteger(price.value) || price.value < 0
  )) {
    fieldErrors.price = "Please enter a valid whole number price.";
    return;
  }
  if (listingType.value !== "wanted" && selectedImages.value.length === 0) {
    fieldErrors.images = "Please upload at least one image.";
    return;
  }

  const formData = new FormData();
  formData.append("category_id", categoryId.value);
  formData.append("title", title.value.trim());
  formData.append("listing_type", listingType.value);
  if (description.value.trim()) formData.append("description", description.value.trim());
  if (listingType.value === "sale") formData.append("price", String(price.value));
  if (condition.value) formData.append("condition", condition.value);
  selectedImages.value.forEach((image) => formData.append("images[]", image));

  createMutation.mutate(formData, {
    onSuccess: () => {
      toast.success("Marketplace listing created successfully.");
      imagePreviews.value.forEach((url) => URL.revokeObjectURL(url));
      if (props.embedded) emit("created");
      else void router.push("/marketplace");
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
        if (unassigned.length) errorMessage.value = unassigned.join(" ");
      } else {
        errorMessage.value = error.response?.data?.message ?? "Failed to create item. Please try again.";
      }
    },
  });
}

onBeforeUnmount(() => imagePreviews.value.forEach((url) => URL.revokeObjectURL(url)));
</script>

<template>
  <main class="create-listing-page" :class="{ 'create-listing-page--modal': embedded }">
    <PageHero
      v-if="!embedded"
      title="Create Item"
      title-id="create-listing-title"
      description="Share your items with other students on campus."
      :icon="PackagePlus"
    />

    <MarketplaceListingForm
      v-model:title="title"
      v-model:description="description"
      v-model:category-id="categoryId"
      v-model:listing-type="listingType"
      v-model:price="price"
      v-model:condition="condition"
      mode="create"
      :embedded="embedded"
      :show-cancel="!embedded"
      :categories="categories"
      :categories-loading="categoriesLoading"
      :categories-error="categoriesError"
      :field-errors="fieldErrors"
      :error-message="errorMessage"
      :is-submitting="isSubmitting"
      :submit-disabled="isSubmitting || categoriesLoading"
      :image-previews="imagePreviews"
      :image-count="selectedImages.length"
      @clear-error="clearFieldError"
      @image-change="handleImageChange"
      @remove-new-image="removeImage"
      @cancel="cancelForm"
      @submit="submitListing"
    />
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
  display: flex;
  flex: 1;
  min-width: 0;
  min-height: 0;
  max-width: none;
  margin: 0;
}
</style>
