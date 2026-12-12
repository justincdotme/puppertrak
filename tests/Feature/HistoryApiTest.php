<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Dog;
use App\Models\DogSupplement;
use App\Models\FeedingLog;
use App\Models\Food;
use App\Models\HealthNote;
use App\Models\SupplementLog;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class HistoryApiTest extends TestCase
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
     * @return array<string, array{0: string, 1: string}>
     */
    public static function badRanges(): array
    {
        return [
            'end before start'  => ['from=2026-09-07&to=2026-09-01', 'to'],
            'more than a year'  => ['from=2025-09-06&to=2026-09-07', 'to'],
            'year still typing' => ['from=0002-09-01&to=2026-09-07', 'to'],
            'not a date'        => ['from=yesterday', 'from'],
        ];
    }

    /**
     * @return void
     */
    public function test_every_day_in_the_range_is_listed_with_its_entries_newest_first(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-09-05 00:00'));
        $dog  = Dog::factory()->create(['name' => 'Maple', 'feed_times' => null]);
        $food = Food::factory()->create(['name' => 'Pro Plan']);
        DogSupplement::factory()->for($dog)->create([
            'times'         => null,
            'frequency'     => 'interval',
            'interval_days' => 30,
            'start_date'    => '2026-09-05',
        ]);

        Carbon::setTestNow(Carbon::parse('2026-09-07 12:00'));
        FeedingLog::factory()->for($dog)->create(['food_id' => $food->id, 'fed_at' => '2026-09-07 07:00:00']);
        SupplementLog::factory()->for($dog)->create(['given_at' => '2026-09-07 08:00:00']);
        HealthNote::factory()->for($dog)->create(['occurred_at' => '2026-09-05 09:00:00', 'body' => 'Limping']);
        FeedingLog::factory()->for($dog)->create(['fed_at' => '2026-09-05 07:00:00']);
        FeedingLog::factory()->for($dog)->create(['fed_at' => '2026-09-04 23:59:00']);

        $response = $this->getJson("/api/dogs/{$dog->id}/history?from=2026-09-05&to=2026-09-07")->assertOk();

        $this->assertSame(['2026-09-07', '2026-09-06', '2026-09-05'], array_column($response->json('data'), 'date'));
        $this->assertSame(['supplement', 'feeding'], array_column($response->json('data.0.entries'), 'type'));
        $this->assertSame(
            ['health_note', 'feeding', 'unlogged_supplement'],
            array_column($response->json('data.2.entries'), 'type'),
            'An item with no time comes last.',
        );
        $response->assertJsonPath('data.0.entries.1.food_name', 'Pro Plan')
            ->assertJsonPath('data.0.entries.1.dog_name', 'Maple')
            ->assertJsonPath('data.1.entries', [])
            ->assertJsonPath('data.2.entries.0.body', 'Limping');
    }

    /**
     * @return void
     */
    public function test_default_range_is_seven_days_and_future_days_are_left_out(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-09-07 12:00'));
        $dog = Dog::factory()->create();

        $this->getJson("/api/dogs/{$dog->id}/history")
            ->assertOk()
            ->assertJsonCount(7, 'data')
            ->assertJsonPath('data.0.date', '2026-09-07');

        $this->getJson("/api/dogs/{$dog->id}/history?from=2026-09-06&to=2026-12-31")
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.date', '2026-09-07');

        $this->getJson("/api/dogs/{$dog->id}/history?to=2028-12-31")
            ->assertOk()
            ->assertJsonCount(7, 'data')
            ->assertJsonPath('data.0.date', '2026-09-07');
    }

    /**
     * @param string $query
     * @param string $field Expected validation error key.
     *
     * @return void
     */
    #[DataProvider('badRanges')]
    public function test_bad_ranges_are_rejected(string $query, string $field): void
    {
        Carbon::setTestNow(Carbon::parse('2026-09-07 12:00'));

        $this->getJson("/api/history?{$query}")->assertUnprocessable()->assertJsonValidationErrors($field);
    }

    /**
     * @return void
     */
    public function test_all_dogs_history_keeps_archived_dogs_and_leaves_out_hidden_ones(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-09-07 12:00'));
        $maple  = Dog::factory()->create(['name' => 'Maple', 'feed_times' => null]);
        $odie   = Dog::factory()->archived()->create(['name' => 'Odie', 'feed_times' => null]);
        $hidden = Dog::factory()->hidden()->create(['name' => 'Hidden', 'feed_times' => null]);

        foreach ([$maple, $odie, $hidden] as $dog) {
            FeedingLog::factory()->for($dog)->create(['fed_at' => '2026-09-07 07:00:00']);
        }

        $all  = $this->getJson('/api/history')->assertOk();
        $some = $this->getJson("/api/history?dog={$odie->id}")->assertOk();
        $own  = $this->getJson("/api/dogs/{$hidden->id}/history")->assertOk();

        $this->assertEqualsCanonicalizing(['Maple', 'Odie'], array_column($all->json('data.0.entries'), 'dog_name'));
        $this->assertSame(['Odie'], array_column($some->json('data.0.entries'), 'dog_name'));
        $this->assertSame(['Hidden'], array_column($own->json('data.0.entries'), 'dog_name'));
    }

    /**
     * Meal choices come from the schedule of the day being filled in, so a meal
     * can be added at a time the dog no longer has.
     *
     * @return void
     */
    public function test_a_missed_meal_can_be_filled_in_after_its_time_left_the_schedule(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-10-01 00:00'));
        $dog = Dog::factory()->create(['feed_times' => ['07:00']]);

        Carbon::setTestNow(Carbon::parse('2026-10-05 12:00'));
        $dog->update(['feed_times' => ['09:00']]);

        Carbon::setTestNow(Carbon::parse('2026-10-10 12:00'));
        $day = "/api/dogs/{$dog->id}/history?from=2026-10-03&to=2026-10-03";

        $this->getJson($day)
            ->assertOk()
            ->assertJsonPath('data.0.meal_times', [['dog_id' => $dog->id, 'times' => ['07:00']]])
            ->assertJsonPath('data.0.entries.0.type', 'unlogged_feeding')
            ->assertJsonPath('data.0.entries.0.scheduled_at', '2026-10-03T07:00:00-07:00');

        $meal = ['amount' => 1, 'unit' => 'cup', 'fed_at' => '2026-10-03T07:00'];

        $this->postJson("/api/dogs/{$dog->id}/feeding-logs", [...$meal, 'feed_time' => '09:00'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('feed_time');

        $logId = $this->postJson("/api/dogs/{$dog->id}/feeding-logs", [...$meal, 'feed_time' => '07:00'])
            ->assertCreated()
            ->json('data.id');

        $this->putJson("/api/feeding-logs/{$logId}", ['feed_time' => '09:00'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('feed_time');

        $response = $this->getJson($day)->assertOk();
        $this->assertSame(['feeding'], array_column($response->json('data.0.entries'), 'type'));
    }
}
