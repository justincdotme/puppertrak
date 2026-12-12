<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** @var array<string, string> */
    private const OWNERS = [
        'dog_feed_times'       => 'dog_id',
        'dog_supplement_times' => 'dog_supplement_id',
    ];

    /**
     * The old index goes last because MySQL needs one on the foreign key at all
     * times.
     *
     * @return void
     */
    public function up(): void
    {
        foreach (self::OWNERS as $tableName => $owner) {
            Schema::table($tableName, function (Blueprint $table): void {
                $table->time('live_time')->nullable()->virtualAs('CASE WHEN `deleted_at` IS NULL THEN `time` END');
            });

            Schema::table($tableName, function (Blueprint $table) use ($owner): void {
                $table->unique([$owner, 'live_time']);
            });

            Schema::table($tableName, function (Blueprint $table) use ($owner): void {
                $table->dropUnique([$owner, 'time']);
            });
        }
    }

    /**
     * Fails when a time has been re-added since, because the old index cannot
     * hold both rows.
     *
     * @return void
     */
    public function down(): void
    {
        foreach (self::OWNERS as $tableName => $owner) {
            Schema::table($tableName, function (Blueprint $table) use ($owner): void {
                $table->unique([$owner, 'time']);
            });

            Schema::table($tableName, function (Blueprint $table) use ($owner): void {
                $table->dropUnique([$owner, 'live_time']);
            });

            Schema::table($tableName, function (Blueprint $table): void {
                $table->dropColumn('live_time');
            });
        }
    }
};
