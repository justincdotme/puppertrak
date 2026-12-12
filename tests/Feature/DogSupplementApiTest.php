<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Dog;
use App\Models\DogSupplement;
use App\Models\Supplement;
use App\Models\SupplementLog;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class DogSupplementApiTest extends TestCase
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
     * @return array<string, array{0: array<string, mixed>, 1: string}>
     */
    public static function assignmentEdits(): array
    {
        return [
            'changing the interval moves it'   => [['interval_days' => 5], '2026-10-10 12:00:00'],
            'changing the start date moves it' => [['start_date' => '2026-10-04'], '2026-10-10 12:00:00'],
            'changing the dose does not'       => [['dose' => 3], '2026-10-01 12:00:00'],
            'resubmitting the same schedule'   => [
                ['frequency' => 'interval', 'interval_days' => 2, 'start_date' => '2026-10-02'],
                '2026-10-01 12:00:00',
            ],
        ];
    }

    /**
     * @return void
     */
    public function test_index_lists_a_dogs_assignments(): void
    {
        $dog = Dog::factory()->create();
        DogSupplement::factory()->for($dog)->count(2)->create();

        $response = $this->getJson("/api/dogs/{$dog->id}/supplements");

        $response->assertOk()->assertJsonCount(2, 'data');
    }

    /**
     * @return void
     */
    public function test_store_creates_an_assignment_and_defaults_unit_from_the_supplement(): void
    {
        $dog        = Dog::factory()->create();
        $supplement = Supplement::factory()->create(['default_unit' => 'pump']);

        $response = $this->postJson("/api/dogs/{$dog->id}/supplements", [
            'supplement_id' => $supplement->id,
            'dose'          => 1,
            'times'         => ['07:00'],
        ]);

        $response->assertCreated()
            ->assertJsonPath('data.unit', 'pump')
            ->assertJsonPath('data.supplement_name', $supplement->name);
    }

    /**
     * @return void
     */
    public function test_store_rejects_a_dose_below_zero(): void
    {
        $dog        = Dog::factory()->create();
        $supplement = Supplement::factory()->create();

        $response = $this->postJson("/api/dogs/{$dog->id}/supplements", [
            'supplement_id' => $supplement->id,
            'dose'          => -1,
        ]);

        $response->assertUnprocessable()->assertJsonValidationErrors('dose');
    }

    /**
     * @return void
     */
    public function test_store_rejects_a_malformed_time(): void
    {
        $dog        = Dog::factory()->create();
        $supplement = Supplement::factory()->create();

        $response = $this->postJson("/api/dogs/{$dog->id}/supplements", [
            'supplement_id' => $supplement->id,
            'dose'          => 1,
            'times'         => ['not-a-time'],
        ]);

        $response->assertUnprocessable()->assertJsonValidationErrors('times.0');
    }

    /**
     * @return void
     */
    public function test_empty_times_means_as_needed(): void
    {
        $dog        = Dog::factory()->create();
        $supplement = Supplement::factory()->create();

        $response = $this->postJson("/api/dogs/{$dog->id}/supplements", [
            'supplement_id' => $supplement->id,
            'dose'          => 1,
            'times'         => [],
        ]);

        $response->assertCreated()->assertJsonPath('data.times', null);
    }

    /**
     * @return void
     */
    public function test_update_edits_an_assignment(): void
    {
        $assignment = DogSupplement::factory()->create(['dose' => 1]);

        $response = $this->putJson("/api/dog-supplements/{$assignment->id}", ['dose' => 2]);

        $response->assertOk()->assertJsonPath('data.dose', '2.00');
    }

    /**
     * @return void
     */
    public function test_destroy_removes_the_assignment(): void
    {
        $assignment = DogSupplement::factory()->create();

        $this->deleteJson("/api/dog-supplements/{$assignment->id}")->assertNoContent();
        $this->assertSoftDeleted('dog_supplements', ['id' => $assignment->id]);
    }

    /**
     * @return void
     */
    public function test_logs_keep_the_supplement_name_after_the_assignment_is_removed(): void
    {
        $assignment = DogSupplement::factory()->create();
        $name       = $assignment->supplement->name;
        SupplementLog::factory()->create([
            'dog_id'            => $assignment->dog_id,
            'dog_supplement_id' => $assignment->id,
        ]);

        $this->deleteJson("/api/dog-supplements/{$assignment->id}")->assertNoContent();

        $this->getJson('/api/supplement-logs')->assertOk()->assertJsonPath('data.0.supplement_name', $name);
        $this->getJson("/api/dogs/{$assignment->dog_id}/supplements")->assertOk()->assertJsonCount(0, 'data');
    }

    /**
     * @param array<string, mixed> $payload  Fields to submit.
     * @param string               $expected Expected schedule_set_at.
     *
     * @return void
     */
    #[DataProvider('assignmentEdits')]
    public function test_schedule_set_at_follows_schedule_changes_only(array $payload, string $expected): void
    {
        Carbon::setTestNow(Carbon::parse('2026-10-01 12:00'));
        $assignment = DogSupplement::factory()->create([
            'frequency'     => 'interval',
            'interval_days' => 2,
            'start_date'    => '2026-10-02',
        ]);

        Carbon::setTestNow(Carbon::parse('2026-10-10 12:00'));
        $this->putJson("/api/dog-supplements/{$assignment->id}", $payload)->assertOk();

        $this->assertDatabaseHas('dog_supplements', ['id' => $assignment->id, 'schedule_set_at' => $expected]);
    }

    /**
     * @return void
     */
    public function test_a_removed_assignment_no_longer_blocks_deleting_its_supplement(): void
    {
        $assignment = DogSupplement::factory()->create();
        $assignment->delete();

        $this->deleteJson("/api/supplements/{$assignment->supplement_id}")->assertNoContent();
    }

    /**
     * @return void
     */
    public function test_a_dose_can_still_be_logged_against_a_removed_assignment(): void
    {
        $assignment = DogSupplement::factory()->create();
        $assignment->delete();

        $this->postJson("/api/dogs/{$assignment->dog_id}/supplement-logs", [
            'dog_supplement_id' => $assignment->id,
            'amount_given'      => 1,
            'unit'              => 'tablet',
        ])->assertCreated();
    }
}
