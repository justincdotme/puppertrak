<?php

declare(strict_types=1);

namespace Tests\Feature;

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\TestCase;

class NormalizeSchemaMigrationTest extends TestCase
{
    /**
     * The copy has to run against the schema as it was before these migrations, so this
     * class builds its own database and does not share the suite's.
     *
     * @return void
     */
    protected function setUp(): void
    {
        parent::setUp();

        config([
            'database.connections.legacy' => [
                'driver'                  => 'sqlite',
                'database'                => ':memory:',
                'prefix'                  => '',
                'foreign_key_constraints' => true,
            ],
            'database.default' => 'legacy',
        ]);

        Artisan::call('migrate', ['--path' => $this->migrationFiles(false), '--realpath' => true]);
    }

    /**
     * @return array<string, array{0: list<array<string, mixed>>, 1: string}>
     */
    public static function unplaceableData(): array
    {
        return [
            'unknown meta key' => [
                [['meta' => ['favorite_toy' => 'ball']]],
                "unknown key 'favorite_toy' in meta",
            ],
            'unknown key inside a vaccine entry' => [
                [['meta' => ['vaccines' => [['name' => 'Rabies', 'lot' => 'A1']]]]],
                "unknown key 'lot' in meta.vaccines",
            ],
            'interval that is not a number of years' => [
                [['meta' => ['vaccines' => [['name' => 'Rabies', 'given' => '2026-06-07', 'interval' => 'every spring']]]]],
                "interval 'every spring'",
            ],
            'due date that disagrees with given date plus interval' => [
                [['meta' => ['vaccines' => [['name' => 'Rabies', 'given' => '2026-06-07', 'interval' => '3 year', 'due' => '2028-06-07']]]]],
                'due date 2028-06-07',
            ],
            'rabies tag with no rabies vaccination' => [
                [['meta' => ['rabies_tag' => '123']]],
                'rabies tag',
            ],
            'flat weight that conflicts with the latest measurement' => [
                [['weight' => '15.00', 'meta' => ['weights' => [['weight' => 13.1, 'unit' => 'lb', 'measured_on' => '2026-06-28']]]]],
                'flat weight 15.00 lb',
            ],
            'vet phone with no vet name' => [
                [['primary_vet_phone' => '555-0101']],
                'primary vet phone or address with no name',
            ],
            'one vet name with two phones' => [
                [
                    ['primary_vet_name' => 'Oak Street Vet', 'primary_vet_phone' => '555-0101'],
                    ['primary_vet_name' => 'Oak Street Vet', 'primary_vet_phone' => '555-0202'],
                ],
                "vet 'Oak Street Vet' has two different phone values",
            ],
            'emergency note with no vet to attach to' => [
                [['meta' => ['emergency_vet_note' => ['scope' => 'temporary']]]],
                'emergency vet note',
            ],
        ];
    }

    /**
     * @return void
     */
    public function test_every_legacy_value_lands_in_the_normalized_tables(): void
    {
        $fullDog = $this->insertDog([
            'feed_times'          => json_encode(['07:30', '17:00']),
            'feed_times_set_at'   => '2026-09-08 09:00:00',
            'weight'              => '13.10',
            'rabies_vaccine_date' => '2026-06-07',
            'da2pp_vaccine_date'  => '2026-06-28',
            'primary_vet_name'    => 'Orchards Veterinary Clinic',
            'primary_vet_phone'   => '(360) 803-8159',
            'primary_vet_address' => '6307 NE 117th Ave F',
            'emergency_vet_name'  => 'Pacific Northwest Pet ER',
            'emergency_vet_phone' => '(360) 635-5302',
            'meta'                => json_encode([
                'weights' => [
                    ['unit' => 'lb', 'weight' => 12, 'estimated' => true, 'measured_on' => '2026-06-07'],
                    ['unit' => 'lb', 'weight' => 13.1, 'measured_on' => '2026-06-28'],
                ],
                'vaccines' => [
                    ['due' => '2029-06-07', 'name' => 'Rabies', 'given' => '2026-06-07', 'interval' => '3 year'],
                    ['due' => '2029-06-28', 'name' => 'DHPP', 'note' => 'recorded in da2pp_vaccine_date', 'given' => '2026-06-28', 'interval' => '3 year'],
                    ['due' => null, 'name' => 'Bordetella', 'note' => 'date not stated', 'given' => null, 'interval' => '1 year'],
                ],
                'rabies_tag'    => '26578993',
                'treatments'    => [['date' => '2024-09-29', 'name' => 'Deworming']],
                'vet_providers' => [
                    ['name' => 'Vetco', 'used_for' => 'vaccines only'],
                    ['name' => 'MedVet', 'phone' => '(360) 839-2704', 'address' => '2913 NE 72nd Dr', 'used_for' => 'emergency backup'],
                ],
                'emergency_vet_note'      => ['scope' => 'temporary', 'reason' => 'returns home', 'valid_through' => '2026-09-21'],
                'date_of_birth_estimated' => true,
            ]),
        ]);

        $plainDog = $this->insertDog([
            'weight'              => '12.00',
            'primary_vet_name'    => ' orchards veterinary clinic ',
            'primary_vet_phone'   => '(360) 803-8159',
            'primary_vet_address' => '6307 NE 117th Ave F',
        ]);

        $scheduledLog = $this->insertFeedingLog($fullDog, '07:30');
        $staleLog     = $this->insertFeedingLog($fullDog, '12:00');
        $looseLog     = $this->insertFeedingLog($fullDog, null);

        $supplementId = DB::table('supplements')->insertGetId(['name' => 'Fish oil']);
        $timed        = $this->insertAssignment($fullDog, $supplementId, json_encode(['17:00']));
        $untimed      = $this->insertAssignment($fullDog, $supplementId, null);

        Artisan::call('migrate', ['--path' => $this->migrationFiles(true), '--realpath' => true]);

        $this->assertDatabaseHas('dog_feed_times', ['dog_id' => $fullDog, 'time' => '07:30:00', 'updated_at' => '2026-09-08 09:00:00', 'deleted_at' => null]);
        $this->assertDatabaseHas('dog_feed_times', ['dog_id' => $fullDog, 'time' => '17:00:00', 'deleted_at' => null]);
        $this->assertDatabaseHas('dog_feed_times', [
            'dog_id'     => $fullDog,
            'time'       => '12:00:00',
            'created_at' => '2026-09-07 10:00:00',
            'updated_at' => '2026-09-08 09:00:00',
            'deleted_at' => '2026-09-08 09:00:00',
        ]);
        $this->assertSame(0, DB::table('dog_feed_times')->where('dog_id', $plainDog)->count());

        $slotTime = fn (int $logId): ?string => DB::table('feeding_logs')
            ->leftJoin('dog_feed_times', 'dog_feed_times.id', '=', 'feeding_logs.dog_feed_time_id')
            ->where('feeding_logs.id', $logId)
            ->value('dog_feed_times.time');

        $this->assertSame('07:30:00', $slotTime($scheduledLog));
        $this->assertSame('12:00:00', $slotTime($staleLog));
        $this->assertNull($slotTime($looseLog));

        $this->assertDatabaseHas('dog_supplement_times', ['dog_supplement_id' => $timed, 'time' => '17:00:00']);
        $this->assertSame(0, DB::table('dog_supplement_times')->where('dog_supplement_id', $untimed)->count());

        $this->assertSame(4, DB::table('vets')->count());
        $orchards = DB::table('vets')->where('name', 'Orchards Veterinary Clinic')->value('id');
        $medVet   = DB::table('vets')->where('name', 'MedVet')->value('id');
        $this->assertDatabaseHas('dog_vet', ['dog_id' => $fullDog, 'vet_id' => $orchards, 'role' => 'primary']);
        $this->assertDatabaseHas('dog_vet', ['dog_id' => $plainDog, 'vet_id' => $orchards, 'role' => 'primary']);
        $this->assertDatabaseHas('dog_vet', ['dog_id' => $fullDog, 'role' => 'emergency']);
        $this->assertDatabaseHas('dog_vet', ['dog_id' => $fullDog, 'role' => 'other', 'used_for' => 'vaccines only']);
        $this->assertDatabaseHas('dog_vet', [
            'dog_id'        => $fullDog,
            'vet_id'        => $medVet,
            'role'          => 'other',
            'used_for'      => 'emergency backup',
            'notes'         => 'temporary; returns home',
            'valid_through' => '2026-09-21',
        ]);

        $vaccineId = fn (string $name): mixed => DB::table('vaccines')->where('name', $name)->value('id');

        $this->assertSame(3, DB::table('dog_vaccinations')->where('dog_id', $fullDog)->count());
        $this->assertDatabaseHas('dog_vaccinations', [
            'dog_id'          => $fullDog,
            'vaccine_id'      => $vaccineId('Rabies'),
            'given_on'        => '2026-06-07',
            'interval_months' => 36,
            'tag_number'      => '26578993',
        ]);
        $this->assertDatabaseHas('dog_vaccinations', [
            'dog_id'          => $fullDog,
            'vaccine_id'      => $vaccineId('DA2PP'),
            'given_on'        => '2026-06-28',
            'interval_months' => 36,
            'notes'           => 'Listed as DHPP; recorded in da2pp_vaccine_date',
        ]);
        $this->assertDatabaseHas('dog_vaccinations', [
            'dog_id'          => $fullDog,
            'vaccine_id'      => $vaccineId('Bordetella'),
            'given_on'        => null,
            'interval_months' => 12,
            'notes'           => 'date not stated',
        ]);
        $this->assertNull($vaccineId('DHPP'));

        $this->assertSame(2, DB::table('dog_weights')->where('dog_id', $fullDog)->count());
        $this->assertDatabaseHas('dog_weights', ['dog_id' => $fullDog, 'weight' => 12, 'measured_on' => '2026-06-07', 'is_estimated' => true]);
        $this->assertDatabaseHas('dog_weights', ['dog_id' => $fullDog, 'weight' => 13.1, 'measured_on' => '2026-06-28', 'is_estimated' => false]);
        $this->assertDatabaseHas('dog_weights', ['dog_id' => $plainDog, 'weight' => 12, 'unit' => 'lb', 'measured_on' => null]);

        $this->assertDatabaseHas('dog_treatments', ['dog_id' => $fullDog, 'name' => 'Deworming', 'treated_on' => '2024-09-29']);
        $this->assertDatabaseHas('dogs', ['id' => $fullDog, 'date_of_birth_is_estimated' => true]);
        $this->assertDatabaseHas('dogs', ['id' => $plainDog, 'date_of_birth_is_estimated' => false]);

        foreach (['feed_times', 'feed_times_set_at', 'meta', 'weight', 'weight_unit', 'rabies_vaccine_date', 'da2pp_vaccine_date', 'primary_vet_name', 'emergency_vet_address'] as $column) {
            $this->assertFalse(Schema::hasColumn('dogs', $column), "dogs.{$column} should be dropped");
        }

        $this->assertFalse(Schema::hasColumn('dog_supplements', 'times'));
        $this->assertFalse(Schema::hasColumn('feeding_logs', 'feed_time'));
    }

    /**
     * @param list<array<string, mixed>> $dogs            Legacy dog rows, with meta as an array.
     * @param string                     $expectedMessage Fragment of the abort message.
     *
     * @return void
     */
    #[DataProvider('unplaceableData')]
    public function test_the_copy_stops_on_data_it_cannot_place(array $dogs, string $expectedMessage): void
    {
        foreach ($dogs as $dog) {
            if (isset($dog['meta'])) {
                $dog['meta'] = json_encode($dog['meta']);
            }

            $this->insertDog($dog);
        }

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage($expectedMessage);

        Artisan::call('migrate', ['--path' => $this->migrationFiles(true), '--realpath' => true]);
    }

    /**
     * @param boolean $normalization Whether to return the normalization migrations or everything before them.
     *
     * @return list<string>
     */
    private function migrationFiles(bool $normalization): array
    {
        $files = glob(database_path('migrations/*.php')) ?: [];
        sort($files);

        return array_values(array_filter(
            $files,
            fn (string $file): bool => $normalization
                ? str_contains(basename($file), '2026_12_11_')
                : strcmp(basename($file), '2026_12_11_') < 0,
        ));
    }

    /**
     * @param array<string, mixed> $overrides
     *
     * @return integer
     */
    private function insertDog(array $overrides = []): int
    {
        return DB::table('dogs')->insertGetId(array_merge([
            'name'                  => 'Legacy',
            'is_neutered_or_spayed' => false,
            'weight_unit'           => 'lb',
            'created_at'            => '2026-09-07 10:00:00',
            'updated_at'            => '2026-11-26 06:00:00',
        ], $overrides));
    }

    /**
     * @param integer     $dogId
     * @param string|null $feedTime
     *
     * @return integer
     */
    private function insertFeedingLog(int $dogId, ?string $feedTime): int
    {
        return DB::table('feeding_logs')->insertGetId([
            'dog_id'      => $dogId,
            'amount'      => 1,
            'unit'        => 'cup',
            'fed_at'      => '2026-12-01 07:35:00',
            'feed_time'   => $feedTime,
            'was_skipped' => false,
        ]);
    }

    /**
     * @param integer     $dogId
     * @param integer     $supplementId
     * @param string|null $times        JSON array or null.
     *
     * @return integer
     */
    private function insertAssignment(int $dogId, int $supplementId, ?string $times): int
    {
        return DB::table('dog_supplements')->insertGetId([
            'dog_id'        => $dogId,
            'supplement_id' => $supplementId,
            'dose'          => 1,
            'unit'          => 'pump',
            'times'         => $times,
            'frequency'     => $times === null ? 'as_needed' : 'daily',
            'created_at'    => '2026-09-10 08:00:00',
            'updated_at'    => '2026-09-10 08:00:00',
        ]);
    }
}
