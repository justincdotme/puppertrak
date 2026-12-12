export type WeightUnit = 'lb' | 'kg'
export type Sex = 'male' | 'female'

export interface Dog {
  id: number
  name: string
  breed: string | null
  date_of_birth: string | null
  age_years: number | null
  age: number | null
  sex: Sex | null
  is_neutered_or_spayed: boolean
  weight: string | null
  weight_unit: WeightUnit
  color_markings: string | null
  microchip_number: string | null
  rabies_vaccine_date: string | null
  da2pp_vaccine_date: string | null
  other_vaccines: string | null
  allergies: string | null
  medical_conditions: string | null
  current_medications: string | null
  primary_vet_name: string | null
  primary_vet_phone: string | null
  primary_vet_address: string | null
  emergency_vet_name: string | null
  emergency_vet_phone: string | null
  emergency_vet_address: string | null
  owner_name: string | null
  owner_phone: string | null
  notes: string | null
  feed_times: string[] | null
  feeding_instructions: string | null
  archived_at: string | null
  hidden_at: string | null
  // Present when the controller eager-loads the relations (index and show
  // endpoints both do); optional here for payloads that don't.
  feeding_plans?: FeedingPlan[]
  dog_supplements?: DogSupplement[]
}

export interface Food {
  id: number
  name: string
  bag_description: string | null
  notes: string | null
}

export interface FeedingPlan {
  id: number
  dog_id: number
  food_id: number
  food_name: string | null
  amount: string
  unit: string
  notes: string | null
}

export interface FeedingLog {
  id: number
  dog_id: number
  food_id: number | null
  food_name: string | null
  amount: string
  unit: string
  fed_at: string
  feed_time: string | null
  was_skipped: boolean
  skip_reason: string | null
  notes: string | null
}

export interface Supplement {
  id: number
  name: string
  default_unit: string | null
  notes: string | null
}

export type SupplementFrequency = 'as_needed' | 'daily' | 'interval'

export interface DogSupplement {
  id: number
  dog_id: number
  supplement_id: number
  supplement_name: string | null
  default_unit: string | null
  dose: string
  unit: string
  frequency: SupplementFrequency
  interval_days: number | null
  start_date: string | null
  times: string[] | null
  notes: string | null
}

export interface SupplementLog {
  id: number
  dog_id: number
  dog_supplement_id: number | null
  supplement_name: string | null
  amount_given: string
  unit: string
  given_at: string
  was_skipped: boolean
  skip_reason: string | null
  notes: string | null
}

export interface HealthNote {
  id: number
  dog_id: number
  occurred_at: string
  title: string | null
  body: string
}

export type LogEntry = ({ type: 'feeding' } & FeedingLog) | ({ type: 'supplement' } & SupplementLog)

export interface UnloggedFeeding {
  type: 'unlogged_feeding'
  dog_id: number
  time: string
  scheduled_at: string
}

export interface UnloggedSupplement {
  type: 'unlogged_supplement'
  dog_id: number
  dog_supplement_id: number
  supplement_name: string | null
  dose: string
  unit: string
  time: string | null
  scheduled_at: string | null
}

export type HistoryEntry = { dog_name: string } & (
  LogEntry | ({ type: 'health_note' } & HealthNote) | UnloggedFeeding | UnloggedSupplement
)

export interface HistoryDay {
  date: string
  meal_times: { dog_id: number; times: string[] }[]
  entries: HistoryEntry[]
}

export interface DogTodaySummary {
  id: number
  name: string
  breed: string | null
  weight: string | null
  weight_unit: WeightUnit
  feeding_instructions: string | null
  archived_at: string | null
  hidden_at: string | null
}

export type FeedingScheduleStatus = 'fed' | 'skipped' | 'overdue' | 'upcoming' | 'untracked' | 'due'

export interface FeedingLogEntry {
  log_id: number
  logged_at: string | null
  amount: string | null
  unit: string | null
  food_name: string | null
  skip_reason: string | null
  was_skipped: boolean
  notes: string | null
}

export interface FeedingScheduleEntry {
  time: string
  status: FeedingScheduleStatus
  logs: FeedingLogEntry[]
}

export interface FeedingExtraEntry {
  log_id: number
  food_name: string | null
  amount: string
  unit: string
  status: 'fed' | 'skipped'
  logged_at: string | null
}

export interface SupplementScheduleEntry {
  dog_supplement_id: number
  supplement_name: string | null
  dose: string
  unit: string
  time: string | null
  status: FeedingScheduleStatus
  log_id: number | null
  logged_at: string | null
  skip_reason: string | null
}

export interface AsNeededSupplementLog {
  log_id: number
  amount: string
  unit: string
  logged_at: string | null
}

export interface AsNeededSupplement {
  dog_supplement_id: number
  supplement_name: string | null
  dose: string
  unit: string
  logs_today: AsNeededSupplementLog[]
}

export interface DogToday {
  dog: DogTodaySummary
  feedings: {
    schedule: FeedingScheduleEntry[]
    extras: FeedingExtraEntry[]
  }
  supplements: {
    expected: number
    handled: number
    overdue: number
    schedule: SupplementScheduleEntry[]
    as_needed: AsNeededSupplement[]
  }
  alerts: {
    feeding_missed: boolean
    supplements_overdue: boolean
  }
  health_notes_last_24h: number
}
