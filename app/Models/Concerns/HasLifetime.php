<?php

declare(strict_types=1);

namespace App\Models\Concerns;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Reads a soft-deletable row as a period, so past days can be judged against
 * the rows that applied then.
 */
trait HasLifetime
{
    use SoftDeletes;

    /**
     * @param CarbonInterface $at
     *
     * @return boolean
     */
    public function wasLiveAt(CarbonInterface $at): bool
    {
        return $this->wasLiveDuring($at, $at);
    }

    /**
     * A row deleted at the moment it was created was never on the schedule.
     *
     * @param CarbonInterface $from
     * @param CarbonInterface $to
     *
     * @return boolean
     */
    public function wasLiveDuring(CarbonInterface $from, CarbonInterface $to): bool
    {
        /** @var CarbonInterface|null $createdAt */
        $createdAt = $this->getAttribute($this->getCreatedAtColumn());

        /** @var CarbonInterface|null $deletedAt */
        $deletedAt = $this->getAttribute($this->getDeletedAtColumn());

        if ($createdAt === null || $createdAt->gt($to)) {
            return false;
        }

        return $deletedAt === null || ($deletedAt->gt($from) && $deletedAt->gt($createdAt));
    }
}
