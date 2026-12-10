import { http } from "../../../services/http";

import type {
  SubjectOffering,
  SubjectOfferingFilters,
  SubjectOfferingFormData,
  CreateSubjectWithOfferingPayload,
  ApiCollection,
  ApiMessage,
  ApiResource,
} from "../interfaces/subjectOffering.interface";

const ENDPOINT = "/academic/subject-offerings";

export const subjectOfferingsApi = {
  // Get all subject offerings
  async getAll(params: SubjectOfferingFilters = {}) {
    const response = await http.get<ApiCollection<SubjectOffering>>(ENDPOINT, {
      params,
    });

    return response.data;
  },

  // Get one subject offering
  async getById(id: number) {
    const response = await http.get<ApiResource<SubjectOffering>>(
      `${ENDPOINT}/${id}`,
    );

    return response.data.data;
  },

  // Create subject offering
  async create(data: SubjectOfferingFormData) {
    const response = await http.post<ApiResource<SubjectOffering>>(
      ENDPOINT,
      data,
    );

    return response.data.data;
  },

  // Create a new subject and its offering together
  async createWithSubject(data: CreateSubjectWithOfferingPayload) {
    const response = await http.post<ApiResource<SubjectOffering>>(
      ENDPOINT,
      data,
    );

    return response.data.data;
  },

  // Update subject offering
  async update(id: number, data: SubjectOfferingFormData) {
    const response = await http.put<ApiResource<SubjectOffering>>(
      `${ENDPOINT}/${id}`,
      data,
    );

    return response.data.data;
  },

  // Delete subject offering
  async delete(id: number) {
    const response = await http.delete<ApiMessage>(`${ENDPOINT}/${id}`);

    return response.data;
  },
};
export async function downloadSubjectOfferingImportTemplate(): Promise<void> {
  const response = await http.get(`${ENDPOINT}/import-template`, {
    responseType: "blob",
  });

  const blob = new Blob([response.data], {
    type: "application/vnd.openxmlformats-officedocument.spreadsheetml.sheet",
  });

  const url = window.URL.createObjectURL(blob);
  const link = document.createElement("a");

  link.href = url;
  link.download = "subject_offering_import_template.xlsx";

  document.body.appendChild(link);
  link.click();
  link.remove();

  window.URL.revokeObjectURL(url);
}

// ==========================================
// SUBJECT OFFERING BULK IMPORT
// ==========================================

export interface SubjectOfferingImportRow {
  row_number: number;
  data: {
    subject_code: string;
    subject_name: string;
    academic_year: string;
    year_level: string;
    major_code: string;
    semester: string;
  };
  errors: string[];
  resolved: {
    subject_id: number | null;
    subject_code: string;
    subject_name: string;
    academic_year_id: number | null;
    year_level_id: number | null;
    major_id: number | null;
    semester_id: number | null;
  };
}

export interface SubjectOfferingImportPreviewResponse {
  message: string;
  data: {
    total_rows: number;
    valid_rows: number;
    invalid_rows: number;
    rows: SubjectOfferingImportRow[];
  };
}

export interface SubjectOfferingImportResult {
  message: string;
  data: {
    imported: boolean;
    total_rows: number;
    valid_rows: number;
    invalid_rows: number;
    subjects_created: number;
    offerings_created: number;
    skipped_rows: SubjectOfferingImportRow[];
  };
}

export async function previewSubjectOfferingImport(
  file: File,
): Promise<SubjectOfferingImportPreviewResponse> {
  const formData = new FormData();
  formData.append("file", file);

  const response = await http.post<SubjectOfferingImportPreviewResponse>(
    `${ENDPOINT}/import-preview`,
    formData,
  );

  return response.data;
}

export async function confirmSubjectOfferingImport(
  file: File,
): Promise<SubjectOfferingImportResult> {
  const formData = new FormData();
  formData.append("file", file);

  const response = await http.post<SubjectOfferingImportResult>(
    `${ENDPOINT}/import`,
    formData,
  );

  return response.data;
}
