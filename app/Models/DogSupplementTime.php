<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['dog_supplement_id', 'time'])]
class DogSupplementTime extends TimeSlot
{
    /**
     * @return BelongsTo<DogSupplement, $this>
     */
    public function dogSupplement(): BelongsTo
    {
        return $this->belongsTo(DogSupplement::class);
    }
}
