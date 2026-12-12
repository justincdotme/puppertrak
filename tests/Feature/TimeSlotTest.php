<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Dog;
use App\Models\DogFeedTime;
use App\Models\DogSupplement;
use App\Models\DogSupplementTime;
use App\Models\FeedingLog;
use App\Models\Supplement;
use App\Models\TimeSlot;
use Carbon\Carbon;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class TimeSlotTest extends TestCase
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
     * @return array<string, array{0: list<string>, 1: list<string>|null, 2: list<string>|null, 3: list<string>}>
     */
    public static function scheduleEdits(): array
    {
        return [
            'removed time is soft-deleted'   => [['07:00', '18:00'], ['18:00'], ['18:00'], ['07:00']],
            'added time gets a row'          => [['07:00'], ['07:00', '12:00'], ['07:00', '12:00'], []],
            'cleared schedule reads as null' => [['07:00'], null, null, ['07:00']],
        ];
    }

    /**
     * @param list<string>      $initial         Feed times the dog starts with.
     * @param list<string>|null $edited          Feed times submitted.
     * @param list<string>|null $expectedLive    Feed times read back.
     * @param list<string>      $expectedTrashed Times left as soft-deleted rows.
     *
     * @return void
     */
    #[DataProvider('scheduleEdits')]
    public function test_editing_feed_times_soft_deletes_removed_times_and_adds_new_ones(array $initial, ?array $edited, ?array $expectedLive, array $expectedTrashed): void
    {
        $dog = Dog::factory()->create(['feed_times' => $initial]);

        $dog->update(['feed_times' => $edited]);

        $trashed = DogFeedTime::onlyTrashed()
            ->where('dog_id', $dog->id)
            ->orderBy('time')
            ->get()
            ->map(fn (DogFeedTime $slot): string => $slot->label())
            ->all();

        $this->assertSame($expectedLive, $dog->fresh()?->feed_times);
        $this->assertSame($expectedTrashed, $trashed);
    }

    /**
     * The days between removal and re-adding must stay off the schedule, and a
     * log must link to the period it was recorded in.
     *
     * @return void
     */
    public function test_re_adding_a_removed_time_starts_a_new_period(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-10-01 00:00'));
        $dog = Dog::factory()->create(['feed_times' => ['07:00', '18:00']]);

        Carbon::setTestNow(Carbon::parse('2026-10-05 12:00'));
        $dog->update(['feed_times' => ['18:00']]);

        Carbon::setTestNow(Carbon::parse('2026-10-10 12:00'));
        $dog->update(['feed_times' => ['07:00', '18:00']]);

        $slots = DogFeedTime::withTrashed()
            ->where('dog_id', $dog->id)
            ->where('time', '07:00:00')
            ->orderBy('id')
            ->get();

        $this->assertCount(2, $slots);

        $wasScheduled = fn (string $at): bool => $slots->contains(
            fn (TimeSlot $slot): bool => $slot->wasLiveAt(Carbon::parse($at)),
        );

        $this->assertTrue($wasScheduled('2026-10-04 07:00'));
        $this->assertFalse($wasScheduled('2026-10-07 07:00'));
        $this->assertTrue($wasScheduled('2026-10-11 07:00'));

        $before = FeedingLog::factory()->for($dog)->create(['fed_at' => '2026-10-04 07:10:00', 'feed_time' => '07:00']);
        $after  = FeedingLog::factory()->for($dog)->create(['fed_at' => '2026-10-11 07:10:00', 'feed_time' => '07:00']);

        $this->assertSame($slots[0]->id, $before->dog_feed_time_id);
        $this->assertSame($slots[1]->id, $after->dog_feed_time_id);
    }

    /**
     * @return void
     */
    public function test_resubmitting_the_same_times_leaves_an_earlier_missed_meal_overdue(): void
    {
        $today = Carbon::today();

        Carbon::setTestNow($today->copy()->subDay()->setTime(8, 0));
        $dog = Dog::factory()->create(['feed_times' => ['07:00', '18:00']]);

        Carbon::setTestNow($today->copy()->setTime(14, 0));
        $this->putJson("/api/dogs/{$dog->id}", ['feed_times' => ['18:00', '07:00']])->assertOk();

        Carbon::setTestNow($today->copy()->setTime(20, 1));
        $response = $this->getJson('/api/dashboard/today');

        $response->assertOk()->assertJsonPath('data.0.feedings.schedule.0.status', 'overdue');
    }

    /**
     * @return void
     */
    public function test_supplement_times_are_deduplicated_sorted_and_soft_deleted_when_cleared(): void
    {
        $dog        = Dog::factory()->create();
        $supplement = Supplement::factory()->create();

        $created = $this->postJson("/api/dogs/{$dog->id}/supplements", [
            'supplement_id' => $supplement->id,
            'dose'          => 1,
            'times'         => ['08:00', '07:00', '08:00'],
        ]);

        $created->assertCreated()->assertJsonPath('data.times', ['07:00', '08:00']);

        $assignmentId = $created->json('data.id');

        $this->putJson("/api/dog-supplements/{$assignmentId}", ['frequency' => 'as_needed'])
            ->assertOk()
            ->assertJsonPath('data.times', null);

        $this->assertSame(2, DogSupplementTime::onlyTrashed()->where('dog_supplement_id', $assignmentId)->count());
    }

    /**
     * @return void
     */
    public function test_re_adding_a_removed_supplement_time_starts_a_new_row(): void
    {
        $assignment = DogSupplement::factory()->create(['times' => ['07:00']]);

        $this->putJson("/api/dog-supplements/{$assignment->id}", ['times' => ['18:00']])->assertOk();
        $this->putJson("/api/dog-supplements/{$assignment->id}", ['times' => ['07:00', '18:00']])
            ->assertOk()
            ->assertJsonPath('data.times', ['07:00', '18:00']);

        $rows = DogSupplementTime::withTrashed()
            ->where('dog_supplement_id', $assignment->id)
            ->where('time', '07:00:00')
            ->orderBy('id')
            ->get();

        $this->assertSame([true, false], $rows->map(fn (DogSupplementTime $slot): bool => $slot->trashed())->all());
    }

    /**
     * @return void
     */
    public function test_a_supplement_time_cannot_be_live_twice(): void
    {
        $assignment = DogSupplement::factory()->create(['times' => ['07:00']]);

        $this->expectException(UniqueConstraintViolationException::class);

        $assignment->timeSlots()->create(['time' => '07:00:00']);
    }
}
