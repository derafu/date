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
use Derafu\Date\Exception\SkippedDateException;
use Derafu\Date\Service\DateCalculator;
use Derafu\Date\Service\DateContext;
use Derafu\Date\Service\FixedClock;
use Derafu\Date\Service\Notation\FormatNotation;
use Derafu\Date\ValueObject\WorkCalendar;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * In the days around every change of time of a zone (the clocks go forward, go
 * back, a day is skipped, a day starts at 01:00 or with an hour that happens
 * twice), the days are days: they start and end at the first and the last instant,
 * they are counted one by one, a person is a year older on the day of the birthday,
 * and the working days are moved and counted as they are.
 *
 * `DateCalculatorTest` checks the first and the last instant of the days in every
 * zone; this test checks the rest in the zones that have the cases that are
 * harder.
 *
 * It exercises the whole package: its coverage is given by the tests of each class.
 */
#[CoversNothing]
final class DaysAroundTheChangesOfTimeTest extends TestCase
{
    /**
     * The changes of time of each zone that are checked, spread over 1900 to 2100.
     */
    private const CHANGES_PER_ZONE = 30;

    /**
     * The days at random of each zone, between 1900 and 2100.
     */
    private const RANDOM_DAYS_PER_ZONE = 20;

    /**
     * Every zone that PHP knows, and the offsets that are not zones.
     *
     * @return array<string, array{string}>
     */
    public static function provideZones(): array
    {
        $zones = [...DateTimeZone::listIdentifiers(), '+05:30', '-03:00'];

        return array_combine($zones, array_map(static fn (string $zone): array => [$zone], $zones));
    }

    #[Test]
    #[DataProvider('provideZones')]
    public function shouldKeepTheDaysAsDaysAroundEveryChangeOfTime(string $name): void
    {
        $utc = new DateTimeZone('UTC');
        $zone = new DateTimeZone($name);
        $context = new DateContext($zone, new FixedClock('2026-11-28T12:00:00+00:00'));
        $calculator = new DateCalculator($context);
        $notation = new FormatNotation('Y-m-d H:i:s');
        $calendar = new WorkCalendar(['2026-01-01'], context: $context);
        $failures = [];
        $checked = 0;

        foreach ($this->days($zone) as $day) {
            try {
                $first = $calculator->startOfDay($day);
            } catch (SkippedDateException) {
                continue;
            }
            $checked++;
            $last = $calculator->endOfDay($day);
            $before = $first->setTimezone($utc)->modify('-1 microsecond')->setTimezone($zone);
            $after = $last->setTimezone($utc)->modify('+1 microsecond')->setTimezone($zone);

            if ($first->format('Y-m-d') !== $day || $last->format('Y-m-d') !== $day || $first > $last) {
                $failures[] = "$name $day: the first and the last instant are not of the day";
            }
            if ($before->format('Y-m-d') >= $day || $after->format('Y-m-d') <= $day) {
                $failures[] = "$name $day: the instants around the day are not of other days";
            }
            if ($notation->isValid($first->format('Y-m-d H:i:s'), $context) === false) {
                $failures[] = "$name $day: the start of the day is not a time of the zone";
            }

            foreach ([1, 2, 7, 31] as $steps) {
                $later = (new DateTimeImmutable($day, $utc))->modify("+$steps days")->format('Y-m-d');
                try {
                    $laterFirst = $calculator->startOfDay($later);
                } catch (SkippedDateException) {
                    continue;
                }
                $shown = $laterFirst->setTimezone($utc)->format('Y-m-d');
                $shownBefore = $first->setTimezone($utc)->format('Y-m-d');
                $failures = [
                    ...$failures,
                    ...$this->expect($steps, $calculator->daysBetween($day, $later), "$name $day to $later, as texts"),
                    ...$this->expect($steps, $calculator->daysBetween($first, $laterFirst), "$name $day to $later, as dates of the zone"),
                    ...$this->expect($this->daysBetween($day, $shown, $utc), $calculator->daysBetween($day, $laterFirst->setTimezone($utc)), "$name $day to $later, to a date in UTC"),
                    ...$this->expect($this->daysBetween($shownBefore, $shown, $utc), $calculator->daysBetween($first->setTimezone($utc), $laterFirst->setTimezone($utc)), "$name $day to $later, as dates in UTC"),
                ];
            }

            if ($calendar->isWorkingDay($day)) {
                foreach ([1, 5, 10] as $days) {
                    $moved = $calendar->addWorkingDays($day, $days);
                    $failures = [
                        ...$failures,
                        ...$this->expect($day, $calendar->subtractWorkingDays($moved, $days)->format('Y-m-d'), "$name $day, back and forth by $days working days"),
                        ...$this->expect($days + 1, $calendar->countWorkingDays($day, $moved), "$name $day, working days up to the day that is $days later"),
                    ];
                }
            }
        }

        // A person is a year older on the first instant of the day of the birthday, and not
        // before the last instant of the day before: also when the day of the birth starts at
        // 01:00, or the one of the birthday does not start at that time.
        foreach ($this->days($zone) as $born) {
            if (substr($born, 5) === '02-29') {
                continue;
            }
            foreach ([18, 65] as $years) {
                $birthday = sprintf('%04d', (int) substr($born, 0, 4) + $years) . substr($born, 4);
                $dayBefore = (new DateTimeImmutable($birthday, $utc))->modify('-1 day')->format('Y-m-d');
                try {
                    $firstOfBirthday = $calculator->startOfDay($birthday);
                    $lastOfDayBefore = $calculator->endOfDay($dayBefore);
                } catch (SkippedDateException) {
                    continue;
                }
                $onBirthday = new DateCalculator(new DateContext($zone, new FixedClock($firstOfBirthday)));
                $beforeBirthday = new DateCalculator(new DateContext($zone, new FixedClock($lastOfDayBefore)));
                $failures = [
                    ...$failures,
                    ...$this->expect($years, $onBirthday->age($born), "$name born $born, on $birthday"),
                    ...$this->expect($years - 1, $beforeBirthday->age($born), "$name born $born, on $dayBefore"),
                ];
            }
        }

        $this->assertGreaterThan(5, $checked);
        $this->assertSame([], array_slice($failures, 0, 10));
    }

    /**
     * The days around the changes of time of a zone, from 1900 to 2100: the day of
     * each change, the one before and the one after, spread over all the years, plus
     * days at random.
     *
     * @return list<string>
     */
    private function days(DateTimeZone $zone): array
    {
        $from = strtotime('1900-01-02');
        $to = strtotime('2100-12-31');

        /** @var list<array{ts: int, time: string, offset: int, isdst: bool, abbr: string}>|false $transitions */
        $transitions = $zone->getTransitions($from, $to);
        $changes = $transitions === false ? [] : array_slice($transitions, 1);
        $step = max(1, intdiv(count($changes), self::CHANGES_PER_ZONE));

        $days = [];
        foreach ($changes as $index => $transition) {
            if ($index % $step !== 0) {
                continue;
            }
            $moment = (new DateTimeImmutable('@' . $transition['ts']))->setTimezone($zone);
            foreach ([-1, 0, 1] as $shift) {
                $days[$moment->modify("$shift days")->format('Y-m-d')] = true;
            }
        }
        mt_srand(crc32($zone->getName()));
        for ($count = 0; $count < self::RANDOM_DAYS_PER_ZONE; $count++) {
            $days[date('Y-m-d', mt_rand($from, $to))] = true;
        }
        // The edges of the range.
        foreach (['1900-01-02', '1900-12-31', '2000-02-29', '2100-01-01', '2100-12-31'] as $edge) {
            $days[$edge] = true;
        }

        return array_keys($days);
    }

    /**
     * The days of the calendar from a day to another one.
     */
    private function daysBetween(string $from, string $to, DateTimeZone $utc): int
    {
        return (int) (new DateTimeImmutable($from, $utc))->diff(new DateTimeImmutable($to, $utc))->format('%r%a');
    }

    /**
     * Gives the failure of a check, if the answer is not the expected one.
     *
     * @return list<string>
     */
    private function expect(int|string $expected, int|string $actual, string $detail): array
    {
        return $expected === $actual ? [] : [sprintf('%s: expected %s, got %s', $detail, $expected, $actual)];
    }
}
