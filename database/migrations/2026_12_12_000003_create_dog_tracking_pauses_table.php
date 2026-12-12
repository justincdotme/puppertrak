<?php

declare(strict_types=1);

use Carbon\Carbon;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * @return void
     */
    public function up(): void
    {
        Schema::create('dog_tracking_pauses', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('dog_id')->constrained()->cascadeOnDelete();
            $table->string('kind', 20);
            $table->dateTime('started_at');
            $table->dateTime('ended_at')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        foreach (DB::table('dogs')->orderBy('id')->get() as $dog) {
            if ($dog->tracking_resumed_at !== null) {
                // Early rows recorded only the resume, which the dashboard read
                // as paused since midnight.
                $startedAt = $dog->tracking_paused_at
                    ?? Carbon::parse($dog->tracking_resumed_at)->startOfDay()->toDateTimeString();

                $this->insertPause($dog->id, 'hidden', $startedAt, $dog->tracking_resumed_at);
            }

            if ($dog->hidden_at !== null) {
                $this->insertPause($dog->id, 'hidden', $dog->hidden_at, null);
            }

            if ($dog->archived_at !== null) {
                $this->insertPause($dog->id, 'archived', $dog->archived_at, null);
            }
        }
    }

    /**
     * @return void
     */
    public function down(): void
    {
        Schema::dropIfExists('dog_tracking_pauses');
    }

    /**
     * @param integer     $dogId
     * @param string      $kind
     * @param string      $startedAt
     * @param string|null $endedAt
     *
     * @return void
     */
    private function insertPause(int $dogId, string $kind, string $startedAt, ?string $endedAt): void
    {
        DB::table('dog_tracking_pauses')->insert([
            'dog_id'     => $dogId,
            'kind'       => $kind,
            'started_at' => $startedAt,
            'ended_at'   => $endedAt,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
};
