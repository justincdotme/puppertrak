import { useMutation, useQueryClient } from '@tanstack/react-query'
import {
  createSupplementLog,
  deleteSupplementLog,
  updateSupplementLog,
} from '@/api/supplement-logs'
import type { SupplementLogPayload } from '@/api/supplement-logs'

export interface CreateSupplementLogInput {
  dogId: number
  payload: SupplementLogPayload
}

export function useCreateSupplementLog() {
  const queryClient = useQueryClient()
  return useMutation({
    mutationFn: ({ dogId, payload }: CreateSupplementLogInput) =>
      createSupplementLog(dogId, payload),
    onSuccess: (_log, { dogId }) => {
      queryClient.invalidateQueries({ queryKey: ['dogs', dogId] })
      queryClient.invalidateQueries({ queryKey: ['dashboard'] })
      queryClient.invalidateQueries({ queryKey: ['history'] })
    },
  })
}

export interface UpdateSupplementLogInput {
  id: number
  payload: Partial<SupplementLogPayload>
  dogId?: number
}

export function useUpdateSupplementLog() {
  const queryClient = useQueryClient()
  return useMutation({
    mutationFn: ({ id, payload }: UpdateSupplementLogInput) => updateSupplementLog(id, payload),
    onSuccess: (_log, { dogId }) => {
      queryClient.invalidateQueries({ queryKey: dogId ? ['dogs', dogId] : ['dogs'] })
      queryClient.invalidateQueries({ queryKey: ['dashboard'] })
      queryClient.invalidateQueries({ queryKey: ['history'] })
    },
  })
}

export interface DeleteSupplementLogInput {
  id: number
  dogId?: number
}

export function useDeleteSupplementLog() {
  const queryClient = useQueryClient()
  return useMutation({
    mutationFn: ({ id }: DeleteSupplementLogInput) => deleteSupplementLog(id),
    onSuccess: (_result, { dogId }) => {
      queryClient.invalidateQueries({ queryKey: dogId ? ['dogs', dogId] : ['dogs'] })
      queryClient.invalidateQueries({ queryKey: ['dashboard'] })
      queryClient.invalidateQueries({ queryKey: ['history'] })
    },
  })
}
