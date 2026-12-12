import { useState } from 'react'
import { Navigate, useParams } from 'react-router-dom'
import { AppHeader, Screen } from '@/components/app/app-header'
import { HistoryDays } from '@/components/app/history-days'
import { HistoryRangeFields } from '@/components/app/history-range-fields'
import { useDog } from '@/hooks/use-dogs'
import { useDogHistory } from '@/hooks/use-history'
import { defaultRange } from '@/lib/history-range'

export function DogHistoryPage() {
  const { id: rawId } = useParams<{ id: string }>()
  const dogId = Number(rawId) || 0
  const [range, setRange] = useState(defaultRange)
  const { data: dog, isLoading: dogLoading, isError: dogFailed } = useDog(dogId)
  const {
    data: days,
    isLoading: historyLoading,
    isError: historyFailed,
  } = useDogHistory(dogId, range)

  if (!dogId) return <Navigate to="/" replace />
  if (dogLoading) return null

  return (
    <div>
      <AppHeader
        title="History"
        subtitle={dog?.name}
        backTo={`/dogs/${dogId}`}
        backLabel={dog?.name ?? 'Back'}
      />

      <Screen>
        <div className="grid gap-3 sm:grid-cols-2">
          <HistoryRangeFields range={range} onChange={setRange} />
        </div>

        {historyLoading && <p className="text-sm text-muted-foreground">Loading...</p>}
        {(dogFailed || historyFailed) && (
          <p className="text-sm text-destructive">History could not be loaded.</p>
        )}

        {dog && <HistoryDays days={days ?? []} dogs={[dog]} />}
      </Screen>
    </div>
  )
}
