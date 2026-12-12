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
        Schema::table('dogs', function (Blueprint $table): void {
            $table->dropColumn(['archived_at', 'hidden_at', 'tracking_paused_at', 'tracking_resumed_at']);
        });
    }

    /**
     * Restores the columns without their data. The pre-migration backup is the
     * way back.
     *
     * @return void
     */
    public function down(): void
    {
        Schema::table('dogs', function (Blueprint $table): void {
            $table->timestamp('archived_at')->nullable();
            $table->timestamp('hidden_at')->nullable();
            $table->timestamp('tracking_paused_at')->nullable();
            $table->timestamp('tracking_resumed_at')->nullable();
        });
    }
};
