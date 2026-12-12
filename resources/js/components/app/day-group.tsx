import { Badge } from '@/components/ui/badge'
import { Button } from '@/components/ui/button'
import { formatDayHeading, formatScheduledTime, formatTime } from '@/lib/format'
import type { HistoryEntry } from '@/api/types'
import { Pencil, Plus, Trash2 } from 'lucide-react'

type UnloggedEntry = Extract<HistoryEntry, { type: 'unlogged_feeding' | 'unlogged_supplement' }>
type RecordedEntry = Exclude<HistoryEntry, UnloggedEntry>

interface DayGroupProps {
  date: string
  entries: HistoryEntry[]
  showDogName?: boolean
  onAdd: () => void
  onFill: (entry: UnloggedEntry) => void
  onEdit?: (entry: RecordedEntry) => void
  onDelete?: (entry: RecordedEntry) => void
}

function isUnlogged(entry: HistoryEntry): entry is UnloggedEntry {
  return entry.type === 'unlogged_feeding' || entry.type === 'unlogged_supplement'
}

function entryTime(entry: RecordedEntry): string {
  if (entry.type === 'feeding') return formatTime(entry.fed_at)
  if (entry.type === 'supplement') return formatTime(entry.given_at)
  return formatTime(entry.occurred_at)
}

function entryLabel(entry: RecordedEntry): string {
  if (entry.type === 'health_note') return entry.title ?? 'Illness/injury'
  if (entry.type === 'feeding') {
    if (entry.was_skipped) return entry.food_name ?? 'Feeding'
    return `${entry.amount} ${entry.unit} ${entry.food_name ?? ''}`
  }
  return `${entry.amount_given} ${entry.unit} ${entry.supplement_name ?? ''}`
}

function unloggedLabel(entry: UnloggedEntry): string {
  if (entry.type === 'unlogged_feeding') return 'Meal'
  return `${entry.dose} ${entry.unit} ${entry.supplement_name ?? ''}`
}

function UnloggedRow({
  entry,
  showDogName,
  onFill,
}: {
  entry: UnloggedEntry
  showDogName: boolean
  onFill: () => void
}) {
  return (
    <button
      type="button"
      className="flex w-full items-start gap-3 py-2.5 text-left hover:bg-muted/50"
      onClick={onFill}
    >
      <span className="w-16 flex-none pt-px font-mono text-sm whitespace-nowrap">
        {entry.time ? formatScheduledTime(entry.time) : 'Any time'}
      </span>
      <span className="min-w-0 flex-1">
        {showDogName && (
          <span className="block text-xs text-muted-foreground">{entry.dog_name}</span>
        )}
        <span className="block text-sm text-muted-foreground">{unloggedLabel(entry)}</span>
        <span className="mt-1 flex">
          <Badge variant="outline">NOT LOGGED</Badge>
        </span>
      </span>
      <Plus className="mt-1 size-4 flex-none text-primary" />
    </button>
  )
}

export function DayGroup({
  date,
  entries,
  showDogName = false,
  onAdd,
  onFill,
  onEdit,
  onDelete,
}: DayGroupProps) {
  const feedingsCount = entries.filter(e => e.type === 'feeding' && !e.was_skipped).length

  return (
    <section className="grid gap-1">
      <div className="flex items-center justify-between gap-3 border-b pb-1.5">
        <h2 className="text-sm font-bold">{formatDayHeading(date)}</h2>
        <span className="flex items-center gap-3">
          <span className="font-mono text-xs whitespace-nowrap text-muted-foreground">
            {feedingsCount} {feedingsCount === 1 ? 'feeding' : 'feedings'}
          </span>
          <Button
            variant="outline"
            size="sm"
            aria-label={`Add an entry to ${formatDayHeading(date)}`}
            onClick={onAdd}
          >
            <Plus />
            Add
          </Button>
        </span>
      </div>
      {entries.length === 0 && (
        <p className="py-2.5 text-sm text-muted-foreground">Nothing logged.</p>
      )}
      <ul>
        {entries.map(entry => {
          if (isUnlogged(entry)) {
            const source = entry.type === 'unlogged_feeding' ? 'meal' : entry.dog_supplement_id
            return (
              <li key={`unlogged-${entry.dog_id}-${source}-${entry.time}`}>
                <UnloggedRow entry={entry} showDogName={showDogName} onFill={() => onFill(entry)} />
              </li>
            )
          }

          return (
            <li key={`${entry.type}-${entry.id}`} className="flex items-start gap-3 py-2.5">
              <span className="w-16 flex-none pt-px font-mono text-sm whitespace-nowrap">
                {entryTime(entry)}
              </span>
              <span className="min-w-0 flex-1">
                {showDogName && (
                  <span className="block text-xs text-muted-foreground">{entry.dog_name}</span>
                )}
                {entry.type === 'supplement' ? (
                  <span className="block text-sm text-muted-foreground">{entryLabel(entry)}</span>
                ) : (
                  <span className="block font-semibold">{entryLabel(entry)}</span>
                )}
                {entry.type === 'health_note' && (
                  <span className="block text-sm whitespace-pre-line text-muted-foreground">
                    {entry.body}
                  </span>
                )}
                {entry.type !== 'health_note' && entry.was_skipped && (
                  <span className="mt-1 flex flex-wrap items-center gap-2">
                    <Badge variant="warning">SKIPPED</Badge>
                    <span className="text-sm text-muted-foreground">{entry.skip_reason}</span>
                  </span>
                )}
              </span>
              {(onEdit || onDelete) && (
                <span className="flex flex-none gap-1 pt-0.5">
                  {onEdit && (
                    <Button
                      variant="ghost"
                      size="icon"
                      className="size-8"
                      onClick={() => onEdit(entry)}
                      aria-label="Edit"
                    >
                      <Pencil className="size-3.5" />
                    </Button>
                  )}
                  {onDelete && (
                    <Button
                      variant="ghost"
                      size="icon"
                      className="size-8 text-destructive"
                      onClick={() => onDelete(entry)}
                      aria-label="Delete"
                    >
                      <Trash2 className="size-3.5" />
                    </Button>
                  )}
                </span>
              )}
            </li>
          )
        })}
      </ul>
    </section>
  )
}
