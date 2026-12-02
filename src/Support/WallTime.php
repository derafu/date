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
use DateTimeZone;

/**
 * What a time of the clock of the wall becomes when it is read in a time zone:
 * the times that happen twice and the times that the zone skips.
 *
 * It is what the notations and the parser share to read a text in a zone.
 */
final class WallTime
{
    /**
     * Gives a time that happens twice, when the clocks go back, as its first
     * occurrence.
     *
     * PHP does not always choose it: for the start of some days (the 17th of
     * March 2019 in Casey, the 30th of October 2015 in Amman) it chooses the
     * second one, an hour or more later. The wall times of the seconds after the
     * clocks go back already happened before: the first occurrence is the same
     * wall time at the offset that was before.
     */
    public static function firstOccurrence(DateTimeImmutable $date): DateTimeImmutable
    {
        $zone = $date->getTimezone();
        $moment = $date->getTimestamp();

        // A zone that is an offset (+03:00, Z) has no changes of time, and PHP says
        // it with `false`.
        /** @var list<array{ts: int, time: string, offset: int, isdst: bool, abbr: string}>|false $transitions */
        $transitions = $zone->getTransitions($moment - 86400, $moment + 1);
        if ($transitions === false) {
            return $date;
        }

        $offset = $transitions[0]['offset'];
        foreach ($transitions as $transition) {
            $change = $transition['offset'] - $offset;
            $offset = $transition['offset'];
            if ($change < 0 && $moment >= $transition['ts'] && $moment - $transition['ts'] < -$change) {
                return $date->setTimezone(new DateTimeZone('UTC'))
                    ->modify(sprintf('%+d seconds', $change))
                    ->setTimezone($zone)
                ;
            }
        }

        return $date;
    }

    /**
     * Tells if the date that was read has the day and the time that the text wrote.
     *
     * PHP moves a time that the zone skips when the clocks go forward to the
     * hour after it, without saying it, and a day that the zone skips to the
     * next one. The day and the time that the text wrote (`date_parse_from_format()`
     * reads them without applying any zone) are compared with the ones of the
     * date: a format without a time compares only the day, and a text that has a
     * zone of its own is compared in it. The day is enough to tell a date that
     * was moved forward: the next day has another day of the month, and so
     * does the first day of the next month.
     *
     * @param array{
     *     day: int|false,
     *     hour: int|false,
     *     minute: int|false,
     *     second: int|false,
     * } $written Fields that the text wrote.
     */
    public static function keepsWhatWasWritten(DateTimeImmutable $date, array $written): bool
    {
        if ($written['day'] !== false && (int) $date->format('j') !== $written['day']) {
            return false;
        }

        return $written['hour'] === false
            || $date->format('H:i:s') === sprintf(
                '%02d:%02d:%02d',
                $written['hour'],
                $written['minute'],
                $written['second']
            )
        ;
    }
}
