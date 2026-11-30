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
use Derafu\Date\Service\DateParser;
use Derafu\Date\Service\FixedClock;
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
     * @return array<string, array{string}>
     */
    public static function provideZones(): array
    {
        $zones = [
            'UTC', 'America/Santiago', 'Asia/Tokyo', 'Pacific/Apia', 'Pacific/Kiritimati', 'Africa/Casablanca',
            'Asia/Tehran', 'Australia/Lord_Howe', 'Africa/Cairo', 'Asia/Kathmandu', 'Antarctica/Casey',
            'Antarctica/Vostok', 'Asia/Amman', 'Africa/Tunis', 'America/Havana', 'Africa/Algiers', 'Europe/Madrid',
            'America/St_Johns', 'Pacific/Chatham', 'Pacific/Pago_Pago', 'Europe/London', 'America/Sao_Paulo',
            'Asia/Gaza', 'America/Asuncion', 'Africa/Juba', 'Atlantic/Azores',
        ];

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
        $parser = new DateParser($context);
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
            if ($parser->isValid($first->format('Y-m-d H:i:s'), 'Y-m-d H:i:s') === false) {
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
                $onBirthday = new DateCalculator(new DateContext($zone, new FixedClock($firstOfBirthday->format('Y-m-d\TH:i:s.uP'))));
                $beforeBirthday = new DateCalculator(new DateContext($zone, new FixedClock($lastOfDayBefore->format('Y-m-d\TH:i:s.uP'))));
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
     * The days around the changes of time of a zone, from 1970 to 2040: the day of
     * each change, the one before and the one after.
     *
     * @return list<string>
     */
    private function days(DateTimeZone $zone): array
    {
        /** @var list<array{ts: int, time: string, offset: int, isdst: bool, abbr: string}>|false $transitions */
        $transitions = $zone->getTransitions(strtotime('1970-01-02'), strtotime('2040-01-01'));
        $days = [];
        foreach ($transitions === false ? [] : array_slice($transitions, 1) as $transition) {
            $moment = (new DateTimeImmutable('@' . $transition['ts']))->setTimezone($zone);
            foreach ([-1, 0, 1] as $shift) {
                $days[$moment->modify("$shift days")->format('Y-m-d')] = true;
            }
        }
        mt_srand(crc32($zone->getName()));
        for ($count = 0; $count < 6; $count++) {
            $days[date('Y-m-d', mt_rand(strtotime('1970-01-02'), strtotime('2040-01-01')))] = true;
        }

        $days = array_keys($days);
        $step = max(1, intdiv(count($days), 30));

        return array_values(array_filter($days, static fn (string $day, int $index): bool => $index % $step === 0, ARRAY_FILTER_USE_BOTH));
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
