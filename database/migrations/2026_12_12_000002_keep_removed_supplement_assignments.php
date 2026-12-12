<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * An assignment's last edit is never earlier than its last schedule change,
     * so starting from it cannot invent a missed dose.
     *
     * @return void
     */
    public function up(): void
    {
        Schema::table('dog_supplements', function (Blueprint $table): void {
            $table->dateTime('schedule_set_at')->nullable()->after('start_date');
            $table->softDeletes();
        });

        DB::table('dog_supplements')->update(['schedule_set_at' => DB::raw('COALESCE(updated_at, created_at)')]);
    }

    /**
     * @return void
     */
    public function down(): void
    {
        Schema::table('dog_supplements', function (Blueprint $table): void {
            $table->dropColumn('schedule_set_at');
            $table->dropSoftDeletes();
        });
    }
};
