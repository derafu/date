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
 *
 * A date keeps its time zone, and its time of the day as a clock shows it. If
 * the zone skips that time on the day of the result (the clocks go forward), the
 * result is the hour after it, and moving it back does not give the time that
 * it had: in a zone where 00:30 of September 6 does not exist, September 5 at
 * 00:30 plus one day is September 6 at 01:30, and minus one day is September 5
 * at 01:30. The days of the calendar, as in a `Period`, do not have this.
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
     * More days than the years 1 to 9999 have: a number of steps of days or of
     * weeks that is more than this leaves them whatever the date is.
     */
    private const int MAX_DAYS = 3_660_000;

    /**
     * More months than the years 1 to 9999 have.
     */
    private const int MAX_MONTHS = 120_000;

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
     * @throws InvalidDateException If the result is out of the years 1 to 9999.
     */
    public function add(DateTimeInterface $date, int $steps = 1): DateTimeImmutable
    {
        $this->assertSteps($steps);
        $date = DateTimeImmutable::createFromInterface($date);

        $result = match ($this) {
            self::DAY => $date->modify(sprintf('%+d days', $steps)),
            self::WEEK => $date->modify(sprintf('%+d days', $steps * 7)),
            default => self::addMonths($date, $steps * (int) $this->getMonths()),
        };

        $year = (int) $result->format('Y');
        if ($year < 1 || $year > 9999) {
            throw new InvalidDateException([
                'The date {date} is out of the years 1 to 9999.',
                'date' => $result->format('Y-m-d'),
            ]);
        }

        return $result;
    }

    /**
     * Moves a date backward by a number of units (forward if it is negative).
     *
     * @throws InvalidDateException If the result is out of the years 1 to 9999.
     */
    public function subtract(DateTimeInterface $date, int $steps = 1): DateTimeImmutable
    {
        // The number is checked before it changes its sign: the lowest integer
        // has no opposite.
        $this->assertSteps($steps);

        return $this->add($date, -$steps);
    }

    /**
     * Refuses a number of steps that leaves the years 1 to 9999 whatever the
     * date is: it also keeps the calculation from overflowing an integer.
     *
     * @throws InvalidDateException If the number of steps is too large.
     */
    private function assertSteps(int $steps): void
    {
        $months = $this->getMonths();
        $limit = $months === null
            ? intdiv(self::MAX_DAYS, $this === self::WEEK ? 7 : 1)
            : intdiv(self::MAX_MONTHS, $months)
        ;

        if ($steps > $limit || $steps < -$limit) {
            throw new InvalidDateException([
                'The number of steps {steps} leaves the years 1 to 9999.',
                'steps' => $steps,
            ]);
        }
    }

    /**
     * Adds months to a date, leaving the day in the last day of the month when
     * the month of the result is shorter.
     */
    private static function addMonths(DateTimeImmutable $date, int $months): DateTimeImmutable
    {
        // A month out of 1 to 12 moves the year: setDate() counts it from the year.
        $year = (int) $date->format('Y');
        $month = (int) $date->format('n') + $months;

        $daysInMonth = (int) $date->setDate($year, $month, 1)->format('t');
        $day = min((int) $date->format('j'), $daysInMonth);

        // On its own, setDate() leaves a time that the zone skips as it was
        // written, and the date shows a time that is not its moment. Writing the
        // time again moves it to the hour after the skipped one.
        return $date->setDate($year, $month, $day)->setTime(
            (int) $date->format('G'),
            (int) $date->format('i'),
            (int) $date->format('s'),
            (int) $date->format('u')
        );
    }
}
