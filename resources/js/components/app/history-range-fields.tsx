import { Input } from '@/components/ui/input'
import { Label } from '@/components/ui/label'
import { isValidRange } from '@/lib/history-range'
import type { DateRange } from '@/lib/history-range'

interface HistoryRangeFieldsProps {
  range: DateRange
  onChange: (range: DateRange) => void
}

export function HistoryRangeFields({ range, onChange }: HistoryRangeFieldsProps) {
  return (
    <>
      <div className="grid gap-2">
        <Label htmlFor="history-from">From</Label>
        <Input
          id="history-from"
          type="date"
          value={range.from}
          onChange={e => onChange({ ...range, from: e.target.value })}
        />
      </div>
      <div className="grid gap-2">
        <Label htmlFor="history-to">To</Label>
        <Input
          id="history-to"
          type="date"
          value={range.to}
          onChange={e => onChange({ ...range, to: e.target.value })}
        />
      </div>
      {!isValidRange(range) && (
        <p className="text-sm text-muted-foreground sm:col-span-full">
          Pick a start date up to today and an end date on or after it, 366 days at most.
        </p>
      )}
    </>
  )
}
