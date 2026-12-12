<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Dog;
use App\Models\DogSupplement;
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
     * As-needed assignments are left out because they never expect a dose.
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
            if ($assignment->isAsNeeded()) {
                continue;
            }

            $doses = $logs->where('dog_supplement_id', $assignment->id)->values();
            $slots = $this->slotsOn($assignment->timeSlots, $day);

            if (! $this->isDueDay($assignment, $day)) {
                // A dose given on an off day still shows, but the day expects nothing.
                if ($doses->isNotEmpty()) {
                    $entries[] = $this->untimedEntry($assignment, $doses->first(), 'due', false);
                }

                continue;
            }

            if ($slots === []) {
                $entries[] = $this->untimedEntry(
                    $assignment,
                    $doses->first(),
                    $this->untimedStatus($dog, $assignment, $day),
                    true,
                );

                continue;
            }

            array_push($entries, ...$this->timedEntries($dog, $assignment, $slots, $doses, $day));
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
        $tracked   = [];
        $untracked = [];

        foreach ($slots as $time => $slot) {
            $at = $this->moment($day, $time);

            if ($slot->wasLiveAt($at) && $assignment->wasScheduledAt($at) && ! $dog->wasPausedAt($at)) {
                $tracked[$time] = $at;
            } else {
                $untracked[$time] = ['at' => $at, 'log' => null];
            }
        }

        // Untracked times stay out of matching so they cannot claim a dose that
        // belongs to a later tracked time.
        [$schedule, $leftover] = $this->matchToWindows($tracked, $doses);

        $schedule += $untracked;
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
                // A dose given against an untracked time makes that time count,
                // so handled never exceeds expected.
                'expected' => $isTracked || $log !== null,
            ];
        }

        foreach ($unplaced as $log) {
            $entries[] = $this->untimedEntry($assignment, $log, 'due', false);
        }

        return $entries;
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

        $tracked = $assignment->wasScheduledAt($start)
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
     * @param DogSupplement   $assignment
     * @param CarbonInterface $day
     *
     * @return boolean
     */
    private function isDueDay(DogSupplement $assignment, CarbonInterface $day): bool
    {
        if ($assignment->frequency === 'daily') {
            return true;
        }

        $startDate = $assignment->start_date;
        $interval  = $assignment->interval_days;

        if ($startDate === null || $interval === null || $interval < 1) {
            return false;
        }

        $elapsed = (int) $startDate->copy()->startOfDay()->diffInDays($day->copy()->startOfDay(), false);

        return $elapsed >= 0 && $elapsed % $interval === 0;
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
