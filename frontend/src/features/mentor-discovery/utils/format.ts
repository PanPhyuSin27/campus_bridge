import type {
  MentorAcademicSummary,
  MentorNextAvailability,
  MentorTeachingMode,
} from '../interfaces/mentorDiscovery.interface'
import { formatTime12Hour } from '@/utils/time'

export function formatDate(value: string | null | undefined): string {
  if (!value) return 'Not specified'

  const [year, month, day] = value.slice(0, 10).split('-')
  if (!year || !month || !day) return value

  return `${month}/${day}/${year}`
}

export function formatTime(value: string | null | undefined): string {
  return value ? formatTime12Hour(value) : 'Not specified'
}

export function formatNextAvailability(
  next: MentorNextAvailability | null,
): string {
  if (!next) return 'No upcoming slots'

  return `${formatDate(next.start_date)} · ${formatTime(next.start_time)}`
}

export function teachingModeLabel(mode: MentorTeachingMode): string {
  switch (mode) {
    case 'online':
      return 'Online'
    case 'in_person':
      return 'In-person'
    default:
      return 'Online & in-person'
  }
}

export function teachingModesLabel(modes: MentorTeachingMode[]): string {
  if (!modes.length) return 'Mode not specified'

  return modes.map(teachingModeLabel).join(' · ')
}

export function academicSummaryLabel(
  academic: MentorAcademicSummary | null,
): string {
  if (!academic) return 'Academic details not available'

  return [academic.year_level, academic.major]
    .filter((value): value is string => Boolean(value))
    .join(' · ') || 'Academic details not available'
}

export function initials(name: string | null): string {
  if (!name) return 'M'

  return name
    .split(/\s+/)
    .filter(Boolean)
    .slice(0, 2)
    .map((part) => part[0]?.toUpperCase() ?? '')
    .join('') || 'M'
}
