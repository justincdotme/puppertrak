<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * @return void
     */
    public function up(): void
    {
        Schema::table('dogs', function (Blueprint $table) {
            $table->dropColumn([
                'feed_times',
                'feed_times_set_at',
                'meta',
                'weight',
                'weight_unit',
                'rabies_vaccine_date',
                'da2pp_vaccine_date',
                'primary_vet_name',
                'primary_vet_phone',
                'primary_vet_address',
                'emergency_vet_name',
                'emergency_vet_phone',
                'emergency_vet_address',
            ]);
        });

        Schema::table('dog_supplements', function (Blueprint $table) {
            $table->dropColumn('times');
        });

        Schema::table('feeding_logs', function (Blueprint $table) {
            $table->dropColumn('feed_time');
        });
    }

    /**
     * Restores the columns without their data. The values live in the
     * normalized tables, and the pre-migration backup is the way back.
     *
     * @return void
     */
    public function down(): void
    {
        Schema::table('feeding_logs', function (Blueprint $table) {
            $table->string('feed_time')->nullable();
        });

        Schema::table('dog_supplements', function (Blueprint $table) {
            $table->json('times')->nullable();
        });

        Schema::table('dogs', function (Blueprint $table) {
            $table->json('feed_times')->nullable();
            $table->dateTime('feed_times_set_at')->nullable();
            $table->json('meta')->nullable();
            $table->decimal('weight', 6, 2)->nullable();
            $table->string('weight_unit')->default('lb');
            $table->date('rabies_vaccine_date')->nullable();
            $table->date('da2pp_vaccine_date')->nullable();
            $table->string('primary_vet_name')->nullable();
            $table->string('primary_vet_phone')->nullable();
            $table->string('primary_vet_address')->nullable();
            $table->string('emergency_vet_name')->nullable();
            $table->string('emergency_vet_phone')->nullable();
            $table->string('emergency_vet_address')->nullable();
        });
    }
};
