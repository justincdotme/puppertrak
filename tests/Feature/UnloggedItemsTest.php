<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Dog;
use App\Models\DogSupplement;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Every case judges 2026-10-10 for a dog created on 2026-10-01.
 */
class UnloggedItemsTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @return void
     */
    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    /**
     * @return array<string, array{0: list<array{0: string, 1: string|list<string>}>, 1: list<string>}>
     */
    public static function mealCases(): array
    {
        return [
            'schedule unchanged'                 => [[], ['18:00', '07:00']],
            'time removed before it came around' => [[['2026-10-10 06:00', ['18:00']]], ['18:00']],
            'time removed after it passed'       => [[['2026-10-10 09:00', ['18:00']]], ['18:00', '07:00']],
            'time added after it passed'         => [[['2026-10-10 14:00', ['07:00', '12:00', '18:00']]], ['18:00', '07:00']],
            'time off the schedule that day'     => [
                [['2026-10-08 12:00', ['18:00']], ['2026-10-12 12:00', ['07:00', '18:00']]],
                ['18:00'],
            ],
            'hidden over breakfast' => [
                [['2026-10-10 06:30', 'hide'], ['2026-10-10 12:00', 'unhide']],
                ['18:00'],
            ],
            'inside the first of two hidden periods' => [
                [
                    ['2026-10-09 12:00', 'hide'],
                    ['2026-10-11 12:00', 'unhide'],
                    ['2026-10-13 12:00', 'hide'],
                    ['2026-10-14 12:00', 'unhide'],
                ],
                [],
            ],
            'archived that day' => [
                [['2026-10-09 12:00', 'archive'], ['2026-10-11 12:00', 'unarchive']],
                [],
            ],
        ];
    }

    /**
     * @return array<string, array{0: array<string, mixed>, 1: list<array{0: string, 1: string, 2: array<string, mixed>}>, 2: list<string|null>}>
     */
    public static function supplementCases(): array
    {
        $interval = ['frequency' => 'interval', 'interval_days' => 2, 'times' => ['08:00']];

        return [
            'daily at a time'               => [['times' => ['08:00']], [], ['08:00']],
            'daily with no time'            => [['times' => null], [], [null]],
            'no time, hidden part of a day' => [
                ['times' => null],
                [['2026-10-10 10:00', 'hide', []], ['2026-10-10 11:00', 'unhide', []]],
                [],
            ],
            'interval due day'        => [[...$interval, 'start_date' => '2026-10-08'], [], ['08:00']],
            'interval off day'        => [[...$interval, 'start_date' => '2026-10-09'], [], []],
            'as needed'               => [['frequency' => 'as_needed', 'times' => null], [], []],
            'frequency changed later' => [
                ['frequency' => 'as_needed', 'times' => null],
                [['2026-10-15 12:00', 'edit', ['frequency' => 'daily']]],
                [],
            ],
            'time added after it passed' => [
                ['times' => ['18:00']],
                [['2026-10-10 14:00', 'edit', ['times' => ['08:00', '18:00']]]],
                ['18:00'],
            ],
            'interval changed after the time passed' => [
                [...$interval, 'interval_days' => 3, 'start_date' => '2026-10-04', 'times' => ['08:00', '18:00']],
                [['2026-10-10 14:00', 'edit', ['interval_days' => 2]]],
                ['18:00'],
            ],
            'start date reset later leaves an earlier missed dose in place' => [
                [...$interval, 'start_date' => '2026-10-08'],
                [['2026-10-15 12:00', 'edit', ['start_date' => '2026-10-15']]],
                ['08:00'],
            ],
            'made daily later does not add doses to earlier off days' => [
                [...$interval, 'start_date' => '2026-10-09'],
                [['2026-10-15 12:00', 'edit', ['frequency' => 'daily']]],
                [],
            ],
            'time changed, then removed, after that day' => [
                ['times' => ['08:00']],
                [['2026-10-11 12:00', 'edit', ['times' => ['09:00']]], ['2026-10-12 12:00', 'remove', []]],
                ['08:00'],
            ],
            'removed before that day' => [['times' => ['08:00']], [['2026-10-09 12:00', 'remove', []]], []],
        ];
    }

    /**
     * @return array<string, array{0: string, 1: list<string>}>
     */
    public static function graceCases(): array
    {
        return [
            'inside the grace period' => ['2026-10-10 09:00', []],
            'after the grace period'  => ['2026-10-10 09:01', ['07:00']],
        ];
    }

    /**
     * @param list<array{0: string, 1: string|list<string>}> $events   When, and either new feed times or a dog action.
     * @param list<string>                                   $expected Unlogged meal times, latest first.
     *
     * @return void
     */
    #[DataProvider('mealCases')]
    public function test_unlogged_meals(array $events, array $expected): void
    {
        Carbon::setTestNow(Carbon::parse('2026-10-01 00:00'));
        $dog = Dog::factory()->create(['feed_times' => ['07:00', '18:00']]);

        foreach ($events as [$at, $change]) {
            Carbon::setTestNow(Carbon::parse($at));

            is_array($change)
                ? $this->putJson("/api/dogs/{$dog->id}", ['feed_times' => $change])->assertOk()
                : $this->postJson("/api/dogs/{$dog->id}/{$change}")->assertOk();
        }

        $this->assertSame($expected, $this->unloggedTimes($dog, 'unlogged_feeding', '2026-10-20 12:00'));
    }

    /**
     * @param array<string, mixed>                                       $assignment Factory attributes.
     * @param list<array{0: string, 1: string, 2: array<string, mixed>}> $events     When, what, and the edit payload.
     * @param list<string|null>                                          $expected   Unlogged times, null for no set time.
     *
     * @return void
     */
    #[DataProvider('supplementCases')]
    public function test_unlogged_supplements(array $assignment, array $events, array $expected): void
    {
        Carbon::setTestNow(Carbon::parse('2026-10-01 00:00'));
        $dog = Dog::factory()->create(['feed_times' => null]);
        $id  = DogSupplement::factory()->for($dog)->create($assignment)->id;

        foreach ($events as [$at, $change, $payload]) {
            Carbon::setTestNow(Carbon::parse($at));

            match ($change) {
                'edit'   => $this->putJson("/api/dog-supplements/{$id}", $payload)->assertOk(),
                'remove' => $this->deleteJson("/api/dog-supplements/{$id}")->assertNoContent(),
                default  => $this->postJson("/api/dogs/{$dog->id}/{$change}")->assertOk(),
            };
        }

        $this->assertSame($expected, $this->unloggedTimes($dog, 'unlogged_supplement', '2026-10-20 12:00'));
    }

    /**
     * @param string       $now
     * @param list<string> $expected
     *
     * @return void
     */
    #[DataProvider('graceCases')]
    public function test_todays_meals_wait_for_the_grace_period(string $now, array $expected): void
    {
        Carbon::setTestNow(Carbon::parse('2026-10-01 00:00'));
        $dog = Dog::factory()->create(['feed_times' => ['07:00', '18:00']]);

        $this->assertSame($expected, $this->unloggedTimes($dog, 'unlogged_feeding', $now));
    }

    /**
     * @param Dog    $dog
     * @param string $type
     * @param string $now  Clock time for the history request.
     *
     * @return list<string|null>
     */
    private function unloggedTimes(Dog $dog, string $type, string $now): array
    {
        Carbon::setTestNow(Carbon::parse($now));

        $entries = $this->getJson("/api/dogs/{$dog->id}/history?from=2026-10-10&to=2026-10-10")
            ->assertOk()
            ->json('data.0.entries');

        return array_values(array_map(
            fn (array $entry): ?string => $entry['time'],
            array_filter($entries, fn (array $entry): bool => $entry['type'] === $type),
        ));
    }
}
