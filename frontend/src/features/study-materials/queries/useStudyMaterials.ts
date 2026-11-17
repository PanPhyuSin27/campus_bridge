import { useQuery } from '@tanstack/vue-query'
import { fetchStudyMaterials } from '../api/studyMaterial.api'
import { studyMaterialQueryKeys } from './studyMaterialQueryKeys'

export function useStudyMaterials(search: Readonly<{ value: string }>) {
  return useQuery({
    queryKey: () => studyMaterialQueryKeys.browse(search.value),
    queryFn: () => fetchStudyMaterials({
      search: search.value || undefined,
      per_page: 20,
    }),
  })
}
