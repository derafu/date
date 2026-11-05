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

use DateTimeImmutable;
use DateTimeInterface;
use Derafu\Date\Exception\InvalidDateException;

/**
 * Unit of time of the calendar.
 *
 * The value of each case is its one letter code (`D`, `W`, `M`, `Q`, `S` and
 * `Y`). Adding months, quarters, semesters or years never overflows: the day
 * that the month of the result does not have is the last day of that month
 * (January 31 plus one month is the last day of February).
 */
enum DateUnit: string
{
    case DAY = 'D';
    case WEEK = 'W';
    case MONTH = 'M';
    case QUARTER = 'Q';
    case SEMESTER = 'S';
    case YEAR = 'Y';

    /**
     * Gives the unit of a code, in upper or lower case.
     *
     * @throws InvalidDateException If there is no unit with the code.
     */
    public static function fromCode(string $code): self
    {
        $unit = self::tryFrom(strtoupper($code));
        if ($unit === null) {
            throw new InvalidDateException([
                'Invalid time unit: {unit}.',
                'unit' => $code,
            ]);
        }

        return $unit;
    }

    /**
     * Gives the number of months of the unit, or `null` if it is not made of
     * months (days and weeks).
     */
    public function getMonths(): ?int
    {
        return match ($this) {
            self::MONTH => 1,
            self::QUARTER => 3,
            self::SEMESTER => 6,
            self::YEAR => 12,
            default => null,
        };
    }

    /**
     * Moves a date forward by a number of units (backward if it is negative).
     *
     * The time of the date is kept and the date that is given does not change.
     *
     * @param DateTimeInterface $date The date.
     * @param int $steps Number of units.
     */
    public function add(DateTimeInterface $date, int $steps = 1): DateTimeImmutable
    {
        $date = DateTimeImmutable::createFromInterface($date);

        return match ($this) {
            self::DAY => $date->modify(sprintf('%+d days', $steps)),
            self::WEEK => $date->modify(sprintf('%+d days', $steps * 7)),
            default => self::addMonths($date, $steps * (int) $this->getMonths()),
        };
    }

    /**
     * Moves a date backward by a number of units (forward if it is negative).
     */
    public function subtract(DateTimeInterface $date, int $steps = 1): DateTimeImmutable
    {
        return $this->add($date, -$steps);
    }

    /**
     * Adds months to a date, leaving the day in the last day of the month when
     * the month of the result is shorter.
     */
    private static function addMonths(DateTimeImmutable $date, int $months): DateTimeImmutable
    {
        $total = (int) $date->format('Y') * 12 + (int) $date->format('n') - 1 + $months;
        $year = (int) floor($total / 12);
        $month = $total - $year * 12 + 1;

        $daysInMonth = (int) $date->setDate($year, $month, 1)->format('t');
        $day = min((int) $date->format('j'), $daysInMonth);

        return $date->setDate($year, $month, $day);
    }
}
