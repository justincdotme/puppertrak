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

#[Fillable(['dog_id', 'supplement_id', 'dose', 'unit', 'times', 'frequency', 'interval_days', 'start_date', 'notes'])]
class DogSupplement extends Model
{
    use DefersRelatedWrites;
    /** @use HasFactory<DogSupplementFactory> */
    use HasFactory;
    use HasLifetime;

    /**
     * @return void
     */
    protected static function booted(): void
    {
        static::creating(function (DogSupplement $assignment): void {
            $assignment->schedule_set_at ??= $assignment->created_at ?? now();
        });

        static::updating(function (DogSupplement $assignment): void {
            if ($assignment->isDirty(['frequency', 'interval_days', 'start_date'])) {
                $assignment->schedule_set_at = now();
            }
        });

        // Times set at creation start with the assignment. Later ones start now.
        static::created(function (DogSupplement $assignment): void {
            $assignment->flushTimes($assignment->created_at);
        });

        static::saved(function (DogSupplement $assignment): void {
            $assignment->flushTimes();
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
     * @return boolean
     */
    public function isAsNeeded(): bool
    {
        return ($this->frequency ?? 'as_needed') === 'as_needed';
    }

    /**
     * Days before the last schedule change cannot be judged, because the
     * schedule they followed is not kept.
     *
     * @param CarbonInterface $at
     *
     * @return boolean
     */
    public function wasScheduledAt(CarbonInterface $at): bool
    {
        return $this->wasLiveAt($at) && $this->schedule_set_at !== null && $this->schedule_set_at->lte($at);
    }

    /**
     * @return Attribute<array<int, string>|null, array<int, string>|null>
     */
    protected function times(): Attribute
    {
        return $this->deferredAttribute('times', function (): ?array {
            $labels = $this->timeSlots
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
            'dose'            => 'decimal:2',
            'interval_days'   => 'integer',
            'start_date'      => 'date:Y-m-d',
            'schedule_set_at' => 'datetime',
        ];
    }

    /**
     * @param CarbonInterface|null $stamp Timestamp for new slot rows instead of now.
     *
     * @return void
     */
    private function flushTimes(?CarbonInterface $stamp = null): void
    {
        $writes = $this->pullDeferredWrites();

        if (! array_key_exists('times', $writes)) {
            return;
        }

        app(TimeSlotSync::class)->sync($this->timeSlots(), $writes['times'] ?? [], $stamp);
        $this->unsetRelation('timeSlots');
    }
}
