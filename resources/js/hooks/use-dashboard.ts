import { useQuery } from '@tanstack/react-query'
import { fetchDashboard, fetchDogToday } from '@/api/dashboard'

export function useDashboard() {
  return useQuery({ queryKey: ['dashboard'], queryFn: fetchDashboard })
}

export function useDogToday(id: number) {
  return useQuery({
    queryKey: ['dogs', id, 'today'],
    queryFn: () => fetchDogToday(id),
    enabled: id > 0,
  })
}
