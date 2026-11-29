import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import {
  createFeedingPlan,
  deleteFeedingPlan,
  fetchFeedingPlans,
  updateFeedingPlan,
} from '@/api/feeding-plans'
import type { FeedingPlanPayload } from '@/api/feeding-plans'

export function useFeedingPlans(dogId: number) {
  return useQuery({
    queryKey: ['dogs', dogId, 'feeding-plans'],
    queryFn: () => fetchFeedingPlans(dogId),
    enabled: dogId > 0,
  })
}

export function useCreateFeedingPlan(dogId: number) {
  const queryClient = useQueryClient()
  return useMutation({
    mutationFn: (payload: FeedingPlanPayload) => createFeedingPlan(dogId, payload),
    onSuccess: () => {
      queryClient.invalidateQueries({ queryKey: ['dogs', dogId] })
      queryClient.invalidateQueries({ queryKey: ['dashboard'] })
    },
  })
}

export function useUpdateFeedingPlan(dogId: number, id: number) {
  const queryClient = useQueryClient()
  return useMutation({
    mutationFn: (payload: Partial<FeedingPlanPayload>) => updateFeedingPlan(id, payload),
    onSuccess: () => {
      queryClient.invalidateQueries({ queryKey: ['dogs', dogId] })
      queryClient.invalidateQueries({ queryKey: ['dashboard'] })
    },
  })
}

export function useDeleteFeedingPlan(dogId: number) {
  const queryClient = useQueryClient()
  return useMutation({
    mutationFn: (id: number) => deleteFeedingPlan(id),
    onSuccess: () => {
      queryClient.invalidateQueries({ queryKey: ['dogs', dogId] })
      queryClient.invalidateQueries({ queryKey: ['dashboard'] })
    },
  })
}
