<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\HasLifetime;
use App\Support\ClockTime;
use Illuminate\Database\Eloquent\Model;

/**
 * One unbroken period during which a time of day was on a schedule. Removing a
 * time ends its period, and adding it back starts another.
 */
abstract class TimeSlot extends Model
{
    use HasLifetime;

    /**
     * @return string HH:MM.
     */
    public function label(): string
    {
        return ClockTime::toLabel((string) $this->getAttribute('time'));
    }
}
