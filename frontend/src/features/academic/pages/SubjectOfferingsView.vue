<script setup lang="ts">
import { computed, ref, watch, nextTick } from "vue";
import { useRoute, useRouter } from "vue-router";

import { Search, RotateCcw, BookOpen, Download } from "@lucide/vue";

import BaseCard from "@/components/ui/BaseCard.vue";
import BaseModal from "@/components/ui/BaseModal.vue";
import BaseConfirmDialog from "@/components/ui/ConfirmDialog.vue";

import { useToast } from "@/composables/useToast";

import SubjectOfferingForm from "../components/subject-offerings/SubjectOfferingForm.vue";
import SubjectOfferingTable from "../components/subject-offerings/SubjectOfferingTable.vue";

import { useSubjectOfferings } from "../queries/subjectOffering.queries";
import { useAcademicYears } from "../queries/academicYear.queries";
import { useYearLevels } from "../queries/yearLevel.queries";
import { useSemesters } from "../queries/semester.queries";
import { useMajors } from "../queries/major.queries";

import {
  useCreateSubjectOffering,
  useCreateSubjectWithOffering,
  useUpdateSubjectOffering,
  useDeleteSubjectOffering,
} from "../mutations/subjectOffering.mutations";

import type {
  SubjectDraft,
  SubjectOffering,
  SubjectOfferingFormData,
  SubjectOfferingFilters,
  PaginationMeta,
} from "../interfaces/subjectOffering.interface";

import {
  getEmptySubjectOfferingForm,
  validateSubjectOfferingForm,
} from "../utils/subjectOffering.utils";

import { subjectsApi } from "../api/subjects.api";
import type { Subject } from "../interfaces/subject.interface";
import {
  downloadSubjectOfferingImportTemplate,
  previewSubjectOfferingImport,
  confirmSubjectOfferingImport,
} from "../api/subjectOfferings.api";

import type {
  SubjectOfferingImportPreviewResponse,
  SubjectOfferingImportResult,
} from "../api/subjectOfferings.api";
import { useQueryClient } from "@tanstack/vue-query";
import { subjectOfferingKeys } from "../queries/subjectOffering.queries";
const queryClient = useQueryClient();
const isDownloadingTemplate = ref(false);
// ==========================================
// SUBJECT OFFERING BULK IMPORT STATE
// ==========================================

const subjectOfferingImportFile = ref<File | null>(null);

const subjectOfferingImportPreview = ref<
  SubjectOfferingImportPreviewResponse["data"] | null
>(null);

const isPreviewingImport = ref(false);
const isConfirmingImport = ref(false);

const canConfirmImport = computed(
  () =>
    !!subjectOfferingImportFile.value &&
    !!subjectOfferingImportPreview.value &&
    subjectOfferingImportPreview.value.total_rows > 0 &&
    subjectOfferingImportPreview.value.invalid_rows === 0 &&
    subjectOfferingImportPreview.value.valid_rows > 0 &&
    !isPreviewingImport.value &&
    !isConfirmingImport.value,
);
// ==========================================
// TYPES
// ==========================================

type LockedSubject = Pick<Subject, "subject_code" | "subject_name">;

// ==========================================
// ROUTER
// ==========================================

const route = useRoute();
const router = useRouter();

// ==========================================
// NAVIGATE TO SUBJECTS PAGE
// ==========================================

function goToSubjects() {
  router.push({
    name: "admin-subjects",
  });
}

// ==========================================
// GLOBAL TOAST
// ==========================================

const toast = useToast();

// ==========================================
// API ERROR MESSAGE
// ==========================================

function getApiErrorMessage(
  error: unknown,
  fallback = "Something went wrong. Please try again.",
): string {
  if (typeof error !== "object" || error === null) {
    return fallback;
  }

  const axiosError = error as {
    response?: {
      status?: number;
      data?: {
        message?: string;
        errors?: Record<string, string[] | string>;
      };
    };
    message?: string;
  };

  const response = axiosError.response;
  const status = response?.status;
  const data = response?.data;

  // Laravel validation errors (422)
  if (status === 422 && data?.errors) {
    const messages = Object.values(data.errors).flatMap((value) =>
      Array.isArray(value) ? value : [value],
    );

    const firstError = messages.find((message) => typeof message === "string");

    if (firstError) return firstError;
  }

  // Common HTTP errors
  if (status === 401) {
    return "Your session has expired. Please log in again.";
  }

  if (status === 403) {
    return "You do not have permission to perform this action.";
  }

  if (status === 404) {
    return "The requested subject offering could not be found.";
  }

  if (status === 409) {
    return (
      data?.message || "This subject offering conflicts with existing data."
    );
  }

  if (status === 422) {
    return data?.message || "Please check your input and try again.";
  }

  if (status === 429) {
    return "Too many requests. Please wait a moment and try again.";
  }

  if (status !== undefined && status >= 500) {
    return "A server error occurred. Please try again later.";
  }

  // Network error
  if (!response) {
    return "Unable to connect to the server. Please check your internet connection.";
  }

  return data?.message || fallback;
}

async function downloadTemplate() {
  if (isDownloadingTemplate.value) return;

  isDownloadingTemplate.value = true;

  try {
    await downloadSubjectOfferingImportTemplate();

    toast.success("Subject Offering template downloaded successfully.");
  } catch (error) {
    toast.error(
      getApiErrorMessage(
        error,
        "Unable to download Subject Offering template.",
      ),
    );
  } finally {
    isDownloadingTemplate.value = false;
  }
}

function handleSubjectOfferingImportFileChange(event: Event) {
  const target = event.target as HTMLInputElement;
  const file = target.files?.[0] ?? null;

  subjectOfferingImportPreview.value = null;

  if (!file) {
    subjectOfferingImportFile.value = null;
    return;
  }

  if (!file.name.toLowerCase().endsWith(".xlsx")) {
    toast.error("Please select an Excel (.xlsx) file.");
    target.value = "";
    subjectOfferingImportFile.value = null;
    return;
  }

  if (file.size > 5 * 1024 * 1024) {
    toast.error("File size must not exceed 5 MB.");
    target.value = "";
    subjectOfferingImportFile.value = null;
    return;
  }

  subjectOfferingImportFile.value = file;
}

async function handlePreviewSubjectOfferingImport() {
  if (!subjectOfferingImportFile.value || isPreviewingImport.value) return;

  isPreviewingImport.value = true;

  try {
    const response = await previewSubjectOfferingImport(
      subjectOfferingImportFile.value,
    );

    subjectOfferingImportPreview.value = response.data;

    if (response.data.total_rows === 0) {
      toast.warning("The Excel file does not contain any importable rows.");
    } else if (response.data.invalid_rows > 0) {
      toast.warning(
        `Preview completed: ${response.data.invalid_rows} invalid row(s) found.`,
      );
    } else {
      toast.success("Preview completed. All rows are valid.");
    }
  } catch (error) {
    subjectOfferingImportPreview.value = null;

    toast.error(
      getApiErrorMessage(error, "Unable to preview Subject Offering import."),
    );
  } finally {
    isPreviewingImport.value = false;
  }
}

async function handleConfirmSubjectOfferingImport() {
  if (!canConfirmImport.value || !subjectOfferingImportFile.value) return;

  isConfirmingImport.value = true;

  try {
    const response: SubjectOfferingImportResult =
      await confirmSubjectOfferingImport(subjectOfferingImportFile.value);

    if (!response.data.imported) {
      toast.error(
        `Import failed. ${response.data.invalid_rows} invalid row(s) found.`,
      );
      return;
    }

    toast.success(
      `Import successful: ${response.data.subjects_created} subject(s) and ${response.data.offerings_created} offering(s) created.`,
    );

    await Promise.all([
      queryClient.invalidateQueries({
        queryKey: subjectOfferingKeys.all,
      }),
      queryClient.invalidateQueries({
        queryKey: ["subjects"],
      }),
    ]);

    subjectOfferingImportFile.value = null;
    subjectOfferingImportPreview.value = null;
  } catch (error) {
    toast.error(
      getApiErrorMessage(error, "Unable to import Subject Offerings."),
    );
  } finally {
    isConfirmingImport.value = false;
  }
}

// ==========================================
// STATE
// ==========================================

const SUBJECT_DRAFT_KEY = "campus-bridge-subject-draft";

const lockedSubject = ref<LockedSubject | null>(null);
const subjectDraft = ref<SubjectDraft | null>(null);

const isSubjectDraft = ref(false);
const loadingSubject = ref(false);

const search = ref("");
const currentPage = ref(1);

const selectedYearLevel = ref<number | "">("");
const selectedSemester = ref<number | "">("");
const selectedMajor = ref<number | "">("");

const showModal = ref(false);
const editingId = ref<number | null>(null);

const formData = ref<SubjectOfferingFormData>(getEmptySubjectOfferingForm());

// ==========================================
// DELETE CONFIRMATION DIALOG
// ==========================================

const showDeleteDialog = ref(false);

const selectedOffering = ref<SubjectOffering | null>(null);

// ==========================================
// FILTER DROPDOWN QUERIES
// ==========================================

const { data: yearLevelsData, isPending: yearLevelsLoading } = useYearLevels({
  per_page: 100,
});

const { data: semestersData, isPending: semestersLoading } = useSemesters({
  per_page: 100,
});

const { data: majorsData, isLoading: majorsLoading } = useMajors({
  per_page: 100,
});

const yearLevels = computed(() => yearLevelsData.value?.data ?? []);

const semesters = computed(() => semestersData.value?.data ?? []);

const majors = computed(() => majorsData.value?.data ?? []);

const filterOptionsLoading = computed(
  () =>
    yearLevelsLoading.value || semestersLoading.value || majorsLoading.value,
);

// ==========================================
// ACADEMIC YEAR QUERY
// ==========================================

const { data: academicYearsData, isPending: academicYearsLoading } =
  useAcademicYears({
    per_page: 100,
  });

const academicYears = computed(() => academicYearsData.value?.data ?? []);

function isActiveYear(value: unknown): boolean {
  return value === true || value === 1 || value === "1" || value === "true";
}

const activeAcademicYear = computed(
  () =>
    academicYears.value.find((year) => isActiveYear(year.is_active)) ?? null,
);

// ==========================================
// SET ACTIVE ACADEMIC YEAR
// ==========================================

watch(
  activeAcademicYear,
  (year) => {
    if (
      year &&
      showModal.value &&
      editingId.value === null &&
      !formData.value.academic_year_id
    ) {
      formData.value.academic_year_id = year.id;
    }
  },
  { immediate: true },
);

// ==========================================
// FILTER ACTIVE STATE
// ==========================================

const isFilterActive = computed(() => {
  return (
    search.value.trim() !== "" ||
    selectedYearLevel.value !== "" ||
    selectedSemester.value !== "" ||
    selectedMajor.value !== ""
  );
});

// ==========================================
// FILTERS
// ==========================================

const filters = computed<SubjectOfferingFilters>(() => ({
  search: search.value.trim() || undefined,

  year_level_id:
    selectedYearLevel.value !== ""
      ? Number(selectedYearLevel.value)
      : undefined,

  semester_id:
    selectedSemester.value !== "" ? Number(selectedSemester.value) : undefined,

  major_id:
    selectedMajor.value === "" ? undefined : Number(selectedMajor.value),

  page: currentPage.value,
  per_page: 10,
}));

// Automatically reset page when search or filters change
watch([search, selectedYearLevel, selectedSemester, selectedMajor], () => {
  currentPage.value = 1;
});

// ==========================================
// SUBJECT OFFERINGS QUERY
// ==========================================

const { data, isPending, isFetching, error } = useSubjectOfferings(filters);

const subjectOfferings = computed<SubjectOffering[]>(
  () => data.value?.data ?? [],
);

const pagination = computed<PaginationMeta>(
  () =>
    data.value?.meta ?? {
      current_page: 1,
      last_page: 1,
      per_page: 10,
      total: 0,
    },
);

const loading = computed(() => isPending.value || isFetching.value);

const totalSubjectOfferings = computed(() => pagination.value.total);

// ==========================================
// TANSTACK MUTATIONS
// ==========================================

const createSubjectOffering = useCreateSubjectOffering();

const createSubjectWithOffering = useCreateSubjectWithOffering();

const updateSubjectOffering = useUpdateSubjectOffering();

const deleteSubjectOfferingMutation = useDeleteSubjectOffering();

const saving = computed(
  () =>
    createSubjectOffering.isPending.value ||
    createSubjectWithOffering.isPending.value ||
    updateSubjectOffering.isPending.value,
);

const deleting = computed(() => deleteSubjectOfferingMutation.isPending.value);

// ==========================================
// AUTO OPEN MODAL AFTER SUBJECT FORM
// ==========================================

watch(
  () => [route.query.open, route.query.draft, route.query.subject_id],
  async ([open, draft, subjectId]) => {
    const openValue = Array.isArray(open) ? open[0] : open;
    const draftValue = Array.isArray(draft) ? draft[0] : draft;
    const subjectIdValue = Array.isArray(subjectId) ? subjectId[0] : subjectId;

    if (openValue !== "create") return;

    editingId.value = null;
    lockedSubject.value = null;
    subjectDraft.value = null;
    isSubjectDraft.value = false;

    formData.value = {
      ...getEmptySubjectOfferingForm(),
      academic_year_id: activeAcademicYear.value?.id ?? 0,
    };

    // NEW SUBJECT DRAFT
    if (draftValue === "1") {
      const savedDraft = sessionStorage.getItem(SUBJECT_DRAFT_KEY);

      if (!savedDraft) {
        toast.error(
          "Subject draft not found. Please create the subject again.",
        );
        return;
      }

      try {
        const parsedDraft = JSON.parse(savedDraft) as SubjectDraft;

        subjectDraft.value = parsedDraft;

        lockedSubject.value = {
          subject_code: parsedDraft.subject_code,
          subject_name: parsedDraft.subject_name,
        };

        isSubjectDraft.value = true;

        showModal.value = true;
        await nextTick();
      } catch (error) {
        console.error("Invalid subject draft:", error);

        toast.error(
          "Unable to read subject draft. Please try creating the subject again.",
        );
      }

      return;
    }

    // EXISTING SUBJECT ID FLOW
    const id = Number(subjectIdValue);

    if (!Number.isInteger(id) || id <= 0) {
      toast.error("Invalid subject ID. Please select a valid subject.");
      return;
    }

    try {
      loadingSubject.value = true;

      showModal.value = true;
      await nextTick();

      const subject = await subjectsApi.getById(id);

      if (Number(route.query.subject_id) !== id) return;

      lockedSubject.value = {
        subject_code: subject.subject_code,
        subject_name: subject.subject_name,
      };

      subjectDraft.value = null;
      isSubjectDraft.value = false;

      formData.value = {
        ...getEmptySubjectOfferingForm(),
        academic_year_id: activeAcademicYear.value?.id ?? 0,
        subject_id: subject.id,
      };

      showModal.value = true;

      await nextTick();
    } catch (error: unknown) {
      console.error("Failed to load subject:", error);

      showModal.value = false;

      toast.error(
        getApiErrorMessage(
          error,
          "Unable to load subject details. Please try again.",
        ),
      );
    } finally {
      loadingSubject.value = false;
    }
  },
  { immediate: true },
);

// ==========================================
// QUERY ERROR
// ==========================================

watch(error, (queryError) => {
  if (queryError) {
    toast.error(
      getApiErrorMessage(
        queryError,
        "Unable to load subject offerings. Please try again.",
      ),
    );
  }
});

// ==========================================
// MODAL COMPUTED
// ==========================================

const modalTitle = computed(() =>
  editingId.value === null
    ? "Create Subject Offering"
    : "Edit Subject Offering",
);

const submitLabel = computed(() =>
  editingId.value === null
    ? "Create Subject Offering"
    : "Update Subject Offering",
);

// ==========================================
// CREATE MODAL
// ==========================================

function openCreateModal() {
  editingId.value = null;

  lockedSubject.value = null;
  subjectDraft.value = null;
  isSubjectDraft.value = false;

  formData.value = {
    ...getEmptySubjectOfferingForm(),
    academic_year_id: activeAcademicYear.value?.id ?? 0,
  };

  showModal.value = true;
}

// ==========================================
// EDIT MODAL
// ==========================================

function openEditModal(offering: SubjectOffering) {
  editingId.value = offering.id;

  lockedSubject.value = null;
  subjectDraft.value = null;
  isSubjectDraft.value = false;

  formData.value = {
    academic_year_id: offering.academic_year?.id ?? 0,
    year_level_id: offering.year_level?.id ?? 0,
    major_id: offering.major?.id ?? 0,
    semester_id: offering.semester?.id ?? 0,
    subject_id: offering.subject?.id ?? 0,
  };

  showModal.value = true;
}

// ==========================================
// CLOSE MODAL
// ==========================================

function closeModal() {
  if (saving.value) return;

  showModal.value = false;
  editingId.value = null;

  lockedSubject.value = null;
  subjectDraft.value = null;
  isSubjectDraft.value = false;

  formData.value = getEmptySubjectOfferingForm();

  sessionStorage.removeItem(SUBJECT_DRAFT_KEY);
}

// ==========================================
// CANCEL SUBJECT OFFERING
// ==========================================

function cancelSubjectOffering() {
  if (saving.value) return;

  if (isSubjectDraft.value) {
    showModal.value = false;
    router.back();
    return;
  }

  closeModal();
}

// ==========================================
// DELETE CONFIRMATION
// ==========================================

function openDeleteDialog(offering: SubjectOffering) {
  selectedOffering.value = offering;
  showDeleteDialog.value = true;
}

function closeDeleteDialog() {
  if (deleting.value) return;

  showDeleteDialog.value = false;
  selectedOffering.value = null;
}

// ==========================================
// VALIDATE DRAFT OFFERING
// ==========================================

function validateDraftOffering(): string | null {
  if (!formData.value.academic_year_id) {
    return "Please select an Academic Year.";
  }

  if (!formData.value.year_level_id) {
    return "Please select a Year Level.";
  }

  if (!formData.value.major_id) {
    return "Please select a Major.";
  }

  if (!formData.value.semester_id) {
    return "Please select a Semester.";
  }

  return null;
}

// ==========================================
// CREATE / UPDATE
// ==========================================

async function submitForm() {
  if (editingId.value === null && !formData.value.academic_year_id) {
    toast.warning("Please select an academic year.");
    return;
  }

  let validationError: string | null = null;

  if (isSubjectDraft.value) {
    validationError = validateDraftOffering();
  } else {
    validationError = validateSubjectOfferingForm(formData.value);
  }

  if (validationError) {
    toast.warning(validationError);
    return;
  }

  const offeringData = {
    academic_year_id: Number(formData.value.academic_year_id),
    year_level_id: Number(formData.value.year_level_id),
    major_id: Number(formData.value.major_id),
    semester_id: Number(formData.value.semester_id),
  };

  const payload: SubjectOfferingFormData = {
    ...offeringData,
    subject_id: Number(formData.value.subject_id),
  };

  try {
    // UPDATE EXISTING OFFERING
    if (editingId.value !== null) {
      await updateSubjectOffering.mutateAsync({
        id: editingId.value,
        data: payload,
      });

      toast.success("Subject offering updated successfully.");

      showModal.value = false;
      editingId.value = null;
      lockedSubject.value = null;
      subjectDraft.value = null;
      isSubjectDraft.value = false;
      formData.value = getEmptySubjectOfferingForm();
      currentPage.value = 1;

      return;
    }

    // CREATE NEW SUBJECT + FIRST OFFERING
    if (isSubjectDraft.value && subjectDraft.value) {
      await createSubjectWithOffering.mutateAsync({
        subject: {
          subject_code: subjectDraft.value.subject_code,
          subject_name: subjectDraft.value.subject_name,
          description: subjectDraft.value.description,
        },
        offering: offeringData,
      });

      sessionStorage.removeItem(SUBJECT_DRAFT_KEY);

      toast.success("Subject and offering created successfully.");

      showModal.value = false;
      editingId.value = null;
      lockedSubject.value = null;
      subjectDraft.value = null;
      isSubjectDraft.value = false;
      formData.value = getEmptySubjectOfferingForm();
      currentPage.value = 1;

      return;
    }

    // CREATE ANOTHER OFFERING FOR EXISTING SUBJECT
    const currentSubjectId = Number(formData.value.subject_id);

    const currentAcademicYearId = Number(formData.value.academic_year_id);

    await createSubjectOffering.mutateAsync(payload);

    toast.success("Subject offering created successfully.");

    // Preserve selected Subject and Academic Year.
    formData.value = {
      ...getEmptySubjectOfferingForm(),
      academic_year_id: currentAcademicYearId,
      subject_id: currentSubjectId,
    };

    currentPage.value = 1;

    // Keep the modal open for the next offering.
    showModal.value = true;

    return;
  } catch (error: unknown) {
    console.error("Subject offering save error:", error);

    toast.error(
      getApiErrorMessage(
        error,
        "Unable to save subject offering. Please try again.",
      ),
    );
  }
}

// ==========================================
// CONFIRM DELETE
// ==========================================

async function confirmDelete() {
  if (!selectedOffering.value || deleting.value) return;

  const offering = selectedOffering.value;

  const wasLastItem =
    subjectOfferings.value.length === 1 && currentPage.value > 1;

  try {
    await deleteSubjectOfferingMutation.mutateAsync(offering.id);

    toast.success("Subject offering deleted successfully.");

    showDeleteDialog.value = false;
    selectedOffering.value = null;

    if (wasLastItem) {
      currentPage.value -= 1;
    }
  } catch (error: unknown) {
    console.error("Failed to delete subject offering:", error);

    toast.error(
      getApiErrorMessage(
        error,
        "Unable to delete subject offering. Please try again.",
      ),
    );
  }
}

// ==========================================
// CLEAR FILTERS
// ==========================================

function clearFilters() {
  search.value = "";
  selectedYearLevel.value = "";
  selectedSemester.value = "";
  selectedMajor.value = "";

  currentPage.value = 1;
}

// ==========================================
// PAGINATION
// ==========================================

function handlePageChange(page: number) {
  currentPage.value = page;
}
</script>

<template>
  <section class="subject-offerings-page space-y-6">
    <!-- PAGE HEADING -->
    <header class="page-header">
      <div>
        <RouterLink
          :to="{ name: 'admin-academics' }"
          class="eyebrow academic-management-link"
        >
          ACADEMIC MANAGEMENT
        </RouterLink>
        <h1>Subject Offerings</h1>
      </div>
    </header>

    <!-- SUBJECT OFFERING BULK IMPORT -->
    <section class="subject-import-card">
      <div class="subject-import-header">
        <div>
          <p class="subject-import-eyebrow">BULK IMPORT</p>
          <h2>Import Subject Offerings</h2>
          <p>
            Upload an Excel template to create multiple subjects and offerings
            at once.
          </p>
        </div>
      </div>

      <div class="subject-import-controls">
        <div class="subject-import-file">
          <label for="subject-offering-import-file">
            Select Excel File (.xlsx)
          </label>

          <input
            id="subject-offering-import-file"
            type="file"
            accept=".xlsx"
            @change="handleSubjectOfferingImportFileChange"
          />

          <span v-if="subjectOfferingImportFile">
            {{ subjectOfferingImportFile.name }}
          </span>
        </div>

        <div class="subject-import-actions">
          <BaseButton
            type="button"
            :disabled="
              !subjectOfferingImportFile ||
              isPreviewingImport ||
              isConfirmingImport
            "
            @click="handlePreviewSubjectOfferingImport"
          >
            {{ isPreviewingImport ? "Previewing..." : "Preview Import" }}
          </BaseButton>

          <BaseButton
            type="button"
            :disabled="!canConfirmImport"
            @click="handleConfirmSubjectOfferingImport"
          >
            {{ isConfirmingImport ? "Importing..." : "Confirm Import" }}
          </BaseButton>
        </div>
      </div>

      <div v-if="subjectOfferingImportPreview" class="subject-import-preview">
        <div class="subject-import-summary">
          <div>
            <span>Total Rows</span>
            <strong>{{ subjectOfferingImportPreview.total_rows }}</strong>
          </div>

          <div>
            <span>Valid Rows</span>
            <strong class="subject-import-valid">
              {{ subjectOfferingImportPreview.valid_rows }}
            </strong>
          </div>

          <div>
            <span>Invalid Rows</span>
            <strong class="subject-import-invalid">
              {{ subjectOfferingImportPreview.invalid_rows }}
            </strong>
          </div>
        </div>

        <p
          v-if="subjectOfferingImportPreview.invalid_rows > 0"
          class="subject-import-warning"
        >
          Please fix all invalid rows in your Excel file and preview again.
          Import is disabled while errors exist.
        </p>

        <p
          v-else-if="subjectOfferingImportPreview.total_rows > 0"
          class="subject-import-success"
        >
          All rows are valid. You can confirm the import.
        </p>

        <div
          v-if="subjectOfferingImportPreview.rows.length > 0"
          class="subject-import-table-wrapper"
        >
          <table class="subject-import-table">
            <thead>
              <tr>
                <th>Excel Row</th>
                <th>Subject Code</th>
                <th>Subject Name</th>
                <th>Academic Year</th>
                <th>Year Level</th>
                <th>Major Code</th>
                <th>Semester</th>
                <th>Validation</th>
              </tr>
            </thead>

            <tbody>
              <tr
                v-for="row in subjectOfferingImportPreview.rows"
                :key="row.row_number"
              >
                <td>{{ row.row_number }}</td>
                <td>{{ row.data.subject_code || "—" }}</td>
                <td>{{ row.data.subject_name || "—" }}</td>
                <td>{{ row.data.academic_year || "—" }}</td>
                <td>{{ row.data.year_level || "—" }}</td>
                <td>{{ row.data.major_code || "—" }}</td>
                <td>{{ row.data.semester || "—" }}</td>
                <td>
                  <span
                    v-if="row.errors.length === 0"
                    class="subject-import-row-valid"
                  >
                    Valid
                  </span>

                  <ul v-else class="subject-import-errors">
                    <li v-for="(error, index) in row.errors" :key="index">
                      {{ error }}
                    </li>
                  </ul>
                </td>
              </tr>
            </tbody>
          </table>
        </div>
      </div>
    </section>

    <!-- SUBJECT OFFERING LIST -->
    <BaseCard padded class="academic-list-card">
      <!-- SECTION HEADER -->
      <div class="list-header">
        <div class="list-heading">
          <h2>Subject Offering List</h2>
          <p>View and manage all subject offerings.</p>
        </div>

        <div class="list-header-actions">
          <!-- DOWNLOAD SUBJECT OFFERING TEMPLATE -->
          <BaseButton
            type="button"
            variant="outline"
            :disabled="isDownloadingTemplate"
            @click="downloadTemplate"
          >
            <Download :size="18" />
            {{ isDownloadingTemplate ? "Downloading..." : "Download Template" }}
          </BaseButton>
          <!-- NAVIGATE TO SUBJECTS PAGE -->
          <BaseButton
            type="button"
            variant="outline"
            class="subjects-navigation-button"
            @click="goToSubjects"
          >
            <BookOpen :size="18" />
            Subjects
          </BaseButton>

          <!-- TOTAL OFFERINGS -->
          <div class="total-count">
            <span>Total Offerings</span>
            <strong>{{ totalSubjectOfferings }}</strong>
          </div>
        </div>
      </div>

      <!-- SEARCH + FILTERS -->
      <div class="filters-toolbar">
        <!-- SEARCH INPUT -->
        <div class="search-input-wrapper">
          <Search :size="17" />

          <input
            v-model="search"
            type="search"
            placeholder="Search subject offering..."
          />
        </div>

        <!-- YEAR LEVEL FILTER -->
        <div class="filter-group">
          <select
            id="filter-year-level"
            v-model.number="selectedYearLevel"
            class="filter-input"
            :disabled="filterOptionsLoading"
          >
            <option value="">All Year Levels</option>

            <option
              v-for="yearLevel in yearLevels"
              :key="yearLevel.id"
              :value="yearLevel.id"
            >
              {{ yearLevel.name }}
            </option>
          </select>
        </div>

        <!-- SEMESTER FILTER -->
        <div class="filter-group">
          <select
            id="filter-semester"
            v-model.number="selectedSemester"
            class="filter-input"
            :disabled="filterOptionsLoading"
          >
            <option value="">All Semesters</option>

            <option
              v-for="semester in semesters"
              :key="semester.id"
              :value="semester.id"
            >
              {{ semester.name }}
            </option>
          </select>
        </div>

        <!-- MAJOR FILTER -->
        <div class="filter-group">
          <select
            id="filter-major"
            v-model.number="selectedMajor"
            class="filter-input"
            :disabled="filterOptionsLoading"
          >
            <option value="">All Majors</option>

            <option v-for="major in majors" :key="major.id" :value="major.id">
              {{ major.name }}
            </option>
          </select>
        </div>

        <!-- CLEAR FILTERS -->
        <button
          v-if="isFilterActive"
          type="button"
          class="clear-filter-button"
          @click="clearFilters"
        >
          <RotateCcw :size="15" />
          Clear
        </button>
      </div>

      <!-- TABLE -->
      <SubjectOfferingTable
        :subject-offerings="subjectOfferings"
        :loading="loading"
        :pagination="pagination"
        @edit="openEditModal"
        @delete="openDeleteDialog"
        @page="handlePageChange"
      />
    </BaseCard>

    <!-- CREATE / EDIT MODAL -->
    <BaseModal v-model="showModal" :title="modalTitle" @close="closeModal">
      <SubjectOfferingForm
        v-model="formData"
        :loading="saving || loadingSubject || academicYearsLoading"
        :locked-subject="lockedSubject"
        :submit-label="submitLabel"
        @submit="submitForm"
        @cancel="cancelSubjectOffering"
      />
    </BaseModal>

    <!-- DELETE CONFIRMATION DIALOG -->
    <BaseConfirmDialog
      :open="showDeleteDialog"
      title="Delete Subject Offering"
      :message="`Are you sure you want to delete the subject offering for '${selectedOffering?.subject?.subject_name ?? 'this subject'}'? This action cannot be undone.`"
      confirm-label="Delete Offering"
      cancel-label="Cancel"
      confirm-variant="primary"
      :busy="deleting"
      @confirm="confirmDelete"
      @cancel="closeDeleteDialog"
    />
  </section>
</template>

<style scoped>
.subject-offerings-page {
  width: 100%;
  min-width: 0;
  color: #302744;
}

/* PAGE HEADER */

.page-header {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 14px;
  margin-bottom: 18px;
}

.eyebrow {
  margin: 0 0 8px;
  color: #6a43cc;
  font-size: 10px;
  font-weight: 800;
  letter-spacing: 0.15em;
  text-transform: uppercase;
}

.page-header h1 {
  margin: 0;
  font-size: clamp(28px, 2.7vw, 36px);
}

/* LIST CARD */

.academic-list-card {
  width: 100%;
  min-width: 0;
  margin-top: 12px;
}

/* LIST HEADER */

.list-header {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 16px;
  margin-bottom: 22px;
}

.list-heading {
  min-width: 0;
}

.list-heading h2 {
  margin: 0;
  color: #302744;
  font-size: 18px;
  font-weight: 750;
}

.list-heading p {
  margin: 5px 0 0;
  color: #8a849b;
  font-size: 12px;
}

/* TOP RIGHT ACTIONS */

.list-header-actions {
  display: flex;
  align-items: center;
  justify-content: flex-end;
  gap: 16px;
}

.subjects-navigation-button {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  gap: 8px;

  height: 40px;
  padding: 0 16px;

  border: 1px solid #6c2dea !important;
  border-radius: 10px;

  background-color: #ffffff !important;
  color: #6c2dea !important;

  font-size: 13px;
  font-weight: 600;

  white-space: nowrap;
  flex-shrink: 0;

  transition: all 0.2s ease;
}

.subjects-navigation-button:hover {
  background-color: #6c2dea !important;
  color: #ffffff !important;
  border-color: #6c2dea !important;
}

.subjects-navigation-button:focus {
  outline: none;
  box-shadow: 0 0 0 3px rgba(108, 45, 234, 0.15);
}

.total-count {
  display: flex;
  align-items: center;
  gap: 9px;
  white-space: nowrap;
}

.total-count span {
  color: #8a849b;
  font-size: 12px;
  font-weight: 600;
}

.total-count strong {
  display: grid;
  min-width: 34px;
  height: 34px;
  padding: 0 9px;
  place-items: center;
  border: 1px solid #e8ddff;
  border-radius: 9px;
  background: #f5efff;
  color: #7138e5;
  font-size: 15px;
  font-weight: 750;
}

.add-academic-button {
  flex-shrink: 0;
  white-space: nowrap;
}

/* FILTER TOOLBAR */

.filters-toolbar {
  display: grid;
  grid-template-columns:
    minmax(180px, 1.5fr)
    repeat(3, minmax(130px, 1fr))
    auto;
  align-items: center;
  gap: 10px;
  width: 100%;
  margin-bottom: 20px;
}

/* SEARCH INPUT */

.search-input-wrapper {
  display: flex;
  width: 100%;
  height: 39px;
  min-width: 0;
  align-items: center;
  gap: 9px;
  padding: 0 12px;
  border: 1px solid #e2ddef;
  border-radius: 9px;
  background: #fff;
  color: #9b93ac;
  transition:
    border-color 0.2s,
    box-shadow 0.2s;
}

.search-input-wrapper:focus-within {
  border-color: #8233f4;
  box-shadow: 0 0 0 3px #8233f41a;
}

.search-input-wrapper input {
  width: 100%;
  min-width: 0;
  border: 0;
  outline: none;
  background: transparent;
  color: #302744;
  font-size: 12px;
}

.search-input-wrapper input::placeholder {
  color: #aaa3b8;
}

/* FILTER DROPDOWNS */

.filter-group {
  width: 100%;
  min-width: 0;
}

.filter-input {
  width: 100%;
  height: 39px;
  padding: 0 10px;
  border: 1px solid #e2ddef;
  border-radius: 9px;
  outline: none;
  background: #fff;
  color: #49415d;
  font-family: inherit;
  font-size: 12px;
  cursor: pointer;
  transition:
    border-color 0.2s,
    box-shadow 0.2s;
}

.filter-input:hover:not(:disabled) {
  border-color: #c8b2f2;
}

.filter-input:focus {
  border-color: #8233f4;
  box-shadow: 0 0 0 3px #8233f41a;
}

.filter-input:disabled {
  cursor: not-allowed;
  background: #f8f7fa;
  opacity: 0.7;
}

/* CLEAR FILTER BUTTON */

.clear-filter-button {
  display: inline-flex;
  height: 39px;
  flex-shrink: 0;
  align-items: center;
  justify-content: center;
  gap: 6px;
  padding: 0 13px;
  border: 1px solid #e2ddef;
  border-radius: 9px;
  background: #fff;
  color: #5e566f;
  font-family: inherit;
  font-size: 12px;
  font-weight: 600;
  white-space: nowrap;
  cursor: pointer;
  transition: all 0.2s;
}

.clear-filter-button:hover {
  border-color: #8233f4;
  background: #f7f2ff;
  color: #8233f4;
}

/* RESPONSIVE */

@media (max-width: 1200px) {
  .filters-toolbar {
    grid-template-columns:
      minmax(180px, 1.5fr)
      repeat(3, minmax(110px, 1fr))
      auto;
    gap: 8px;
  }

  .filter-input {
    padding: 0 8px;
    font-size: 11px;
  }

  .clear-filter-button {
    padding: 0 10px;
  }
}

@media (max-width: 950px) {
  .filters-toolbar {
    grid-template-columns: repeat(3, minmax(0, 1fr));
  }

  .search-input-wrapper {
    grid-column: span 2;
  }

  .clear-filter-button {
    grid-column: span 1;
  }
}

@media (max-width: 640px) {
  .page-header {
    flex-wrap: wrap;
  }

  .list-header {
    align-items: flex-start;
    flex-direction: column;
  }

  .list-header-actions {
    width: 100%;
    justify-content: space-between;
    flex-wrap: wrap;
  }

  .subjects-navigation-button {
    flex: 1;
  }

  .add-academic-button {
    flex: 1;
  }

  .filters-toolbar {
    grid-template-columns: repeat(2, minmax(0, 1fr));
  }

  .search-input-wrapper {
    grid-column: span 2;
  }

  .filter-group {
    grid-column: span 1;
  }

  .clear-filter-button {
    grid-column: span 2;
    width: 100%;
  }
}

.academic-management-link {
  display: inline-block;
  text-decoration: none;
  cursor: pointer;
}

.academic-management-link:hover {
  color: #8f50f8;
  text-decoration: none;
}

/* ==========================================
   SUBJECT OFFERING BULK IMPORT
========================================== */

.subject-import-card {
  width: 100%;
  margin: 18px 0;
  padding: 22px;
  border: 1px solid #e8ddff;
  border-radius: 14px;
  background: #ffffff;
  box-shadow: 0 3px 12px rgba(48, 39, 68, 0.04);
}

.subject-import-header h2 {
  margin: 0;
  color: #302744;
  font-size: 18px;
  font-weight: 750;
}

.subject-import-header p:not(.subject-import-eyebrow) {
  margin: 6px 0 0;
  color: #8a849b;
  font-size: 12px;
}

.subject-import-eyebrow {
  margin: 0 0 7px;
  color: #7138e5;
  font-size: 10px;
  font-weight: 800;
  letter-spacing: 0.13em;
}

.subject-import-controls {
  display: flex;
  align-items: flex-end;
  justify-content: space-between;
  flex-wrap: wrap;
  gap: 16px;
  margin-top: 20px;
}

.subject-import-file {
  display: flex;
  flex-direction: column;
  gap: 8px;
  min-width: 220px;
}

.subject-import-file label {
  color: #49415d;
  font-size: 12px;
  font-weight: 650;
}

.subject-import-file input {
  max-width: 100%;
  color: #49415d;
  font-size: 12px;
}

.subject-import-file span {
  color: #7138e5;
  font-size: 12px;
  overflow-wrap: anywhere;
}

.subject-import-actions {
  display: flex;
  flex-wrap: wrap;
  gap: 10px;
}

.subject-import-preview {
  margin-top: 22px;
  padding-top: 18px;
  border-top: 1px solid #eee9f7;
}

.subject-import-summary {
  display: grid;
  grid-template-columns: repeat(3, minmax(100px, 1fr));
  gap: 12px;
}

.subject-import-summary > div {
  display: flex;
  flex-direction: column;
  gap: 6px;
  padding: 13px;
  border: 1px solid #eee9f7;
  border-radius: 10px;
  background: #faf9fc;
}

.subject-import-summary span {
  color: #8a849b;
  font-size: 11px;
}

.subject-import-summary strong {
  color: #302744;
  font-size: 21px;
}

.subject-import-summary .subject-import-valid {
  color: #16834a;
}

.subject-import-summary .subject-import-invalid {
  color: #d04444;
}

.subject-import-warning,
.subject-import-success {
  margin: 14px 0;
  font-size: 12px;
}

.subject-import-warning {
  color: #c04444;
}

.subject-import-success {
  color: #16834a;
}

.subject-import-table-wrapper {
  width: 100%;
  overflow-x: auto;
  margin-top: 14px;
  border: 1px solid #eee9f7;
  border-radius: 10px;
}

.subject-import-table {
  width: 100%;
  min-width: 850px;
  border-collapse: collapse;
  font-size: 12px;
}

.subject-import-table th,
.subject-import-table td {
  padding: 11px 12px;
  border-bottom: 1px solid #eee9f7;
  text-align: left;
  vertical-align: top;
}

.subject-import-table th {
  background: #f8f5ff;
  color: #514568;
  font-weight: 700;
  white-space: nowrap;
}

.subject-import-table td {
  color: #49415d;
}

.subject-import-row-valid {
  color: #16834a;
  font-weight: 700;
}

.subject-import-errors {
  margin: 0;
  padding-left: 16px;
  color: #d04444;
}

.subject-import-errors li {
  margin-bottom: 4px;
}

/* ==========================================
   SUBJECT OFFERING BULK IMPORT
========================================== */

.subject-import-card {
  width: 100%;
  margin: 18px 0;
  padding: 22px;
  border: 1px solid #e8ddff;
  border-radius: 14px;
  background: #ffffff;
  box-shadow: 0 3px 12px rgba(48, 39, 68, 0.04);
}

.subject-import-header h2 {
  margin: 0;
  color: #302744;
  font-size: 18px;
  font-weight: 750;
}

.subject-import-header p:not(.subject-import-eyebrow) {
  margin: 6px 0 0;
  color: #8a849b;
  font-size: 12px;
}

.subject-import-eyebrow {
  margin: 0 0 7px;
  color: #7138e5;
  font-size: 10px;
  font-weight: 800;
  letter-spacing: 0.13em;
}

.subject-import-controls {
  display: flex;
  align-items: flex-end;
  justify-content: space-between;
  flex-wrap: wrap;
  gap: 16px;
  margin-top: 20px;
}

.subject-import-file {
  display: flex;
  flex-direction: column;
  gap: 8px;
  min-width: 220px;
}

.subject-import-file label {
  color: #49415d;
  font-size: 12px;
  font-weight: 650;
}

.subject-import-file input {
  max-width: 100%;
  color: #49415d;
  font-size: 12px;
}

.subject-import-file span {
  color: #7138e5;
  font-size: 12px;
  overflow-wrap: anywhere;
}

.subject-import-actions {
  display: flex;
  flex-wrap: wrap;
  gap: 10px;
}

.subject-import-preview {
  margin-top: 22px;
  padding-top: 18px;
  border-top: 1px solid #eee9f7;
}

.subject-import-summary {
  display: grid;
  grid-template-columns: repeat(3, minmax(100px, 1fr));
  gap: 12px;
}

.subject-import-summary > div {
  display: flex;
  flex-direction: column;
  gap: 6px;
  padding: 13px;
  border: 1px solid #eee9f7;
  border-radius: 10px;
  background: #faf9fc;
}

.subject-import-summary span {
  color: #8a849b;
  font-size: 11px;
}

.subject-import-summary strong {
  color: #302744;
  font-size: 21px;
}

.subject-import-summary .subject-import-valid {
  color: #16834a;
}

.subject-import-summary .subject-import-invalid {
  color: #d04444;
}

.subject-import-warning,
.subject-import-success {
  margin: 14px 0;
  font-size: 12px;
}

.subject-import-warning {
  color: #c04444;
}

.subject-import-success {
  color: #16834a;
}

.subject-import-table-wrapper {
  width: 100%;
  overflow-x: auto;
  margin-top: 14px;
  border: 1px solid #eee9f7;
  border-radius: 10px;
}

.subject-import-table {
  width: 100%;
  min-width: 850px;
  border-collapse: collapse;
  font-size: 12px;
}

.subject-import-table th,
.subject-import-table td {
  padding: 11px 12px;
  border-bottom: 1px solid #eee9f7;
  text-align: left;
  vertical-align: top;
}

.subject-import-table th {
  background: #f8f5ff;
  color: #514568;
  font-weight: 700;
  white-space: nowrap;
}

.subject-import-table td {
  color: #49415d;
}

.subject-import-row-valid {
  color: #16834a;
  font-weight: 700;
}

.subject-import-errors {
  margin: 0;
  padding-left: 16px;
  color: #d04444;
}

.subject-import-errors li {
  margin-bottom: 4px;
}

@media (max-width: 640px) {
  .subject-import-card {
    padding: 16px;
  }

  .subject-import-summary {
    grid-template-columns: 1fr;
  }

  .subject-import-actions {
    width: 100%;
  }
}

@media (max-width: 640px) {
  .subject-import-card {
    padding: 16px;
  }

  .subject-import-summary {
    grid-template-columns: 1fr;
  }

  .subject-import-actions {
    width: 100%;
  }
}
</style>
