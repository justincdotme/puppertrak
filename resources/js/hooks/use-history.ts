import { useQuery } from '@tanstack/react-query'
import { fetchDogHistory, fetchHistory } from '@/api/history'
import type { HistoryFilters } from '@/api/history'
import { isValidRange } from '@/lib/history-range'
import type { DateRange } from '@/lib/history-range'

export function useHistory(filters: HistoryFilters) {
  return useQuery({
    queryKey: ['history', filters],
    queryFn: () => fetchHistory(filters),
    enabled: isValidRange(filters),
  })
}

export function useDogHistory(dogId: number, range: DateRange) {
  return useQuery({
    queryKey: ['dogs', dogId, 'history', range],
    queryFn: () => fetchDogHistory(dogId, range),
    enabled: dogId > 0 && isValidRange(range),
  })
}
