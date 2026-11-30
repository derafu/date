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
use Derafu\Date\Enum\DateUnit;
use Derafu\Date\Exception\InvalidDateException;
use Derafu\Date\Exception\InvalidPeriodException;
use Derafu\Date\Support\DateNotation;
use JsonSerializable;
use Stringable;

/**
 * A period: a range of days, from a first day to a last day, both included.
 *
 * It can be any range: from the 15th of a month to the 14th of the next one,
 * a month, a quarter, a semester, a year or several months in a row. The
 * time of the day is not part of it, and neither is a time zone: it is days of
 * the calendar. The instant that its first or last day has in a zone is given
 * by `DateCalculator`.
 *
 * It does not change: moving it gives another period.
 */
final readonly class Period implements JsonSerializable, Stringable
{
    /**
     * First day, as the start of that day in UTC: the days are counted and
     * moved without the changes of time of any zone.
     */
    private DateTimeImmutable $start;

    /**
     * Last day, in the same way.
     */
    private DateTimeImmutable $end;

    /**
     * @param string $start First day, written as `Y-m-d`.
     * @param string $end Last day, written as `Y-m-d`.
     * @throws InvalidPeriodException If the end is before the start.
     */
    private function __construct(string $start, string $end)
    {
        if ($end < $start) {
            throw new InvalidPeriodException([
                'The end of the period {end} cannot be before its start {start}.',
                'start' => $start,
                'end' => $end,
            ]);
        }

        $this->start = self::utc($start);
        $this->end = self::utc($end);
    }

    /**
     * Creates a period from its first day to its last day.
     *
     * A date gives the day that it shows in its own time zone. A text must be a
     * date written as `Y-m-d`: a text with a time, or a relative one
     * (`tomorrow`), is not a day of the calendar, and `DateParser` reads it.
     *
     * @param DateTimeInterface|string $start First day.
     * @param DateTimeInterface|string $end Last day.
     * @throws InvalidDateException If a text is not a date written as `Y-m-d`.
     * @throws InvalidPeriodException If the end is before the start.
     */
    public static function between(
        DateTimeInterface|string $start,
        DateTimeInterface|string $end
    ): self {
        return new self(self::dayOf($start), self::dayOf($end));
    }

    /**
     * Creates the period of a month.
     */
    public static function fromMonth(Month $month): self
    {
        return new self(self::firstDayOf($month), self::lastDayOf($month));
    }

    /**
     * Creates the period of a month from its year and its number.
     */
    public static function month(int $year, int $month): self
    {
        return self::fromMonth(Month::of($year, $month));
    }

    /**
     * Creates the period that goes from the first day of a month to the last
     * day of another one.
     *
     * @throws InvalidPeriodException If the last month is before the first one.
     */
    public static function months(Month $start, Month $end): self
    {
        return new self(self::firstDayOf($start), self::lastDayOf($end));
    }

    /**
     * Creates the period of a quarter.
     *
     * @param int $year Year.
     * @param int $quarter Number of the quarter, from 1 to 4.
     * @throws InvalidPeriodException If the quarter is not from 1 to 4.
     */
    public static function quarter(int $year, int $quarter): self
    {
        if ($quarter < 1 || $quarter > 4) {
            throw new InvalidPeriodException([
                'Invalid quarter: {quarter}.',
                'quarter' => $quarter,
            ]);
        }

        $start = Month::of($year, ($quarter - 1) * 3 + 1);

        return self::months($start, $start->next(2));
    }

    /**
     * Creates the period of a semester.
     *
     * @param int $year Year.
     * @param int $semester Number of the semester, 1 or 2.
     * @throws InvalidPeriodException If the semester is not 1 or 2.
     */
    public static function semester(int $year, int $semester): self
    {
        if ($semester < 1 || $semester > 2) {
            throw new InvalidPeriodException([
                'Invalid semester: {semester}.',
                'semester' => $semester,
            ]);
        }

        $start = Month::of($year, ($semester - 1) * 6 + 1);

        return self::months($start, $start->next(5));
    }

    /**
     * Creates the period of a year.
     */
    public static function year(int $year): self
    {
        return self::months(Month::of($year, 1), Month::of($year, 12));
    }

    /**
     * Creates the period of some units that starts on a date: it ends the day
     * before the same date of the units that follow (from March 15 for one
     * month, it ends on April 14).
     *
     * @param DateTimeInterface|string $start First day, as in `between()`.
     * @param DateUnit $unit Unit of the period.
     * @param int $count Number of units, 1 or more.
     * @throws InvalidDateException If a text is not a date written as `Y-m-d`.
     * @throws InvalidPeriodException If the number of units is less than 1.
     */
    public static function starting(
        DateTimeInterface|string $start,
        DateUnit $unit,
        int $count = 1
    ): self {
        if ($count < 1) {
            throw new InvalidPeriodException([
                'The number of units of the period must be 1 or greater, {count} was given.',
                'count' => $count,
            ]);
        }

        $first = self::utc(self::dayOf($start));
        $last = DateUnit::DAY->subtract($unit->add($first, $count), 1);

        return new self(self::key($first), self::key($last));
    }

    /**
     * Gives the month of the first day.
     */
    public function getStartMonth(): Month
    {
        return Month::fromDate($this->start);
    }

    /**
     * Gives the month of the last day.
     */
    public function getEndMonth(): Month
    {
        return Month::fromDate($this->end);
    }

    /**
     * Gives the number of days of the period.
     */
    public function getDays(): int
    {
        return self::dayNumber($this->end) - self::dayNumber($this->start) + 1;
    }

    /**
     * Tells if a date, or a whole period, is inside this period.
     */
    public function contains(DateTimeInterface|self $other): bool
    {
        if ($other instanceof self) {
            return self::key($other->start) >= self::key($this->start)
                && self::key($other->end) <= self::key($this->end)
            ;
        }

        $key = self::key($other);

        return $key >= self::key($this->start) && $key <= self::key($this->end);
    }

    /**
     * Tells if this period has days in common with another one.
     */
    public function overlaps(self $other): bool
    {
        return self::key($this->start) <= self::key($other->end)
            && self::key($other->start) <= self::key($this->end)
        ;
    }

    /**
     * Tells if this period is the same as another one.
     */
    public function equals(self $other): bool
    {
        return self::key($this->start) === self::key($other->start)
            && self::key($this->end) === self::key($other->end)
        ;
    }

    /**
     * Gives the months that have days of the period.
     *
     * @return list<Month>
     */
    public function getMonths(): array
    {
        $months = [];
        $month = $this->getStartMonth();
        $last = $this->getEndMonth();
        while (!$month->isAfter($last)) {
            $months[] = $month;
            $month = $month->next();
        }

        return $months;
    }

    /**
     * Gives the number of months that have days of the period.
     */
    public function countMonths(): int
    {
        return $this->getStartMonth()->monthsUntil($this->getEndMonth()) + 1;
    }

    /**
     * Tells if the period starts at the beginning of a unit and ends at the end
     * of one: a period from January 1 to June 30 is aligned to months,
     * quarters and semesters, and it is not aligned to years.
     *
     * Every period is aligned to days. A week starts on Monday.
     */
    public function isAlignedTo(DateUnit $unit): bool
    {
        $startMonth = (int) $this->start->format('n');
        $endMonth = (int) $this->end->format('n');
        $startsMonth = $this->start->format('j') === '1';
        $endsMonth = (int) $this->end->format('j') === (int) $this->end->format('t');

        return match ($unit) {
            DateUnit::DAY => true,
            DateUnit::WEEK => $this->start->format('N') === '1' && $this->end->format('N') === '7',
            DateUnit::MONTH => $startsMonth && $endsMonth,
            DateUnit::QUARTER => $startsMonth && $endsMonth
                && ($startMonth - 1) % 3 === 0 && $endMonth % 3 === 0,
            DateUnit::SEMESTER => $startsMonth && $endsMonth
                && ($startMonth - 1) % 6 === 0 && $endMonth % 6 === 0,
            DateUnit::YEAR => $startsMonth && $endsMonth && $startMonth === 1 && $endMonth === 12,
        };
    }

    /**
     * Gives the period that follows this one, with the same length (after some
     * periods, if there are steps; before, if they are negative).
     *
     * A period that is a whole number of months from its first day (a month, a
     * quarter, or from March 15 to April 14) moves by that number of months. Any
     * other period moves by the same number of days.
     */
    public function next(int $steps = 1): self
    {
        $months = $this->getWholeMonths();
        if ($months !== null) {
            return self::starting(
                DateUnit::MONTH->add($this->start, $months * $steps),
                DateUnit::MONTH,
                $months
            );
        }

        $days = $this->getDays() * $steps;

        return new self(
            self::key(DateUnit::DAY->add($this->start, $days)),
            self::key(DateUnit::DAY->add($this->end, $days))
        );
    }

    /**
     * Gives the period that is before this one, with the same length.
     */
    public function previous(int $steps = 1): self
    {
        return $this->next(-$steps);
    }

    /**
     * Splits the period in consecutive periods of a unit, from its first day.
     * The last one ends where this period ends, so it can be shorter.
     *
     * @return list<self>
     */
    public function split(DateUnit $unit, int $count = 1): array
    {
        if ($count < 1) {
            throw new InvalidPeriodException([
                'The number of units of the period must be 1 or greater, {count} was given.',
                'count' => $count,
            ]);
        }

        $periods = [];
        $start = $this->start;
        $index = 1;
        while (self::key($start) <= self::key($this->end)) {
            $end = DateUnit::DAY->subtract($unit->add($this->start, $index * $count), 1);
            if (self::key($end) > self::key($this->end)) {
                $end = $this->end;
            }
            $periods[] = new self(self::key($start), self::key($end));
            $start = DateUnit::DAY->add($end, 1);
            $index++;
        }

        return $periods;
    }

    /**
     * Tells if the period starts and ends in the same year.
     */
    public function isSingleYear(): bool
    {
        return $this->start->format('Y') === $this->end->format('Y');
    }

    /**
     * Gives the year of the period.
     *
     * @throws InvalidPeriodException If the period has days of more than one year.
     */
    public function getYear(): int
    {
        $this->requireSingleYear();

        return (int) $this->start->format('Y');
    }

    /**
     * Requires the period to start and end in the same year.
     *
     * @throws InvalidPeriodException If the period has days of more than one year.
     */
    public function requireSingleYear(): self
    {
        if (!$this->isSingleYear()) {
            throw new InvalidPeriodException([
                'The period from {start} to {end} must be in a single year.',
                'start' => self::key($this->start),
                'end' => self::key($this->end),
            ]);
        }

        return $this;
    }

    /**
     * Tells if the period starts on January 1.
     */
    public function startsOnYearStart(): bool
    {
        return $this->start->format('m-d') === '01-01';
    }

    /**
     * Tells if a date is before the start of the period, in the same year of
     * the start.
     */
    public function isBeforeStartInSameYear(DateTimeInterface $date): bool
    {
        return $date->format('Y') === $this->start->format('Y')
            && self::key($date) < self::key($this->start)
        ;
    }

    /**
     * Gives the period as its first and last days (`Y-m-d`).
     *
     * @return array{start: string, end: string}
     */
    public function toArray(): array
    {
        return [
            'start' => self::key($this->start),
            'end' => self::key($this->end),
        ];
    }

    /**
     * Gives the period as `Y-m-d/Y-m-d`.
     */
    public function toString(): string
    {
        return self::key($this->start) . '/' . self::key($this->end);
    }

    /**
     * {@inheritDoc}
     */
    public function __toString(): string
    {
        return $this->toString();
    }

    /**
     * {@inheritDoc}
     *
     * @return array{start: string, end: string}
     */
    public function jsonSerialize(): array
    {
        return $this->toArray();
    }

    /**
     * Gives the number of months that the period has if it is a whole number
     * of them from its first day, or `null` if it is not.
     */
    private function getWholeMonths(): ?int
    {
        $after = DateUnit::DAY->add($this->end, 1);
        $months = Month::fromDate($this->start)->monthsUntil(Month::fromDate($after));

        if ($months < 1 || self::key(DateUnit::MONTH->add($this->start, $months)) !== self::key($after)) {
            return null;
        }

        return $months;
    }

    /**
     * The calendar day of a date, written so that it can be compared.
     */
    private static function key(DateTimeInterface $date): string
    {
        return $date->format('Y-m-d');
    }

    /**
     * The start of a day, written as `Y-m-d`, in UTC.
     */
    private static function utc(string $day): DateTimeImmutable
    {
        return new DateTimeImmutable($day, new DateTimeZone('UTC'));
    }

    /**
     * The day of a date (the one it shows in its own zone) or of a text, which
     * must be a date written as `Y-m-d`.
     *
     * @throws InvalidDateException If the text is not a date written as `Y-m-d`.
     */
    private static function dayOf(DateTimeInterface|string $date): string
    {
        if ($date instanceof DateTimeInterface) {
            return self::key($date);
        }

        return DateNotation::reformat($date, 'Y-m-d') ?? throw new InvalidDateException([
            'The date {date} is not valid in the format {format}.',
            'date' => $date,
            'format' => 'Y-m-d',
        ]);
    }

    /**
     * The first day of a month, written as `Y-m-d`.
     */
    private static function firstDayOf(Month $month): string
    {
        return $month->toString() . '-01';
    }

    /**
     * The last day of a month, written as `Y-m-d`.
     */
    private static function lastDayOf(Month $month): string
    {
        return sprintf('%s-%02d', $month->toString(), $month->getDays());
    }

    /**
     * Number of the day of a date, counted from 1970, without a time zone so
     * that the changes of hour do not matter.
     */
    private static function dayNumber(DateTimeInterface $date): int
    {
        return intdiv(
            (new DateTimeImmutable($date->format('Y-m-d'), new DateTimeZone('UTC')))->getTimestamp(),
            86400
        );
    }
}
