<?php

declare(strict_types=1);

namespace App\Services;

use App\Http\Resources\FeedingLogResource;
use App\Http\Resources\HealthNoteResource;
use App\Http\Resources\SupplementLogResource;
use App\Models\Dog;
use App\Models\FeedingLog;
use App\Models\HealthNote;
use App\Models\SupplementLog;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use Illuminate\Support\Collection;

/**
 * Builds the day-by-day record of what was logged and what was expected but
 * never logged.
 */
final class HistoryService
{
    /**
     * @param DaySchedule $schedule
     */
    public function __construct(private readonly DaySchedule $schedule) {}

    /**
     * @param EloquentCollection<int, Dog> $dogs
     * @param CarbonInterface              $from First day.
     * @param CarbonInterface              $to   Last day.
     *
     * @return list<array<string, mixed>> Newest day first.
     */
    public function forDogs(EloquentCollection $dogs, CarbonInterface $from, CarbonInterface $to): array
    {
        $withRemoved = fn (Relation $relation) => $relation->withoutGlobalScope(SoftDeletingScope::class);

        // Past days are judged against rows that have since been removed.
        $dogs->load([
            'trackingPauses',
            'feedTimeSlots'            => $withRemoved,
            'dogSupplements'           => $withRemoved,
            'dogSupplements.timeSlots' => $withRemoved,
            'dogSupplements.schedules',
            'dogSupplements.supplement',
        ]);

        $feedings = $this->byDogAndDay(FeedingLog::query()->with(['food', 'feedTimeSlot']), 'fed_at', $dogs, $from, $to);
        $doses    = $this->byDogAndDay(SupplementLog::query()->with('dogSupplement.supplement'), 'given_at', $dogs, $from, $to);
        $notes    = $this->byDogAndDay(HealthNote::query(), 'occurred_at', $dogs, $from, $to);

        $days = [];

        for ($day = $to->copy()->startOfDay(); $day->gte($from); $day = $day->copy()->subDay()) {
            $mealTimes = [];
            $rows      = [];

            foreach ($dogs as $dog) {
                $key      = $this->key($dog->id, $day);
                $mealLogs = $feedings->get($key, collect());
                $meals    = $this->schedule->meals($dog, $dog->feedTimeSlots, $mealLogs, $day);

                if ($meals !== []) {
                    $mealTimes[] = ['dog_id' => $dog->id, 'times' => array_column($meals, 'time')];
                }

                array_push(
                    $rows,
                    ...$this->feedingRows($dog, $mealLogs, $meals),
                    ...$this->supplementRows($dog, $doses->get($key, collect()), $day),
                    ...$this->noteRows($dog, $notes->get($key, collect())),
                );
            }

            // Rows with no time sort after the rest of the day.
            usort($rows, fn (array $a, array $b): int => ($b['at']?->getTimestamp() ?? 0) <=> ($a['at']?->getTimestamp() ?? 0));

            $days[] = [
                'date'       => $day->toDateString(),
                'meal_times' => $mealTimes,
                'entries'    => array_column($rows, 'entry'),
            ];
        }

        return $days;
    }

    /**
     * @param Dog                                                            $dog
     * @param Collection<int, FeedingLog>                                    $logs
     * @param list<array{time: string, at: CarbonInterface, status: string}> $meals
     *
     * @return list<array{at: CarbonInterface|null, entry: array<string, mixed>}>
     */
    private function feedingRows(Dog $dog, Collection $logs, array $meals): array
    {
        $rows = $logs->map(fn (FeedingLog $log): array => $this->row(
            $dog,
            'feeding',
            $log->fed_at,
            (new FeedingLogResource($log))->resolve(),
        ))->values()->all();

        foreach ($meals as $meal) {
            if ($meal['status'] === 'overdue') {
                $rows[] = $this->row($dog, 'unlogged_feeding', $meal['at'], [
                    'time'         => $meal['time'],
                    'scheduled_at' => $meal['at']->toIso8601String(),
                ]);
            }
        }

        return $rows;
    }

    /**
     * @param Dog                            $dog
     * @param Collection<int, SupplementLog> $logs
     * @param CarbonInterface                $day
     *
     * @return list<array{at: CarbonInterface|null, entry: array<string, mixed>}>
     */
    private function supplementRows(Dog $dog, Collection $logs, CarbonInterface $day): array
    {
        $rows = $logs->map(fn (SupplementLog $log): array => $this->row(
            $dog,
            'supplement',
            $log->given_at,
            (new SupplementLogResource($log))->resolve(),
        ))->values()->all();

        foreach ($this->schedule->supplements($dog, $dog->dogSupplements, $logs, $day) as $dose) {
            if ($dose['status'] === 'overdue') {
                $rows[] = $this->row($dog, 'unlogged_supplement', $dose['at'], [
                    'dog_supplement_id' => $dose['assignment']->id,
                    'supplement_name'   => $dose['assignment']->supplement?->name,
                    'dose'              => $dose['assignment']->dose,
                    'unit'              => $dose['assignment']->unit,
                    'time'              => $dose['time'],
                    'scheduled_at'      => $dose['at']?->toIso8601String(),
                ]);
            }
        }

        return $rows;
    }

    /**
     * @param Dog                         $dog
     * @param Collection<int, HealthNote> $notes
     *
     * @return list<array{at: CarbonInterface|null, entry: array<string, mixed>}>
     */
    private function noteRows(Dog $dog, Collection $notes): array
    {
        return $notes->map(fn (HealthNote $note): array => $this->row(
            $dog,
            'health_note',
            $note->occurred_at,
            (new HealthNoteResource($note))->resolve(),
        ))->values()->all();
    }

    /**
     * @param Dog                  $dog
     * @param string               $type
     * @param CarbonInterface|null $at     When the entry sorts within its day.
     * @param array<string, mixed> $fields
     *
     * @return array{at: CarbonInterface|null, entry: array<string, mixed>}
     */
    private function row(Dog $dog, string $type, ?CarbonInterface $at, array $fields): array
    {
        return [
            'at'    => $at,
            'entry' => ['type' => $type, 'dog_id' => $dog->id, 'dog_name' => $dog->name] + $fields,
        ];
    }

    /**
     * @template TLog of Model
     *
     * @param Builder<TLog>                $query
     * @param string                       $column Timestamp column.
     * @param EloquentCollection<int, Dog> $dogs
     * @param CarbonInterface              $from
     * @param CarbonInterface              $to
     *
     * @return Collection<string, Collection<int, TLog>>
     */
    private function byDogAndDay(Builder $query, string $column, EloquentCollection $dogs, CarbonInterface $from, CarbonInterface $to): Collection
    {
        return $query
            ->whereIn('dog_id', $dogs->modelKeys())
            ->whereBetween($column, [$from->copy()->startOfDay(), $to->copy()->endOfDay()])
            ->orderBy($column)
            ->get()
            ->toBase()
            ->groupBy(fn (Model $log): string => $this->key((int) $log->getAttribute('dog_id'), $log->getAttribute($column)));
    }

    /**
     * @param integer         $dogId
     * @param CarbonInterface $at
     *
     * @return string
     */
    private function key(int $dogId, CarbonInterface $at): string
    {
        return "{$dogId}|{$at->toDateString()}";
    }
}
