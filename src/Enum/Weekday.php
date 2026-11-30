<?php

declare(strict_types=1);

/**
 * Derafu: Date - Months, periods, working days, date parsing and translatable date messages.
 *
 * Copyright (c) 2026 Esteban De La Fuente Rubio / Derafu <https://www.derafu.dev>
 * Licensed under the MIT License.
 * See LICENSE file for more details.
 */

namespace Derafu\Date\Enum;

use DateTimeInterface;

/**
 * Day of the week, numbered like ISO 8601 (Monday is 1 and Sunday is 7).
 */
enum Weekday: int
{
    case MONDAY = 1;
    case TUESDAY = 2;
    case WEDNESDAY = 3;
    case THURSDAY = 4;
    case FRIDAY = 5;
    case SATURDAY = 6;
    case SUNDAY = 7;

    /**
     * The days of the weekend: Saturday and Sunday.
     *
     * @var list<self>
     */
    public const array WEEKEND = [self::SATURDAY, self::SUNDAY];

    /**
     * Gives the day of the week of a date.
     */
    public static function fromDate(DateTimeInterface $date): self
    {
        return self::from((int) $date->format('N'));
    }

    /**
     * Tells if the day is part of the weekend: Saturday or Sunday.
     */
    public function isWeekend(): bool
    {
        return in_array($this, self::WEEKEND, true);
    }
}
