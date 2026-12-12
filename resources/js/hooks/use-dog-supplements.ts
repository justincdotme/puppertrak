import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import {
  createDogSupplement,
  deleteDogSupplement,
  fetchDogSupplements,
  updateDogSupplement,
} from '@/api/dog-supplements'
import type { DogSupplementPayload } from '@/api/dog-supplements'

export function useDogSupplements(dogId: number) {
  return useQuery({
    queryKey: ['dogs', dogId, 'supplements'],
    queryFn: () => fetchDogSupplements(dogId),
    enabled: dogId > 0,
  })
}

export function useCreateDogSupplement() {
  const queryClient = useQueryClient()
  return useMutation({
    mutationFn: ({ dogId, ...payload }: DogSupplementPayload & { dogId: number }) =>
      createDogSupplement(dogId, payload),
    onSuccess: () => {
      queryClient.invalidateQueries({ queryKey: ['dogs'] })
      queryClient.invalidateQueries({ queryKey: ['dashboard'] })
      queryClient.invalidateQueries({ queryKey: ['history'] })
    },
  })
}

export function useUpdateDogSupplement(id: number) {
  const queryClient = useQueryClient()
  return useMutation({
    mutationFn: ({ dogId: _id, ...payload }: Partial<DogSupplementPayload> & { dogId: number }) =>
      updateDogSupplement(id, payload),
    onSuccess: () => {
      queryClient.invalidateQueries({ queryKey: ['dogs'] })
      queryClient.invalidateQueries({ queryKey: ['dashboard'] })
      queryClient.invalidateQueries({ queryKey: ['history'] })
    },
  })
}

export function useDeleteDogSupplement() {
  const queryClient = useQueryClient()
  return useMutation({
    mutationFn: (id: number) => deleteDogSupplement(id),
    onSuccess: () => {
      queryClient.invalidateQueries({ queryKey: ['dogs'] })
      queryClient.invalidateQueries({ queryKey: ['dashboard'] })
      queryClient.invalidateQueries({ queryKey: ['history'] })
    },
  })
}
