<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Dog;
use App\Models\DogSupplement;
use App\Models\DogSupplementSchedule;
use App\Models\FeedingLog;
use App\Models\SupplementLog;
use App\Models\TimeSlot;
use Carbon\CarbonInterface;
use Carbon\CarbonInterval;
use Illuminate\Support\Collection;

/**
 * Decides what a dog's schedule expected on a given day and which logs filled
 * it. The dashboard and the history pages share it so they judge the same rows
 * alike. Callers choose the rows to judge: live rows for the dashboard, removed
 * rows too for history.
 */
class DaySchedule
{
    /**
     * @param iterable<TimeSlot> $slots
     * @param CarbonInterface    $day
     *
     * @return list<string> HH:MM times on the schedule at any point that day.
     */
    public function timesOn(iterable $slots, CarbonInterface $day): array
    {
        return array_keys($this->slotsOn($slots, $day));
    }

    /**
     * @param Dog                         $dog
     * @param iterable<TimeSlot>          $slots
     * @param Collection<int, FeedingLog> $logs  The day's feeding logs.
     * @param CarbonInterface             $day
     *
     * @return list<array{time: string, at: CarbonInterface, status: string, logs: Collection<int, FeedingLog>}>
     */
    public function meals(Dog $dog, iterable $slots, Collection $logs, CarbonInterface $day): array
    {
        $meals = [];

        foreach ($this->slotsOn($slots, $day) as $time => $slot) {
            $at       = $this->moment($day, $time);
            $slotLogs = $logs->filter(fn (FeedingLog $log): bool => $log->feed_time === $time)->values();

            $meals[] = [
                'time'   => $time,
                'at'     => $at,
                'status' => $slotLogs->isEmpty()
                    ? $this->unfilledStatus($at, $slot->wasLiveAt($at) && ! $dog->wasPausedAt($at))
                    : $this->mealStatus($slotLogs),
                'logs' => $slotLogs,
            ];
        }

        return $meals;
    }

    /**
     * As-needed versions never expect a dose, so they produce no entries.
     *
     * @param Dog                            $dog
     * @param iterable<DogSupplement>        $assignments
     * @param Collection<int, SupplementLog> $logs        The day's doses, ordered by given_at.
     * @param CarbonInterface                $day
     *
     * @return list<array{assignment: DogSupplement, time: string|null, at: CarbonInterface|null, status: string, log: SupplementLog|null, expected: bool}>
     */
    public function supplements(Dog $dog, iterable $assignments, Collection $logs, CarbonInterface $day): array
    {
        $entries = [];

        foreach ($assignments as $assignment) {
            $doses    = $logs->where('dog_supplement_id', $assignment->id)->values();
            $handover = $this->handoverOn($assignment, $day);

            array_push($entries, ...($handover === null
                ? $this->settledDay($dog, $assignment, $doses, $day)
                : $this->handoverDay($dog, $assignment, $doses, $day, $handover)));
        }

        return $entries;
    }

    /**
     * Greedy nearest-first match: each dose claims the nearest open time whose
     * window contains it, ties going to the earlier time. Unmatched doses are
     * returned separately.
     *
     * @template TKey of array-key
     *
     * @param array<TKey, CarbonInterface>   $moments Scheduled times.
     * @param Collection<int, SupplementLog> $logs    The day's doses, ordered by given_at.
     *
     * @return array{0: array<TKey, array{at: CarbonInterface, log: SupplementLog|null}>, 1: list<SupplementLog>}
     */
    protected function matchToWindows(array $moments, Collection $logs): array
    {
        $schedule = array_map(fn (CarbonInterface $at): array => ['at' => $at, 'log' => null], $moments);
        $extras   = [];

        foreach ($logs as $log) {
            /** @var CarbonInterface $givenAt */
            $givenAt = $log->given_at;

            $key = collect($schedule)
                ->filter(fn (array $entry): bool => $entry['log'] === null
                    && $givenAt->between(
                        $entry['at']->copy()->sub($this->variance()),
                        $entry['at']->copy()->add($this->variance()),
                    ))
                ->sortBy(fn (array $entry): array => [
                    abs($givenAt->diffInSeconds($entry['at'])),
                    $entry['at']->getTimestamp(),
                ])
                ->keys()
                ->first();

            if ($key === null) {
                $extras[] = $log;
            } else {
                $schedule[$key]['log'] = $log;
            }
        }

        return [$schedule, $extras];
    }

    /**
     * A day with no schedule change is read against the one version that
     * applied on it.
     *
     * @param Dog                            $dog
     * @param DogSupplement                  $assignment
     * @param Collection<int, SupplementLog> $doses
     * @param CarbonInterface                $day
     *
     * @return list<array{assignment: DogSupplement, time: string|null, at: CarbonInterface|null, status: string, log: SupplementLog|null, expected: bool}>
     */
    private function settledDay(Dog $dog, DogSupplement $assignment, Collection $doses, CarbonInterface $day): array
    {
        $version = $assignment->scheduleAt($day->copy()->endOfDay());

        if ($version === null) {
            return $this->extraEntries($assignment, $doses);
        }

        if ($version->isAsNeeded()) {
            return [];
        }

        if (! $version->isDueOn($day)) {
            // A dose given on an off day still shows, but the day expects nothing.
            return $doses->isEmpty() ? [] : [$this->untimedEntry($assignment, $doses->first(), 'due', false)];
        }

        $slots = $this->slotsOn($assignment->timeSlots, $day);

        if ($slots === []) {
            return [$this->untimedEntry($assignment, $doses->first(), $this->untimedStatus($dog, $assignment, $day), true)];
        }

        return $this->timedEntries($dog, $assignment, $slots, $doses, $day);
    }

    /**
     * The latest moment in the day at which the schedule or its dose times
     * changed. Creating the assignment is not a change.
     *
     * @param DogSupplement   $assignment
     * @param CarbonInterface $day
     *
     * @return CarbonInterface|null
     */
    private function handoverOn(DogSupplement $assignment, CarbonInterface $day): ?CarbonInterface
    {
        $start   = $day->copy()->startOfDay();
        $end     = $day->copy()->endOfDay();
        $changes = [];

        foreach ($assignment->schedules as $version) {
            $changes[] = $version->created_at;
        }

        foreach ($assignment->timeSlots as $slot) {
            $changes[] = $slot->created_at;
            $changes[] = $slot->deleted_at;
        }

        $handover = null;

        foreach ($changes as $at) {
            if ($at === null || ! $at->gt($assignment->created_at) || ! $at->between($start, $end)) {
                continue;
            }

            if ($handover === null || $at->gt($handover)) {
                $handover = $at;
            }
        }

        return $handover;
    }

    /**
     * Doses given before the handover belong to the schedule as it was. The
     * rest of the day belongs to the schedule as it is.
     *
     * @param Dog                            $dog
     * @param DogSupplement                  $assignment
     * @param Collection<int, SupplementLog> $doses
     * @param CarbonInterface                $day
     * @param CarbonInterface                $handover
     *
     * @return list<array{assignment: DogSupplement, time: string|null, at: CarbonInterface|null, status: string, log: SupplementLog|null, expected: bool}>
     */
    private function handoverDay(Dog $dog, DogSupplement $assignment, Collection $doses, CarbonInterface $day, CarbonInterface $handover): array
    {
        [$before, $after] = $doses->partition(fn (SupplementLog $log): bool => $log->given_at->lt($handover));

        $earlier = $this->entriesBeforeHandover($assignment, $before->values(), $day);
        $filled  = array_values(array_filter(array_column($earlier, 'time')));

        $entries = [
            ...$earlier,
            ...$this->entriesAfterHandover($dog, $assignment, $after->values(), $day, $handover, $filled, $before->isNotEmpty()),
        ];

        // Timed rows in clock order, then rows with no time.
        usort($entries, fn (array $a, array $b): int => [$a['time'] === null, $a['time']] <=> [$b['time'] === null, $b['time']]);

        return $entries;
    }

    /**
     * Each dose is matched against the schedule that applied when it was
     * given, so two edits in one day never read a dose against the wrong
     * version. Old times with no dose are dropped.
     *
     * @param DogSupplement                  $assignment
     * @param Collection<int, SupplementLog> $doses      Doses given before the handover.
     * @param CarbonInterface                $day
     *
     * @return list<array{assignment: DogSupplement, time: string|null, at: CarbonInterface|null, status: string, log: SupplementLog|null, expected: bool}>
     */
    private function entriesBeforeHandover(DogSupplement $assignment, Collection $doses, CarbonInterface $day): array
    {
        if ($doses->isEmpty()) {
            return [];
        }

        $groups      = $this->groupBySchedule($assignment, $doses);
        $entries     = [];
        $filledTimes = [];

        foreach ($groups as [$version, $labels, $groupDoses]) {
            if ($version === null || $version->isAsNeeded() || ! $version->isDueOn($day)) {
                array_push($entries, ...$this->extraEntries($assignment, $groupDoses));

                continue;
            }

            if ($labels === []) {
                $entries[] = $this->untimedEntry($assignment, $groupDoses->first(), 'due', true);
                array_push($entries, ...$this->extraEntries($assignment, $groupDoses->slice(1)));

                continue;
            }

            $moments = [];

            foreach ($labels as $label) {
                if (! in_array($label, $filledTimes, true)) {
                    $moments[$label] = $this->moment($day, $label);
                }
            }

            if ($moments === []) {
                array_push($entries, ...$this->extraEntries($assignment, $groupDoses));

                continue;
            }

            ksort($moments);

            [$schedule, $leftover] = $this->matchToWindows($moments, $groupDoses);
            [$schedule, $unplaced] = $this->claimOpenSlots($schedule, $leftover);

            foreach ($schedule as $time => ['at' => $at, 'log' => $log]) {
                if ($log !== null) {
                    $entries[] = [
                        'assignment' => $assignment,
                        'time'       => $time,
                        'at'         => $at,
                        'status'     => $this->doseStatus($log),
                        'log'        => $log,
                        'expected'   => true,
                    ];

                    $filledTimes[] = $time;
                }
            }

            array_push($entries, ...$this->extraEntries($assignment, $unplaced));
        }

        return $entries;
    }

    /**
     * Doses are grouped by the schedule version and time slots that applied
     * when each was given, so a dose is judged against the schedule it was
     * recorded under.
     *
     * @param DogSupplement                  $assignment
     * @param Collection<int, SupplementLog> $doses
     *
     * @return list<array{0: DogSupplementSchedule|null, 1: list<string>, 2: Collection<int, SupplementLog>}>
     */
    private function groupBySchedule(DogSupplement $assignment, Collection $doses): array
    {
        $groups = [];
        $order  = [];

        foreach ($doses as $log) {
            $version = $assignment->scheduleAt($log->given_at);

            $labels = [];

            foreach ($assignment->timeSlots as $slot) {
                if ($slot->wasLiveAt($log->given_at)) {
                    $labels[] = $slot->label();
                }
            }

            sort($labels);

            $key = ($version !== null ? $version->id : 'none') . ':' . implode(',', $labels);

            if (! isset($groups[$key])) {
                $groups[$key] = [$version, $labels, collect()];
                $order[]      = $key;
            }

            $groups[$key][2]->push($log);
        }

        return array_map(fn (string $key): array => $groups[$key], $order);
    }

    /**
     * Times at or before the handover cannot be missed, because the schedule
     * did not ask for them when they came around. They are listed so a dose
     * can still be recorded, unless one was already given that day.
     *
     * @param Dog                            $dog
     * @param DogSupplement                  $assignment
     * @param Collection<int, SupplementLog> $doses       Doses given at or after the handover.
     * @param CarbonInterface                $day
     * @param CarbonInterface                $handover
     * @param list<string>                   $filled      Times already filled before the handover.
     * @param boolean                        $dosedBefore Whether any dose was given before the handover.
     *
     * @return list<array{assignment: DogSupplement, time: string|null, at: CarbonInterface|null, status: string, log: SupplementLog|null, expected: bool}>
     */
    private function entriesAfterHandover(
        Dog $dog,
        DogSupplement $assignment,
        Collection $doses,
        CarbonInterface $day,
        CarbonInterface $handover,
        array $filled,
        bool $dosedBefore,
    ): array {
        $version = $assignment->scheduleAt($handover);

        if ($version === null || $version->isAsNeeded() || ! $version->isDueOn($day)) {
            return $this->extraEntries($assignment, $doses);
        }

        $times = [];

        foreach ($assignment->timeSlots as $slot) {
            if ($slot->wasLiveAt($handover)) {
                $times[] = $slot->label();
            }
        }

        if ($times === []) {
            if ($doses->isEmpty() && $dosedBefore) {
                return [];
            }

            $isToday = now()->lte($day->copy()->endOfDay());

            return [
                $this->untimedEntry($assignment, $doses->first(), $isToday ? 'due' : 'untracked', $isToday || $doses->isNotEmpty()),
                ...$this->extraEntries($assignment, $doses->slice(1)),
            ];
        }

        $tracked = [];
        $open    = [];

        foreach (array_diff($times, $filled) as $time) {
            $at = $this->moment($day, $time);

            if ($at->lte($handover)) {
                if (! $dosedBefore) {
                    $open[$time] = ['at' => $at, 'log' => null];
                }

                continue;
            }

            if ($assignment->wasLiveAt($at) && ! $dog->wasPausedAt($at)) {
                $tracked[$time] = $at;
            } else {
                $open[$time] = ['at' => $at, 'log' => null];
            }
        }

        ksort($tracked);

        return $this->matchedEntries($assignment, $tracked, $open, $doses);
    }

    /**
     * @param Dog                            $dog
     * @param DogSupplement                  $assignment
     * @param array<string, TimeSlot>        $slots
     * @param Collection<int, SupplementLog> $doses
     * @param CarbonInterface                $day
     *
     * @return list<array{assignment: DogSupplement, time: string|null, at: CarbonInterface|null, status: string, log: SupplementLog|null, expected: bool}>
     */
    private function timedEntries(Dog $dog, DogSupplement $assignment, array $slots, Collection $doses, CarbonInterface $day): array
    {
        $tracked = [];
        $open    = [];

        foreach ($slots as $time => $slot) {
            $at = $this->moment($day, $time);

            if ($slot->wasLiveAt($at) && $assignment->wasLiveAt($at) && ! $dog->wasPausedAt($at)) {
                $tracked[$time] = $at;
            } else {
                $open[$time] = ['at' => $at, 'log' => null];
            }
        }

        return $this->matchedEntries($assignment, $tracked, $open, $doses);
    }

    /**
     * @param DogSupplement                                                      $assignment
     * @param array<string, CarbonInterface>                                     $tracked    Times that can be missed.
     * @param array<string, array{at: CarbonInterface, log: SupplementLog|null}> $open       Times that are listed but cannot be missed.
     * @param Collection<int, SupplementLog>                                     $doses
     *
     * @return list<array{assignment: DogSupplement, time: string|null, at: CarbonInterface|null, status: string, log: SupplementLog|null, expected: bool}>
     */
    private function matchedEntries(DogSupplement $assignment, array $tracked, array $open, Collection $doses): array
    {
        // Open times stay out of matching so they cannot claim a dose that
        // belongs to a later tracked time.
        [$schedule, $leftover] = $this->matchToWindows($tracked, $doses);

        $schedule += $open;
        ksort($schedule);

        [$schedule, $unplaced] = $this->claimOpenSlots($schedule, $leftover);

        $entries = [];

        foreach ($schedule as $time => ['at' => $at, 'log' => $log]) {
            $isTracked = isset($tracked[$time]);

            $entries[] = [
                'assignment' => $assignment,
                'time'       => $time,
                'at'         => $at,
                'status'     => $log === null ? $this->unfilledStatus($at, $isTracked) : $this->doseStatus($log),
                'log'        => $log,
                // A dose given against an open time makes that time count,
                // so handled never exceeds expected.
                'expected' => $isTracked || $log !== null,
            ];
        }

        return [...$entries, ...$this->extraEntries($assignment, $unplaced)];
    }

    /**
     * Places doses that missed every window on a time still open, so no dose
     * drops off the day. Each takes the latest open time at or before it,
     * otherwise the earliest open time after it.
     *
     * @param array<string, array{at: CarbonInterface, log: SupplementLog|null}> $schedule Keyed by HH:MM, earliest first.
     * @param list<SupplementLog>                                                $logs     Unmatched doses, ordered by given_at.
     *
     * @return array{0: array<string, array{at: CarbonInterface, log: SupplementLog|null}>, 1: list<SupplementLog>}
     */
    private function claimOpenSlots(array $schedule, array $logs): array
    {
        $unplaced = [];

        foreach ($logs as $log) {
            /** @var CarbonInterface $givenAt */
            $givenAt = $log->given_at;

            $open    = array_filter($schedule, fn (array $entry): bool => $entry['log'] === null);
            $earlier = array_filter($open, fn (array $entry): bool => $entry['at']->lte($givenAt));
            $key     = $earlier !== [] ? array_key_last($earlier) : array_key_first($open);

            if ($key === null) {
                $unplaced[] = $log;
            } else {
                $schedule[$key]['log'] = $log;
            }
        }

        return [$schedule, $unplaced];
    }

    /**
     * @param DogSupplement      $assignment
     * @param SupplementLog|null $log
     * @param string             $openStatus Status when there is no dose.
     * @param boolean            $expected
     *
     * @return array{assignment: DogSupplement, time: null, at: null, status: string, log: SupplementLog|null, expected: bool}
     */
    private function untimedEntry(DogSupplement $assignment, ?SupplementLog $log, string $openStatus, bool $expected): array
    {
        return [
            'assignment' => $assignment,
            'time'       => null,
            'at'         => null,
            'status'     => $log === null ? $openStatus : $this->doseStatus($log),
            'log'        => $log,
            'expected'   => $expected,
        ];
    }

    /**
     * Doses the schedule did not expect still show on the day.
     *
     * @param DogSupplement           $assignment
     * @param iterable<SupplementLog> $logs
     *
     * @return list<array{assignment: DogSupplement, time: null, at: null, status: string, log: SupplementLog|null, expected: bool}>
     */
    private function extraEntries(DogSupplement $assignment, iterable $logs): array
    {
        $entries = [];

        foreach ($logs as $log) {
            $entries[] = $this->untimedEntry($assignment, $log, 'due', false);
        }

        return $entries;
    }

    /**
     * A dose with no set time is due all day, so a day only counts against it
     * once that day is over and was tracked from start to end.
     *
     * @param Dog             $dog
     * @param DogSupplement   $assignment
     * @param CarbonInterface $day
     *
     * @return string
     */
    private function untimedStatus(Dog $dog, DogSupplement $assignment, CarbonInterface $day): string
    {
        $start = $day->copy()->startOfDay();
        $end   = $day->copy()->endOfDay();

        if (now()->lte($end)) {
            return 'due';
        }

        $tracked = $assignment->wasLiveAt($start)
            && $assignment->wasLiveAt($end)
            && ! $dog->wasPausedDuring($start, $end);

        return $tracked ? 'overdue' : 'untracked';
    }

    /**
     * @param CarbonInterface $at
     * @param boolean         $tracked
     *
     * @return string
     */
    private function unfilledStatus(CarbonInterface $at, bool $tracked): string
    {
        if (! $tracked) {
            return 'untracked';
        }

        return now()->gt($at->copy()->add($this->variance())) ? 'overdue' : 'upcoming';
    }

    /**
     * @param Collection<int, FeedingLog> $logs
     *
     * @return string
     */
    private function mealStatus(Collection $logs): string
    {
        $hasFed = $logs->contains(fn (FeedingLog $log): bool => ! $log->was_skipped && (float) $log->amount !== 0.0);

        return $hasFed ? 'fed' : 'skipped';
    }

    /**
     * @param SupplementLog $log
     *
     * @return string
     */
    private function doseStatus(SupplementLog $log): string
    {
        return $log->was_skipped || (float) $log->amount_given === 0.0 ? 'skipped' : 'fed';
    }

    /**
     * A time removed and added back on the same day has two rows. The one that
     * was live at the scheduled moment speaks for it.
     *
     * @param iterable<TimeSlot> $slots
     * @param CarbonInterface    $day
     *
     * @return array<string, TimeSlot> Keyed by HH:MM, earliest first.
     */
    private function slotsOn(iterable $slots, CarbonInterface $day): array
    {
        $start  = $day->copy()->startOfDay();
        $end    = $day->copy()->endOfDay();
        $byTime = [];

        foreach ($slots as $slot) {
            if (! $slot->wasLiveDuring($start, $end)) {
                continue;
            }

            $time = $slot->label();

            if (! isset($byTime[$time]) || $slot->wasLiveAt($this->moment($day, $time))) {
                $byTime[$time] = $slot;
            }
        }

        ksort($byTime);

        return $byTime;
    }

    /**
     * @param CarbonInterface $day
     * @param string          $time HH:MM.
     *
     * @return CarbonInterface
     */
    private function moment(CarbonInterface $day, string $time): CarbonInterface
    {
        return $day->copy()->setTimeFromTimeString($time);
    }

    /**
     * @return CarbonInterval
     */
    private function variance(): CarbonInterval
    {
        return CarbonInterval::minutes((int) config('puppertrak.reminder_variance_minutes'));
    }
}
