<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\TimeSlot;
use App\Support\ClockTime;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletingScope;

final class TimeSlotSync
{
    /**
     * Makes the live slots match the given times while keeping one row per
     * time, so logs filed against a removed time keep their slot.
     *
     * @param HasMany<covariant TimeSlot, covariant Model> $slots Slot relation on the owner.
     * @param array<int, string>                           $times HH:MM strings.
     * @param CarbonInterface|null                         $stamp Timestamp for new rows instead of now.
     *
     * @return void
     */
    public function sync(HasMany $slots, array $times, ?CarbonInterface $stamp = null): void
    {
        $wanted = array_values(array_unique(array_map(ClockTime::toStorage(...), $times)));

        $existing = $slots->getQuery()
            ->withoutGlobalScope(SoftDeletingScope::class)
            ->get()
            ->keyBy(fn (TimeSlot $slot): string => ClockTime::toStorage((string) $slot->getAttribute('time')));

        foreach ($existing as $time => $slot) {
            if (! $slot->trashed() && ! in_array($time, $wanted, true)) {
                $slot->delete();
            }
        }

        foreach ($wanted as $time) {
            $slot = $existing->get($time);

            if ($slot === null) {
                $slot = $slots->make(['time' => $time]);

                if ($stamp !== null) {
                    $slot->setCreatedAt($stamp);
                    $slot->setUpdatedAt($stamp);
                }

                $slot->save();

                continue;
            }

            if ($slot->trashed()) {
                $slot->restore();
            }
        }
    }
}
