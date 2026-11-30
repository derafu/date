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
use DateTimeZone;
use Derafu\Date\Contract\DateParserInterface;
use Derafu\Date\Enum\Weekday;
use Derafu\Date\Exception\InvalidDateException;
use Derafu\Date\Service\DateContext;
use Derafu\Date\Service\DateParser;

/**
 * Calendar of working days: the days of the week that are not weekend and the
 * holidays.
 *
 * The holidays depend on the country and the year, so the package does not
 * bring them: whoever uses the calendar gives them. It does not change: the
 * `with*()` methods give another calendar.
 *
 * A date is the day that it shows in its own time zone, and a text without a
 * zone is read in the zone of the context of the calendar.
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
     * Time zone and clock of the calendar.
     */
    private DateContext $context;

    /**
     * Reads the texts that the methods receive.
     */
    private DateParserInterface $parser;

    /**
     * @param iterable<DateTimeInterface|string> $holidays The holidays. A text
     * must be a date written as `Y-m-d`.
     * @param list<Weekday> $weekend Days of the week that are not working days.
     * @param DateContext|null $context Time zone to read the texts in and to
     * give the working days in. Without it, the default zone of PHP.
     * @throws InvalidDateException If a holiday is not a date.
     */
    public function __construct(
        iterable $holidays = [],
        array $weekend = Weekday::WEEKEND,
        ?DateContext $context = null
    ) {
        $this->context = $context ?? new DateContext();
        $this->parser = new DateParser($this->context);

        $set = [];
        foreach ($holidays as $holiday) {
            $date = $holiday instanceof DateTimeInterface
                ? $holiday
                : $this->parser->parseStrict($holiday)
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
        return new self($holidays, $this->weekend, $this->context);
    }

    /**
     * Gives a calendar with the same holidays and other weekend.
     *
     * @param list<Weekday> $weekend Days of the week that are not working days.
     */
    public function withWeekend(array $weekend): self
    {
        return new self($this->getHolidays(), $weekend, $this->context);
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
        return isset($this->holidays[$this->parser->ensure($date)->format('Y-m-d')]);
    }

    /**
     * Tells if a date is a working day: it is not weekend and it is not a
     * holiday.
     */
    public function isWorkingDay(DateTimeInterface|string $date): bool
    {
        return $this->isWorking($this->parser->ensure($date));
    }

    /**
     * Gives the date that is some working days after a date (before, if the
     * number is negative). The time and the zone of the date are kept.
     *
     * The time is kept as a clock shows it: if the zone skips that time on the
     * day of the result, it is the hour after it.
     */
    public function addWorkingDays(DateTimeInterface|string $date, int $days): DateTimeImmutable
    {
        if ($days < 0) {
            return $this->subtractWorkingDays($date, -$days);
        }

        return $this->moveWorkingDays($this->parser->ensure($date), $days, 1);
    }

    /**
     * Gives the date that is some working days before a date (after, if the
     * number is negative). The time and the zone of the date are kept.
     *
     * The time is kept as a clock shows it: if the zone skips that time on the
     * day of the result, it is the hour after it.
     */
    public function subtractWorkingDays(DateTimeInterface|string $date, int $days): DateTimeImmutable
    {
        if ($days < 0) {
            return $this->addWorkingDays($date, -$days);
        }

        return $this->moveWorkingDays($this->parser->ensure($date), $days, -1);
    }

    /**
     * Gives the number that a working day has in its month (the first working
     * day is 1), or `null` if the date is not a working day.
     */
    public function getWorkingDayNumber(DateTimeInterface|string $date): ?int
    {
        $date = $this->parser->ensure($date);
        if (!$this->isWorking($date)) {
            return null;
        }

        $last = $date->format('Y-m-d');
        $number = 0;
        $current = $this->utc($date)->modify('first day of this month');
        while ($current->format('Y-m-d') <= $last) {
            if ($this->isWorking($current)) {
                $number++;
            }
            $current = $current->modify('+1 day');
        }

        return $number;
    }

    /**
     * Gives the working day of a month with a number (the first working day is
     * 1) at the start of the day, in the zone of the calendar, or `null` if the
     * month does not have so many.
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
        $current = new DateTimeImmutable($month->toString() . '-01', new DateTimeZone('UTC'));
        while ($month->contains($current)) {
            if ($this->isWorking($current) && ++$count === $number) {
                return $this->parser->parseStrict($current->format('Y-m-d'));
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
        $date = $this->parser->ensure($date);
        if (!$this->isWorking($date)) {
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
        $current = $this->utc($this->parser->ensure($from));
        $last = $this->parser->ensure($to)->format('Y-m-d');

        $count = 0;
        while ($current->format('Y-m-d') <= $last) {
            if ($this->isWorking($current)) {
                $count++;
            }
            $current = $current->modify('+1 day');
        }

        return $count;
    }

    /**
     * Tells if the day that a date shows is a working day.
     */
    private function isWorking(DateTimeInterface $date): bool
    {
        return !in_array(Weekday::fromDate($date), $this->weekend, true)
            && !isset($this->holidays[$date->format('Y-m-d')])
        ;
    }

    /**
     * Moves a date some working days forward (`1`) or backward (`-1`).
     *
     * The days are counted on the calendar, without a time zone, and the date
     * is moved once by the days that were counted, so the hour that a zone
     * skips in one day does not move the days that follow.
     */
    private function moveWorkingDays(DateTimeImmutable $date, int $days, int $direction): DateTimeImmutable
    {
        $current = $this->utc($date);
        $offset = 0;
        while ($days > 0) {
            $current = $current->modify(sprintf('%+d day', $direction));
            $offset += $direction;
            if ($this->isWorking($current)) {
                $days--;
            }
        }

        return $date->modify(sprintf('%+d days', $offset));
    }

    /**
     * The start of the day that a date shows, in UTC: a day of the calendar
     * that can be moved without the changes of time of a zone.
     */
    private function utc(DateTimeInterface $date): DateTimeImmutable
    {
        return new DateTimeImmutable($date->format('Y-m-d'), new DateTimeZone('UTC'));
    }
}
