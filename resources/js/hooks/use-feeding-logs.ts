import { useMutation, useQueryClient } from '@tanstack/react-query'
import { createFeedingLog, deleteFeedingLog, updateFeedingLog } from '@/api/feeding-logs'
import type { FeedingLogPayload } from '@/api/feeding-logs'

export interface CreateFeedingLogInput {
  dogId: number
  payload: FeedingLogPayload
}

export function useCreateFeedingLog() {
  const queryClient = useQueryClient()
  return useMutation({
    mutationFn: ({ dogId, payload }: CreateFeedingLogInput) => createFeedingLog(dogId, payload),
    onSuccess: (_log, { dogId }) => {
      queryClient.invalidateQueries({ queryKey: ['dogs', dogId] })
      queryClient.invalidateQueries({ queryKey: ['dashboard'] })
      queryClient.invalidateQueries({ queryKey: ['history'] })
    },
  })
}

export interface UpdateFeedingLogInput {
  id: number
  payload: Partial<FeedingLogPayload>
  // The caller always knows which dog it is viewing; passing the id keeps
  // invalidation scoped instead of dropping every dog's cached schedule.
  dogId?: number
}

export function useUpdateFeedingLog() {
  const queryClient = useQueryClient()
  return useMutation({
    mutationFn: ({ id, payload }: UpdateFeedingLogInput) => updateFeedingLog(id, payload),
    onSuccess: (_log, { dogId }) => {
      queryClient.invalidateQueries({ queryKey: dogId ? ['dogs', dogId] : ['dogs'] })
      queryClient.invalidateQueries({ queryKey: ['dashboard'] })
      queryClient.invalidateQueries({ queryKey: ['history'] })
    },
  })
}

export interface DeleteFeedingLogInput {
  id: number
  dogId?: number
}

export function useDeleteFeedingLog() {
  const queryClient = useQueryClient()
  return useMutation({
    mutationFn: ({ id }: DeleteFeedingLogInput) => deleteFeedingLog(id),
    onSuccess: (_result, { dogId }) => {
      queryClient.invalidateQueries({ queryKey: dogId ? ['dogs', dogId] : ['dogs'] })
      queryClient.invalidateQueries({ queryKey: ['dashboard'] })
      queryClient.invalidateQueries({ queryKey: ['history'] })
    },
  })
}
