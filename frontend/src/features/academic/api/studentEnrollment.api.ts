import { http } from '@/services/http'

import type {
  StudentEnrollment,
  StudentEnrollmentFormData,
  StudentEnrollmentFilters,
  ApiCollection,
  ApiResource,
  ApiMessage,
} from '../interfaces/studentEnrollment.interface'

import type {
  ImportPreview,
} from '@/components/common/bulkImport.types'

// Change this path if your Laravel route is different.
const BASE_URL = '/academic/studentacademicenrollments'

// ==========================================
// BULK IMPORT TYPES
// ==========================================

export interface StudentEnrollmentImportResult {
  imported: boolean
  total_rows: number
  valid_rows: number
  invalid_rows: number
  enrollments_created: number
  skipped_rows: Array<{
    row_number: number
    errors: string[]
  }>
}

interface StudentEnrollmentImportPreviewResponse {
  success: boolean
  message: string
  data: ImportPreview & {
    rows: unknown[]
  }
}

interface StudentEnrollmentImportResponse {
  success: boolean
  message: string
  data: StudentEnrollmentImportResult
}

export interface CompleteAllEnrollmentsResult {
  message: string
  updated_count: number
}

// ==========================================
// DOWNLOAD HELPER
// ==========================================

function downloadExcelFile(blob: Blob, filename: string) {
  const url = window.URL.createObjectURL(blob)
  const link = document.createElement('a')

  link.href = url
  link.download = filename

  document.body.appendChild(link)
  link.click()
  link.remove()

  window.URL.revokeObjectURL(url)
}

// ==========================================
// STUDENT ENROLLMENT API
// ==========================================

export const studentEnrollmentApi = {
  async getAll(
    params: StudentEnrollmentFilters = {},
  ): Promise<ApiCollection<StudentEnrollment>> {
    const response = await http.get<
      ApiCollection<StudentEnrollment>
    >(BASE_URL, { params })

    return response.data
  },

  async getById(id: number): Promise<StudentEnrollment> {
    const response = await http.get<
      ApiResource<StudentEnrollment>
    >(`${BASE_URL}/${id}`)

    return response.data.data
  },

  async create(
    payload: StudentEnrollmentFormData,
  ): Promise<StudentEnrollment> {
    const response = await http.post<
      ApiResource<StudentEnrollment>
    >(BASE_URL, payload)

    return response.data.data
  },

  async update(
    id: number,
    payload: Partial<StudentEnrollmentFormData>,
  ): Promise<StudentEnrollment> {
    const response = await http.put<
      ApiResource<StudentEnrollment>
    >(`${BASE_URL}/${id}`, payload)

    return response.data.data
  },

  async delete(id: number): Promise<ApiMessage> {
    const response = await http.delete<ApiMessage>(
      `${BASE_URL}/${id}`,
    )

    return response.data
  },

  // ==========================================
  // COMPLETE ALL ACTIVE ENROLLMENTS
  // ==========================================

  async completeAll(): Promise<CompleteAllEnrollmentsResult> {
    const response = await http.post<CompleteAllEnrollmentsResult>(
      `${BASE_URL}/complete-all`,
    )

    return response.data
  },

  // ==========================================
  // DOWNLOAD IMPORT TEMPLATE
  // ==========================================

  async downloadImportTemplate(): Promise<void> {
    const response = await http.get(
      `${BASE_URL}/import-template`,
      {
        responseType: 'blob',
      },
    )

    downloadExcelFile(
      response.data,
      'student_enrollment_import_template.xlsx',
    )
  },

  // ==========================================
  // PREVIEW IMPORT
  // ==========================================

  async previewImport(
    file: File,
  ): Promise<ImportPreview> {
    const formData = new FormData()
    formData.append('file', file)

    const response =
      await http.post<StudentEnrollmentImportPreviewResponse>(
        `${BASE_URL}/import-preview`,
        formData,
      )

    return response.data.data
  },

  // ==========================================
  // CONFIRM IMPORT
  // ==========================================

  async confirmImport(
    file: File,
  ): Promise<StudentEnrollmentImportResult> {
    const formData = new FormData()
    formData.append('file', file)

    const response =
      await http.post<StudentEnrollmentImportResponse>(
        `${BASE_URL}/import`,
        formData,
      )

    return response.data.data
  },

  // ==========================================
  // DOWNLOAD ERROR REPORT
  // ==========================================

  async downloadErrorReport(
    file: File,
  ): Promise<void> {
    const formData = new FormData()
    formData.append('file', file)

    const response = await http.post(
      `${BASE_URL}/import-error-report`,
      formData,
      {
        responseType: 'blob',
      },
    )

    downloadExcelFile(
      response.data,
      'student_enrollment_error_report.xlsx',
    )
  },
}
