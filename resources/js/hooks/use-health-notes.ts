import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import {
  createHealthNote,
  deleteHealthNote,
  fetchHealthNotes,
  updateHealthNote,
} from '@/api/health-notes'
import type { HealthNotePayload } from '@/api/health-notes'

export function useHealthNotes(dogId: number) {
  return useQuery({
    queryKey: ['dogs', dogId, 'health-notes'],
    queryFn: () => fetchHealthNotes(dogId),
    enabled: dogId > 0,
  })
}

export function useCreateHealthNote(dogId: number) {
  const queryClient = useQueryClient()
  return useMutation({
    mutationFn: (payload: HealthNotePayload) => createHealthNote(dogId, payload),
    onSuccess: () => {
      queryClient.invalidateQueries({ queryKey: ['dogs', dogId] })
      queryClient.invalidateQueries({ queryKey: ['dashboard'] })
      queryClient.invalidateQueries({ queryKey: ['history'] })
    },
  })
}

export function useUpdateHealthNote(dogId: number, id: number) {
  const queryClient = useQueryClient()
  return useMutation({
    mutationFn: (payload: Partial<HealthNotePayload>) => updateHealthNote(id, payload),
    onSuccess: () => {
      queryClient.invalidateQueries({ queryKey: ['dogs', dogId] })
      queryClient.invalidateQueries({ queryKey: ['dashboard'] })
      queryClient.invalidateQueries({ queryKey: ['history'] })
    },
  })
}

export function useDeleteHealthNote(dogId: number) {
  const queryClient = useQueryClient()
  return useMutation({
    mutationFn: (id: number) => deleteHealthNote(id),
    onSuccess: () => {
      queryClient.invalidateQueries({ queryKey: ['dogs', dogId] })
      queryClient.invalidateQueries({ queryKey: ['dashboard'] })
      queryClient.invalidateQueries({ queryKey: ['history'] })
    },
  })
}
