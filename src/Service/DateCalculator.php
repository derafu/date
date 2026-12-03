<?php

declare(strict_types=1);

/**
 * Derafu: Date - Months, periods, working days, date parsing and translatable date messages.
 *
 * Copyright (c) 2026 Esteban De La Fuente Rubio / Derafu <https://www.derafu.dev>
 * Licensed under the MIT License.
 * See LICENSE file for more details.
 */

namespace Derafu\Date\Service;

use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;
use Derafu\Date\Contract\DateCalculatorInterface;
use Derafu\Date\Contract\DateParserInterface;
use Derafu\Date\Enum\Weekday;
use Derafu\Date\Exception\InvalidDateException;
use Derafu\Date\Exception\SkippedDateException;
use Derafu\Date\Service\Notation\FormatNotation;
use Derafu\Date\ValueObject\Day;
use Derafu\Date\ValueObject\Month;
use Derafu\Date\ValueObject\Period;

/**
 * Calculations between dates, in the time zone and with the clock of its
 * context.
 */
final class DateCalculator implements DateCalculatorInterface
{
    /**
     * Time zone and clock of the calculator.
     */
    private readonly DateContext $context;

    /**
     * Reads the texts that the methods receive.
     */
    private readonly DateParserInterface $parser;

    /**
     * Reads the days that the calculator gives as dates.
     */
    private readonly FormatNotation $day;

    /**
     * Reads the last instant of the last day that the calculator can give.
     */
    private readonly FormatNotation $dayAndTime;

    /**
     * @param DateContext|null $context Time zone and clock. Without it, the
     * default zone of PHP and the clock of the system.
     */
    public function __construct(?DateContext $context = null)
    {
        $this->context = $context ?? new DateContext();
        $this->parser = new DateParser($this->context);
        $this->day = new FormatNotation('Y-m-d');
        $this->dayAndTime = new FormatNotation('Y-m-d H:i:s.u');
    }

    /**
     * {@inheritDoc}
     */
    public function age(Day|DateTimeInterface|string $birth): int
    {
        // The age counts the days of the calendar: a person is a year older on the
        // day of the birthday, at any time of it.
        $diff = $this->day($birth)->diff($this->day(null));

        return $diff->invert === 1 ? -$diff->y : $diff->y;
    }

    /**
     * {@inheritDoc}
     */
    public function daysBetween(
        Day|DateTimeInterface|string $from,
        Day|DateTimeInterface|string|null $to = null
    ): int {
        // The days of the calendar, as the days that the dates show: a day that the
        // zone starts at 01:00 is a day like the others.
        $diff = $this->day($from)->diff($this->day($to));

        return $diff->invert === 1 ? -(int) $diff->days : (int) $diff->days;
    }

    /**
     * {@inheritDoc}
     */
    public function monthsBetween(
        DateTimeInterface|string|int $from,
        DateTimeInterface|string|int|null $to = null
    ): int {
        $from = $this->month($from);
        $to = $to === null ? $this->currentMonth() : $this->month($to);

        return $from->monthsUntil($to);
    }

    /**
     * {@inheritDoc}
     */
    public function countMatchingDays(
        Day|DateTimeInterface|string $from,
        Day|DateTimeInterface|string $to,
        array $days,
        bool $excludeWeekend = false
    ): int {
        $current = $this->day($from);
        $last = $this->day($to);
        $wanted = array_flip($days);

        // The days are dates in UTC, so they compare as moments: the text of a day after
        // the year 9999 compares before the text of the last day of that year.
        $count = 0;
        while ($current <= $last) {
            $isWeekend = Weekday::fromDate($current)->isWeekend();
            if (isset($wanted[$current->format('Y-m-d')]) && !($excludeWeekend && $isWeekend)) {
                $count++;
            }
            $current = $current->modify('+1 day');
        }

        return $count;
    }

    /**
     * {@inheritDoc}
     */
    public function firstDayOfWeek(Day|DateTimeInterface|string|null $date = null): DateTimeImmutable
    {
        return $this->startOf($this->day($date)->modify('monday this week'));
    }

    /**
     * {@inheritDoc}
     */
    public function lastDayOfWeek(Day|DateTimeInterface|string|null $date = null): DateTimeImmutable
    {
        return $this->endOf($this->day($date)->modify('sunday this week'));
    }

    /**
     * {@inheritDoc}
     */
    public function startOfDay(Day|DateTimeInterface|string $date): DateTimeImmutable
    {
        return $this->startOf($this->day($date));
    }

    /**
     * {@inheritDoc}
     */
    public function endOfDay(Day|DateTimeInterface|string $date): DateTimeImmutable
    {
        return $this->endOf($this->day($date));
    }

    /**
     * {@inheritDoc}
     */
    public function years(int $total, ?int $from = null): array
    {
        if ($total < 1) {
            return [];
        }

        // More years than the years 1 to 9999 have would only fill the memory.
        if ($total > 9999) {
            throw new InvalidDateException([
                'The number of years must be {max} or less, {total} was given.',
                'max' => 9999,
                'total' => $total,
            ]);
        }

        $start = $from ?? (int) $this->context->now()->format('Y');

        return range($start, $start - $total + 1);
    }

    /**
     * {@inheritDoc}
     */
    public function currentMonth(): Month
    {
        return Month::fromDate($this->context->now());
    }

    /**
     * {@inheritDoc}
     */
    public function today(): Day
    {
        return Day::fromDate($this->context->now());
    }

    /**
     * {@inheritDoc}
     */
    public function firstDay(Month $month): DateTimeImmutable
    {
        return $this->startOf($this->utc($month->toString() . '-01'));
    }

    /**
     * {@inheritDoc}
     */
    public function lastDay(Month $month): DateTimeImmutable
    {
        return $this->startOf($this->utc($this->lastDayOf($month)));
    }

    /**
     * {@inheritDoc}
     */
    public function endOfMonth(Month $month): DateTimeImmutable
    {
        return $this->endOf($this->utc($this->lastDayOf($month)));
    }

    /**
     * {@inheritDoc}
     */
    public function start(Period $period): DateTimeImmutable
    {
        return $this->startOf($this->utc($period->toArray()['start']));
    }

    /**
     * {@inheritDoc}
     */
    public function end(Period $period): DateTimeImmutable
    {
        return $this->startOf($this->utc($period->toArray()['end']));
    }

    /**
     * {@inheritDoc}
     */
    public function endOfPeriod(Period $period): DateTimeImmutable
    {
        return $this->endOf($this->utc($period->toArray()['end']));
    }

    /**
     * Gives a day, or the day of a date, a text or the current moment, as the
     * start of that day in UTC: a day of the calendar that can be moved without
     * the changes of time of a zone.
     */
    private function day(Day|DateTimeInterface|string|null $date): DateTimeImmutable
    {
        if ($date instanceof Day) {
            return $this->utc($date->toString());
        }

        $date = $date === null ? $this->context->now() : $this->parser->ensure($date);

        return $this->utc($date->format('Y-m-d'));
    }

    /**
     * A day written as `Y-m-d`, as the start of that day in UTC.
     */
    private function utc(string $day): DateTimeImmutable
    {
        return new DateTimeImmutable($day, new DateTimeZone('UTC'));
    }

    /**
     * The last day of a month, written as `Y-m-d`.
     */
    private function lastDayOf(Month $month): string
    {
        return sprintf('%s-%02d', $month->toString(), $month->getDays());
    }

    /**
     * The first instant of a day of the calendar, in the zone of the context.
     *
     * @throws SkippedDateException If the day does not exist in the zone.
     */
    private function startOf(DateTimeImmutable $day): DateTimeImmutable
    {
        return $this->day->parse($day->format('Y-m-d'), $this->context);
    }

    /**
     * The last instant of a day of the calendar, in the zone of the context: the
     * one before the first instant of the next day. When the zone skips the
     * next day, that is the instant at which the clocks go forward.
     *
     * @throws SkippedDateException If the day does not exist in the zone.
     */
    private function endOf(DateTimeImmutable $day): DateTimeImmutable
    {
        // The day must exist in the zone, as for its start.
        $this->startOf($day);

        // The last day of the years 1 to 9999 has no next day to read: it ends at the
        // end of its last minute.
        $following = $day->modify('+1 day');
        if ((int) $following->format('Y') > 9999) {
            return $this->dayAndTime->parse($day->format('Y-m-d') . ' 23:59:59.999999', $this->context);
        }

        $next = $this->parser->parse($following->format('Y-m-d'));

        // The microsecond is taken from the instant, in UTC: on the clock of the
        // zone, the time before the first hour of a day without midnight is an
        // hour that the zone skips.
        return $next->setTimezone(new DateTimeZone('UTC'))
            ->modify('-1 microsecond')
            ->setTimezone($next->getTimezone())
        ;
    }

    private function month(DateTimeInterface|string|int $value): Month
    {
        return match (true) {
            is_int($value) => Month::fromInt($value),
            default => Month::fromDate($this->parser->ensure($value)),
        };
    }
}
