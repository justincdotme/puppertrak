<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Dog;
use App\Models\DogFeedTime;
use App\Models\DogSupplementTime;
use App\Models\Supplement;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class TimeSlotTest extends TestCase
{
    use RefreshDatabase;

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
    public function test_editing_feed_times_keeps_one_row_per_time(array $initial, ?array $edited, ?array $expectedLive, array $expectedTrashed): void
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
     * Logs point at the row, so a time that comes back must come back as the
     * same row or those logs stay detached from the schedule.
     *
     * @return void
     */
    public function test_re_adding_a_removed_time_restores_its_row(): void
    {
        $dog        = Dog::factory()->create(['feed_times' => ['07:00', '18:00']]);
        $originalId = DogFeedTime::where('dog_id', $dog->id)->where('time', '07:00:00')->value('id');

        $dog->update(['feed_times' => ['18:00']]);
        $dog->update(['feed_times' => ['07:00', '18:00']]);

        $this->assertSame($originalId, DogFeedTime::where('dog_id', $dog->id)->where('time', '07:00:00')->value('id'));
        $this->assertSame(2, DogFeedTime::withTrashed()->where('dog_id', $dog->id)->count());
    }

    /**
     * @return void
     */
    public function test_resubmitting_the_same_times_does_not_move_the_schedule_anchor(): void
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
}
