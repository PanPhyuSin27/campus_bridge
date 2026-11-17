import { useQuery } from '@tanstack/vue-query'
import { fetchMyStudyMaterials } from '../api/studyMaterial.api'
import { studyMaterialQueryKeys } from './studyMaterialQueryKeys'

export function useMyStudyMaterials(search: Readonly<{ value: string }>) {
  return useQuery({
    queryKey: () => studyMaterialQueryKeys.mine(search.value),
    queryFn: () => fetchMyStudyMaterials({
      search: search.value || undefined,
      per_page: 20,
    }),
  })
}
