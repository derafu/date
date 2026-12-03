<?php

declare(strict_types=1);

/**
 * Derafu: Date - Months, periods, working days, date parsing and translatable date messages.
 *
 * Copyright (c) 2026 Esteban De La Fuente Rubio / Derafu <https://www.derafu.dev>
 * Licensed under the MIT License.
 * See LICENSE file for more details.
 */

namespace Derafu\Date\Contract;

use DateTimeImmutable;
use DateTimeInterface;
use Derafu\Date\Exception\InvalidDateException;
use Derafu\Date\Exception\SkippedDateException;
use Derafu\Date\ValueObject\Day;
use Derafu\Date\ValueObject\Month;
use Derafu\Date\ValueObject\Period;

/**
 * Calculations between dates, and the instants that the days of the calendar
 * have in a time zone.
 *
 * What depends on the current date takes it from the clock, and what reads a
 * text without a zone reads it in the zone, both of the context of the
 * calculator. A `Day` is that day of the calendar, in any zone.
 */
interface DateCalculatorInterface
{
    /**
     * Gives the age in years that a person born on a date has.
     *
     * It counts the days of the calendar: a person is a year older on the day of
     * the birthday, at any time of it. The day of a date is the one that it shows
     * in its own zone, and today is the day that the clock shows in the zone of the
     * context.
     *
     * @param Day|DateTimeInterface|string $birth The day or the date of birth.
     */
    public function age(Day|DateTimeInterface|string $birth): int;

    /**
     * Counts the days of the calendar from the day of a date to the day of another
     * one (negative if the second one is before), whatever the time of each.
     *
     * The day of a date is the one that it shows in its own zone, so a day that
     * starts at 01:00 because the clocks go forward at midnight, or that has 23
     * or 25 hours, is a day like the others.
     *
     * @param Day|DateTimeInterface|string $from Start.
     * @param Day|DateTimeInterface|string|null $to End, or `null` for the day of the clock.
     */
    public function daysBetween(
        Day|DateTimeInterface|string $from,
        Day|DateTimeInterface|string|null $to = null
    ): int;

    /**
     * Counts the months from the month of a date to the month of another one,
     * without looking at the days (negative if the second one is before).
     *
     * A period written as a number (`202511`) is accepted instead of a date.
     *
     * @param DateTimeInterface|string|int $from Start.
     * @param DateTimeInterface|string|int|null $to End, or `null` for the current moment.
     */
    public function monthsBetween(
        DateTimeInterface|string|int $from,
        DateTimeInterface|string|int|null $to = null
    ): int;

    /**
     * Counts how many days of a range are in a list of dates.
     *
     * @param Day|DateTimeInterface|string $from First day of the range.
     * @param Day|DateTimeInterface|string $to Last day of the range.
     * @param list<string> $days Dates (`Y-m-d`) that are counted if they are in the range.
     * @param bool $excludeWeekend Whether the Saturdays and the Sundays are not counted.
     */
    public function countMatchingDays(
        Day|DateTimeInterface|string $from,
        Day|DateTimeInterface|string $to,
        array $days,
        bool $excludeWeekend = false
    ): int;

    /**
     * Gives the first instant of the week of a date: the start of its Monday,
     * in the zone of the context.
     *
     * @param Day|DateTimeInterface|string|null $date The day or the date, or `null` for the current moment.
     */
    public function firstDayOfWeek(Day|DateTimeInterface|string|null $date = null): DateTimeImmutable;

    /**
     * Gives the last instant of the week of a date: the end of its Sunday, in
     * the zone of the context.
     *
     * @param Day|DateTimeInterface|string|null $date The day or the date, or `null` for the current moment.
     */
    public function lastDayOfWeek(Day|DateTimeInterface|string|null $date = null): DateTimeImmutable;

    /**
     * Gives a list of years, from the most recent to the oldest.
     *
     * @param int $total Number of years, up to 9999.
     * @param int|null $from The most recent year, or `null` for the current one.
     * @return list<int>
     * @throws InvalidDateException If the number of years is more than 9999.
     */
    public function years(int $total, ?int $from = null): array;

    /**
     * Gives the month of the current moment, in the zone of the context.
     */
    public function currentMonth(): Month;

    /**
     * Gives the current day, the one that the clock shows in the zone of the
     * context.
     */
    public function today(): Day;

    /**
     * Gives the first instant of the day of a date, in the zone of the context.
     *
     * The day is a `Day`, the one that a date shows in its own zone, or the one
     * that a text says in the zone of the context. It is the midnight, except when the
     * zone has no midnight on that day: then it is the first hour that the day
     * has.
     *
     * @param Day|DateTimeInterface|string $date The day or the date.
     * @throws SkippedDateException If the day does not exist in the zone.
     */
    public function startOfDay(Day|DateTimeInterface|string $date): DateTimeImmutable;

    /**
     * Gives the last instant of the day of a date, in the zone of the context:
     * the one before the first instant of the next day (`23:59:59.999999`,
     * except on a day that the clocks change on).
     *
     * @param Day|DateTimeInterface|string $date The day or the date, as in `startOfDay()`.
     * @throws SkippedDateException If the day does not exist in the zone.
     */
    public function endOfDay(Day|DateTimeInterface|string $date): DateTimeImmutable;

    /**
     * Gives the first day of a month, at the start of the day.
     *
     * @throws SkippedDateException If the day does not exist in the zone.
     */
    public function firstDay(Month $month): DateTimeImmutable;

    /**
     * Gives the last day of a month, at the start of the day. The last instant
     * of the month is given by `endOfMonth()`.
     *
     * @throws SkippedDateException If the day does not exist in the zone.
     */
    public function lastDay(Month $month): DateTimeImmutable;

    /**
     * Gives the last instant of a month, in the zone of the context.
     *
     * @throws SkippedDateException If the last day does not exist in the zone.
     */
    public function endOfMonth(Month $month): DateTimeImmutable;

    /**
     * Gives the first day of a period, at the start of the day.
     *
     * @throws SkippedDateException If the day does not exist in the zone.
     */
    public function start(Period $period): DateTimeImmutable;

    /**
     * Gives the last day of a period, at the start of the day. The last instant
     * of the period is given by `endOfPeriod()`.
     *
     * @throws SkippedDateException If the day does not exist in the zone.
     */
    public function end(Period $period): DateTimeImmutable;

    /**
     * Gives the last instant of a period, in the zone of the context. The first
     * instant after it is the start of the period that follows it
     * (`start($period->next())`), so a range of moments is written as `>= start`
     * and `<= endOfPeriod`, or as `>= start` and `< start($period->next())`.
     *
     * @throws SkippedDateException If the last day does not exist in the zone.
     */
    public function endOfPeriod(Period $period): DateTimeImmutable;
}
