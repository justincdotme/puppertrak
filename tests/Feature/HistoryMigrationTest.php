<?php

declare(strict_types=1);

namespace Tests\Feature;

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class HistoryMigrationTest extends TestCase
{
    /**
     * The copy needs the schema as it was before these migrations, so this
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

        $this->migrate(false);
    }

    /**
     * @return void
     */
    public function test_existing_pauses_and_schedules_are_carried_over(): void
    {
        $tracked  = $this->insertDog([]);
        $hidden   = $this->insertDog(['hidden_at' => '2026-11-26 06:21:32']);
        $archived = $this->insertDog(['archived_at' => '2026-11-20 10:00:00']);
        $resumed  = $this->insertDog(['tracking_paused_at' => '2026-11-01 08:00:00', 'tracking_resumed_at' => '2026-11-03 09:00:00']);
        $undated  = $this->insertDog(['tracking_resumed_at' => '2026-11-03 09:00:00']);
        $all      = $this->insertDog([
            'tracking_paused_at'  => '2026-11-01 08:00:00',
            'tracking_resumed_at' => '2026-11-03 09:00:00',
            'hidden_at'           => '2026-11-10 08:00:00',
            'archived_at'         => '2026-11-15 08:00:00',
        ]);

        $slotId       = DB::table('dog_feed_times')->insertGetId(['dog_id' => $tracked, 'time' => '07:30:00', 'created_at' => '2026-09-07 10:00:00']);
        $supplementId = DB::table('supplements')->insertGetId(['name' => 'Fish oil']);
        $assignmentId = DB::table('dog_supplements')->insertGetId([
            'dog_id'        => $tracked,
            'supplement_id' => $supplementId,
            'dose'          => 1,
            'unit'          => 'pump',
            'frequency'     => 'daily',
            'created_at'    => '2026-09-07 12:00:00',
            'updated_at'    => '2026-10-01 12:00:00',
        ]);

        $intervalId = DB::table('dog_supplements')->insertGetId([
            'dog_id'        => $tracked,
            'supplement_id' => $supplementId,
            'dose'          => 2,
            'unit'          => 'ml',
            'frequency'     => 'interval',
            'interval_days' => 3,
            'start_date'    => '2026-09-10',
            'created_at'    => '2026-09-08 09:00:00',
            'updated_at'    => null,
        ]);

        $this->migrate(true);

        $pauses = DB::table('dog_tracking_pauses')->orderBy('dog_id')->orderBy('id')->get()
            ->map(fn (object $row): array => [$row->dog_id, $row->kind, $row->started_at, $row->ended_at])
            ->all();

        $this->assertSame([
            [$hidden, 'hidden', '2026-11-26 06:21:32', null],
            [$archived, 'archived', '2026-11-20 10:00:00', null],
            [$resumed, 'hidden', '2026-11-01 08:00:00', '2026-11-03 09:00:00'],
            [$undated, 'hidden', '2026-11-03 00:00:00', '2026-11-03 09:00:00'],
            [$all, 'hidden', '2026-11-01 08:00:00', '2026-11-03 09:00:00'],
            [$all, 'hidden', '2026-11-10 08:00:00', null],
            [$all, 'archived', '2026-11-15 08:00:00', null],
        ], $pauses);

        $this->assertDatabaseHas('dog_feed_times', ['id' => $slotId, 'time' => '07:30:00', 'created_at' => '2026-09-07 10:00:00', 'deleted_at' => null]);
        $this->assertDatabaseHas('dog_supplements', ['id' => $assignmentId, 'deleted_at' => null]);
        $this->assertDatabaseHas('dog_supplement_schedules', [
            'dog_supplement_id' => $assignmentId,
            'frequency'         => 'daily',
            'interval_days'     => null,
            'start_date'        => null,
            'created_at'        => '2026-10-01 12:00:00',
            'deleted_at'        => null,
        ]);

        $this->assertDatabaseHas('dog_supplement_schedules', [
            'dog_supplement_id' => $intervalId,
            'frequency'         => 'interval',
            'interval_days'     => 3,
            'start_date'        => '2026-09-10',
            'created_at'        => '2026-09-08 09:00:00',
            'deleted_at'        => null,
        ]);

        foreach (['frequency', 'interval_days', 'start_date', 'schedule_set_at'] as $column) {
            $this->assertFalse(Schema::hasColumn('dog_supplements', $column), "dog_supplements.{$column} should be dropped");
        }

        foreach (['hidden_at', 'archived_at', 'tracking_paused_at', 'tracking_resumed_at'] as $column) {
            $this->assertFalse(Schema::hasColumn('dogs', $column), "dogs.{$column} should be dropped");
        }
    }

    /**
     * @param boolean $new Whether to run the history migrations or everything before them.
     *
     * @return void
     */
    private function migrate(bool $new): void
    {
        $files = glob(database_path('migrations/*.php')) ?: [];
        sort($files);

        Artisan::call('migrate', [
            '--path' => array_values(array_filter(
                $files,
                fn (string $file): bool => (strcmp(basename($file), '2026_12_12_') >= 0) === $new,
            )),
            '--realpath' => true,
        ]);
    }

    /**
     * @param array<string, mixed> $overrides
     *
     * @return integer
     */
    private function insertDog(array $overrides): int
    {
        return DB::table('dogs')->insertGetId(array_merge([
            'name'                  => 'Legacy',
            'is_neutered_or_spayed' => false,
            'created_at'            => '2026-09-07 10:00:00',
            'updated_at'            => '2026-11-26 06:00:00',
        ], $overrides));
    }
}
