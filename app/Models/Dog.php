<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\DefersRelatedWrites;
use App\Models\Concerns\HasCareRecords;
use App\Services\CareRecords\VaccinationDateWriter;
use App\Services\CareRecords\VetLinkWriter;
use App\Services\CareRecords\WeightWriter;
use App\Services\TimeSlotSync;
use Carbon\CarbonInterface;
use Database\Factories\DogFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

#[Fillable([
    'name',
    'breed',
    'date_of_birth',
    'age_years',
    'age_years_recorded_on',
    'sex',
    'is_neutered_or_spayed',
    'weight',
    'weight_unit',
    'color_markings',
    'microchip_number',
    'rabies_vaccine_date',
    'da2pp_vaccine_date',
    'other_vaccines',
    'allergies',
    'medical_conditions',
    'current_medications',
    'primary_vet_name',
    'primary_vet_phone',
    'primary_vet_address',
    'emergency_vet_name',
    'emergency_vet_phone',
    'emergency_vet_address',
    'owner_name',
    'owner_phone',
    'notes',
    'feed_times',
    'feeding_instructions',
    'archived_at',
    'hidden_at',
    'tracking_paused_at',
    'tracking_resumed_at',
])]
class Dog extends Model
{
    use DefersRelatedWrites;
    use HasCareRecords;
    /** @use HasFactory<DogFactory> */
    use HasFactory;

    /**
     * @return void
     */
    protected static function booted(): void
    {
        static::saving(function (Dog $dog): void {
            if ($dog->isDirty('age_years')) {
                $dog->stampAgeYears();
            }
        });

        // A schedule set at creation is dated to the dog's creation, so it
        // never reads as a same-day schedule change. Later saves use the
        // current time.
        static::created(function (Dog $dog): void {
            $dog->flushDeferredWrites($dog->created_at);
        });

        static::saved(function (Dog $dog): void {
            $dog->flushDeferredWrites();
        });
    }

    /**
     * @return HasMany<FeedingPlan, $this>
     */
    public function feedingPlans(): HasMany
    {
        return $this->hasMany(FeedingPlan::class);
    }

    /**
     * @return HasMany<FeedingLog, $this>
     */
    public function feedingLogs(): HasMany
    {
        return $this->hasMany(FeedingLog::class);
    }

    /**
     * @return HasMany<DogFeedTime, $this>
     */
    public function feedTimeSlots(): HasMany
    {
        return $this->hasMany(DogFeedTime::class);
    }

    /**
     * @return HasMany<DogSupplement, $this>
     */
    public function dogSupplements(): HasMany
    {
        return $this->hasMany(DogSupplement::class);
    }

    /**
     * @return HasMany<SupplementLog, $this>
     */
    public function supplementLogs(): HasMany
    {
        return $this->hasMany(SupplementLog::class);
    }

    /**
     * @return HasMany<HealthNote, $this>
     */
    public function healthNotes(): HasMany
    {
        return $this->hasMany(HealthNote::class);
    }

    /**
     * @param Builder<Dog> $query
     *
     * @return Builder<Dog>
     */
    public function scopeActive(Builder $query): Builder
    {
        return $query->whereNull('archived_at');
    }

    /**
     * @param Builder<Dog> $query
     *
     * @return Builder<Dog>
     */
    public function scopeVisible(Builder $query): Builder
    {
        return $query->whereNull('hidden_at');
    }

    /**
     * Re-saving the age the edit form displayed must not move the anchor, or the
     * dog would lose the part of a year since the age was first recorded.
     *
     * @return void
     */
    protected function stampAgeYears(): void
    {
        if ($this->age_years === null) {
            $this->age_years_recorded_on = null;

            return;
        }

        $originalAge        = $this->getOriginal('age_years');
        $originalRecordedOn = $this->getOriginal('age_years_recorded_on');

        $unchanged = $originalAge !== null
            && $originalRecordedOn !== null
            && (int) $originalAge + (int) Carbon::parse($originalRecordedOn)->diffInYears(today()) === (int) $this->age_years;

        if ($unchanged) {
            $this->age_years             = $originalAge;
            $this->age_years_recorded_on = $originalRecordedOn;

            return;
        }

        $this->age_years_recorded_on = today();
    }

    /**
     * A real birth date wins; otherwise the recorded age grows by the full years
     * since it was entered.
     *
     * @return Attribute<int|null, never>
     */
    protected function age(): Attribute
    {
        return Attribute::get(function (): ?int {
            if ($this->date_of_birth !== null) {
                return $this->date_of_birth->age;
            }

            if ($this->age_years === null) {
                return null;
            }

            if ($this->age_years_recorded_on === null) {
                return $this->age_years;
            }

            return $this->age_years + (int) $this->age_years_recorded_on->diffInYears(today());
        });
    }

    /**
     * @return Attribute<array<int, string>|null, array<int, string>|null>
     */
    protected function feedTimes(): Attribute
    {
        return $this->deferredAttribute('feed_times', function (): ?array {
            $labels = $this->feedTimeSlots
                ->map(fn (DogFeedTime $slot): string => $slot->label())
                ->sort()
                ->values()
                ->all();

            return $labels === [] ? null : $labels;
        });
    }

    /**
     * The moment the feeding schedule last changed. Removing and restoring a
     * slot both touch its row, so the newest row timestamp is that moment.
     *
     * @return Attribute<Carbon|null, never>
     */
    protected function feedTimesSetAt(): Attribute
    {
        return Attribute::get(function (): ?Carbon {
            $latest = $this->feedTimeSlots()->withTrashed()->max('updated_at');

            return $latest === null ? null : Carbon::parse($latest);
        });
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'date_of_birth'         => 'date',
            'age_years_recorded_on' => 'date',
            'is_neutered_or_spayed' => 'boolean',
            'archived_at'           => 'datetime',
            'hidden_at'             => 'datetime',
            'tracking_paused_at'    => 'datetime',
            'tracking_resumed_at'   => 'datetime',
        ];
    }

    /**
     * @param CarbonInterface|null $stamp Timestamp for new slot rows instead of now.
     *
     * @return void
     */
    private function flushDeferredWrites(?CarbonInterface $stamp = null): void
    {
        $writes = $this->pullDeferredWrites();

        if ($writes === []) {
            return;
        }

        if (array_key_exists('feed_times', $writes)) {
            app(TimeSlotSync::class)->sync($this->feedTimeSlots(), $writes['feed_times'] ?? [], $stamp);
        }

        app(WeightWriter::class)->write($this, $writes);

        foreach ([Vaccine::RABIES => 'rabies_vaccine_date', Vaccine::DA2PP => 'da2pp_vaccine_date'] as $vaccineName => $key) {
            if (array_key_exists($key, $writes)) {
                app(VaccinationDateWriter::class)->write($this, $vaccineName, $writes[$key]);
            }
        }

        foreach ([DogVet::ROLE_PRIMARY, DogVet::ROLE_EMERGENCY] as $role) {
            app(VetLinkWriter::class)->write($this, $role, $writes);
        }

        $this->unsetRelation('feedTimeSlots')
            ->unsetRelation('weights')
            ->unsetRelation('vaccinations')
            ->unsetRelation('vetLinks');
    }
}
