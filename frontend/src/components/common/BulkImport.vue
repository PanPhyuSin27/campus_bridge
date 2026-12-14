<script setup lang="ts" generic="TResult extends ImportResultBase">
import { computed, ref } from "vue";

import BaseButton from "@/components/ui/BaseButton.vue";
import ConfirmDialog from "@/components/ui/ConfirmDialog.vue";
import { useToast } from "@/composables/useToast";

import type { ImportPreview, ImportResultBase } from "./bulkImport.types";

const props = defineProps<{
  title: string;
  description: string;
  previewImport: (file: File) => Promise<ImportPreview>;
  confirmImport: (file: File) => Promise<TResult>;
  downloadErrorReport: (file: File) => Promise<void>;
  getSuccessMessage: (result: TResult) => string;
  getFailureMessage: (result: TResult) => string;
  getErrorMessage: (error: unknown, fallback: string) => string;
  onImported?: (result: TResult) => void | Promise<void>;
}>();

// CLOSE EVENT
const emit = defineEmits<{
  close: [];
}>();

const toast = useToast();

const selectedFile = ref<File | null>(null);
const preview = ref<ImportPreview | null>(null);

const isPreviewing = ref(false);
const isConfirming = ref(false);
const isDownloadingErrorReport = ref(false);
const showValidationDialog = ref(false);

const canConfirmImport = computed(
  () =>
    !!selectedFile.value &&
    !!preview.value &&
    preview.value.total_rows > 0 &&
    preview.value.valid_rows === preview.value.total_rows &&
    preview.value.invalid_rows === 0 &&
    !isPreviewing.value &&
    !isConfirming.value,
);

function handleFileChange(event: Event) {
  const target = event.target as HTMLInputElement;
  const file = target.files?.[0] ?? null;

  preview.value = null;
  selectedFile.value = null;
  showValidationDialog.value = false;

  if (!file) return;

  if (!file.name.toLowerCase().endsWith(".xlsx")) {
    toast.warning("Please select an Excel file (.xlsx).");
    target.value = "";
    return;
  }

  const maxSize = 5 * 1024 * 1024;

  if (file.size > maxSize) {
    toast.warning("File size must not exceed 5 MB.");
    target.value = "";
    return;
  }

  selectedFile.value = file;
}

async function handleImport() {
  if (!selectedFile.value || isPreviewing.value || isConfirming.value) {
    return;
  }

  try {
    isPreviewing.value = true;
    showValidationDialog.value = false;
    preview.value = null;

    // Step 1: Preview and validate
    const previewResult = await props.previewImport(selectedFile.value);

    preview.value = previewResult;

    // Stop if validation fails
    if (
      previewResult.invalid_rows > 0 ||
      previewResult.total_rows === 0 ||
      previewResult.valid_rows !== previewResult.total_rows
    ) {
      showValidationDialog.value = previewResult.invalid_rows > 0;

      if (previewResult.invalid_rows === 0) {
        toast.warning(
          "Empty Data ဖြစ်နေပါတယ်ခဗျာ Excel File တွင် Data ထည့်ရန်လိုအပ်ပါတယ်ခဗျာ",
        );
      }

      return;
    }

    // Step 2: Automatically confirm import
    isPreviewing.value = false;
    isConfirming.value = true;

    const result = await props.confirmImport(selectedFile.value);

    if (!result.imported) {
      toast.error(props.getFailureMessage(result));
      return;
    }

    toast.success(props.getSuccessMessage(result));

    await props.onImported?.(result);

    selectedFile.value = null;
    preview.value = null;
    showValidationDialog.value = false;

    const input = document.getElementById(
      "bulk-import-file",
    ) as HTMLInputElement | null;

    if (input) input.value = "";
  } catch (error: unknown) {
    toast.error(
      props.getErrorMessage(error, "Unable to import the Excel file."),
    );
  } finally {
    isPreviewing.value = false;
    isConfirming.value = false;
  }
}

// DOWNLOAD ERROR REPORT
async function handleDownloadErrorReport() {
  if (
    !selectedFile.value ||
    !preview.value ||
    preview.value.invalid_rows <= 0 ||
    isDownloadingErrorReport.value
  ) {
    return;
  }

  try {
    isDownloadingErrorReport.value = true;

    await props.downloadErrorReport(selectedFile.value);

    showValidationDialog.value = false;

    toast.success("Error report downloaded successfully.");

    // Close the parent Bulk Import modal
    emit("close");
  } catch (error: unknown) {
    toast.error(
      props.getErrorMessage(error, "Unable to download the error report."),
    );
  } finally {
    isDownloadingErrorReport.value = false;
  }
}

async function handleConfirmImport() {
  if (!canConfirmImport.value || !selectedFile.value) {
    return;
  }

  try {
    isConfirming.value = true;

    const result = await props.confirmImport(selectedFile.value);

    if (!result.imported) {
      toast.error(props.getFailureMessage(result));
      return;
    }

    toast.success(props.getSuccessMessage(result));

    await props.onImported?.(result);

    selectedFile.value = null;
    preview.value = null;
    showValidationDialog.value = false;

    const input = document.getElementById(
      "bulk-import-file",
    ) as HTMLInputElement | null;

    if (input) input.value = "";
  } catch (error: unknown) {
    toast.error(
      props.getErrorMessage(error, "Unable to import the Excel file."),
    );
  } finally {
    isConfirming.value = false;
  }
}

// CANCEL VALIDATION AND CLOSE MODAL
function handleCloseValidationDialog() {
  if (isDownloadingErrorReport.value) return;

  showValidationDialog.value = false;

  // Close the parent Bulk Import modal
  emit("close");
}
</script>

<template>
  <section class="bulk-import-card">
    <!-- File Upload -->
    <div class="bulk-import-body">
      <div class="bulk-import-file">
        <label for="bulk-import-file" class="bulk-import-file-label">
          <span>Select Excel File</span>
          <span class="bulk-import-required">*</span>
        </label>

        <label
          for="bulk-import-file"
          class="bulk-import-upload-area"
          :class="{
            'has-file': selectedFile,
            'is-disabled': isPreviewing || isConfirming,
          }"
        >
          <div class="bulk-import-upload-icon">
            <svg
              xmlns="http://www.w3.org/2000/svg"
              width="25"
              height="25"
              viewBox="0 0 24 24"
              fill="none"
              stroke="currentColor"
              stroke-width="1.7"
              stroke-linecap="round"
              stroke-linejoin="round"
            >
              <path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4" />
              <path d="m17 8-5-5-5 5" />
              <path d="M12 3v12" />
            </svg>
          </div>

          <div class="bulk-import-upload-text">
            <strong>
              {{
                selectedFile
                  ? "File selected successfully"
                  : "Import an Excel file to upload"
              }}
            </strong>

            <span>
              {{
                selectedFile
                  ? selectedFile.name
                  : "Click here to browse your files (.xlsx)"
              }}
            </span>
          </div>

          <span class="bulk-import-browse">
            {{ selectedFile ? "Change File" : "Browse Files" }}
          </span>
        </label>

        <input
          id="bulk-import-file"
          type="file"
          accept=".xlsx"
          :disabled="isPreviewing || isConfirming"
          @change="handleFileChange"
        />

        <div class="bulk-import-file-hint">
          <svg
            xmlns="http://www.w3.org/2000/svg"
            width="14"
            height="14"
            viewBox="0 0 24 24"
            fill="none"
            stroke="currentColor"
            stroke-width="1.8"
            stroke-linecap="round"
            stroke-linejoin="round"
          >
            <circle cx="12" cy="12" r="10" />
            <path d="M12 16v-4" />
            <path d="M12 8h.01" />
          </svg>
          Supported format: .xlsx · Maximum file size: 5 MB
        </div>
      </div>

      <!-- Actions -->
      <div class="bulk-import-actions">
        <BaseButton
          type="button"
          :disabled="!selectedFile || isPreviewing || isConfirming"
          @click="handleImport"
        >
          {{
            isPreviewing
              ? "Validating..."
              : isConfirming
                ? "Importing..."
                : "Import Excel"
          }}
        </BaseButton>
      </div>
    </div>

    <!-- Validation Dialog -->
    <ConfirmDialog
      :open="showValidationDialog"
      title="Validation Errors Found"
      message="Validation errors were found. Please download the error report, fix the highlighted cells, and upload the corrected file again."
      confirm-label="Download Error Report"
      cancel-label="Cancel"
      confirm-variant="primary"
      :busy="isDownloadingErrorReport"
      @confirm="handleDownloadErrorReport"
      @cancel="handleCloseValidationDialog"
    />
  </section>
</template>

<style scoped>
.bulk-import-card {
  width: 100%;
  margin: 18px 0;
  overflow: hidden;
  border: 1px solid #e9e3f5;
  border-radius: 15px;
  background: #fff;
  box-shadow: 0 3px 14px rgba(48, 39, 68, 0.045);
}

/* Header */
.bulk-import-header {
  display: flex;
  align-items: center;
  justify-content: space-between;
  flex-wrap: wrap;
  gap: 14px;
  padding: 22px 24px;
  border-bottom: 1px solid #eee9f7;
  background: #fcfbff;
}

.bulk-import-heading {
  display: flex;
  align-items: center;
  gap: 13px;
}

.bulk-import-icon {
  display: flex;
  align-items: center;
  justify-content: center;
  width: 43px;
  height: 43px;
  flex-shrink: 0;
  border-radius: 11px;
  background: #f0eaff;
  color: #7138e5;
}

.bulk-import-heading-text {
  min-width: 0;
}

.bulk-import-eyebrow {
  margin: 0 0 5px;
  color: #7138e5;
  font-size: 10px;
  font-weight: 800;
  letter-spacing: 0.13em;
}

.bulk-import-header h2 {
  margin: 0;
  color: #302744;
  font-size: 17px;
  font-weight: 750;
}

.bulk-import-description {
  margin: 5px 0 0;
  color: #898397;
  font-size: 12px;
  line-height: 1.5;
}

.bulk-import-format {
  padding: 6px 11px;
  border: 1px solid #e5d9ff;
  border-radius: 6px;
  background: #f7f3ff;
  color: #7138e5;
  font-size: 10px;
  font-weight: 750;
  letter-spacing: 0.05em;
}

/* Body */
.bulk-import-body {
  padding: 22px 24px 24px;
}

.bulk-import-file {
  display: flex;
  flex-direction: column;
  gap: 10px;
}

.bulk-import-file-label {
  display: flex;
  align-items: center;
  gap: 8px;
  color: #49415d;
  font-size: 12px;
  font-weight: 700;
}

.bulk-import-required {
  color: #dc2626;
  font-size: 15px;
  font-weight: 500;
  line-height: 1;
}

.bulk-import-file input {
  display: none;
}

.bulk-import-upload-area {
  display: flex;
  align-items: center;
  gap: 14px;
  min-height: 92px;
  padding: 17px 18px;
  border: 1.5px dashed #d9c9f7;
  border-radius: 11px;
  background: #fcfaff;
  cursor: pointer;
  transition: all 0.2s ease;
}

.bulk-import-upload-area:hover:not(.is-disabled) {
  border-color: #8f50f8;
  background: #f8f4ff;
}

.bulk-import-upload-area.has-file {
  border-color: #b8a0ed;
  background: #faf8ff;
}

.bulk-import-upload-area.is-disabled {
  cursor: not-allowed;
  opacity: 0.6;
}

.bulk-import-upload-icon {
  display: flex;
  align-items: center;
  justify-content: center;
  width: 47px;
  height: 47px;
  flex-shrink: 0;
  border-radius: 10px;
  background: #eee7ff;
  color: #7138e5;
}

.bulk-import-upload-text {
  display: flex;
  flex: 1;
  flex-direction: column;
  gap: 5px;
  min-width: 0;
}

.bulk-import-upload-text strong {
  color: #403650;
  font-size: 12px;
  font-weight: 700;
}

.bulk-import-upload-text span {
  color: #91899f;
  font-size: 11px;
  overflow-wrap: anywhere;
}

.bulk-import-browse {
  flex-shrink: 0;
  padding: 8px 13px;
  border: 1px solid #e5d9ff;
  border-radius: 7px;
  background: #fff;
  color: #7138e5;
  font-size: 11px;
  font-weight: 700;
}

.bulk-import-file-hint {
  display: flex;
  align-items: center;
  gap: 6px;
  color: #9791a5;
  font-size: 10px;
}

/* Actions */
.bulk-import-actions {
  display: flex;
  align-items: center;
  justify-content: flex-end;
  flex-wrap: wrap;
  gap: 10px;
  margin-top: 20px;
  padding-top: 18px;
  border-top: 1px solid #f0edf5;
}

/* Preview */
.bulk-import-preview {
  margin: 0 24px 24px;
  padding-top: 20px;
  border-top: 1px solid #eee9f7;
}

.bulk-import-preview-heading {
  display: flex;
  align-items: center;
  justify-content: space-between;
  flex-wrap: wrap;
  gap: 12px;
  margin-bottom: 15px;
}

.bulk-import-preview-heading h3 {
  margin: 0;
  color: #302744;
  font-size: 14px;
  font-weight: 750;
}

.bulk-import-preview-heading p {
  margin: 5px 0 0;
  color: #91899f;
  font-size: 11px;
}

.bulk-import-preview-status {
  padding: 6px 10px;
  border-radius: 6px;
  font-size: 10px;
  font-weight: 700;
}

.bulk-import-preview-status.is-valid {
  background: #eaf8f0;
  color: #16834a;
}

.bulk-import-preview-status.has-errors {
  background: #fff1f0;
  color: #c04444;
}

.bulk-import-summary {
  display: grid;
  grid-template-columns: repeat(3, minmax(0, 1fr));
  gap: 12px;
}

.bulk-import-summary-item {
  display: flex;
  flex-direction: column;
  gap: 9px;
  padding: 15px;
  border: 1px solid #eee9f7;
  border-radius: 10px;
  background: #faf9fc;
}

.bulk-import-summary-item span {
  color: #898397;
  font-size: 11px;
  font-weight: 600;
}

.bulk-import-summary-item strong {
  color: #302744;
  font-size: 23px;
  font-weight: 750;
}

.bulk-import-summary-item.valid strong {
  color: #16834a;
}

.bulk-import-summary-item.invalid strong {
  color: #d04444;
}

.bulk-import-warning,
.bulk-import-success {
  display: flex;
  align-items: center;
  gap: 7px;
  margin: 14px 0 0;
  font-size: 11px;
  line-height: 1.5;
}

.bulk-import-warning {
  color: #c04444;
}

.bulk-import-success {
  color: #16834a;
}

/* Responsive */
@media (max-width: 640px) {
  .bulk-import-header {
    padding: 17px;
  }

  .bulk-import-body {
    padding: 18px 17px;
  }

  .bulk-import-preview {
    margin: 0 17px 18px;
  }

  .bulk-import-upload-area {
    flex-wrap: wrap;
    gap: 10px;
  }

  .bulk-import-browse {
    margin-left: 57px;
  }

  .bulk-import-actions {
    flex-direction: column;
    align-items: stretch;
  }

  .bulk-import-actions > * {
    width: 100%;
  }

  .bulk-import-summary {
    grid-template-columns: 1fr;
    gap: 8px;
  }

  .bulk-import-summary-item {
    flex-direction: row;
    align-items: center;
    justify-content: space-between;
    padding: 12px 14px;
  }
}
</style>
