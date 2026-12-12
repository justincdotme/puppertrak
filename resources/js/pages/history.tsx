import { useState } from 'react'
import { AppHeader, Screen } from '@/components/app/app-header'
import { HistoryDays } from '@/components/app/history-days'
import { HistoryRangeFields } from '@/components/app/history-range-fields'
import { Label } from '@/components/ui/label'
import {
  Select,
  SelectContent,
  SelectItem,
  SelectTrigger,
  SelectValue,
} from '@/components/ui/select'
import { useDogs } from '@/hooks/use-dogs'
import { useHistory } from '@/hooks/use-history'
import { defaultRange } from '@/lib/history-range'

const ALL_DOGS = 'all'

export function HistoryPage() {
  const { data: dogs, isLoading: dogsLoading, isError: dogsFailed } = useDogs()
  // Only fills in archived dogs' usual amounts, so a failure here is not worth an error.
  const { data: archivedDogs, isFetched: archivedFetched } = useDogs(true)
  const [dogFilter, setDogFilter] = useState(ALL_DOGS)
  const [range, setRange] = useState(defaultRange)

  const dogId = dogFilter === ALL_DOGS ? undefined : Number(dogFilter)
  const {
    data: days,
    isLoading: historyLoading,
    isError: historyFailed,
  } = useHistory({ ...range, dog: dogId })

  const isLoading = dogsLoading || !archivedFetched || historyLoading
  const isError = dogsFailed || historyFailed

  return (
    <div>
      <AppHeader title="History" subtitle="What was logged, and what wasn't, across all dogs" />

      <Screen>
        <div className="grid gap-3 sm:grid-cols-3">
          <div className="grid gap-2">
            <Label htmlFor="history-dog">Dog</Label>
            <Select value={dogFilter} onValueChange={setDogFilter}>
              <SelectTrigger id="history-dog">
                <SelectValue />
              </SelectTrigger>
              <SelectContent>
                <SelectItem value={ALL_DOGS}>All dogs</SelectItem>
                {(dogs ?? []).map(d => (
                  <SelectItem key={d.id} value={String(d.id)}>
                    {d.name}
                  </SelectItem>
                ))}
              </SelectContent>
            </Select>
          </div>
          <HistoryRangeFields range={range} onChange={setRange} />
        </div>

        {isLoading && <p className="text-sm text-muted-foreground">Loading...</p>}
        {isError && <p className="text-sm text-destructive">History could not be loaded.</p>}

        {/* The forms read the usual amount once, on opening, so rows wait for the dogs. */}
        {dogs && archivedFetched && (
          <HistoryDays
            days={days ?? []}
            dogs={dogId === undefined ? dogs : dogs.filter(d => d.id === dogId)}
            archivedDogs={archivedDogs}
            showDogName
          />
        )}
      </Screen>
    </div>
  )
}
