<?php

declare(strict_types=1);

/**
 * Derafu: Date - Months, periods, working days, date parsing and translatable date messages.
 *
 * Copyright (c) 2026 Esteban De La Fuente Rubio / Derafu <https://www.derafu.dev>
 * Licensed under the MIT License.
 * See LICENSE file for more details.
 */

namespace Derafu\Date\Support;

use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;

/**
 * A moment as the microseconds since the Unix epoch.
 *
 * It is what the clocks that move or scale the time of another one share: they
 * work with the moments on the line of time, so the changes of time of a zone
 * do not move them.
 */
final class Microseconds
{
    /**
     * Gives the microseconds of a moment since the Unix epoch.
     */
    public static function of(DateTimeInterface $moment): int
    {
        return $moment->getTimestamp() * 1_000_000 + (int) $moment->format('u');
    }

    /**
     * Gives the moment of the microseconds since the Unix epoch, in a zone.
     */
    public static function toMoment(int $microseconds, DateTimeZone $zone): DateTimeImmutable
    {
        $seconds = intdiv($microseconds, 1_000_000);
        $rest = $microseconds % 1_000_000;
        if ($rest < 0) {
            $seconds--;
            $rest += 1_000_000;
        }

        return (new DateTimeImmutable('@' . $seconds))->setMicrosecond($rest)->setTimezone($zone);
    }
}
