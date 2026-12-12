import type { AxiosResponse } from 'axios'
import api from '@/lib/api'
import type { DateRange } from '@/lib/history-range'
import type { HistoryDay } from './types'

const unwrap = <T>(res: AxiosResponse<{ data: T }>): T => res.data.data

export interface HistoryFilters extends DateRange {
  dog?: number
}

export async function fetchHistory(filters: HistoryFilters): Promise<HistoryDay[]> {
  return unwrap(await api.get<{ data: HistoryDay[] }>('/api/history', { params: filters }))
}

export async function fetchDogHistory(dogId: number, range: DateRange): Promise<HistoryDay[]> {
  return unwrap(
    await api.get<{ data: HistoryDay[] }>(`/api/dogs/${dogId}/history`, { params: range })
  )
}
