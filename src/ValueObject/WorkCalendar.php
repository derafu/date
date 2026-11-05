<?php

declare(strict_types=1);

/**
 * Derafu: Date - Months, periods, working days, date parsing and translatable date messages.
 *
 * Copyright (c) 2026 Esteban De La Fuente Rubio / Derafu <https://www.derafu.dev>
 * Licensed under the MIT License.
 * See LICENSE file for more details.
 */

namespace Derafu\Date\ValueObject;

use DateTimeImmutable;
use DateTimeInterface;
use Derafu\Date\Enum\Weekday;
use Derafu\Date\Exception\InvalidDateException;
use Derafu\Date\Support\DateParser;

/**
 * Calendar of working days: the days of the week that are not weekend and the
 * holidays.
 *
 * The holidays depend on the country and the year, so the package does not
 * bring them: whoever uses the calendar gives them. It does not change: the
 * `with*()` methods give another calendar.
 */
final readonly class WorkCalendar
{
    /**
     * Holidays, as a set of dates written as `Y-m-d`.
     *
     * @var array<string, true>
     */
    private array $holidays;

    /**
     * Days of the week that are not working days.
     *
     * @var list<Weekday>
     */
    private array $weekend;

    /**
     * @param iterable<DateTimeInterface|string> $holidays The holidays. A text
     * must be a date written as `Y-m-d`.
     * @param list<Weekday> $weekend Days of the week that are not working days.
     * @throws InvalidDateException If a holiday is not a date.
     */
    public function __construct(
        iterable $holidays = [],
        array $weekend = [Weekday::SATURDAY, Weekday::SUNDAY]
    ) {
        $set = [];
        foreach ($holidays as $holiday) {
            $date = $holiday instanceof DateTimeInterface
                ? $holiday
                : DateParser::parseStrict($holiday)
            ;
            $set[$date->format('Y-m-d')] = true;
        }
        ksort($set);

        $this->holidays = $set;
        $this->weekend = $weekend;
    }

    /**
     * Gives a calendar with the same weekend and other holidays.
     *
     * @param iterable<DateTimeInterface|string> $holidays The holidays.
     */
    public function withHolidays(iterable $holidays): self
    {
        return new self($holidays, $this->weekend);
    }

    /**
     * Gives a calendar with the same holidays and other weekend.
     *
     * @param list<Weekday> $weekend Days of the week that are not working days.
     */
    public function withWeekend(array $weekend): self
    {
        return new self($this->getHolidays(), $weekend);
    }

    /**
     * Gives the holidays, as dates written as `Y-m-d`.
     *
     * @return list<string>
     */
    public function getHolidays(): array
    {
        return array_keys($this->holidays);
    }

    /**
     * Gives the days of the week that are not working days.
     *
     * @return list<Weekday>
     */
    public function getWeekend(): array
    {
        return $this->weekend;
    }

    /**
     * Tells if a date is a holiday.
     */
    public function isHoliday(DateTimeInterface|string $date): bool
    {
        return isset($this->holidays[DateParser::ensure($date)->format('Y-m-d')]);
    }

    /**
     * Tells if a date is a working day: it is not weekend and it is not a
     * holiday.
     */
    public function isWorkingDay(DateTimeInterface|string $date): bool
    {
        $date = DateParser::ensure($date);

        return !in_array(Weekday::fromDate($date), $this->weekend, true)
            && !isset($this->holidays[$date->format('Y-m-d')])
        ;
    }

    /**
     * Gives the date that is some working days after a date (before, if the
     * number is negative). The time of the date is kept.
     */
    public function addWorkingDays(DateTimeInterface|string $date, int $days): DateTimeImmutable
    {
        if ($days < 0) {
            return $this->subtractWorkingDays($date, -$days);
        }

        $current = DateParser::ensure($date);
        while ($days > 0) {
            $current = $current->modify('+1 day');
            if ($this->isWorkingDay($current)) {
                $days--;
            }
        }

        return $current;
    }

    /**
     * Gives the date that is some working days before a date (after, if the
     * number is negative). The time of the date is kept.
     */
    public function subtractWorkingDays(DateTimeInterface|string $date, int $days): DateTimeImmutable
    {
        if ($days < 0) {
            return $this->addWorkingDays($date, -$days);
        }

        $current = DateParser::ensure($date);
        while ($days > 0) {
            $current = $current->modify('-1 day');
            if ($this->isWorkingDay($current)) {
                $days--;
            }
        }

        return $current;
    }

    /**
     * Gives the number that a working day has in its month (the first working
     * day is 1), or `null` if the date is not a working day.
     */
    public function getWorkingDayNumber(DateTimeInterface|string $date): ?int
    {
        $date = DateParser::ensure($date);
        if (!$this->isWorkingDay($date)) {
            return null;
        }

        $number = 0;
        $current = Month::fromDate($date)->getFirstDay();
        while ($current->format('Y-m-d') <= $date->format('Y-m-d')) {
            if ($this->isWorkingDay($current)) {
                $number++;
            }
            $current = $current->modify('+1 day');
        }

        return $number;
    }

    /**
     * Gives the date of the working day of a month with a number (the first
     * working day is 1), or `null` if the month does not have so many.
     *
     * @throws InvalidDateException If the number is less than 1.
     */
    public function getNthWorkingDay(Month $month, int $number): ?DateTimeImmutable
    {
        if ($number < 1) {
            throw new InvalidDateException([
                'The number of the working day must be 1 or greater, {number} was given.',
                'number' => $number,
            ]);
        }

        $count = 0;
        $current = $month->getFirstDay();
        while ($month->contains($current)) {
            if ($this->isWorkingDay($current) && ++$count === $number) {
                return $current;
            }
            $current = $current->modify('+1 day');
        }

        return null;
    }

    /**
     * Tells if a date is the last working day of its month.
     */
    public function isLastWorkingDay(DateTimeInterface|string $date): bool
    {
        $date = DateParser::ensure($date);
        if (!$this->isWorkingDay($date)) {
            return false;
        }

        return !Month::fromDate($date)->equals(
            Month::fromDate($this->addWorkingDays($date, 1))
        );
    }

    /**
     * Counts the working days from a date to another one, both included.
     */
    public function countWorkingDays(
        DateTimeInterface|string $from,
        DateTimeInterface|string $to
    ): int {
        $current = DateParser::ensure($from);
        $to = DateParser::ensure($to);

        $count = 0;
        while ($current->format('Y-m-d') <= $to->format('Y-m-d')) {
            if ($this->isWorkingDay($current)) {
                $count++;
            }
            $current = $current->modify('+1 day');
        }

        return $count;
    }
}
