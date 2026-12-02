<?php

declare(strict_types=1);

/**
 * Derafu: Date - Months, periods, working days, date parsing and translatable date messages.
 *
 * Copyright (c) 2026 Esteban De La Fuente Rubio / Derafu <https://www.derafu.dev>
 * Licensed under the MIT License.
 * See LICENSE file for more details.
 */

namespace Derafu\Date\Exception;

use Throwable;

/**
 * A date or a time that the time zone skips: the day does not exist in it
 * (December 30, 2011 in Samoa), or the time does not exist because the clocks
 * go forward (00:30 of September 6, 2026 in Santiago).
 *
 * The text is a date that exists and has the fields of its format, so it is
 * not a text that is wrong: it is a date that this zone does not have. It is an
 * `InvalidDateException`, and whoever needs to tell the two apart (to say it
 * to the person who wrote it) can catch this one first.
 */
class SkippedDateException extends InvalidDateException
{
    /**
     * @param string $date The date, as it was written.
     * @param string $zone Name of the time zone that skips it.
     */
    public function __construct(string $date, string $zone, ?Throwable $previous = null)
    {
        parent::__construct([
            'The date {date} does not exist in the time zone {zone}.',
            'date' => $date,
            'zone' => $zone,
        ], previous: $previous);
    }

    /**
     * Gives the name of the time zone that skips the date.
     */
    public function getZone(): string
    {
        /** @var string $zone Given to the constructor. */
        $zone = $this->getTranslatableMessage()->getParameters()['zone'];

        return $zone;
    }
}
