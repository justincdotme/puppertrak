<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\TimeSlot;
use App\Support\ClockTime;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

final class TimeSlotSync
{
    /**
     * A re-added time gets a new row, because restoring the old one would claim
     * the days it was off the schedule.
     *
     * @param HasMany<covariant TimeSlot, covariant Model> $slots Slot relation on the owner.
     * @param array<int, string>                           $times HH:MM strings.
     * @param CarbonInterface|null                         $stamp Timestamp for new rows instead of now.
     *
     * @return void
     */
    public function sync(HasMany $slots, array $times, ?CarbonInterface $stamp = null): void
    {
        $wanted = array_unique(array_map(ClockTime::toStorage(...), $times));

        $live = $slots->get()
            ->keyBy(fn (TimeSlot $slot): string => ClockTime::toStorage((string) $slot->getAttribute('time')));

        foreach ($live as $time => $slot) {
            if (! in_array($time, $wanted, true)) {
                $slot->delete();
            }
        }

        foreach ($wanted as $time) {
            if ($live->has($time)) {
                continue;
            }

            $slot = $slots->make(['time' => $time]);

            if ($stamp !== null) {
                $slot->setCreatedAt($stamp);
                $slot->setUpdatedAt($stamp);
            }

            $slot->save();
        }
    }
}
