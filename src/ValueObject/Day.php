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
use Derafu\Date\Enum\DateUnit;
use Derafu\Date\Enum\Weekday;
use Derafu\Date\Exception\InvalidDateException;
use Derafu\Date\Service\SystemClock;
use JsonSerializable;
use Psr\Clock\ClockInterface;
use Stringable;

/**
 * A day of the calendar: a year, a month and a day of that month.
 *
 * It is written as `AAAA-MM-DD` (`2026-12-02`). It does not change: moving it
 * gives another day.
 *
 * A day is a part of the calendar and it has no time zone: the date of a
 * document, a holiday, a birthday. The instant that it starts or ends in a zone
 * is given by `DateCalculator`.
 *
 * Two days also compare with the operators of PHP (`<`, `==`) and with
 * `sort()`, as days of the calendar.
 */
final readonly class Day implements JsonSerializable, Stringable
{
    /**
     * Letters of the formats of PHP that write a time or a time zone: a day has
     * neither.
     */
    private const string TIME_LETTERS = 'aABgGhHisuveIOPpTZcrU';

    /**
     * PHP compares two objects of the same class by their properties, in the
     * order in which they are declared: the year, the month and the day are
     * that order, so the operators compare the days as the calendar does.
     */
    private function __construct(
        private int $year,
        private int $month,
        private int $day
    ) {
    }

    /**
     * Creates a day from its year, its month and its number in the month.
     *
     * @throws InvalidDateException If the day is not in the calendar of the
     * years 1 to 9999.
     */
    public static function of(int $year, int $month, int $day): self
    {
        // checkdate() refuses the years before 1.
        if ($year > 9999 || !checkdate($month, $day, $year)) {
            throw new InvalidDateException([
                'Invalid day: {year}-{month}-{day}.',
                'year' => $year,
                'month' => $month,
                'day' => $day,
            ]);
        }

        return new self($year, $month, $day);
    }

    /**
     * Creates a day from a text written as `AAAA-MM-DD`.
     *
     * @throws InvalidDateException If the text is not a day.
     */
    public static function fromString(string $day): self
    {
        if (preg_match('/^(?<year>\d{4})-(?<month>\d{2})-(?<day>\d{2})$/D', $day, $matches) !== 1) {
            throw new InvalidDateException([
                'Invalid day text: {day}.',
                'day' => $day,
            ]);
        }

        return self::of((int) $matches['year'], (int) $matches['month'], (int) $matches['day']);
    }

    /**
     * Gives the day of a date, the one that the date shows in its own time
     * zone.
     *
     * @throws InvalidDateException If the date is out of the years 1 to 9999.
     */
    public static function fromDate(DateTimeInterface $date): self
    {
        return self::of((int) $date->format('Y'), (int) $date->format('n'), (int) $date->format('j'));
    }

    /**
     * Gives the current day, the one that the moment of the clock shows in its
     * own time zone. `DateCalculator::currentDay()` gives it in the zone of a
     * context.
     *
     * @param ClockInterface|null $clock Gives the current date, or `null` for
     * the clock of the system.
     */
    public static function current(?ClockInterface $clock = null): self
    {
        return self::fromDate(($clock ?? new SystemClock())->now());
    }

    public function getYear(): int
    {
        return $this->year;
    }

    /**
     * Gives the number of the month of the day, from 1 to 12.
     */
    public function getMonth(): int
    {
        return $this->month;
    }

    /**
     * Gives the number of the day in its month, from 1 to 31.
     */
    public function getDay(): int
    {
        return $this->day;
    }

    /**
     * Gives the day of the week.
     */
    public function getWeekday(): Weekday
    {
        return Weekday::fromDate($this->utc());
    }

    /**
     * Gives the month of the day.
     */
    public function toMonth(): Month
    {
        return Month::of($this->year, $this->month);
    }

    /**
     * Gives the day that is some units after this one (before, if the number is
     * negative). A month or a year that does not have the day gives its last
     * day: a month after January 31 is February 28 or 29.
     *
     * @throws InvalidDateException If the result is out of the years 1 to 9999.
     */
    public function next(int $steps = 1, DateUnit $unit = DateUnit::DAY): self
    {
        return self::fromDate($unit->add($this->utc(), $steps));
    }

    /**
     * Gives the day that is some units before this one (after, if the number is
     * negative).
     *
     * @throws InvalidDateException If the result is out of the years 1 to 9999.
     */
    public function previous(int $steps = 1, DateUnit $unit = DateUnit::DAY): self
    {
        return self::fromDate($unit->subtract($this->utc(), $steps));
    }

    /**
     * Gives the number of days from this one to another one (negative if the
     * other one is before).
     */
    public function daysUntil(self $other): int
    {
        return intdiv($other->utc()->getTimestamp() - $this->utc()->getTimestamp(), 86400);
    }

    /**
     * Compares with another day: negative if this one is before, positive if it
     * is after and zero if they are the same day.
     */
    public function compareTo(self $other): int
    {
        return [$this->year, $this->month, $this->day] <=> [$other->year, $other->month, $other->day];
    }

    public function isBefore(self $other): bool
    {
        return $this->compareTo($other) < 0;
    }

    public function isAfter(self $other): bool
    {
        return $this->compareTo($other) > 0;
    }

    public function equals(self $other): bool
    {
        return $this->compareTo($other) === 0;
    }

    /**
     * Gives the day as a text written as `AAAA-MM-DD`.
     */
    public function toString(): string
    {
        return sprintf('%04d-%02d-%02d', $this->year, $this->month, $this->day);
    }

    /**
     * Writes the day in a format of PHP, as `DateTimeInterface::format()` does
     * (`d/m/Y` gives `02/12/2026`). A character after a backslash is written as
     * it is.
     *
     * @throws InvalidDateException If the format writes a time or a time zone,
     * which a day does not have.
     */
    public function format(string $format): string
    {
        $length = strlen($format);
        for ($i = 0; $i < $length; $i++) {
            if ($format[$i] === '\\') {
                $i++;
            } elseif (str_contains(self::TIME_LETTERS, $format[$i])) {
                throw new InvalidDateException([
                    'The format {format} writes a time or a time zone, which a day does not have.',
                    'format' => $format,
                ]);
            }
        }

        return $this->utc()->format($format);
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
     */
    public function jsonSerialize(): string
    {
        return $this->toString();
    }

    /**
     * The start of the day in UTC: a day that is counted and moved without the
     * changes of time of any zone.
     */
    private function utc(): DateTimeImmutable
    {
        return (new DateTimeImmutable('@0'))->setDate($this->year, $this->month, $this->day);
    }
}
