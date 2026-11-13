import { ref, reactive, computed } from 'vue'
import { useQuery, useMutation, useQueryClient } from '@tanstack/vue-query'

import { academicApi } from '../api/academicApi'

import type {
  AcademicYear,
  AcademicYearFilters,
  AcademicYearFormData,
} from '../types/academic'

const QUERY_KEY = ['academic-years']

export function useAcademicYears() {
  const queryClient = useQueryClient()

  // Search and pagination
  const search = ref('')
  const activeFilter = ref('all')
  const currentPage = ref(1)
  const perPage = ref(10)

  // Modal
  const showModal = ref(false)
  const editingAcademicYear = ref<AcademicYear | null>(null)

  // Build API filters
  const filters = computed<AcademicYearFilters>(() => {
    const params: AcademicYearFilters = {
      page: currentPage.value,
      per_page: perPage.value,
    }

    if (search.value.trim()) {
      params.search = search.value.trim()
    }

    if (activeFilter.value !== 'all') {
      params.is_active = activeFilter.value === 'active'
    }

    return params
  })

  // Fetch academic years
  const academicYearsQuery = useQuery({
    queryKey: computed(() => [...QUERY_KEY, filters.value]),
    queryFn: () => academicApi.getAll(filters.value),
  })

  const academicYears = computed(
    () => academicYearsQuery.data.value?.data ?? [],
  )

  const pagination = computed(
    () => academicYearsQuery.data.value?.meta ?? null,
  )

  // Create
  const createMutation = useMutation({
    mutationFn: (data: AcademicYearFormData) =>
      academicApi.create(data),

    onSuccess: async () => {
      await queryClient.invalidateQueries({ queryKey: QUERY_KEY })
      closeModal()
    },
  })

  // Update
  const updateMutation = useMutation({
    mutationFn: ({
      id,
      data,
    }: {
      id: number
      data: AcademicYearFormData
    }) => academicApi.update(id, data),

    onSuccess: async () => {
      await queryClient.invalidateQueries({ queryKey: QUERY_KEY })
      closeModal()
    },
  })

  // Delete
  const deleteMutation = useMutation({
    mutationFn: (id: number) => academicApi.delete(id),

    onSuccess: async () => {
      await queryClient.invalidateQueries({ queryKey: QUERY_KEY })
    },
  })

  // Open create modal
  function openCreateModal() {
    editingAcademicYear.value = null
    showModal.value = true
  }

  // Open edit modal
  function openEditModal(academicYear: AcademicYear) {
    editingAcademicYear.value = academicYear
    showModal.value = true
  }

  // Close modal
  function closeModal() {
    showModal.value = false
    editingAcademicYear.value = null
  }

  // Save
  function saveAcademicYear(data: AcademicYearFormData) {
    if (editingAcademicYear.value) {
      updateMutation.mutate({
        id: editingAcademicYear.value.id,
        data,
      })
    } else {
      createMutation.mutate(data)
    }
  }

  // Delete
  function removeAcademicYear(id: number) {
    deleteMutation.mutate(id)
  }

  // Search
  function updateSearch(value: string) {
    search.value = value
    currentPage.value = 1
  }

  // Filter
  function updateActiveFilter(value: string) {
    activeFilter.value = value
    currentPage.value = 1
  }

  // Pagination
  function changePage(page: number) {
    currentPage.value = page
  }

  return {
    search,
    activeFilter,
    currentPage,
    perPage,

    academicYears,
    pagination,

    showModal,
    editingAcademicYear,

    isLoading: academicYearsQuery.isLoading,
    isFetching: academicYearsQuery.isFetching,
    error: academicYearsQuery.error,

    isSaving: computed(
      () => createMutation.isPending.value || updateMutation.isPending.value,
    ),

    isDeleting: deleteMutation.isPending,

    createError: createMutation.error,
    updateError: updateMutation.error,
    deleteError: deleteMutation.error,

    openCreateModal,
    openEditModal,
    closeModal,

    saveAcademicYear,
    removeAcademicYear,

    updateSearch,
    updateActiveFilter,
    changePage,
  }
}
