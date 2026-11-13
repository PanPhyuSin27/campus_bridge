import type { AcademicYearFormData } from '../types/academic'

export type AcademicYearErrors = Partial<
  Record<keyof AcademicYearFormData, string>
>

export function validateAcademicYear(
  form: AcademicYearFormData,
): AcademicYearErrors {
  const errors: AcademicYearErrors = {}

  if (!form.name.trim()) {
    errors.name = 'Academic year name is required.'
  } else if (form.name.trim().length > 20) {
    errors.name = 'Academic year name must not exceed 20 characters.'
  }

  if (!form.start_date) {
    errors.start_date = 'Start date is required.'
  }

  if (!form.end_date) {
    errors.end_date = 'End date is required.'
  }

  if (
    form.start_date &&
    form.end_date &&
    form.end_date < form.start_date
  ) {
    errors.end_date = 'End date must be after or equal to start date.'
  }

  return errors
}
