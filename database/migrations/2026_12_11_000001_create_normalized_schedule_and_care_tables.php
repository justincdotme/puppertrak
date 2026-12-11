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
        Schema::create('dog_feed_times', function (Blueprint $table) {
            $table->id();
            $table->foreignId('dog_id')->constrained()->cascadeOnDelete();
            $table->time('time');
            $table->timestamps();
            $table->softDeletes();
            $table->unique(['dog_id', 'time']);
        });

        Schema::create('dog_supplement_times', function (Blueprint $table) {
            $table->id();
            $table->foreignId('dog_supplement_id')->constrained()->cascadeOnDelete();
            $table->time('time');
            $table->timestamps();
            $table->softDeletes();
            $table->unique(['dog_supplement_id', 'time']);
        });

        Schema::create('vets', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('phone')->nullable();
            $table->string('address')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('dog_vet', function (Blueprint $table) {
            $table->id();
            $table->foreignId('dog_id')->constrained()->cascadeOnDelete();
            $table->foreignId('vet_id')->constrained()->restrictOnDelete();
            $table->string('role', 20);
            $table->string('used_for')->nullable();
            $table->text('notes')->nullable();
            $table->date('valid_through')->nullable();
            $table->timestamps();
            $table->softDeletes();
            $table->index(['dog_id', 'role']);
        });

        Schema::create('vaccines', function (Blueprint $table) {
            $table->id();
            $table->string('name')->unique();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('dog_vaccinations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('dog_id')->constrained()->cascadeOnDelete();
            $table->foreignId('vaccine_id')->constrained()->restrictOnDelete();
            $table->date('given_on')->nullable();
            $table->unsignedSmallInteger('interval_months')->nullable();
            $table->string('tag_number')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('dog_weights', function (Blueprint $table) {
            $table->id();
            $table->foreignId('dog_id')->constrained()->cascadeOnDelete();
            $table->decimal('weight', 6, 2);
            $table->string('unit');
            $table->date('measured_on')->nullable();
            $table->boolean('is_estimated')->default(false);
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('dog_treatments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('dog_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->date('treated_on')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::table('feeding_logs', function (Blueprint $table) {
            $table->foreignId('dog_feed_time_id')
                ->nullable()
                ->after('fed_at')
                ->constrained('dog_feed_times')
                ->nullOnDelete();
        });

        Schema::table('dogs', function (Blueprint $table) {
            $table->boolean('date_of_birth_is_estimated')->default(false)->after('date_of_birth');
        });
    }

    /**
     * @return void
     */
    public function down(): void
    {
        Schema::table('dogs', function (Blueprint $table) {
            $table->dropColumn('date_of_birth_is_estimated');
        });

        Schema::table('feeding_logs', function (Blueprint $table) {
            $table->dropConstrainedForeignId('dog_feed_time_id');
        });

        Schema::dropIfExists('dog_treatments');
        Schema::dropIfExists('dog_weights');
        Schema::dropIfExists('dog_vaccinations');
        Schema::dropIfExists('vaccines');
        Schema::dropIfExists('dog_vet');
        Schema::dropIfExists('vets');
        Schema::dropIfExists('dog_supplement_times');
        Schema::dropIfExists('dog_feed_times');
    }
};
