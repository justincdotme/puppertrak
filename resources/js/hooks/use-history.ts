import { useQuery } from '@tanstack/react-query'
import { fetchDogHistory } from '@/api/history'

export function useDogHistory(dogId: number, days = 7) {
  return useQuery({
    queryKey: ['dogs', dogId, 'history', days],
    queryFn: () => fetchDogHistory(dogId, days),
    enabled: dogId > 0,
  })
}
