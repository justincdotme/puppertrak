<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Dog;
use App\Models\DogSupplement;
use App\Models\FeedingLog;
use App\Models\SupplementLog;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use Illuminate\Support\Collection;

final class TodayService
{
    /**
     * @param DaySchedule $schedule
     */
    public function __construct(private readonly DaySchedule $schedule) {}

    /**
     * @param Dog $dog
     *
     * @return array<string, mixed>
     */
    public function forDog(Dog $dog): array
    {
        $today       = now()->startOfDay();
        $feedingLogs = $dog->feedingLogs()
            ->with(['food', 'feedTimeSlot'])
            ->whereBetween('fed_at', [$today, now()->endOfDay()])
            ->orderBy('fed_at')
            ->get();

        $meals       = $this->schedule->meals($dog, $dog->feedTimeSlots, $feedingLogs, $today);
        $supplements = $this->supplementData($dog, $today);

        $healthNoteCount = $dog->healthNotes()
            ->where('occurred_at', '>=', now()->subHours((int) config('puppertrak.health_note_recent_hours')))
            ->count();

        return [
            'dog' => [
                'id'                   => $dog->id,
                'name'                 => $dog->name,
                'breed'                => $dog->breed,
                'weight'               => $dog->weight,
                'weight_unit'          => $dog->weight_unit,
                'feeding_instructions' => $dog->feeding_instructions,
                'archived_at'          => $this->formatTimestamp($dog->archived_at),
                'hidden_at'            => $this->formatTimestamp($dog->hidden_at),
            ],
            'feedings' => [
                'schedule' => array_map($this->mealEntry(...), $meals),
                'extras'   => $this->extraFeedings(array_column($meals, 'time'), $feedingLogs),
            ],
            'supplements' => $supplements,
            'alerts'      => [
                'feeding_missed'      => in_array('overdue', array_column($meals, 'status'), true),
                'supplements_overdue' => $supplements['overdue'] > 0,
            ],
            'health_notes_last_24h' => $healthNoteCount,
        ];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function forAllDogs(): array
    {
        $dogs = Dog::active()->visible()
            ->with([
                'feedingPlans.food',
                'dogSupplements.supplement',
                'dogSupplements.timeSlots' => fn (Relation $relation) => $relation->withoutGlobalScope(SoftDeletingScope::class),
                'dogSupplements.schedules',
                'feedTimeSlots',
                'trackingPauses',
                'weights',
            ])
            ->get();

        return $dogs->map(fn (Dog $dog): array => $this->forDog($dog))->values()->all();
    }

    /**
     * @param array{time: string, at: CarbonInterface, status: string, logs: Collection<int, FeedingLog>} $meal
     *
     * @return array<string, mixed>
     */
    private function mealEntry(array $meal): array
    {
        return [
            'time'   => $meal['time'],
            'status' => $meal['status'],
            'logs'   => $meal['logs']->map(fn (FeedingLog $log): array => [
                'log_id'      => $log->id,
                'logged_at'   => $this->formatTimestamp($log->fed_at),
                'amount'      => $log->amount,
                'unit'        => $log->unit,
                'food_name'   => $log->food?->name,
                'skip_reason' => $log->skip_reason,
                'was_skipped' => $log->was_skipped,
                'notes'       => $log->notes,
            ])->all(),
        ];
    }

    /**
     * Logs with no meal time, or one no longer on the dog's schedule, are
     * extras.
     *
     * @param list<string>                $times Times on today's schedule.
     * @param Collection<int, FeedingLog> $logs
     *
     * @return list<array<string, mixed>>
     */
    private function extraFeedings(array $times, Collection $logs): array
    {
        return $logs
            ->reject(fn (FeedingLog $log): bool => in_array($log->feed_time, $times, true))
            ->map(fn (FeedingLog $log): array => [
                'log_id'    => $log->id,
                'food_name' => $log->food?->name,
                'amount'    => $log->amount,
                'unit'      => $log->unit,
                'status'    => ($log->was_skipped || (float) $log->amount === 0.0) ? 'skipped' : 'fed',
                'logged_at' => $this->formatTimestamp($log->fed_at),
            ])
            ->values()
            ->all();
    }

    /**
     * @param Dog             $dog
     * @param CarbonInterface $today
     *
     * @return array<string, mixed>
     */
    private function supplementData(Dog $dog, CarbonInterface $today): array
    {
        $logs = $dog->supplementLogs()
            ->whereBetween('given_at', [$today, now()->endOfDay()])
            ->orderBy('given_at')
            ->get();

        $entries  = $this->schedule->supplements($dog, $dog->dogSupplements, $logs, $today);
        $expected = array_filter($entries, fn (array $entry): bool => $entry['expected']);

        return [
            'expected' => count($expected),
            'handled'  => count(array_filter(
                $expected,
                fn (array $entry): bool => in_array($entry['status'], ['fed', 'skipped'], true),
            )),
            'overdue'   => count(array_filter($entries, fn (array $entry): bool => $entry['status'] === 'overdue')),
            'schedule'  => array_map($this->supplementEntry(...), $entries),
            'as_needed' => $dog->dogSupplements
                ->filter(fn (DogSupplement $assignment): bool => $assignment->isAsNeeded())
                ->map(fn (DogSupplement $assignment): array => $this->asNeededEntry($assignment, $logs))
                ->values()
                ->all(),
        ];
    }

    /**
     * @param array{assignment: DogSupplement, time: string|null, at: CarbonInterface|null, status: string, log: SupplementLog|null, expected: bool} $entry
     *
     * @return array<string, mixed>
     */
    private function supplementEntry(array $entry): array
    {
        $assignment = $entry['assignment'];
        $log        = $entry['log'];

        return [
            'dog_supplement_id' => $assignment->id,
            'supplement_name'   => $assignment->supplement?->name,
            'dose'              => $assignment->dose,
            'unit'              => $assignment->unit,
            'time'              => $entry['time'],
            'status'            => $entry['status'],
            'log_id'            => $log?->id,
            'logged_at'         => $this->formatTimestamp($log?->given_at),
            'skip_reason'       => $log?->skip_reason,
        ];
    }

    /**
     * @param DogSupplement                  $assignment
     * @param Collection<int, SupplementLog> $logs       Today's doses for the dog.
     *
     * @return array<string, mixed>
     */
    private function asNeededEntry(DogSupplement $assignment, Collection $logs): array
    {
        return [
            'dog_supplement_id' => $assignment->id,
            'supplement_name'   => $assignment->supplement?->name,
            'dose'              => $assignment->dose,
            'unit'              => $assignment->unit,
            'logs_today'        => $logs
                ->where('dog_supplement_id', $assignment->id)
                ->map(fn (SupplementLog $log): array => [
                    'log_id'    => $log->id,
                    'amount'    => $log->amount_given,
                    'unit'      => $log->unit,
                    'logged_at' => $this->formatTimestamp($log->given_at),
                ])
                ->values()
                ->all(),
        ];
    }

    /**
     * Larastan infers datetime-cast attributes as string; this helper
     * accepts the mixed value and formats it safely.
     *
     * @param mixed $value A Carbon instance or null from a datetime cast.
     *
     * @return string|null
     */
    private function formatTimestamp(mixed $value): ?string
    {
        return $value instanceof CarbonInterface ? $value->toIso8601String() : null;
    }
}
