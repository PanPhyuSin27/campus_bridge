export const studyMaterialQueryKeys = {
  all: ['study-materials'] as const,
  browse: (search: string) => ['study-materials', 'browse', search] as const,
  mine: (search: string) => ['study-materials', 'mine', search] as const,
  bookmarks: () => ['study-materials', 'bookmarks'] as const,
}
