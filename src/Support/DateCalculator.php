<?php

declare(strict_types=1);

/**
 * Derafu: Date - Months, periods, working days, date parsing and translatable date messages.
 *
 * Copyright (c) 2026 Esteban De La Fuente Rubio / Derafu <https://www.derafu.dev>
 * Licensed under the MIT License.
 * See LICENSE file for more details.
 */

namespace Derafu\Date\Support;

use DateTimeImmutable;
use DateTimeInterface;
use Derafu\Date\Enum\Weekday;
use Derafu\Date\Service\SystemClock;
use Derafu\Date\ValueObject\Month;
use Psr\Clock\ClockInterface;

/**
 * Calculations between dates.
 *
 * What depends on the current date takes a clock, and uses the clock of the
 * system if it is not given one.
 */
final class DateCalculator
{
    /**
     * Gives the age in years that a person born on a date has.
     *
     * @param DateTimeInterface|string $birth The date of birth.
     * @param ClockInterface|null $clock Gives the current date.
     */
    public static function age(
        DateTimeInterface|string $birth,
        ?ClockInterface $clock = null
    ): int {
        $diff = DateParser::ensure($birth)->diff(self::now($clock));

        return $diff->invert === 1 ? -$diff->y : $diff->y;
    }

    /**
     * Counts the complete days from a date to another one (negative if the
     * second one is before).
     *
     * @param DateTimeInterface|string $from Start.
     * @param DateTimeInterface|string|null $to End, or `null` for the current date.
     * @param ClockInterface|null $clock Gives the current date.
     */
    public static function daysBetween(
        DateTimeInterface|string $from,
        DateTimeInterface|string|null $to = null,
        ?ClockInterface $clock = null
    ): int {
        $from = DateParser::ensure($from);
        $to = $to === null ? self::now($clock) : DateParser::ensure($to);
        $diff = $from->diff($to);

        return $diff->invert === 1 ? -(int) $diff->days : (int) $diff->days;
    }

    /**
     * Counts the months from the month of a date to the month of another one,
     * without looking at the days (negative if the second one is before).
     *
     * A period written as a number (`202511`) is accepted instead of a date.
     *
     * @param DateTimeInterface|string|int $from Start.
     * @param DateTimeInterface|string|int|null $to End, or `null` for the current date.
     * @param ClockInterface|null $clock Gives the current date.
     */
    public static function monthsBetween(
        DateTimeInterface|string|int $from,
        DateTimeInterface|string|int|null $to = null,
        ?ClockInterface $clock = null
    ): int {
        $from = self::month($from);
        $to = $to === null ? Month::fromDate(self::now($clock)) : self::month($to);

        return $from->monthsUntil($to);
    }

    /**
     * Counts how many days of a range are in a list of dates.
     *
     * @param DateTimeInterface|string $from First day of the range.
     * @param DateTimeInterface|string $to Last day of the range.
     * @param list<string> $days Dates (`Y-m-d`) that are counted if they are in the range.
     * @param bool $excludeWeekend Whether the Saturdays and the Sundays are not counted.
     */
    public static function countMatchingDays(
        DateTimeInterface|string $from,
        DateTimeInterface|string $to,
        array $days,
        bool $excludeWeekend = false
    ): int {
        $current = DateParser::ensure($from);
        $to = DateParser::ensure($to);
        $wanted = array_flip($days);

        $count = 0;
        while ($current->format('Y-m-d') <= $to->format('Y-m-d')) {
            $isWeekend = in_array(Weekday::fromDate($current), [Weekday::SATURDAY, Weekday::SUNDAY], true);
            if (isset($wanted[$current->format('Y-m-d')]) && !($excludeWeekend && $isWeekend)) {
                $count++;
            }
            $current = $current->modify('+1 day');
        }

        return $count;
    }

    /**
     * Gives the first moment of the week of a date: Monday, at the start of the day.
     *
     * @param DateTimeInterface|string|null $date The date, or `null` for the current one.
     * @param ClockInterface|null $clock Gives the current date.
     */
    public static function firstDayOfWeek(
        DateTimeInterface|string|null $date = null,
        ?ClockInterface $clock = null
    ): DateTimeImmutable {
        $date = $date === null ? self::now($clock) : DateParser::ensure($date);

        return $date->modify('monday this week')->setTime(0, 0);
    }

    /**
     * Gives the last moment of the week of a date: Sunday, at the end of the day.
     *
     * @param DateTimeInterface|string|null $date The date, or `null` for the current one.
     * @param ClockInterface|null $clock Gives the current date.
     */
    public static function lastDayOfWeek(
        DateTimeInterface|string|null $date = null,
        ?ClockInterface $clock = null
    ): DateTimeImmutable {
        $date = $date === null ? self::now($clock) : DateParser::ensure($date);

        return $date->modify('sunday this week')->setTime(23, 59, 59, 999999);
    }

    /**
     * Gives a list of years, from the most recent to the oldest.
     *
     * @param int $total Number of years.
     * @param int|null $from The most recent year, or `null` for the current one.
     * @param ClockInterface|null $clock Gives the current date.
     * @return list<int>
     */
    public static function years(
        int $total,
        ?int $from = null,
        ?ClockInterface $clock = null
    ): array {
        if ($total < 1) {
            return [];
        }

        $start = $from ?? (int) self::now($clock)->format('Y');

        return range($start, $start - $total + 1);
    }

    private static function now(?ClockInterface $clock): DateTimeImmutable
    {
        return ($clock ?? new SystemClock())->now();
    }

    private static function month(DateTimeInterface|string|int $value): Month
    {
        return match (true) {
            is_int($value) => Month::fromInt($value),
            default => Month::fromDate(DateParser::ensure($value)),
        };
    }
}
