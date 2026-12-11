<?php

declare(strict_types=1);

namespace App\Support;

/**
 * MySQL returns a TIME column with seconds and SQLite returns whatever was
 * written, so slot times are always written with seconds and trimmed on read.
 */
final class ClockTime
{
    /**
     * @param string $time HH:MM or HH:MM:SS.
     *
     * @return string HH:MM:SS.
     */
    public static function toStorage(string $time): string
    {
        return substr($time, 0, 5) . ':00';
    }

    /**
     * @param string $time HH:MM or HH:MM:SS.
     *
     * @return string HH:MM.
     */
    public static function toLabel(string $time): string
    {
        return substr($time, 0, 5);
    }
}
