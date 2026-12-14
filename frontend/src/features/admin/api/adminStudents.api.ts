import { http } from "@/services/http";

import type { StudentEnrollment } from "@/features/academic/interfaces/studentEnrollment.interface";

export interface CreateStudentWithEnrollmentPayload extends CreateStudentPayload {
  academic_year_id: number;
  year_level_id: number;
  major_id: number;
  semester_id: number;
  status: "active" | "completed" | "withdrawn" | "suspended";
}

export interface CreateStudentWithEnrollmentResponse {
  message: string;
  student: AdminStudent;
  enrollment: StudentEnrollment;
}

export async function createStudentWithEnrollment(
  payload: CreateStudentWithEnrollmentPayload,
): Promise<CreateStudentWithEnrollmentResponse> {
  const response = await http.post<CreateStudentWithEnrollmentResponse>(
    "/admin/students/with-enrollment",
    payload,
  );

  return response.data;
}

export type StudentStatus = "active" | "suspended" | "inactive";

export interface AdminStudent {
  id: number;
  name: string;
  email: string;
  student_number: string | null;
  role: "student";
  status: StudentStatus;
  created_at: string;
}

export interface CreateStudentPayload {
  name: string;
  email: string;
  student_number: string;
  password: string;
  password_confirmation: string;
}

export interface LaravelPaginatedResponse<T> {
  data: T[];
  links: {
    first: string | null;
    last: string | null;
    prev: string | null;
    next: string | null;
  };
  meta: {
    current_page: number;
    last_page: number;
    per_page: number;
    total: number;
  };
}

export interface StudentUpdatePayload {
  name?: string;
  email?: string;
  password?: string;
  status?: StudentStatus;
}

export async function fetchStudents(
  params: { page?: number; per_page?: number } = {},
): Promise<LaravelPaginatedResponse<AdminStudent>> {
  const response = await http.get<LaravelPaginatedResponse<AdminStudent>>(
    "/admin/students",
    { params },
  );

  return response.data;
}

export async function fetchAllStudents(): Promise<AdminStudent[]> {
  const firstPage = await fetchStudents({ page: 1, per_page: 100 });
  const students = [...firstPage.data];

  if (firstPage.meta.last_page <= 1) {
    return students;
  }

  const pageRequests = Array.from(
    { length: firstPage.meta.last_page - 1 },
    (_, index) => fetchStudents({ page: index + 2, per_page: 100 }),
  );

  const remainingPages = await Promise.all(pageRequests);

  remainingPages.forEach((page) => {
    students.push(...page.data);
  });

  return students;
}

export async function createStudent(
  payload: CreateStudentPayload,
): Promise<AdminStudent> {
  const response = await http.post<{ user: AdminStudent }>(
    "/admin/students",
    payload,
  );

  return response.data.user;
}

export async function updateStudent(
  studentId: number,
  payload: StudentUpdatePayload,
): Promise<AdminStudent> {
  const response = await http.patch<{ user: AdminStudent }>(
    `/admin/users/${studentId}`,
    payload,
  );

  return response.data.user;
}

export async function deleteStudent(studentId: number): Promise<void> {
  await http.delete(`/admin/users/${studentId}`);
}
export async function downloadStudentImportTemplate(): Promise<void> {
  const response = await http.get("/admin/students/import-template", {
    responseType: "blob",
  });

  const blob = new Blob([response.data], {
    type: "application/vnd.openxmlformats-officedocument.spreadsheetml.sheet",
  });

  const url = window.URL.createObjectURL(blob);
  const link = document.createElement("a");

  link.href = url;
  link.download = "student_import_template.xlsx";

  document.body.appendChild(link);
  link.click();
  link.remove();

  window.URL.revokeObjectURL(url);
}

// ==========================================
// STUDENT BULK IMPORT
// ==========================================

export interface StudentImportRow {
  row_number: number;
  data: {
    name: string;
    email_username: string;
    email: string;
    roll_number: string;
    student_number: string;
    academic_year: string;
    year_level: string;
    major_code: string;
    semester: string;
    status: string;
  };
  errors: string[];
  resolved: {
    name: string;
    email: string;
    student_number: string;
    academic_year_id: number | null;
    year_level_id: number | null;
    major_id: number | null;
    semester_id: number | null;
    status: string;
  };
}

export interface StudentImportPreviewResponse {
  message: string;
  data: {
    total_rows: number;
    valid_rows: number;
    invalid_rows: number;
    rows: StudentImportRow[];
  };
}

export interface StudentImportResult {
  message: string;
  data: {
    total_rows: number;
    imported_count: number;
    failed_count: number;
    imported: {
      row_number: number;
      student_id: number;
      name: string;
      email: string;
      student_number: string;
    }[];
    failed: {
      row_number: number | null;
      name: string | null;
      errors: string[];
    }[];
  };
}
export async function previewStudentImport(
  file: File,
): Promise<StudentImportPreviewResponse> {
  const formData = new FormData();
  formData.append("file", file);

  const response = await http.post<StudentImportPreviewResponse>(
    "/admin/students/import/preview",
    formData,
  );

  return response.data;
}
export async function downloadStudentImportErrorReport(
  file: File,
): Promise<void> {
  const formData = new FormData();
  formData.append("file", file);

  const response = await http.post<Blob>(
    "/admin/students/import/error-report",
    formData,
    {
      responseType: "blob",
    },
  );

  const blob = new Blob([response.data], {
    type: "application/vnd.openxmlformats-officedocument.spreadsheetml.sheet",
  });

  const url = window.URL.createObjectURL(blob);
  const link = document.createElement("a");

  link.href = url;
  link.download = "student_import_error_report.xlsx";

  document.body.appendChild(link);
  link.click();
  link.remove();

  window.URL.revokeObjectURL(url);
}

export async function confirmStudentImport(
  file: File,
): Promise<StudentImportResult> {
  const formData = new FormData();
  formData.append("file", file);

  const response = await http.post<StudentImportResult>(
    "/admin/students/import/confirm",
    formData,
  );

  return response.data;
}
