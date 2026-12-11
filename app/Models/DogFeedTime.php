<?php

declare(strict_types=1);

namespace App\Models;

use App\Support\ClockTime;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['dog_id', 'time'])]
class DogFeedTime extends TimeSlot
{
    /**
     * Finds the dog's row for a time. A time the dog has never had is recorded
     * as already removed and dated to the dog's creation, so it never reads as
     * a schedule change.
     *
     * @param integer $dogId
     * @param string  $time  HH:MM.
     *
     * @return self
     */
    public static function resolveFor(int $dogId, string $time): self
    {
        $stored = ClockTime::toStorage($time);

        $slot = self::withTrashed()->where('dog_id', $dogId)->where('time', $stored)->first();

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
