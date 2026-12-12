import { useState } from 'react'
import {
  Sheet,
  SheetContent,
  SheetDescription,
  SheetHeader,
  SheetTitle,
} from '@/components/ui/sheet'
import { Button } from '@/components/ui/button'
import { Label } from '@/components/ui/label'
import {
  Select,
  SelectContent,
  SelectItem,
  SelectTrigger,
  SelectValue,
} from '@/components/ui/select'
import { formatDayHeading } from '@/lib/format'
import type { Dog, DogSupplement } from '@/api/types'

export type AddChoice = { dog: Dog } & (
  { kind: 'feeding' } | { kind: 'note' } | { kind: 'supplement'; assignment: DogSupplement }
)

interface AddEntrySheetProps {
  date: string
  dogs: Dog[]
  onClose: () => void
  onPick: (choice: AddChoice) => void
}

export function AddEntrySheet({ date, dogs, onClose, onPick }: AddEntrySheetProps) {
  const [dogId, setDogId] = useState(dogs.length === 1 ? String(dogs[0]?.id) : '')
  const [choosingSupplement, setChoosingSupplement] = useState(false)

  const dog = dogs.find(d => String(d.id) === dogId)
  const assignments = dog?.dog_supplements ?? []

  return (
    <Sheet open onOpenChange={open => !open && onClose()}>
      <SheetContent side="bottom" className="grid gap-4">
        <SheetHeader>
          <SheetTitle>Add an entry</SheetTitle>
          <SheetDescription>{formatDayHeading(date)}</SheetDescription>
        </SheetHeader>

        {dogs.length > 1 && (
          <div className="grid gap-2">
            <Label htmlFor="add-entry-dog">Dog</Label>
            <Select
              value={dogId}
              onValueChange={value => {
                setDogId(value)
                setChoosingSupplement(false)
              }}
            >
              <SelectTrigger id="add-entry-dog">
                <SelectValue placeholder="Pick a dog" />
              </SelectTrigger>
              <SelectContent>
                {dogs.map(d => (
                  <SelectItem key={d.id} value={String(d.id)}>
                    {d.name}
                  </SelectItem>
                ))}
              </SelectContent>
            </Select>
          </div>
        )}

        {dog && !choosingSupplement && (
          <div className="grid gap-2">
            <Button variant="outline" size="xl" onClick={() => onPick({ kind: 'feeding', dog })}>
              Feeding
            </Button>
            <Button variant="outline" size="xl" onClick={() => setChoosingSupplement(true)}>
              Supplement
            </Button>
            <Button variant="outline" size="xl" onClick={() => onPick({ kind: 'note', dog })}>
              Illness/injury
            </Button>
          </div>
        )}

        {dog && choosingSupplement && (
          <div className="grid gap-2">
            {assignments.map(assignment => (
              <Button
                key={assignment.id}
                variant="outline"
                size="xl"
                onClick={() => onPick({ kind: 'supplement', dog, assignment })}
              >
                {assignment.supplement_name ?? 'Supplement'}
              </Button>
            ))}
            {assignments.length === 0 && (
              <p className="text-sm text-muted-foreground">{dog.name} has no supplements.</p>
            )}
          </div>
        )}
      </SheetContent>
    </Sheet>
  )
}
