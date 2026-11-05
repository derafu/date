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
use Derafu\Date\Exception\InvalidMonthException;
use Derafu\Date\Service\SystemClock;
use JsonSerializable;
use Psr\Clock\ClockInterface;
use Stringable;

/**
 * A month of the calendar: a year and a month of that year.
 *
 * It is written as `AAAA-MM` (`2025-11`) and, for what keeps months as numbers,
 * as `AAAAMM` (`202511`). It does not change: moving it gives another month.
 */
final readonly class Month implements JsonSerializable, Stringable
{
    private function __construct(
        private int $year,
        private int $month
    ) {
    }

    /**
     * Creates a month from its year and its number.
     *
     * @param int $year Year, from 1 to 9999.
     * @param int $month Number of the month, from 1 to 12.
     * @throws InvalidMonthException If the year or the month are not valid.
     */
    public static function of(int $year, int $month): self
    {
        if ($year < 1 || $year > 9999 || $month < 1 || $month > 12) {
            throw new InvalidMonthException([
                'Invalid month: {year}-{month}.',
                'year' => $year,
                'month' => $month,
            ]);
        }

        return new self($year, $month);
    }

    /**
     * Creates a month from a text written as `AAAA-MM`.
     *
     * @throws InvalidMonthException If the text is not a month.
     */
    public static function fromString(string $month): self
    {
        if (preg_match('/^(\d{4})-(\d{2})$/', $month, $matches) !== 1) {
            throw new InvalidMonthException([
                'Invalid month text: {month}.',
                'month' => $month,
            ]);
        }

        return self::of((int) $matches[1], (int) $matches[2]);
    }

    /**
     * Creates a month from a number written as `AAAAMM`.
     *
     * @throws InvalidMonthException If the number is not a month.
     */
    public static function fromInt(int $period): self
    {
        $text = (string) $period;
        if (strlen($text) !== 6) {
            throw new InvalidMonthException([
                'Invalid month period: {period}.',
                'period' => $period,
            ]);
        }

        $year = (int) substr($text, 0, 4);
        $month = (int) substr($text, 4, 2);
        if ($year < 1 || $month < 1 || $month > 12) {
            throw new InvalidMonthException([
                'Invalid month period: {period}.',
                'period' => $period,
            ]);
        }

        return new self($year, $month);
    }

    /**
     * Creates a month from a number written as `AAAAMM`, or gives `null` if it
     * is not a month.
     */
    public static function tryFromInt(int $period): ?self
    {
        try {
            return self::fromInt($period);
        } catch (InvalidMonthException) {
            return null;
        }
    }

    /**
     * Gives the month of a date.
     */
    public static function fromDate(DateTimeInterface $date): self
    {
        return self::of((int) $date->format('Y'), (int) $date->format('n'));
    }

    /**
     * Gives the current month.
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
     * Gives the number of the month in its year, from 1 to 12.
     */
    public function getMonth(): int
    {
        return $this->month;
    }

    /**
     * Gives the first day of the month, at the start of the day.
     */
    public function getFirstDay(): DateTimeImmutable
    {
        return (new DateTimeImmutable('today'))
            ->setDate($this->year, $this->month, 1)
            ->setTime(0, 0)
        ;
    }

    /**
     * Gives the last day of the month, at the start of the day.
     */
    public function getLastDay(): DateTimeImmutable
    {
        return $this->getFirstDay()->setDate($this->year, $this->month, $this->getDays());
    }

    /**
     * Gives the number of days of the month.
     */
    public function getDays(): int
    {
        return (int) $this->getFirstDay()->format('t');
    }

    /**
     * Tells if a date is in the month.
     */
    public function contains(DateTimeInterface $date): bool
    {
        return (int) $date->format('Y') === $this->year
            && (int) $date->format('n') === $this->month
        ;
    }

    /**
     * Gives the month that is some months after this one (before, if the
     * number is negative).
     *
     * @throws InvalidMonthException If the result is out of the years 1 to 9999.
     */
    public function next(int $steps = 1): self
    {
        $total = $this->year * 12 + $this->month - 1 + $steps;
        $year = (int) floor($total / 12);

        return self::of($year, $total - $year * 12 + 1);
    }

    /**
     * Gives the month that is some months before this one (after, if the
     * number is negative).
     *
     * @throws InvalidMonthException If the result is out of the years 1 to 9999.
     */
    public function previous(int $steps = 1): self
    {
        return $this->next(-$steps);
    }

    /**
     * Gives the number of months from this one to another one (negative if the
     * other one is before).
     */
    public function monthsUntil(self $other): int
    {
        return ($other->year - $this->year) * 12 + $other->month - $this->month;
    }

    /**
     * Compares with another month: negative if this one is before, positive if
     * it is after and zero if they are the same month.
     */
    public function compareTo(self $other): int
    {
        return [$this->year, $this->month] <=> [$other->year, $other->month];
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
     * Gives the period of the month.
     */
    public function toPeriod(): Period
    {
        return Period::fromMonth($this);
    }

    /**
     * Gives the month as a number written as `AAAAMM`.
     */
    public function toInt(): int
    {
        return $this->year * 100 + $this->month;
    }

    /**
     * Gives the month as a text written as `AAAA-MM`.
     */
    public function toString(): string
    {
        return sprintf('%04d-%02d', $this->year, $this->month);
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
}
