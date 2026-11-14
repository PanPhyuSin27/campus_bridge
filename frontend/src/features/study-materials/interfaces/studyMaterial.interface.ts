export interface CreateStudyMaterialPayload {
  title: string
  description: string | null
  file: File
}

export type StudyMaterialStatus = 'pending' | 'active' | 'rejected' | 'archived'

export type StudyMaterialFileType = 'pdf' | 'ppt' | 'pptx' | 'doc' | 'docx' | 'other'

/** Mirrors the metadata returned by the Laravel StudyMaterial resource. */
export interface StudyMaterial {
  id: number
  subject_offering_id: number
  title: string
  description: string | null
  original_filename: string
  file_type: StudyMaterialFileType
  mime_type: string
  file_size: number
  status: StudyMaterialStatus
  created_at: string | null
  updated_at: string | null
}
