import { useState } from 'react'
import {
  Sheet,
  SheetContent,
  SheetDescription,
  SheetFooter,
  SheetHeader,
  SheetTitle,
} from '@/components/ui/sheet'
import { Button } from '@/components/ui/button'
import { Input } from '@/components/ui/input'
import { Label } from '@/components/ui/label'
import { Switch } from '@/components/ui/switch'
import {
  Select,
  SelectContent,
  SelectItem,
  SelectTrigger,
  SelectValue,
} from '@/components/ui/select'
import { Textarea } from '@/components/ui/textarea'
import { MealSlotField } from '@/components/forms/meal-slot-field'
import { mealSlotPayload, UNSCHEDULED } from '@/lib/meal-slot'
import { useNotification } from '@/components/app/use-notification'
import { isoToLocal, nowLocal, todayAtLocal } from '@/lib/datetime'
import { validationMessage } from '@/lib/validation-message'
import {
  useCreateFeedingLog,
  useDeleteFeedingLog,
  useUpdateFeedingLog,
} from '@/hooks/use-feeding-logs'
import { useFoods } from '@/hooks/use-foods'
import type { FeedingLogPayload } from '@/api/feeding-logs'
import type { DogToday, FeedingLogEntry, FeedingPlan, FeedingScheduleEntry } from '@/api/types'

const UNITS = ['cup', 'g', 'oz', 'scoop'] as const

/** Prefills a feeding for a day other than the one on the dashboard. */
export interface FeedBackfill {
  dogName: string
  when: string
  mealTime: string | null
  mealTimes: string[]
}

interface FeedSheetProps {
  open: boolean
  onOpenChange: (open: boolean) => void
  dogId: number
  dogToday?: DogToday
  plans?: FeedingPlan[]
  entry?: FeedingScheduleEntry
  logEntry?: FeedingLogEntry
  backfill?: FeedBackfill
}

interface FeedSheetBodyProps {
  onOpenChange: (open: boolean) => void
  dogId: number
  dogToday?: DogToday
  plans?: FeedingPlan[]
  entry?: FeedingScheduleEntry
  logEntry?: FeedingLogEntry
  backfill?: FeedBackfill
}

function initialFedAt(entry?: FeedingScheduleEntry, logEntry?: FeedingLogEntry): string {
  if (logEntry?.logged_at) return isoToLocal(logEntry.logged_at)
  if (entry) return todayAtLocal(entry.time)
  return nowLocal()
}

function initialMealTime(
  scheduleEntries: FeedingScheduleEntry[],
  entry?: FeedingScheduleEntry
): string {
  if (entry) return entry.time

  const firstUnfed = scheduleEntries.find(e => e.logs.length === 0)
  return firstUnfed?.time ?? UNSCHEDULED
}

function FeedSheetBody({
  onOpenChange,
  dogId,
  dogToday,
  plans,
  entry,
  logEntry,
  backfill,
}: FeedSheetBodyProps) {
  const { data: foods } = useFoods()
  const createLog = useCreateFeedingLog()
  const updateLog = useUpdateFeedingLog()
  const deleteLog = useDeleteFeedingLog()
  const { notify } = useNotification()

  const firstPlan = plans?.[0]
  const logId = logEntry?.log_id ?? null
  const isEdit = logId !== null

  const scheduleEntries = dogToday?.feedings.schedule ?? []

  const mealTimes = backfill?.mealTimes ?? scheduleEntries.map(e => e.time)

  const [mealTime, setMealTime] = useState(
    backfill ? (backfill.mealTime ?? UNSCHEDULED) : initialMealTime(scheduleEntries, entry)
  )
  const [foodId, setFoodId] = useState(isEdit ? '' : String(firstPlan?.food_id ?? ''))
  const [amount, setAmount] = useState(logEntry?.amount ?? firstPlan?.amount ?? '')
  const [unit, setUnit] = useState(logEntry?.unit ?? firstPlan?.unit ?? '')
  const [fedAt, setFedAt] = useState(backfill?.when ?? initialFedAt(entry, logEntry))
  const [skipped, setSkipped] = useState(logEntry?.was_skipped ?? false)
  const [reason, setReason] = useState(logEntry?.skip_reason ?? '')
  const [notes, setNotes] = useState(logEntry?.notes ?? '')
  const [error, setError] = useState(false)
  const [whenError, setWhenError] = useState(false)
  const [confirmDelete, setConfirmDelete] = useState(false)

  function submit() {
    if (!fedAt) {
      setWhenError(true)
      return
    }

    if (skipped && reason.trim().length < 3) {
      setError(true)
      return
    }

    if (!skipped && !unit) {
      return
    }

    const trimmedNotes = notes.trim()

    if (logId !== null) {
      const patch: Partial<FeedingLogPayload> = {
        amount: skipped ? 0 : Number(amount),
        unit,
        fed_at: fedAt,
        was_skipped: skipped,
        skip_reason: skipped ? reason.trim() : null,
        feed_time: mealSlotPayload(mealTime),
        notes: trimmedNotes || null,
      }

      if (foodId) patch.food_id = Number(foodId)

      updateLog.mutate(
        { id: logId, payload: patch, dogId },
        {
          onSuccess: () => onOpenChange(false),
          onError: error => notify(validationMessage(error, 'Failed to update feeding log.')),
        }
      )

      return
    }

    createLog.mutate(
      {
        dogId,
        payload: {
          food_id: foodId ? Number(foodId) : null,
          amount: skipped ? 0 : Number(amount),
          unit,
          fed_at: fedAt,
          was_skipped: skipped,
          skip_reason: skipped ? reason.trim() : null,
          notes: trimmedNotes || null,
          feed_time: mealSlotPayload(mealTime),
        },
      },
      {
        onSuccess: () => onOpenChange(false),
        onError: error => notify(validationMessage(error, 'Failed to log feeding.')),
      }
    )
  }

  function remove() {
    if (logId === null) return

    if (!confirmDelete) {
      setConfirmDelete(true)
      return
    }

    deleteLog.mutate(
      { id: logId, dogId },
      {
        onSuccess: () => onOpenChange(false),
        onError: () => notify('Failed to delete feeding log.'),
      }
    )
  }

  const isPending = createLog.isPending || updateLog.isPending || deleteLog.isPending
  const subtitle = backfill?.dogName ?? dogToday?.dog.name

  return (
    <>
      <SheetHeader>
        <SheetTitle>{isEdit ? 'Edit feeding log' : 'Log a feeding'}</SheetTitle>
        {subtitle && <SheetDescription>{subtitle}</SheetDescription>}
      </SheetHeader>

      {dogToday?.dog.feeding_instructions && (
        <p className="text-sm text-muted-foreground">{dogToday.dog.feeding_instructions}</p>
      )}

      <MealSlotField times={mealTimes} value={mealTime} onChange={setMealTime} />

      <div className="grid gap-2">
        <Label>Food</Label>
        <Select value={foodId} onValueChange={setFoodId}>
          <SelectTrigger>
            <SelectValue placeholder={logEntry?.food_name ?? 'Pick a food'} />
          </SelectTrigger>
          <SelectContent>
            {(foods ?? []).map(f => (
              <SelectItem key={f.id} value={String(f.id)}>
                {f.name}
              </SelectItem>
            ))}
          </SelectContent>
        </Select>
      </div>

      <div className="grid grid-cols-[1fr_7rem] gap-2">
        <div className="grid gap-2">
          <Label htmlFor="feed-amount">Amount</Label>
          <Input
            id="feed-amount"
            type="number"
            step="any"
            min="0"
            className="font-mono"
            value={amount}
            onChange={e => setAmount(e.target.value)}
            disabled={skipped}
          />
        </div>
        <div className="grid gap-2">
          <Label>Unit</Label>
          <Select value={unit} onValueChange={setUnit}>
            <SelectTrigger>
              <SelectValue placeholder="Pick a unit">{unit || undefined}</SelectValue>
            </SelectTrigger>
            <SelectContent>
              {UNITS.map(u => (
                <SelectItem key={u} value={u}>
                  {u}
                </SelectItem>
              ))}
            </SelectContent>
          </Select>
        </div>
      </div>

      <div className="grid gap-2">
        <Label htmlFor="feed-fed-at">When</Label>
        <Input
          id="feed-fed-at"
          type="datetime-local"
          value={fedAt}
          onChange={e => {
            setFedAt(e.target.value)
            setWhenError(false)
          }}
        />
        {whenError && <p className="text-sm font-medium text-destructive">When did this happen?</p>}
      </div>

      <div className="flex items-center justify-between rounded-md border p-3">
        <Label htmlFor="feed-skipped" className="text-base">
          Didn&rsquo;t eat / skipped
        </Label>
        <Switch
          id="feed-skipped"
          checked={skipped}
          onCheckedChange={v => {
            setSkipped(v)
            setError(false)
          }}
        />
      </div>

      {skipped && (
        <div className="grid gap-2">
          <Label htmlFor="feed-reason">Reason (required)</Label>
          <Input
            id="feed-reason"
            value={reason}
            placeholder="e.g. Turned away from the bowl"
            onChange={e => {
              setReason(e.target.value)
              setError(false)
            }}
          />
          {error && (
            <p className="text-sm font-medium text-destructive">
              Add a short reason before confirming.
            </p>
          )}
        </div>
      )}

      <div className="grid gap-2">
        <Label htmlFor="feed-notes">Notes (optional)</Label>
        <Textarea
          id="feed-notes"
          rows={2}
          value={notes}
          onChange={e => setNotes(e.target.value)}
          placeholder="Ate slowly, seemed off..."
        />
      </div>

      <SheetFooter>
        {isEdit && (
          <Button variant="destructive" size="xl" onClick={remove} disabled={isPending}>
            {confirmDelete ? 'Confirm delete' : 'Delete'}
          </Button>
        )}
        <Button variant="outline" size="xl" onClick={() => onOpenChange(false)}>
          Cancel
        </Button>
        <Button
          size="xl"
          className="flex-1"
          onClick={submit}
          disabled={isPending || (!skipped && !unit)}
        >
          {isEdit ? 'Save' : 'Confirm'}
        </Button>
      </SheetFooter>
    </>
  )
}

/** Remounts the body each time open transitions to true so state resets. */
export function FeedSheet({
  open,
  onOpenChange,
  dogId,
  dogToday,
  plans,
  entry,
  logEntry,
  backfill,
}: FeedSheetProps) {
  const [revision, setRevision] = useState(0)

  function handleOpenChange(next: boolean) {
    if (next) setRevision(r => r + 1)
    onOpenChange(next)
  }

  return (
    <Sheet open={open} onOpenChange={handleOpenChange}>
      <SheetContent side="bottom" className="grid gap-4">
        {open && (
          <FeedSheetBody
            key={revision}
            onOpenChange={onOpenChange}
            dogId={dogId}
            dogToday={dogToday}
            plans={plans}
            entry={entry}
            logEntry={logEntry}
            backfill={backfill}
          />
        )}
      </SheetContent>
    </Sheet>
  )
}
