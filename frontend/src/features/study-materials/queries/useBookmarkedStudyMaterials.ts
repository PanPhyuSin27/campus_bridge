import { useQuery } from '@tanstack/vue-query'
import { fetchBookmarkedStudyMaterials } from '../api/studyMaterial.api'
import { studyMaterialQueryKeys } from './studyMaterialQueryKeys'

export function useBookmarkedStudyMaterials() {
  return useQuery({
    queryKey: studyMaterialQueryKeys.bookmarks(),
    queryFn: fetchBookmarkedStudyMaterials,
  })
}
