<?php

declare(strict_types=1);

namespace App\Models;

use App\Support\ClockTime;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * A scheduled time of day. Soft-deleted while the time is off its schedule, so
 * logs filed against it keep their slot.
 */
abstract class TimeSlot extends Model
{
    use SoftDeletes;

    /**
     * @return string HH:MM.
     */
    public function label(): string
    {
        return ClockTime::toLabel((string) $this->getAttribute('time'));
    }
}
