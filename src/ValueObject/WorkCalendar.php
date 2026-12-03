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
use Derafu\Date\Service\Notation\FormatNotation;

/**
 * Calendar of working days: the days of the week that are not weekend and the
 * holidays.
 *
 * The holidays depend on the country and the year, so the package does not
 * bring them: whoever uses the calendar gives them. It does not change: the
 * `with*()` methods give another calendar.
 *
 * A `Day` is that day, a date is the day that it shows in its own time zone,
 * and a text without a zone is read in the zone of the context of the
 * calendar.
 */
final readonly class WorkCalendar
{
    /**
     * More days than the years 1 to 9999 have.
     */
    private const int MAX_DAYS = 3_660_000;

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
     * Reads the days that the calendar gives as dates.
     */
    private FormatNotation $day;

    /**
     * @param iterable<Day|DateTimeInterface|string> $holidays The holidays. A text
     * must be a date written as `Y-m-d`.
     * @param list<Weekday> $weekend Days of the week that are not working days.
     * @param DateContext|null $context Time zone to read the texts in and to
     * give the working days in. Without it, the default zone of PHP.
     * @throws InvalidDateException If a holiday is not a date, or the weekend is
     * every day of the week: there would be no working days.
     */
    public function __construct(
        iterable $holidays = [],
        array $weekend = Weekday::WEEKEND,
        ?DateContext $context = null
    ) {
        if (count(array_unique(array_map(static fn (Weekday $day): int => $day->value, $weekend))) === 7) {
            throw new InvalidDateException('The weekend cannot be every day of the week.');
        }

        $this->context = $context ?? new DateContext();
        $this->parser = new DateParser($this->context);
        $this->day = new FormatNotation('Y-m-d');

        $set = [];
        foreach ($holidays as $holiday) {
            $date = $holiday instanceof Day || $holiday instanceof DateTimeInterface
                ? $this->ensure($holiday)
                : $this->day->parse($holiday, $this->context)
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
     * @param iterable<Day|DateTimeInterface|string> $holidays The holidays.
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
    public function isHoliday(Day|DateTimeInterface|string $date): bool
    {
        return isset($this->holidays[$this->ensure($date)->format('Y-m-d')]);
    }

    /**
     * Tells if a date is a working day: it is not weekend and it is not a
     * holiday.
     */
    public function isWorkingDay(Day|DateTimeInterface|string $date): bool
    {
        return $this->isWorking($this->ensure($date));
    }

    /**
     * Gives the date that is some working days after a date (before, if the
     * number is negative): a `Day` for a `Day`, and for a date, one with its
     * time and its zone.
     *
     * The time is kept as a clock shows it: if the zone skips that time on the
     * day of the result, it is the hour after it.
     *
     * @return ($date is Day ? Day : DateTimeImmutable)
     */
    public function addWorkingDays(Day|DateTimeInterface|string $date, int $days): Day|DateTimeImmutable
    {
        $moved = $this->moveWorkingDays($this->ensure($date), $days, 1);

        return $date instanceof Day ? Day::fromDate($moved) : $moved;
    }

    /**
     * Gives the date that is some working days before a date (after, if the
     * number is negative): a `Day` for a `Day`, and for a date, one with its
     * time and its zone.
     *
     * The time is kept as a clock shows it: if the zone skips that time on the
     * day of the result, it is the hour after it.
     *
     * @return ($date is Day ? Day : DateTimeImmutable)
     */
    public function subtractWorkingDays(Day|DateTimeInterface|string $date, int $days): Day|DateTimeImmutable
    {
        $moved = $this->moveWorkingDays($this->ensure($date), $days, -1);

        return $date instanceof Day ? Day::fromDate($moved) : $moved;
    }

    /**
     * Gives the number that a working day has in its month (the first working
     * day is 1), or `null` if the date is not a working day.
     */
    public function getWorkingDayNumber(Day|DateTimeInterface|string $date): ?int
    {
        $date = $this->ensure($date);
        if (!$this->isWorking($date)) {
            return null;
        }

        $last = $this->utc($date);
        $number = 0;
        $current = $this->utc($date)->modify('first day of this month');
        while ($current <= $last) {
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
                return $this->day->parse($current->format('Y-m-d'), $this->context);
            }
            $current = $current->modify('+1 day');
        }

        return null;
    }

    /**
     * Tells if a date is the last working day of its month.
     */
    public function isLastWorkingDay(Day|DateTimeInterface|string $date): bool
    {
        $date = $this->ensure($date);
        if (!$this->isWorking($date)) {
            return false;
        }

        try {
            $next = $this->addWorkingDays($date, 1);
        } catch (InvalidDateException) {
            // There are no more days: the last one of the years 1 to 9999.
            return true;
        }

        return !Month::fromDate($date)->equals(Month::fromDate($next));
    }

    /**
     * Counts the working days from a date to another one, both included.
     */
    public function countWorkingDays(
        Day|DateTimeInterface|string $from,
        Day|DateTimeInterface|string $to
    ): int {
        $current = $this->utc($this->ensure($from));
        $last = $this->utc($this->ensure($to));

        // The days are dates in UTC, so they compare as moments, also after the year 9999.
        $count = 0;
        while ($current <= $last) {
            if ($this->isWorking($current)) {
                $count++;
            }
            $current = $current->modify('+1 day');
        }

        return $count;
    }

    /**
     * Gives the start in UTC of a `Day`, the same date for a date, or the date
     * that a text says in the zone of the calendar.
     */
    private function ensure(Day|DateTimeInterface|string $date): DateTimeImmutable
    {
        if ($date instanceof Day) {
            return new DateTimeImmutable($date->toString(), new DateTimeZone('UTC'));
        }

        return $this->parser->ensure($date);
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
        // There are not more working days than the days of the years 1 to 9999. The
        // number is checked before it changes its sign: the lowest integer has no
        // opposite.
        if ($days > self::MAX_DAYS || $days < -self::MAX_DAYS) {
            throw new InvalidDateException([
                'The number of steps {steps} leaves the years 1 to 9999.',
                'steps' => $days,
            ]);
        }

        // A negative number of days goes the other way.
        if ($days < 0) {
            $days = -$days;
            $direction = -$direction;
        }

        $current = $this->utc($date);
        $offset = 0;
        while ($days > 0) {
            $current = $current->modify(sprintf('%+d day', $direction));
            $offset += $direction;

            // The years 1 to 9999 end: a number of days that leaves them, as any
            // other, ends here instead of looking for working days forever.
            $year = (int) $current->format('Y');
            if ($year < 1 || $year > 9999) {
                throw new InvalidDateException([
                    'The date {date} is out of the years 1 to 9999.',
                    'date' => $current->format('Y-m-d'),
                ]);
            }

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
