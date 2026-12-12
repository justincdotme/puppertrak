<?php

declare(strict_types=1);

namespace App\Models;

use App\Support\ClockTime;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['dog_id', 'time'])]
class DogFeedTime extends TimeSlot
{
    /**
     * Finds the dog's row for a time, preferring the period that covers the
     * given day. A time the dog has never had is recorded as already removed,
     * so it never reads as having been scheduled.
     *
     * @param integer         $dogId
     * @param string          $time  HH:MM.
     * @param CarbonInterface $at    When the meal was logged for.
     *
     * @return self
     */
    public static function resolveFor(int $dogId, string $time, CarbonInterface $at): self
    {
        $stored = ClockTime::toStorage($time);
        $slots  = self::withTrashed()->where('dog_id', $dogId)->where('time', $stored)->orderBy('id')->get();

        $slot = $slots->last(
            fn (self $slot): bool => $slot->wasLiveDuring($at->copy()->startOfDay(), $at->copy()->endOfDay()),
        ) ?? $slots->last();

        if ($slot !== null) {
            return $slot;
        }

        $createdAt = Dog::query()->findOrFail($dogId)->created_at;

        $slot = new self(['dog_id' => $dogId, 'time' => $stored]);
        $slot->setCreatedAt($createdAt);
        $slot->setUpdatedAt($createdAt);
        $slot->setAttribute($slot->getDeletedAtColumn(), $createdAt);
        $slot->save();

        return $slot;
    }

    /**
     * @return BelongsTo<Dog, $this>
     */
    public function dog(): BelongsTo
    {
        return $this->belongsTo(Dog::class);
    }
}
