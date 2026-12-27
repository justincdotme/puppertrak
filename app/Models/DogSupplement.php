<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\DefersRelatedWrites;
use App\Models\Concerns\HasLifetime;
use App\Services\TimeSlotSync;
use Carbon\CarbonInterface;
use Database\Factories\DogSupplementFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

#[Fillable(['dog_id', 'supplement_id', 'dose', 'unit', 'times', 'frequency', 'interval_days', 'start_date', 'notes'])]
class DogSupplement extends Model
{
    use DefersRelatedWrites;
    /** @use HasFactory<DogSupplementFactory> */
    use HasFactory;
    use HasLifetime;

    private const array SCHEDULE_FIELDS = ['frequency', 'interval_days', 'start_date'];

    /**
     * @return void
     */
    protected static function booted(): void
    {
        // Rows written at creation start with the assignment. Later ones start now.
        static::created(function (DogSupplement $assignment): void {
            $assignment->flushDeferredWrites($assignment->created_at);
        });

        static::saved(function (DogSupplement $assignment): void {
            $assignment->flushDeferredWrites();
        });
    }

    /**
     * @return BelongsTo<Dog, $this>
     */
    public function dog(): BelongsTo
    {
        return $this->belongsTo(Dog::class);
    }

    /**
     * Soft-deleted supplements still resolve here so existing assignments
     * keep showing the supplement's name.
     *
     * @return BelongsTo<Supplement, $this>
     */
    public function supplement(): BelongsTo
    {
        return $this->belongsTo(Supplement::class)->withTrashed();
    }

    /**
     * @return HasMany<DogSupplementTime, $this>
     */
    public function timeSlots(): HasMany
    {
        return $this->hasMany(DogSupplementTime::class);
    }

    /**
     * Ended versions are included because past days are read against them.
     *
     * @return HasMany<DogSupplementSchedule, $this>
     */
    public function schedules(): HasMany
    {
        return $this->hasMany(DogSupplementSchedule::class)->withTrashed()->orderBy('created_at')->orderBy('id');
    }

    /**
     * @return DogSupplementSchedule|null
     */
    public function currentSchedule(): ?DogSupplementSchedule
    {
        return $this->schedules->first(fn (DogSupplementSchedule $version): bool => ! $version->trashed());
    }

    /**
     * @param CarbonInterface $at
     *
     * @return DogSupplementSchedule|null
     */
    public function scheduleAt(CarbonInterface $at): ?DogSupplementSchedule
    {
        return $this->schedules->first(fn (DogSupplementSchedule $version): bool => $version->wasLiveAt($at));
    }

    /**
     * @return boolean
     */
    public function isAsNeeded(): bool
    {
        return ($this->frequency ?? 'as_needed') === 'as_needed';
    }

    /**
     * @return Attribute<string|null, string|null>
     */
    protected function frequency(): Attribute
    {
        return $this->deferredAttribute('frequency', fn (): ?string => $this->currentSchedule()?->frequency);
    }

    /**
     * @return Attribute<int|null, int|null>
     */
    protected function intervalDays(): Attribute
    {
        return $this->deferredAttribute('interval_days', fn (): ?int => $this->currentSchedule()?->interval_days);
    }

    /**
     * @return Attribute<CarbonInterface|null, CarbonInterface|string|null>
     */
    protected function startDate(): Attribute
    {
        return $this->deferredAttribute('start_date', fn (): ?CarbonInterface => $this->currentSchedule()?->start_date);
    }

    /**
     * @return Attribute<array<int, string>|null, array<int, string>|null>
     */
    protected function times(): Attribute
    {
        return $this->deferredAttribute('times', function (): ?array {
            $labels = $this->timeSlots
                ->reject(fn (DogSupplementTime $slot): bool => $slot->trashed())
                ->map(fn (DogSupplementTime $slot): string => $slot->label())
                ->sort()
                ->values()
                ->all();

            return $labels === [] ? null : $labels;
        });
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'dose' => 'decimal:2',
        ];
    }

    /**
     * @param CarbonInterface|null $stamp Timestamp for new rows instead of now.
     *
     * @return void
     */
    private function flushDeferredWrites(?CarbonInterface $stamp = null): void
    {
        $writes = $this->pullDeferredWrites();

        $this->syncSchedule(array_intersect_key($writes, array_flip(self::SCHEDULE_FIELDS)), $stamp);

        if (array_key_exists('times', $writes)) {
            app(TimeSlotSync::class)->sync($this->timeSlots(), $writes['times'] ?? [], $stamp);
            $this->unsetRelation('timeSlots');
        }
    }

    /**
     * The old version ends at the same instant the new one starts, so every
     * moment belongs to exactly one version.
     *
     * @param array<string, mixed> $changes Submitted schedule fields.
     * @param CarbonInterface|null $stamp   Start of the first version instead of now.
     *
     * @return void
     */
    private function syncSchedule(array $changes, ?CarbonInterface $stamp): void
    {
        $current = $this->currentSchedule();

        $wanted = [
            'frequency'     => $current?->frequency,
            'interval_days' => $current?->interval_days,
            'start_date'    => $current?->start_date?->toDateString(),
            ...$changes,
        ];

        $wanted['frequency'] ??= 'as_needed';
        $wanted['interval_days'] = $wanted['interval_days'] === null ? null : (int) $wanted['interval_days'];
        $wanted['start_date']    = $wanted['start_date'] === null ? null : Carbon::parse($wanted['start_date'])->toDateString();

        $unchanged = $current !== null
            && $current->frequency === $wanted['frequency']
            && $current->interval_days === $wanted['interval_days']
            && $current->start_date?->toDateString() === $wanted['start_date'];

        if ($unchanged) {
            return;
        }

        $startsAt = $current === null ? ($stamp ?? now()) : now();

        if ($current !== null) {
            $current->setAttribute($current->getDeletedAtColumn(), $startsAt);
            $current->save();
        }

        $version = $this->schedules()->make($wanted);
        $version->setCreatedAt($startsAt);
        $version->setUpdatedAt($startsAt);
        $version->save();

        $this->unsetRelation('schedules');
    }
}
