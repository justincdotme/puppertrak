<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Dog;
use App\Models\DogVaccination;
use App\Models\DogWeight;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class DogCareRecordsTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @return array<string, array{0: array<string, mixed>, 1: string|null, 2: string, 3: int}>
     */
    public static function weightEdits(): array
    {
        return [
            'new value adds a measurement'   => [['weight' => 21.5], '21.50', 'lb', 2],
            'same value adds nothing'        => [['weight' => 20, 'weight_unit' => 'lb'], '20.00', 'lb', 1],
            'unit change adds a measurement' => [['weight_unit' => 'kg'], '20.00', 'kg', 2],
            'null clears the measurements'   => [['weight' => null], null, 'lb', 0],
        ];
    }

    /**
     * @return array<string, array{0: string|null, 1: string|null, 2: int}>
     */
    public static function vaccinationDateEdits(): array
    {
        return [
            'later date records a new shot'      => ['2026-06-01', '2026-06-01', 2],
            'earlier date corrects the latest'   => ['2025-05-01', '2025-05-01', 1],
            'same date changes nothing'          => ['2025-06-01', '2025-06-01', 1],
            'null removes the vaccine from view' => [null, null, 0],
        ];
    }

    /**
     * @param array<string, mixed> $payload          Fields submitted.
     * @param string|null          $expectedWeight   Weight read back.
     * @param string               $expectedUnit     Unit read back.
     * @param integer              $expectedLiveRows Measurements left on the dog.
     *
     * @return void
     */
    #[DataProvider('weightEdits')]
    public function test_weight_edits_become_measurements(array $payload, ?string $expectedWeight, string $expectedUnit, int $expectedLiveRows): void
    {
        $dog = Dog::factory()->create(['weight' => '20.00', 'weight_unit' => 'lb']);

        $this->putJson("/api/dogs/{$dog->id}", $payload)
            ->assertOk()
            ->assertJsonPath('data.weight', $expectedWeight)
            ->assertJsonPath('data.weight_unit', $expectedUnit);

        $this->assertSame($expectedLiveRows, DogWeight::where('dog_id', $dog->id)->count());
    }

    /**
     * A measurement with no date must not outrank a dated one, or migrated
     * weights of unknown age would hide real readings.
     *
     * @return void
     */
    public function test_current_weight_is_the_latest_dated_measurement(): void
    {
        $dog = Dog::factory()->create(['weight' => null]);

        DogWeight::create(['dog_id' => $dog->id, 'weight' => 30, 'unit' => 'lb', 'measured_on' => null]);
        DogWeight::create(['dog_id' => $dog->id, 'weight' => 25, 'unit' => 'lb', 'measured_on' => '2026-01-10']);
        DogWeight::create(['dog_id' => $dog->id, 'weight' => 22, 'unit' => 'lb', 'measured_on' => '2025-06-01']);

        $this->getJson("/api/dogs/{$dog->id}")->assertOk()->assertJsonPath('data.weight', '25.00');
    }

    /**
     * @param string|null $submitted        Date submitted.
     * @param string|null $expectedDate     Date read back.
     * @param integer     $expectedLiveRows Vaccination rows left on the dog.
     *
     * @return void
     */
    #[DataProvider('vaccinationDateEdits')]
    public function test_vaccination_date_edits(?string $submitted, ?string $expectedDate, int $expectedLiveRows): void
    {
        $dog = Dog::factory()->create(['rabies_vaccine_date' => '2025-06-01', 'da2pp_vaccine_date' => null]);

        $this->putJson("/api/dogs/{$dog->id}", ['rabies_vaccine_date' => $submitted])
            ->assertOk()
            ->assertJsonPath('data.rabies_vaccine_date', $expectedDate)
            ->assertJsonPath('data.da2pp_vaccine_date', null);

        $this->assertSame($expectedLiveRows, DogVaccination::where('dog_id', $dog->id)->count());
    }

    /**
     * A tag number belongs to the shot it came with, so a booster must not
     * inherit or overwrite it.
     *
     * @return void
     */
    public function test_a_later_shot_leaves_the_earlier_shot_and_its_tag_intact(): void
    {
        $dog   = Dog::factory()->create(['rabies_vaccine_date' => '2025-06-01', 'da2pp_vaccine_date' => null]);
        $first = DogVaccination::where('dog_id', $dog->id)->firstOrFail();
        $first->update(['tag_number' => '25000001']);

        $this->putJson("/api/dogs/{$dog->id}", ['rabies_vaccine_date' => '2026-06-01'])->assertOk();

        $first->refresh();

        $this->assertSame('2025-06-01', $first->given_on?->format('Y-m-d'));
        $this->assertSame('25000001', $first->tag_number);
    }
}
