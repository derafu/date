<?php

declare(strict_types=1);

/**
 * Derafu: Date - Months, periods, working days, date parsing and translatable date messages.
 *
 * Copyright (c) 2026 Esteban De La Fuente Rubio / Derafu <https://www.derafu.dev>
 * Licensed under the MIT License.
 * See LICENSE file for more details.
 */

namespace Derafu\TestsDate\Audit;

use DateTimeImmutable;
use DateTimeZone;
use Derafu\Date\Enum\DateUnit;
use Derafu\Date\Enum\Weekday;
use Derafu\Date\Exception\InvalidDateException;
use Derafu\Date\Exception\InvalidMonthException;
use Derafu\Date\Service\DateContext;
use Derafu\Date\ValueObject\Month;
use Derafu\Date\ValueObject\Period;
use Derafu\Date\ValueObject\WorkCalendar;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * Random months, periods, moves of a unit and working days are compared with
 * oracles that are written with plain loops over the days: what the objects say
 * must be what counting the days says.
 *
 * It exercises the whole package: its coverage is given by the tests of each class.
 */
#[CoversNothing]
final class ValueObjectsAgainstOraclesTest extends TestCase
{
    private const int CASES = 250;

    private DateTimeZone $utc;

    protected function setUp(): void
    {
        $this->utc = new DateTimeZone('UTC');
    }

    /**
     * @return array<string, array{int}>
     */
    public static function provideSeeds(): array
    {
        return ['seed 1' => [1], 'seed 2' => [2], 'seed 3' => [3], 'seed 4' => [4]];
    }

    #[Test]
    #[DataProvider('provideSeeds')]
    public function shouldAgreeWithTheOracles(int $seed): void
    {
        mt_srand($seed);
        $failures = [];

        for ($case = 0; $case < self::CASES; $case++) {
            $failures = [
                ...$failures,
                ...$this->periodCase(),
                ...$this->monthCase(),
                ...$this->unitCase(),
                ...$this->calendarCase(),
            ];
        }

        $this->assertSame([], array_slice($failures, 0, 10));
    }

    /**
     * The day that is some days after the first of January of 2000.
     */
    private function day(int $number): DateTimeImmutable
    {
        return (new DateTimeImmutable('2000-01-01', $this->utc))->modify(sprintf('%+d days', $number));
    }

    /**
     * The number of a day, counted from the first of January of 2000.
     */
    private function number(string $day): int
    {
        $difference = (new DateTimeImmutable('2000-01-01', $this->utc))->diff(new DateTimeImmutable($day, $this->utc));

        return (int) $difference->format('%r%a');
    }

    private function daysIn(int $year, int $month): int
    {
        $leap = ($year % 4 === 0 && $year % 100 !== 0) || $year % 400 === 0;

        return [1 => 31, 2 => $leap ? 29 : 28, 3 => 31, 4 => 30, 5 => 31, 6 => 30, 7 => 31, 8 => 31, 9 => 30, 10 => 31, 11 => 30, 12 => 31][$month];
    }

    /**
     * Gives the failure of a check, if it fails.
     *
     * @return list<string>
     */
    private function check(string $name, bool $holds, string $detail): array
    {
        return $holds ? [] : [$name . ': ' . $detail];
    }

    /**
     * @return list<string>
     */
    private function periodCase(): array
    {
        $failures = [];
        $a = mt_rand(-200000, 200000);
        $length = mt_rand(0, mt_rand(0, 1) === 1 ? 60 : 1200);
        $b = $a + $length;
        $period = Period::between($this->day($a)->format('Y-m-d'), $this->day($b)->format('Y-m-d'));
        $text = $period->toString();

        $failures = [...$failures, ...$this->check('getDays', $period->getDays() === $length + 1, $text)];

        $x = mt_rand($a - 40, $b + 40);
        $failures = [...$failures, ...$this->check('contains(date)', $period->contains($this->day($x)) === ($x >= $a && $x <= $b), "$text $x")];

        $c = mt_rand(-200000, 200000);
        $other = Period::between($this->day($c)->format('Y-m-d'), $this->day($c + mt_rand(0, 90))->format('Y-m-d'));
        $otherStart = $this->number($other->toArray()['start']);
        $otherEnd = $this->number($other->toArray()['end']);
        $failures = [
            ...$failures,
            ...$this->check('overlaps', $period->overlaps($other) === ($a <= $otherEnd && $otherStart <= $b), "$text {$other->toString()}"),
            ...$this->check('contains(period)', $period->contains($other) === ($otherStart >= $a && $otherEnd <= $b), "$text {$other->toString()}"),
            ...$this->check('equals', $period->equals($period) && $period->equals($other) === ($otherStart === $a && $otherEnd === $b), "$text {$other->toString()}"),
        ];

        $units = DateUnit::cases();
        $unit = $units[mt_rand(0, 5)];
        $count = mt_rand(1, 4);
        $parts = $period->split($unit, $count);
        $contiguous = true;
        $previousEnd = $a - 1;
        foreach ($parts as $part) {
            $start = $this->number($part->toArray()['start']);
            $end = $this->number($part->toArray()['end']);
            if ($start !== $previousEnd + 1 || $end < $start) {
                $contiguous = false;
            }
            $previousEnd = $end;
        }
        $failures = [...$failures, ...$this->check('split covers the period without gaps', $contiguous && $previousEnd === $b, "$text {$unit->name}x$count")];

        if ($unit === DateUnit::DAY || $unit === DateUnit::WEEK) {
            $size = ($unit === DateUnit::WEEK ? 7 : 1) * $count;
            $exact = count($parts) === (int) ceil(($length + 1) / $size);
            foreach ($parts as $index => $part) {
                $expected = $index === count($parts) - 1 ? min($length + 1 - $size * $index, $size) : $size;
                $exact = $exact && $part->getDays() === $expected;
            }
            $failures = [...$failures, ...$this->check('split of days and weeks has the length of the unit', $exact, "$text {$unit->name}x$count")];
        }

        $months = $period->getMonths();
        $first = Month::fromDate($this->day($a));
        $last = Month::fromDate($this->day($b));
        $failures = [...$failures, ...$this->check(
            'getMonths and countMonths',
            count($months) === $period->countMonths()
                && $first->equals($months[0])
                && $last->equals($months[count($months) - 1])
                && $period->countMonths() === $first->monthsUntil($last) + 1,
            $text
        )];

        $startDay = $this->day($a);
        $endDay = $this->day($b);
        $startsMonth = $startDay->format('j') === '1';
        $endsMonth = (int) $endDay->format('j') === $this->daysIn((int) $endDay->format('Y'), (int) $endDay->format('n'));
        $failures = [
            ...$failures,
            ...$this->check('isAlignedTo(MONTH)', $period->isAlignedTo(DateUnit::MONTH) === ($startsMonth && $endsMonth), $text),
            ...$this->check('isAlignedTo(YEAR)', $period->isAlignedTo(DateUnit::YEAR) === ($startsMonth && $endsMonth && $startDay->format('n') === '1' && $endDay->format('n') === '12'), $text),
            ...$this->check('isAlignedTo(WEEK)', $period->isAlignedTo(DateUnit::WEEK) === ($startDay->format('N') === '1' && $endDay->format('N') === '7'), $text),
        ];

        // A period that is a whole number of months from its first day moves by months, any other by days.
        $after = $this->day($b + 1);
        $months = ((int) $after->format('Y') - (int) $startDay->format('Y')) * 12 + (int) $after->format('n') - (int) $startDay->format('n');
        $whole = false;
        if ($months >= 1) {
            $index = (int) $startDay->format('Y') * 12 + (int) $startDay->format('n') - 1 + $months;
            $year = intdiv($index, 12);
            $month = $index % 12 + 1;
            $whole = sprintf('%04d-%02d-%02d', $year, $month, min((int) $startDay->format('j'), $this->daysIn($year, $month))) === $after->format('Y-m-d');
        }
        $steps = mt_rand(1, 6);
        if (!$whole) {
            $next = $period->next($steps)->toArray();
            $previous = $period->previous($steps)->toArray();
            $failures = [
                ...$failures,
                ...$this->check('next of a period of days shifts by its length', $this->number($next['start']) === $a + $steps * ($length + 1) && $this->number($next['end']) === $b + $steps * ($length + 1), "$text $steps"),
                ...$this->check('previous of a period of days shifts back by its length', $this->number($previous['start']) === $a - $steps * ($length + 1) && $this->number($previous['end']) === $b - $steps * ($length + 1), "$text $steps"),
            ];
        } else {
            $moved = new DateTimeImmutable($period->next($steps)->toArray()['start'], $this->utc);
            $index = (int) $startDay->format('Y') * 12 + (int) $startDay->format('n') - 1 + $months * $steps;
            $year = intdiv($index, 12);
            $month = $index % 12 + 1;
            $expected = sprintf('%04d-%02d-%02d', $year, $month, min((int) $startDay->format('j'), $this->daysIn($year, $month)));
            $failures = [...$failures, ...$this->check('next of a period of months starts that many months later', $moved->format('Y-m-d') === $expected, "$text $steps")];
            if ((int) $startDay->format('j') <= 28) {
                $failures = [...$failures, ...$this->check('previous(next) of a period of months', $period->next($steps)->previous($steps)->equals($period), "$text $steps")];
            }
        }

        // The periods of whole months.
        $year = mt_rand(1900, 2100);
        $month = mt_rand(1, 12);
        $monthPeriod = Period::month($year, $month);
        $quarter = Period::quarter($year, mt_rand(1, 4));
        $failures = [
            ...$failures,
            ...$this->check('month days', $monthPeriod->getDays() === $this->daysIn($year, $month), $monthPeriod->toString()),
            ...$this->check('month next/previous', $monthPeriod->next(5)->previous(5)->equals($monthPeriod), $monthPeriod->toString()),
            ...$this->check('month next is the next month', $monthPeriod->next()->equals(Period::fromMonth(Month::of($year, $month)->next())), $monthPeriod->toString()),
            ...$this->check('quarter next/previous', $quarter->next(3)->previous(3)->equals($quarter), $quarter->toString()),
            ...$this->check('quarter is aligned', $quarter->isAlignedTo(DateUnit::QUARTER) && $quarter->isAlignedTo(DateUnit::MONTH), $quarter->toString()),
        ];

        return $failures;
    }

    /**
     * @return list<string>
     */
    private function monthCase(): array
    {
        $failures = [];
        $month = Month::of(mt_rand(1, 9999), mt_rand(1, 12));
        $steps = mt_rand(-5000, 5000);
        $index = $month->getYear() * 12 + $month->getMonth() - 1;
        $inRange = static fn (int $total): bool => $total >= 12 && $total < 9999 * 12 + 12;

        foreach (['next' => $index + $steps, 'previous' => $index - $steps] as $method => $total) {
            try {
                $moved = $method === 'next' ? $month->next($steps) : $month->previous($steps);
                $failures = [...$failures, ...$this->check("Month::$method", $inRange($total) && $moved->getYear() * 12 + $moved->getMonth() - 1 === $total, $month->toString() . " $steps")];
            } catch (InvalidMonthException) {
                $failures = [...$failures, ...$this->check("Month::$method out of the years throws", !$inRange($total), $month->toString() . " $steps")];
            }
        }

        $failures = [
            ...$failures,
            ...$this->check('Month::getDays', $month->getDays() === $this->daysIn($month->getYear(), $month->getMonth()), $month->toString()),
            ...$this->check('Month round trip of the text', Month::fromString($month->toString())->equals($month), $month->toString()),
        ];

        if ($month->getYear() >= 1000) {
            $failures = [...$failures, ...$this->check('Month round trip of the number', Month::fromInt($month->toInt())->equals($month) && Month::tryFromInt($month->toInt())?->equals($month) === true, $month->toString())];
        } else {
            try {
                $month->toInt();
                $failures[] = 'Month::toInt of a year of less than four digits must be refused: ' . $month->toString();
            } catch (InvalidMonthException) {
            }
        }

        return $failures;
    }

    /**
     * @return list<string>
     */
    private function unitCase(): array
    {
        $failures = [];
        $date = $this->day(mt_rand(-150000, 150000))->setTime(mt_rand(0, 23), mt_rand(0, 59), mt_rand(0, 59));
        $steps = mt_rand(-300, 300);
        $units = [DateUnit::MONTH, DateUnit::QUARTER, DateUnit::SEMESTER, DateUnit::YEAR];
        $unit = $units[mt_rand(0, 3)];

        $total = (int) $date->format('Y') * 12 + (int) $date->format('n') - 1 + $steps * (int) $unit->getMonths();
        $year = intdiv($total, 12);
        $month = $total % 12 + 1;
        $expected = sprintf('%04d-%02d-%02d %s', $year, $month, min((int) $date->format('j'), $this->daysIn($year, $month)), $date->format('H:i:s'));
        try {
            $failures = [...$failures, ...$this->check("DateUnit::{$unit->name} clamps the day and keeps the time", $unit->add($date, $steps)->format('Y-m-d H:i:s') === $expected, $date->format('c') . " $steps")];
        } catch (InvalidDateException) {
            $failures = [...$failures, ...$this->check('DateUnit out of the years throws', $year < 1 || $year > 9999, $date->format('c') . " $steps")];
        }

        $daysUnit = mt_rand(0, 1) === 1 ? DateUnit::WEEK : DateUnit::DAY;
        $days = mt_rand(-2000, 2000);
        $expectedDay = $this->day($this->number($date->format('Y-m-d')) + $days * ($daysUnit === DateUnit::WEEK ? 7 : 1))
            ->setTime((int) $date->format('G'), (int) $date->format('i'), (int) $date->format('s'));

        return [...$failures, ...$this->check('DateUnit of days and weeks', $daysUnit->add($date, $days)->format('Y-m-d H:i:s') === $expectedDay->format('Y-m-d H:i:s'), $date->format('c') . " $days")];
    }

    /**
     * @return list<string>
     */
    private function calendarCase(): array
    {
        $failures = [];
        $weekend = [];
        foreach (Weekday::cases() as $day) {
            if (mt_rand(0, 3) === 0) {
                $weekend[] = $day;
            }
        }
        if (count($weekend) === 7) {
            array_pop($weekend);
        }
        $holidays = [];
        for ($count = mt_rand(0, 8); $count > 0; $count--) {
            $holidays[] = $this->day(mt_rand(-20000, 20000))->format('Y-m-d');
        }
        $calendar = new WorkCalendar($holidays, $weekend, new DateContext($this->utc));
        $working = fn (string $day): bool => !in_array(Weekday::fromDate(new DateTimeImmutable($day, $this->utc)), $weekend, true)
            && !in_array($day, $holidays, true);

        $start = mt_rand(-20000, 20000);
        $startText = $this->day($start)->format('Y-m-d');
        $days = mt_rand(0, 25);
        $failures = [...$failures, ...$this->check('isWorkingDay', $calendar->isWorkingDay($startText) === $working($startText), $startText)];

        foreach (['addWorkingDays' => 1, 'subtractWorkingDays' => -1] as $method => $direction) {
            $current = $start;
            for ($left = $days; $left > 0;) {
                $current += $direction;
                if ($working($this->day($current)->format('Y-m-d'))) {
                    $left--;
                }
            }
            $result = $calendar->$method($startText, $days)->format('Y-m-d');
            $failures = [...$failures, ...$this->check($method, $result === $this->day($current)->format('Y-m-d'), "$startText $days")];
        }

        $end = $start + mt_rand(0, 120);
        $count = 0;
        for ($current = $start; $current <= $end; $current++) {
            $count += $working($this->day($current)->format('Y-m-d')) ? 1 : 0;
        }
        $endText = $this->day($end)->format('Y-m-d');
        $failures = [...$failures, ...$this->check('countWorkingDays', $calendar->countWorkingDays($startText, $endText) === $count, "$startText..$endText")];

        $month = Month::fromDate($this->day($start));
        $nth = mt_rand(1, 31);
        $found = null;
        $seen = 0;
        for ($dayOfMonth = 1; $dayOfMonth <= $month->getDays(); $dayOfMonth++) {
            $candidate = sprintf('%s-%02d', $month->toString(), $dayOfMonth);
            if ($working($candidate) && ++$seen === $nth) {
                $found = $candidate;
                break;
            }
        }
        $failures = [...$failures, ...$this->check('getNthWorkingDay', $calendar->getNthWorkingDay($month, $nth)?->format('Y-m-d') === $found, $month->toString() . " #$nth")];

        $number = null;
        if ($working($startText)) {
            $number = 0;
            for ($dayOfMonth = 1; $dayOfMonth <= (int) $this->day($start)->format('j'); $dayOfMonth++) {
                $number += $working(sprintf('%s-%02d', $month->toString(), $dayOfMonth)) ? 1 : 0;
            }
        }
        $failures = [...$failures, ...$this->check('getWorkingDayNumber', $calendar->getWorkingDayNumber($startText) === $number, $startText)];

        $next = $start;
        do {
            $next++;
        } while (!$working($this->day($next)->format('Y-m-d')));

        return [...$failures, ...$this->check('isLastWorkingDay', $calendar->isLastWorkingDay($startText) === ($working($startText) && $this->day($next)->format('Y-m') !== $this->day($start)->format('Y-m')), $startText)];
    }
}
