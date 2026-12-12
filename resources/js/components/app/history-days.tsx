import { useState } from 'react'
import { DayGroup } from '@/components/app/day-group'
import { AddEntrySheet } from '@/components/forms/add-entry-sheet'
import type { AddChoice } from '@/components/forms/add-entry-sheet'
import { FeedSheet } from '@/components/forms/feed-sheet'
import type { FeedBackfill } from '@/components/forms/feed-sheet'
import { HealthNoteSheet } from '@/components/forms/health-note-sheet'
import { LogEditSheet } from '@/components/forms/log-edit-sheet'
import { SupplementSheet } from '@/components/forms/supplement-sheet'
import type { SupplementChoice } from '@/components/forms/supplement-sheet'
import { defaultTimeOn, isoToLocal } from '@/lib/datetime'
import type { Dog, HealthNote, HistoryDay, LogEntry } from '@/api/types'

type ActiveForm =
  | { kind: 'add'; day: HistoryDay }
  | { kind: 'edit'; dogName: string; entry: LogEntry; mealTimes: string[] }
  | { kind: 'feeding'; dogId: number; backfill: FeedBackfill }
  | {
      kind: 'supplement'
      dogId: number
      dogName: string
      assignment: SupplementChoice
      when: string
    }
  | { kind: 'note'; dogId: number; dogName: string; note?: HealthNote; when?: string }

interface HistoryDaysProps {
  days: HistoryDay[]
  /** Dogs an entry can be added for. */
  dogs: Dog[]
  /** Dogs that only appear in past entries, so Add does not offer them. */
  archivedDogs?: Dog[]
  showDogName?: boolean
}

function mealTimesFor(day: HistoryDay, dogId: number): string[] {
  return day.meal_times.find(m => m.dog_id === dogId)?.times ?? []
}

function firstMissedMeal(day: HistoryDay, dogId: number): string | null {
  const missed = day.entries.flatMap(entry =>
    entry.type === 'unlogged_feeding' && entry.dog_id === dogId ? [entry.time] : []
  )
  return missed.sort()[0] ?? null
}

export function HistoryDays({ days, dogs, archivedDogs = [], showDogName }: HistoryDaysProps) {
  const [form, setForm] = useState<ActiveForm | null>(null)

  const close = () => setForm(null)
  const handleOpenChange = (open: boolean) => {
    if (!open) close()
  }

  function openChoice(choice: AddChoice, day: HistoryDay) {
    const when = defaultTimeOn(day.date)
    const { dog } = choice

    if (choice.kind === 'supplement') {
      setForm({
        kind: 'supplement',
        dogId: dog.id,
        dogName: dog.name,
        assignment: choice.assignment,
        when,
      })
      return
    }

    if (choice.kind === 'note') {
      setForm({ kind: 'note', dogId: dog.id, dogName: dog.name, when })
      return
    }

    setForm({
      kind: 'feeding',
      dogId: dog.id,
      backfill: {
        dogName: dog.name,
        when,
        mealTime: firstMissedMeal(day, dog.id),
        mealTimes: mealTimesFor(day, dog.id),
      },
    })
  }

  return (
    <>
      {days.map(day => (
        <DayGroup
          key={day.date}
          date={day.date}
          entries={day.entries}
          showDogName={showDogName}
          onAdd={() => setForm({ kind: 'add', day })}
          onFill={entry => {
            const when = entry.scheduled_at
              ? isoToLocal(entry.scheduled_at)
              : defaultTimeOn(day.date)

            if (entry.type === 'unlogged_feeding') {
              setForm({
                kind: 'feeding',
                dogId: entry.dog_id,
                backfill: {
                  dogName: entry.dog_name,
                  when,
                  mealTime: entry.time,
                  mealTimes: mealTimesFor(day, entry.dog_id),
                },
              })
              return
            }

            setForm({
              kind: 'supplement',
              dogId: entry.dog_id,
              dogName: entry.dog_name,
              assignment: {
                id: entry.dog_supplement_id,
                supplement_name: entry.supplement_name,
                dose: entry.dose,
                unit: entry.unit,
              },
              when,
            })
          }}
          onEdit={entry =>
            setForm(
              entry.type === 'health_note'
                ? { kind: 'note', dogId: entry.dog_id, dogName: entry.dog_name, note: entry }
                : {
                    kind: 'edit',
                    dogName: entry.dog_name,
                    entry,
                    mealTimes: mealTimesFor(day, entry.dog_id),
                  }
            )
          }
        />
      ))}

      {form?.kind === 'add' && (
        <AddEntrySheet
          date={form.day.date}
          dogs={dogs}
          onClose={close}
          onPick={choice => openChoice(choice, form.day)}
        />
      )}
      {form?.kind === 'edit' && (
        <LogEditSheet
          open
          onOpenChange={handleOpenChange}
          entry={form.entry}
          dogId={form.entry.dog_id}
          dogName={form.dogName}
          feedTimes={form.mealTimes}
        />
      )}
      {form?.kind === 'feeding' && (
        <FeedSheet
          open
          onOpenChange={handleOpenChange}
          dogId={form.dogId}
          plans={[...dogs, ...archivedDogs].find(d => d.id === form.dogId)?.feeding_plans}
          backfill={form.backfill}
        />
      )}
      {form?.kind === 'supplement' && (
        <SupplementSheet
          open
          onOpenChange={handleOpenChange}
          dogId={form.dogId}
          dogName={form.dogName}
          assignment={form.assignment}
          initialWhen={form.when}
        />
      )}
      {form?.kind === 'note' && (
        <HealthNoteSheet
          open
          onOpenChange={handleOpenChange}
          dogId={form.dogId}
          dogName={form.dogName}
          note={form.note}
          initialWhen={form.when}
        />
      )}
    </>
  )
}
