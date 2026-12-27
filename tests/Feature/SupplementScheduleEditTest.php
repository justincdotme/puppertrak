<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Dog;
use App\Models\DogSupplement;
use App\Models\SupplementLog;
use App\Services\DaySchedule;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class SupplementScheduleEditTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Every case views 2026-10-10. An off-day interval schedule starts
     * 2026-10-03, so its dose days are the odd dates.
     *
     * @return array<string, array{0: array<string, mixed>, 1: list<array{0: string, 1: string, 2?: array<string, mixed>}>, 2: string, 3: list<array{0: string|null, 1: string}>, 4: int, 5: int, 6?: string}>
     */
    public static function editDays(): array
    {
        $offDay = ['frequency' => 'interval', 'interval_days' => 2, 'start_date' => '2026-10-03', 'times' => ['06:00']];
        $reset  = ['2026-10-10 06:03', 'edit', ['start_date' => '2026-10-10']];

        return [
            'start date reset to today lists the dose without flagging it' => [
                $offDay, [$reset], '2026-10-10 06:30', [['06:00', 'untracked']], 0, 0,
            ],
            'the reset dose is never flagged once its window has closed' => [
                $offDay, [$reset], '2026-10-10 09:00', [['06:00', 'untracked']], 0, 0,
            ],
            'a dose given after the reset fills today at once' => [
                $offDay, [$reset, ['2026-10-10 06:10', 'dose']], '2026-10-10 06:30', [['06:00', 'fed']], 1, 0,
            ],
            'a dose given before the reset stays off schedule and is not asked for again' => [
                $offDay, [['2026-10-10 05:50', 'dose'], $reset], '2026-10-10 06:30', [[null, 'fed']], 0, 0,
            ],
            'a dose given before the edit keeps the time it filled' => [
                ['times' => ['06:00']],
                [['2026-10-10 05:50', 'dose'], ['2026-10-10 06:03', 'edit', ['frequency' => 'interval', 'interval_days' => 2, 'start_date' => '2026-10-10']]],
                '2026-10-10 06:30', [['06:00', 'fed']], 1, 0,
            ],
            'three doses a day with the times moved at midday' => [
                ['times' => ['06:00', '12:00', '18:00']],
                [['2026-10-10 06:05', 'dose'], ['2026-10-10 10:00', 'edit', ['times' => ['07:00', '13:00', '19:00']]]],
                '2026-10-10 10:30', [['06:00', 'fed'], ['13:00', 'upcoming'], ['19:00', 'upcoming']], 3, 0,
            ],
            'a time moved earlier than the edit replaces the old one' => [
                ['times' => ['06:00']],
                [['2026-10-10 06:03', 'edit', ['times' => ['05:30']]]],
                '2026-10-10 09:00', [['05:30', 'untracked']], 0, 0,
            ],
            'a removed time with no dose stops asking' => [
                ['times' => ['06:00', '18:00']],
                [['2026-10-10 10:00', 'edit', ['times' => ['18:00']]]],
                '2026-10-10 10:30', [['18:00', 'upcoming']], 1, 0,
            ],
            'a time after the edit is flagged normally' => [
                ['times' => ['06:00', '12:00']],
                [['2026-10-10 10:00', 'edit', ['frequency' => 'interval', 'interval_days' => 2, 'start_date' => '2026-10-10']]],
                '2026-10-10 15:00', [['06:00', 'untracked'], ['12:00', 'overdue']], 1, 1,
            ],
            'latest handover wins and doses keep their own schedule' => [
                ['times' => ['06:00']],
                [
                    ['2026-10-10 06:05', 'dose'],
                    ['2026-10-10 10:00', 'edit', ['times' => ['18:00']]],
                    ['2026-10-10 11:00', 'edit', ['times' => ['06:00']]],
                ],
                '2026-10-10 11:30',
                [['06:00', 'fed']],
                1, 0,
            ],
            'two edits in a day with no dose' => [
                ['times' => ['06:00', '18:00']],
                [
                    ['2026-10-10 08:00', 'edit', ['times' => ['18:00']]],
                    ['2026-10-10 10:00', 'edit', ['times' => ['12:00', '18:00']]],
                ],
                '2026-10-10 10:30',
                [['12:00', 'upcoming'], ['18:00', 'upcoming']],
                2, 0,
            ],
            'creation is not a handover' => [
                ['times' => ['06:00', '18:00']],
                [['2026-10-10 09:00', 'dose']],
                '2026-10-10 10:30',
                [['06:00', 'fed'], ['18:00', 'upcoming']],
                2, 0,
                '2026-10-10 10:00',
            ],
            'untimed assignment edited after a dose' => [
                ['frequency' => 'daily', 'times' => null],
                [
                    ['2026-10-10 08:00', 'dose'],
                    ['2026-10-10 10:00', 'edit', ['frequency' => 'interval', 'interval_days' => 2, 'start_date' => '2026-10-10']],
                ],
                '2026-10-10 10:30',
                [[null, 'fed']],
                1, 0,
            ],
            'last dose time removed mid-day with no dose' => [
                ['times' => ['18:00']],
                [['2026-10-10 10:00', 'edit', ['times' => []]]],
                '2026-10-10 10:30',
                [[null, 'due']],
                1, 0,
            ],
            'switch to as-needed after a dose' => [
                ['times' => ['06:00', '18:00']],
                [
                    ['2026-10-10 06:05', 'dose'],
                    ['2026-10-10 10:00', 'edit', ['frequency' => 'as_needed']],
                ],
                '2026-10-10 10:30',
                [['06:00', 'fed']],
                1, 0,
            ],
            'switch from as-needed to daily with a dose before' => [
                ['frequency' => 'as_needed'],
                [
                    ['2026-10-10 08:00', 'dose'],
                    ['2026-10-10 10:00', 'edit', ['frequency' => 'daily', 'times' => ['18:00']]],
                ],
                '2026-10-10 10:30',
                [['18:00', 'upcoming'], [null, 'fed']],
                1, 0,
            ],
            'dog hidden across a post-handover time' => [
                ['times' => ['06:00', '12:00']],
                [
                    ['2026-10-10 10:00', 'edit', ['frequency' => 'interval', 'interval_days' => 2, 'start_date' => '2026-10-10']],
                    ['2026-10-10 11:00', 'hide'],
                    ['2026-10-10 13:00', 'unhide'],
                ],
                '2026-10-10 15:00',
                [['06:00', 'untracked'], ['12:00', 'untracked']],
                0, 0,
            ],
        ];
    }

    /**
     * @param array<string, mixed>                                        $assignment Factory attributes.
     * @param list<array{0: string, 1: string, 2?: array<string, mixed>}> $events     When, then an edit payload or a dose.
     * @param string                                                      $now
     * @param list<array{0: string|null, 1: string}>                      $schedule   Expected time and status of each row.
     * @param integer                                                     $expected
     * @param integer                                                     $overdue
     * @param string                                                      $createdAt  When the assignment is created.
     *
     * @return void
     */
    #[DataProvider('editDays')]
    public function test_an_edit_hands_the_day_over_at_the_moment_it_is_saved(
        array $assignment,
        array $events,
        string $now,
        array $schedule,
        int $expected,
        int $overdue,
        string $createdAt = '2026-10-01 00:00',
    ): void {
        Carbon::setTestNow(Carbon::parse($createdAt));
        $dog = Dog::factory()->create(['feed_times' => null]);
        $id  = DogSupplement::factory()->for($dog)->create($assignment)->id;

        foreach ($events as $event) {
            Carbon::setTestNow(Carbon::parse($event[0]));

            if ($event[1] === 'edit') {
                $this->putJson("/api/dog-supplements/{$id}", $event[2] ?? [])->assertOk();

                continue;
            }

            if ($event[1] === 'hide') {
                $this->postJson("/api/dogs/{$dog->id}/hide")->assertOk();

                continue;
            }

            if ($event[1] === 'unhide') {
                $this->postJson("/api/dogs/{$dog->id}/unhide")->assertOk();

                continue;
            }

            SupplementLog::factory()->for($dog)->create([
                'dog_supplement_id' => $id,
                'amount_given'      => 1,
                'was_skipped'       => false,
                'given_at'          => now(),
            ]);
        }

        Carbon::setTestNow(Carbon::parse($now));
        $response = $this->getJson("/api/dogs/{$dog->id}/today")->assertOk();

        $this->assertSame($schedule, array_map(
            fn (array $entry): array => [$entry['time'], $entry['status']],
            $response->json('data.supplements.schedule'),
        ));
        $this->assertSame($expected, $response->json('data.supplements.expected'));
        $this->assertSame($overdue, $response->json('data.supplements.overdue'));
    }

    /**
     * @return void
     */
    public function test_the_days_after_an_edit_follow_the_new_schedule(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-10-01 00:00'));
        $dog = Dog::factory()->create(['feed_times' => null]);
        $id  = DogSupplement::factory()->for($dog)->create([
            'frequency' => 'interval', 'interval_days' => 2, 'start_date' => '2026-10-03', 'times' => ['06:00'],
        ])->id;

        Carbon::setTestNow(Carbon::parse('2026-10-10 06:03'));
        $this->putJson("/api/dog-supplements/{$id}", ['start_date' => '2026-10-10'])->assertOk();

        Carbon::setTestNow(Carbon::parse('2026-10-12 09:00'));
        $this->getJson("/api/dogs/{$dog->id}/today")->assertOk()
            ->assertJsonPath('data.supplements.schedule.0.time', '06:00')
            ->assertJsonPath('data.supplements.schedule.0.status', 'overdue');
    }

    /**
     * The today endpoint cannot view a past day, so this calls DaySchedule
     * directly to verify the untimed-after-handover branch on a past day.
     *
     * @return void
     */
    public function test_untimed_after_handover_on_a_past_day_is_not_expected(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-10-01 00:00'));
        $dog = Dog::factory()->create(['feed_times' => null]);
        $id  = DogSupplement::factory()->for($dog)->create(['frequency' => 'daily', 'times' => null])->id;

        Carbon::setTestNow(Carbon::parse('2026-10-10 10:00'));
        $this->putJson("/api/dog-supplements/{$id}", [
            'frequency'     => 'interval',
            'interval_days' => 2,
            'start_date'    => '2026-10-10',
        ])->assertOk();

        Carbon::setTestNow(Carbon::parse('2026-10-12 09:00'));

        $assignment = DogSupplement::with([
            'timeSlots' => fn (Relation $relation) => $relation->withoutGlobalScope(SoftDeletingScope::class),
            'schedules',
        ])->find($id);

        $entries = app(DaySchedule::class)->supplements(
            $dog->load('trackingPauses'),
            [$assignment],
            collect(),
            Carbon::parse('2026-10-10')->startOfDay(),
        );

        $this->assertCount(1, $entries);
        $this->assertNull($entries[0]['time']);
        $this->assertSame('untracked', $entries[0]['status']);
        $this->assertNull($entries[0]['log']);
        $this->assertFalse($entries[0]['expected']);
    }
}
