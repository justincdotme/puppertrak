<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Each assignment starts with one version dated from its last schedule
     * change, because earlier schedules were overwritten and cannot be recovered.
     *
     * @return void
     */
    public function up(): void
    {
        Schema::create('dog_supplement_schedules', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('dog_supplement_id')->constrained()->cascadeOnDelete();
            $table->string('frequency', 20);
            $table->unsignedSmallInteger('interval_days')->nullable();
            $table->date('start_date')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        $since = DB::raw('COALESCE(schedule_set_at, created_at, CURRENT_TIMESTAMP)');

        DB::table('dog_supplement_schedules')->insertUsing(
            ['dog_supplement_id', 'frequency', 'interval_days', 'start_date', 'created_at', 'updated_at'],
            DB::table('dog_supplements')->select(['id', 'frequency', 'interval_days', 'start_date', $since, $since]),
        );

        Schema::table('dog_supplements', function (Blueprint $table): void {
            $table->dropColumn(['frequency', 'interval_days', 'start_date', 'schedule_set_at']);
        });
    }

    /**
     * @return void
     */
    public function down(): void
    {
        Schema::table('dog_supplements', function (Blueprint $table): void {
            $table->string('frequency', 20)->default('as_needed')->after('unit');
            $table->unsignedSmallInteger('interval_days')->nullable()->after('frequency');
            $table->date('start_date')->nullable()->after('interval_days');
            $table->dateTime('schedule_set_at')->nullable()->after('start_date');
        });

        $current = DB::table('dog_supplement_schedules')->whereNull('deleted_at')->orderBy('id')->get();

        foreach ($current as $version) {
            DB::table('dog_supplements')->where('id', $version->dog_supplement_id)->update([
                'frequency'       => $version->frequency,
                'interval_days'   => $version->interval_days,
                'start_date'      => $version->start_date,
                'schedule_set_at' => $version->created_at,
            ]);
        }

        Schema::dropIfExists('dog_supplement_schedules');
    }
};
