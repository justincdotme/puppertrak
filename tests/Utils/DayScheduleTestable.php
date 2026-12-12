<?php

declare(strict_types=1);

namespace Tests\Utils;

use App\Models\SupplementLog;
use App\Services\DaySchedule;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

/**
 * Exposes the protected matchToWindows method for unit testing.
 */
class DayScheduleTestable extends DaySchedule
{
    /**
     * @param list<CarbonInterface>          $moments Scheduled times, earliest first.
     * @param Collection<int, SupplementLog> $logs    The day's doses, ordered by given_at.
     *
     * @return array{0: list<array{at: CarbonInterface, log: SupplementLog|null}>, 1: list<SupplementLog>}
     */
    public function exposeMatchToWindows(array $moments, Collection $logs): array
    {
        return $this->matchToWindows($moments, $logs);
    }
}
