import { useState } from 'react'
import { Link, Navigate, useNavigate, useParams } from 'react-router-dom'
import { History, Pencil, Plus, Stethoscope } from 'lucide-react'
import { AppHeader, Screen } from '@/components/app/app-header'
import { ScheduleRow } from '@/components/app/schedule-row'
import { VetContactCard } from '@/components/app/vet-contact-card'
import { AssignmentSheet } from '@/components/forms/assignment-sheet'
import { FeedSheet } from '@/components/forms/feed-sheet'
import { HealthNoteSheet } from '@/components/forms/health-note-sheet'
import { SupplementSheet } from '@/components/forms/supplement-sheet'
import { Button } from '@/components/ui/button'
import { Card } from '@/components/ui/card'
import { Separator } from '@/components/ui/separator'
import { useDog } from '@/hooks/use-dogs'
import { useDogToday } from '@/hooks/use-dashboard'
import { useHealthNotes, useDeleteHealthNote } from '@/hooks/use-health-notes'
import { useNotification } from '@/components/app/use-notification'
import { formatDate, formatStamp, formatSupplementSchedule } from '@/lib/format'
import type {
  DogSupplement,
  FeedingLogEntry,
  FeedingScheduleEntry,
  HealthNote,
  SupplementScheduleEntry,
} from '@/api/types'

function SectionTitle({
  children,
  action,
}: {
  children: React.ReactNode
  action?: React.ReactNode
}) {
  return (
    <div className="flex items-baseline justify-between gap-3">
      <h2 className="text-[10px] font-bold uppercase tracking-[0.1em] text-muted-foreground">
        {children}
      </h2>
      {action}
    </div>
  )
}

function EditAssignmentButton({
  assignment,
  onEdit,
}: {
  assignment: DogSupplement
  onEdit: (assignment: DogSupplement) => void
}) {
  return (
    <Button
      variant="ghost"
      size="icon"
      className="size-8 flex-none"
      aria-label={`Edit ${assignment.supplement_name ?? 'supplement'}`}
      onClick={e => {
        // Scheduled rows open the give sheet on click; editing must not.
        e.stopPropagation()
        onEdit(assignment)
      }}
    >
      <Pencil className="size-3.5" />
    </Button>
  )
}

export function DogPage() {
  const { id: rawId } = useParams<{ id: string }>()
  const dogId = Number(rawId) || 0
  const navigate = useNavigate()
  const { data: dog, isLoading: dogLoading } = useDog(dogId)
  const { data: today } = useDogToday(dogId)
  const { data: healthNotes } = useHealthNotes(dogId)
  const deleteNote = useDeleteHealthNote(dogId)
  const { notify } = useNotification()

  const [feedOpen, setFeedOpen] = useState(false)
  const [feedEntry, setFeedEntry] = useState<FeedingScheduleEntry | undefined>(undefined)
  const [feedLogEntry, setFeedLogEntry] = useState<FeedingLogEntry | undefined>(undefined)
  const [noteOpen, setNoteOpen] = useState(false)
  const [editingNote, setEditingNote] = useState<HealthNote | undefined>(undefined)
  const [assignOpen, setAssignOpen] = useState(false)
  const [editingAssignment, setEditingAssignment] = useState<DogSupplement | undefined>(undefined)
  const [suppOpen, setSuppOpen] = useState(false)
  const [suppAssignment, setSuppAssignment] = useState<DogSupplement | undefined>(undefined)

  if (dogLoading) return null
  if (!dog) return <Navigate to="/" replace />

  const openFeedForSlot = (entry: FeedingScheduleEntry) => {
    setFeedEntry(entry)
    setFeedLogEntry(undefined)
    setFeedOpen(true)
  }

  const openFeedForLog = (entry: FeedingScheduleEntry, logId: number) => {
    setFeedEntry(entry)
    setFeedLogEntry(entry.logs.find(l => l.log_id === logId))
    setFeedOpen(true)
  }

  const openSuppForSchedule = (entry: SupplementScheduleEntry) => {
    const assignment = dog.dog_supplements?.find(a => a.id === entry.dog_supplement_id)
    setSuppAssignment(assignment)
    setSuppOpen(true)
  }

  const openAssignmentEdit = (assignment: DogSupplement) => {
    setEditingAssignment(assignment)
    setAssignOpen(true)
  }

  const handleDeleteNote = (note: HealthNote) => {
    if (!window.confirm('Delete this health note?')) return
    deleteNote.mutate(note.id, {
      onError: () => notify('Failed to delete health note.'),
    })
  }

  const firstPlan = dog.feeding_plans?.[0]

  return (
    <div className="flex flex-1 flex-col">
      <AppHeader
        title={dog.name}
        subtitle={
          [dog.weight ? `${dog.weight} ${dog.weight_unit}` : null, dog.breed]
            .filter(Boolean)
            .join(' · ') || undefined
        }
        backTo="/"
        backLabel="Dogs"
        action={
          <Button variant="outline" size="lg" className="flex-none whitespace-nowrap" asChild>
            <Link to={'/dogs/' + dog.id + '/edit'} className="no-underline">
              Edit dog
            </Link>
          </Button>
        }
      />

      <Screen className="pb-6">
        <div className="grid grid-cols-2 gap-2">
          <Card className="p-3">
            <p className="text-[10px] font-bold uppercase tracking-[0.08em] text-muted-foreground">
              Rabies
            </p>
            <p className="font-mono text-base">
              {dog.rabies_vaccine_date ? formatDate(dog.rabies_vaccine_date) : '—'}
            </p>
          </Card>
          <Card className="p-3">
            <p className="text-[10px] font-bold uppercase tracking-[0.08em] text-muted-foreground">
              DA2PP
            </p>
            <p className="font-mono text-base">
              {dog.da2pp_vaccine_date ? formatDate(dog.da2pp_vaccine_date) : '—'}
            </p>
          </Card>
        </div>

        <section className="grid gap-2">
          <SectionTitle>Vet contacts</SectionTitle>
          <div className="grid gap-2 sm:grid-cols-3">
            <VetContactCard
              label="Primary vet"
              name={dog.primary_vet_name}
              phone={dog.primary_vet_phone}
              address={dog.primary_vet_address}
            />
            <VetContactCard
              label="Emergency vet"
              name={dog.emergency_vet_name}
              phone={dog.emergency_vet_phone}
              address={dog.emergency_vet_address}
            />
            <VetContactCard
              label="Owner"
              name={dog.owner_name}
              phone={dog.owner_phone}
              address={null}
            />
          </div>
        </section>

        {today && (
          <section className="grid gap-2">
            <SectionTitle>Today&rsquo;s feedings</SectionTitle>
            {dog.feeding_instructions && (
              <p className="text-sm text-muted-foreground">{dog.feeding_instructions}</p>
            )}
            {today.feedings.schedule.map(entry => {
              const foodLabel = firstPlan?.food_name ?? 'Food not set'
              const amountLabel = firstPlan ? `${firstPlan.amount} ${firstPlan.unit}` : ''

              let sublabel = 'Upcoming'
              if (entry.status === 'overdue') sublabel = 'Overdue'

              const portions = entry.logs.map(log => ({
                logId: log.log_id,
                amount: log.amount,
                unit: log.unit,
                foodName: log.food_name,
                loggedAt: log.logged_at,
                wasSkipped: log.was_skipped,
                skipReason: log.skip_reason,
              }))

              return (
                <ScheduleRow
                  key={entry.time}
                  time={entry.time}
                  status={entry.status}
                  kind="meal"
                  label={`${entry.time} — ${amountLabel} ${foodLabel}`}
                  sublabel={sublabel}
                  loggedAt={null}
                  onClick={() => openFeedForSlot(entry)}
                  portions={portions}
                  onPortionClick={logId => openFeedForLog(entry, logId)}
                />
              )
            })}

            {today.feedings.extras.length > 0 && (
              <div className="grid gap-2 pl-10">
                <p className="text-xs font-medium uppercase tracking-wider text-muted-foreground">
                  Extras
                </p>
                {today.feedings.extras.map(extra => (
                  <Card key={extra.log_id} className="p-3 text-sm">
                    {extra.amount} {extra.unit} {extra.food_name ?? ''}{' '}
                    <span className="text-muted-foreground">
                      {extra.logged_at ? `at ${extra.logged_at}` : ''}
                    </span>
                  </Card>
                ))}
              </div>
            )}
          </section>
        )}

        {today && (
          <section className="grid gap-2">
            <SectionTitle
              action={
                <Button
                  variant="link"
                  className="h-8 px-0 whitespace-nowrap"
                  onClick={() => {
                    setSuppAssignment(undefined)
                    setEditingAssignment(undefined)
                    setAssignOpen(true)
                  }}
                >
                  <Plus />
                  Assign
                </Button>
              }
            >
              Supplements
            </SectionTitle>

            {(dog.dog_supplements ?? []).length === 0 && (
              <p className="rounded-md border border-dashed p-4 text-sm text-muted-foreground">
                Nothing assigned.
              </p>
            )}

            {today.supplements.schedule.map(entry => {
              const assignment = dog.dog_supplements?.find(a => a.id === entry.dog_supplement_id)

              let sublabel = 'Upcoming'
              if (entry.status === 'fed') sublabel = 'Given'
              else if (entry.status === 'skipped') sublabel = entry.skip_reason ?? 'Skipped'
              else if (entry.status === 'overdue') sublabel = 'Overdue'
              else if (entry.status === 'due' || entry.status === 'untracked') {
                sublabel = assignment
                  ? formatSupplementSchedule(
                      assignment.frequency,
                      assignment.times,
                      assignment.interval_days
                    )
                  : 'Due today'
              }

              const timePrefix = entry.time ? `${entry.time} — ` : ''
              const doseLabel = `${entry.dose} ${entry.unit} ${entry.supplement_name ?? ''}`

              return (
                <ScheduleRow
                  key={`${entry.dog_supplement_id}-${entry.time ?? entry.log_id ?? 'untimed'}`}
                  time={entry.time}
                  status={entry.status}
                  kind="dose"
                  label={`${timePrefix}${doseLabel}`}
                  sublabel={sublabel}
                  loggedAt={entry.logged_at}
                  onClick={() => openSuppForSchedule(entry)}
                  action={
                    assignment && (
                      <EditAssignmentButton assignment={assignment} onEdit={openAssignmentEdit} />
                    )
                  }
                />
              )
            })}

            {today.supplements.as_needed.map(asNeeded => {
              const assignment = dog.dog_supplements?.find(a => a.id === asNeeded.dog_supplement_id)
              return (
                <Card key={asNeeded.dog_supplement_id} className="flex items-center gap-3 p-4">
                  <span className="min-w-0 flex-1">
                    <span className="block font-semibold">
                      {asNeeded.supplement_name ?? 'Supplement'}
                    </span>
                    <span className="block font-mono text-sm">
                      {asNeeded.dose} {asNeeded.unit}
                    </span>
                    <span className="block text-xs text-muted-foreground">As needed</span>
                  </span>
                  {assignment && (
                    <EditAssignmentButton assignment={assignment} onEdit={openAssignmentEdit} />
                  )}
                  <Button
                    variant="outline"
                    onClick={() => {
                      setSuppAssignment(assignment)
                      setSuppOpen(true)
                    }}
                  >
                    Give
                  </Button>
                </Card>
              )
            })}

            {(dog.dog_supplements ?? [])
              .filter(
                a =>
                  !today.supplements.schedule.some(e => e.dog_supplement_id === a.id) &&
                  !today.supplements.as_needed.some(e => e.dog_supplement_id === a.id)
              )
              .map(assignment => (
                <Card key={assignment.id} className="flex items-center gap-3 p-4">
                  <span className="min-w-0 flex-1">
                    <span className="block font-semibold">
                      {assignment.supplement_name ?? 'Supplement'}
                    </span>
                    <span className="block font-mono text-sm">
                      {assignment.dose} {assignment.unit}
                    </span>
                    <span className="block text-xs text-muted-foreground">
                      {formatSupplementSchedule(
                        assignment.frequency,
                        assignment.times,
                        assignment.interval_days
                      )}
                      {' · Not due today'}
                    </span>
                  </span>
                  <EditAssignmentButton assignment={assignment} onEdit={openAssignmentEdit} />
                  <Button
                    variant="outline"
                    onClick={() => {
                      setSuppAssignment(assignment)
                      setSuppOpen(true)
                    }}
                  >
                    Give
                  </Button>
                </Card>
              ))}
          </section>
        )}

        <section className="grid gap-2">
          <SectionTitle>Health notes</SectionTitle>
          {!healthNotes || healthNotes.length === 0 ? (
            <p className="rounded-md border border-dashed p-4 text-sm text-muted-foreground">
              No illnesses or injuries logged.
            </p>
          ) : (
            healthNotes.map(note => (
              <Card key={note.id} className="grid gap-2 p-4">
                <div className="flex items-baseline justify-between gap-3">
                  <p className="font-semibold">{note.title || 'Health note'}</p>
                  <p className="flex-none font-mono text-xs whitespace-nowrap text-muted-foreground">
                    {formatStamp(note.occurred_at)}
                  </p>
                </div>
                <Separator />
                <p className="text-sm leading-relaxed text-pretty">{note.body}</p>
                <div className="flex gap-2">
                  <Button
                    variant="link"
                    className="h-7 px-0"
                    onClick={() => {
                      setEditingNote(note)
                      setNoteOpen(true)
                    }}
                  >
                    Edit
                  </Button>
                  <Button
                    variant="link"
                    className="h-7 px-0 text-destructive"
                    onClick={() => handleDeleteNote(note)}
                  >
                    Delete
                  </Button>
                </div>
              </Card>
            ))
          )}
        </section>
      </Screen>

      <div className="sticky bottom-20 z-20 border-t bg-background/95 backdrop-blur md:bottom-0">
        <div className="mx-auto flex w-full max-w-3xl flex-col gap-2 px-4 py-3 sm:flex-row-reverse sm:items-center">
          <Button
            size="xl"
            className="w-full text-lg sm:flex-1"
            onClick={() => {
              setFeedEntry(undefined)
              setFeedLogEntry(undefined)
              setFeedOpen(true)
            }}
          >
            Feed {dog.name}
          </Button>
          <div className="flex gap-2 sm:flex-1">
            <Button
              variant="outline"
              size="lg"
              className="min-h-12 flex-1 whitespace-nowrap"
              onClick={() => {
                setEditingNote(undefined)
                setNoteOpen(true)
              }}
            >
              <Stethoscope />
              Add illness/injury
            </Button>
            <Button
              variant="outline"
              size="lg"
              className="min-h-12 flex-none whitespace-nowrap"
              onClick={() => navigate('/dogs/' + dog.id + '/history')}
            >
              <History />
              History
            </Button>
          </div>
        </div>
      </div>

      <FeedSheet
        open={feedOpen}
        onOpenChange={setFeedOpen}
        dogId={dog.id}
        dogToday={today ?? undefined}
        plans={dog.feeding_plans}
        entry={feedEntry}
        logEntry={feedLogEntry}
      />
      <SupplementSheet
        open={suppOpen}
        onOpenChange={setSuppOpen}
        dogId={dog.id}
        assignment={suppAssignment}
      />
      <AssignmentSheet
        open={assignOpen}
        onOpenChange={setAssignOpen}
        dog={dog}
        assignment={editingAssignment}
      />
      <HealthNoteSheet
        open={noteOpen}
        onOpenChange={setNoteOpen}
        dogId={dog.id}
        note={editingNote}
      />
    </div>
  )
}
