<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\DefersRelatedWrites;
use App\Services\TimeSlotSync;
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

    /**
     * @return void
     */
    protected static function booted(): void
    {
        static::saved(function (DogSupplement $assignment): void {
            $writes = $assignment->pullDeferredWrites();

            if (! array_key_exists('times', $writes)) {
                return;
            }

            app(TimeSlotSync::class)->sync($assignment->timeSlots(), $writes['times'] ?? []);
            $assignment->unsetRelation('timeSlots');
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
            'dose'          => 'decimal:2',
            'interval_days' => 'integer',
            'start_date'    => 'date:Y-m-d',
        ];
    }
}
