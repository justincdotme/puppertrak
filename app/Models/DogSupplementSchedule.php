<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\HasLifetime;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One version of an assignment's schedule. An edit ends the current version
 * and starts another, so earlier days keep the schedule they followed.
 */
#[Fillable(['frequency', 'interval_days', 'start_date'])]
class DogSupplementSchedule extends Model
{
    use HasLifetime;

    /**
     * @return BelongsTo<DogSupplement, $this>
     */
    public function dogSupplement(): BelongsTo
    {
        return $this->belongsTo(DogSupplement::class)->withTrashed();
    }

    /**
     * @return boolean
     */
    public function isAsNeeded(): bool
    {
        return $this->frequency === 'as_needed';
    }

    /**
     * @param CarbonInterface $day
     *
     * @return boolean
     */
    public function isDueOn(CarbonInterface $day): bool
    {
        if ($this->frequency === 'daily') {
            return true;
        }

        $startDate = $this->start_date;
        $interval  = $this->interval_days;

        if ($startDate === null || $interval === null || $interval < 1) {
            return false;
        }

        $elapsed = (int) $startDate->copy()->startOfDay()->diffInDays($day->copy()->startOfDay(), false);

        return $elapsed >= 0 && $elapsed % $interval === 0;
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'interval_days' => 'integer',
            'start_date'    => 'date:Y-m-d',
        ];
    }
}
