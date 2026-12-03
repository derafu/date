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
use Derafu\Date\Service\DateContext;
use Derafu\Date\Service\Notation\FormatNotation;
use JsonSerializable;
use Stringable;
use Throwable;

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
     * More days than the years 1 to 9999 have: a number of steps that is more
     * than this leaves them whatever the period is.
     */
    private const int MAX_STEPS = 3_660_000;

    /**
     * Lowest year of the numbers that are valid by default.
     */
    private const int YEAR_MIN = 2000;

    /**
     * Highest year of the numbers that are valid by default.
     */
    private const int YEAR_MAX = 2100;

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
     * @throws InvalidPeriodException If the end is before the start, or a day is
     * out of the years 1 to 9999.
     */
    private function __construct(string $start, string $end)
    {
        if (!self::isSupported($start) || !self::isSupported($end)) {
            throw self::outOfYears();
        }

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
     * A `Day` is that day, and a date gives the day that it shows in its own
     * time zone. A text must be a
     * date written as `Y-m-d`: a text with a time, or a relative one
     * (`tomorrow`), is not a day of the calendar, and `DateParser` reads it.
     *
     * @param Day|DateTimeInterface|string $start First day.
     * @param Day|DateTimeInterface|string $end Last day.
     * @throws InvalidDateException If a text is not a date written as `Y-m-d`.
     * @throws InvalidPeriodException If the end is before the start.
     */
    public static function between(
        Day|DateTimeInterface|string $start,
        Day|DateTimeInterface|string $end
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
     * Tells if a number is a year or a year and a month, within some years.
     *
     * @param int $number The number, written as `AAAA` or `AAAAMM`.
     * @param int $yearFrom Lowest year.
     * @param int $yearTo Highest year.
     * @param int|null $length Digits that the number must have (4 or 6), or
     * `null` for either.
     */
    public static function isValidNumber(
        int $number,
        int $yearFrom = self::YEAR_MIN,
        int $yearTo = self::YEAR_MAX,
        ?int $length = null
    ): bool {
        $text = (string) $number;
        $digits = strlen($text);
        if ($length !== null && $length !== $digits) {
            return false;
        }

        if ($digits === 4) {
            return $number >= $yearFrom && $number <= $yearTo;
        }

        if ($digits === 6) {
            $year = (int) substr($text, 0, 4);
            $month = (int) substr($text, 4);

            return $year >= $yearFrom
                && $year <= $yearTo
                && $month >= 1
                && $month <= 12
            ;
        }

        return false;
    }

    /**
     * Tells if a number is a year (`AAAA`), within some years.
     */
    public static function isValidYearNumber(
        int $number,
        int $yearFrom = self::YEAR_MIN,
        int $yearTo = self::YEAR_MAX
    ): bool {
        return self::isValidNumber($number, $yearFrom, $yearTo, 4);
    }

    /**
     * Tells if a number is a year and a month (`AAAAMM`), within some years.
     */
    public static function isValidMonthNumber(
        int $number,
        int $yearFrom = self::YEAR_MIN,
        int $yearTo = self::YEAR_MAX
    ): bool {
        return self::isValidNumber($number, $yearFrom, $yearTo, 6);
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
     * @throws InvalidPeriodException If the number of units is less than 1, or the
     * period is out of the years 1 to 9999.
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

        // More units than the years 1 to 9999 have (this also keeps the calculation of
        // the last day from overflowing an integer).
        if ($count > self::MAX_STEPS) {
            throw self::outOfYears();
        }

        $first = self::utc(self::dayOf($start));

        try {
            $last = self::lastDayOfUnits($first, $unit, $count);
        } catch (InvalidDateException $e) {
            throw self::outOfYears($e);
        }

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
     * Gives the first day of the period.
     */
    public function getStartDay(): Day
    {
        return Day::fromDate($this->start);
    }

    /**
     * Gives the last day of the period.
     */
    public function getEndDay(): Day
    {
        return Day::fromDate($this->end);
    }

    /**
     * Gives the number of days of the period.
     */
    public function getDays(): int
    {
        return self::dayNumber($this->end) - self::dayNumber($this->start) + 1;
    }

    /**
     * Tells if a day, the day of a date or a whole period is inside this
     * period.
     */
    public function contains(Day|DateTimeInterface|self $other): bool
    {
        if ($other instanceof Day) {
            $other = self::utc($other->toString());
        }

        if ($other instanceof self) {
            return self::key($other->start) >= self::key($this->start)
                && self::key($other->end) <= self::key($this->end)
            ;
        }

        // The days are compared as numbers: the texts of the days of a date out of the
        // years 1 to 9999 do not compare with the ones of the days of the period.
        $day = self::dayNumber($other);

        return $day >= self::dayNumber($this->start) && $day <= self::dayNumber($this->end);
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
        $first = $this->getStartMonth();
        $months = [];
        for ($index = 0, $count = $this->countMonths(); $index < $count; $index++) {
            $months[] = $first->next($index);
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
     *
     * @throws InvalidPeriodException If the result is out of the years 1 to 9999.
     */
    public function next(int $steps = 1): self
    {
        if ($steps > self::MAX_STEPS || $steps < -self::MAX_STEPS) {
            throw self::outOfYears();
        }

        try {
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
        } catch (InvalidDateException $e) {
            throw self::outOfYears($e);
        }
    }

    /**
     * Gives the period that is before this one, with the same length.
     *
     * @throws InvalidPeriodException If the result is out of the years 1 to 9999.
     */
    public function previous(int $steps = 1): self
    {
        // The number is checked before it changes its sign: the lowest integer
        // has no opposite.
        if ($steps > self::MAX_STEPS || $steps < -self::MAX_STEPS) {
            throw self::outOfYears();
        }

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
        for ($index = 1; ; $index++) {
            try {
                $end = DateUnit::DAY->subtract($unit->add($this->start, $index * $count), 1);
            } catch (InvalidDateException) {
                // The units that follow leave the years 1 to 9999: this period ends
                // before them.
                $end = $this->end;
            }

            // The days are dates in UTC, so they compare as moments, whatever the
            // years are.
            $end = min($end, $this->end);
            $periods[] = new self(self::key($start), self::key($end));
            if ($end == $this->end) {
                return $periods;
            }

            $start = DateUnit::DAY->add($end, 1);
        }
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
        // The day after the end is the first day of the year 10000 for a period that
        // ends on the last day of the years: it is calculated without their limits.
        $after = $this->end->modify('+1 day');
        $months = ((int) $after->format('Y') - (int) $this->start->format('Y')) * 12
            + (int) $after->format('n') - (int) $this->start->format('n');

        // A period that is less than a month from its first day is never the day after
        // the same day of a month: it has not got whole months.
        return self::addMonths($this->start, $months) == $after ? $months : null;
    }

    /**
     * Gives the last day of some units that start on a day: the day before the
     * same day of the units that follow.
     *
     * The day that follows the last one can be the first day of the year 10000,
     * for the period that ends on the last day of the years: the calculation does
     * not have their limits, and the caller checks the last day.
     *
     * @throws InvalidDateException If the days are out of the years 1 to 9999.
     */
    private static function lastDayOfUnits(DateTimeImmutable $first, DateUnit $unit, int $count): DateTimeImmutable
    {
        $months = $unit->getMonths();
        if ($months === null) {
            return DateUnit::DAY->add($first, $count * ($unit === DateUnit::WEEK ? 7 : 1) - 1);
        }

        return self::addMonths($first, $count * $months)->modify('-1 day');
    }

    /**
     * Gives the day of some months after a day, or the last day of that month if
     * it does not have the day. It has no limits of years.
     */
    private static function addMonths(DateTimeImmutable $day, int $months): DateTimeImmutable
    {
        // A month out of 1 to 12 moves the year: setDate() counts it from the year.
        $year = (int) $day->format('Y');
        $month = (int) $day->format('n') + $months;
        $days = (int) $day->setDate($year, $month, 1)->format('t');

        return $day->setDate($year, $month, min((int) $day->format('j'), $days));
    }

    /**
     * The calendar day of a date, written so that it can be compared.
     */
    private static function key(DateTimeInterface $date): string
    {
        return $date->format('Y-m-d');
    }

    /**
     * Tells if a day, written as `Y-m-d`, is in the years 1 to 9999: with four
     * digits for the year, the texts of the days compare as the days do.
     */
    private static function isSupported(string $day): bool
    {
        return strlen($day) === 10 && $day >= '0001-01-01' && $day <= '9999-12-31';
    }

    /**
     * The error of a period that leaves the years 1 to 9999.
     */
    private static function outOfYears(?Throwable $previous = null): InvalidPeriodException
    {
        return new InvalidPeriodException(['The period is out of the years 1 to 9999.'], previous: $previous);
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
    private static function dayOf(Day|DateTimeInterface|string $date): string
    {
        if ($date instanceof Day) {
            $day = $date->toString();
        } elseif ($date instanceof DateTimeInterface) {
            $day = self::key($date);
        } elseif (self::isExactDay($date)) {
            $day = $date;
        } else {
            throw new InvalidDateException([
                'The date {date} is not valid in the format {format}.',
                'date' => $date,
                'format' => 'Y-m-d',
            ]);
        }

        if (!self::isSupported($day)) {
            throw new InvalidDateException([
                'The date {date} is out of the years 1 to 9999.',
                'date' => $day,
            ]);
        }

        return $day;
    }

    /**
     * Tells if a text is a day that exists, written exactly as `Y-m-d`: the
     * text that is read from it, written again, is the same one (`2025-1-5`
     * is read, but it is not written so).
     */
    private static function isExactDay(string $text): bool
    {
        $notation = new FormatNotation('Y-m-d');
        if (!$notation->isValid($text)) {
            return false;
        }

        return $notation->format($notation->parse($text, new DateContext(new DateTimeZone('UTC')))) === $text;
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
        // The day is set with numbers: the text of a day of the year 10000 or of the
        // year 0 is not read as it is written.
        $day = (new DateTimeImmutable('2000-01-01', new DateTimeZone('UTC')))->setDate(
            (int) $date->format('Y'),
            (int) $date->format('n'),
            (int) $date->format('j')
        );

        return intdiv($day->getTimestamp(), 86400);
    }
}
