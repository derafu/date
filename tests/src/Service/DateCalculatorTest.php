<?php

declare(strict_types=1);

/**
 * Derafu: Date - Months, periods, working days, date parsing and translatable date messages.
 *
 * Copyright (c) 2026 Esteban De La Fuente Rubio / Derafu <https://www.derafu.dev>
 * Licensed under the MIT License.
 * See LICENSE file for more details.
 */

namespace Derafu\TestsDate\Service;

use DateTimeImmutable;
use DateTimeZone;
use Derafu\Date\Contract\DateCalculatorInterface;
use Derafu\Date\Enum\DateUnit;
use Derafu\Date\Enum\Weekday;
use Derafu\Date\Exception\InvalidDateException;
use Derafu\Date\Exception\SkippedDateException;
use Derafu\Date\Service\DateCalculator;
use Derafu\Date\Service\DateContext;
use Derafu\Date\Service\DateParser;
use Derafu\Date\Service\FixedClock;
use Derafu\Date\Service\Notation\AbstractMomentNotation;
use Derafu\Date\Service\Notation\AbstractNotation;
use Derafu\Date\Service\Notation\FormatNotation;
use Derafu\Date\Service\SystemClock;
use Derafu\Date\Support\WallTime;
use Derafu\Date\ValueObject\Day;
use Derafu\Date\ValueObject\Month;
use Derafu\Date\ValueObject\Period;
use Derafu\TestsDate\Fixture\DefaultZone;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(DateCalculator::class)]
#[UsesClass(DateParser::class)]
#[UsesClass(DateContext::class)]
#[UsesClass(FixedClock::class)]
#[UsesClass(SystemClock::class)]
#[UsesClass(Day::class)]
#[UsesClass(Month::class)]
#[UsesClass(Period::class)]
#[UsesClass(FormatNotation::class)]
#[UsesClass(AbstractNotation::class)]
#[UsesClass(AbstractMomentNotation::class)]
#[UsesClass(WallTime::class)]
#[UsesClass(DateUnit::class)]
#[UsesClass(Weekday::class)]
#[UsesClass(SkippedDateException::class)]
class DateCalculatorTest extends TestCase
{
    /**
     * A calculator that works in a zone, with a clock that is at a moment.
     */
    private function calculator(
        string $zone = 'UTC',
        string $now = '2024-01-15T00:00:00+00:00'
    ): DateCalculatorInterface {
        return new DateCalculator(new DateContext(new DateTimeZone($zone), new FixedClock($now)));
    }

    #[Test]
    public function shouldCalculateTheAge(): void
    {
        $calculator = $this->calculator();

        $this->assertSame(20, $calculator->age('2004-01-14'));
        $this->assertSame(20, $calculator->age('2004-01-15'));
        $this->assertSame(19, $calculator->age('2004-01-16'));
        // A date has its own zone: this one is the start of the day in UTC.
        $this->assertSame(20, $calculator->age(new DateTimeImmutable('2004-01-15', new DateTimeZone('UTC'))));
    }

    #[Test]
    public function shouldGiveANegativeAgeForABirthInTheFuture(): void
    {
        $this->assertSame(-2, $this->calculator()->age('2026-01-15'));
    }

    #[Test]
    public function shouldCalculateTheAgeOnTheDayThatTheZoneOfTheCalculatorHas(): void
    {
        // January 1, 2026 at 00:30 in Tokyo is still December 31 in the others.
        $now = '2026-01-01T00:30:00+09:00';

        $this->assertSame(20, $this->calculator('Asia/Tokyo', $now)->age('2006-01-01'));
        $this->assertSame(19, $this->calculator('UTC', $now)->age('2006-01-01'));
        $this->assertSame(19, $this->calculator('America/Santiago', $now)->age('2006-01-01'));
    }

    #[Test]
    public function shouldUseTheClockAndTheZoneOfTheSystemByDefault(): void
    {
        $calculator = new DateCalculator();

        $this->assertSame(0, $calculator->age(new DateTimeImmutable('yesterday')));
        $this->assertSame(0, $calculator->daysBetween(new DateTimeImmutable()));
        $this->assertSame(0, $calculator->monthsBetween(new DateTimeImmutable()));
        $this->assertCount(2, $calculator->years(2));
        $this->assertSame(
            $calculator->startOfWeek()->format('Y-m-d'),
            $calculator->startOfWeek(new DateTimeImmutable())->format('Y-m-d')
        );
        foreach (DefaultZone::ALL as $zone) {
            $this->assertSame(
                $zone,
                DefaultZone::run($zone, static fn (): string => (new DateCalculator())->startOfMonth(Month::of(2026, 1))->getTimezone()->getName())
            );
        }
    }

    #[Test]
    #[DataProvider('provideCountData')]
    public function shouldCountDays(string $from, ?string $to, int $expected): void
    {
        $this->assertSame($expected, $this->calculator()->daysBetween($from, $to));
    }

    /**
     * @return array<string, array{string, string|null, int}>
     */
    public static function provideCountData(): array
    {
        return [
            'specific range' => ['2024-01-01', '2024-01-15', 14],
            'to today' => ['2024-01-01', null, 14],
            'same day' => ['2024-01-15', '2024-01-15', 0],
            'one day' => ['2024-01-14', '2024-01-15', 1],
            'across months' => ['2023-12-15', '2024-01-15', 31],
            'backwards' => ['2024-01-15', '2024-01-01', -14],
        ];
    }

    #[Test]
    public function shouldCountTheDaysBetweenTheDaysThatTheDatesShow(): void
    {
        // Each date shows the day that it has in its own zone: November 2 in Tokyo.
        $tokyo = new DateTimeImmutable('2026-11-02T00:00:00+09:00');

        foreach (['Asia/Tokyo', 'UTC', 'America/Santiago'] as $zone) {
            $this->assertSame(1, $this->calculator($zone)->daysBetween('2026-11-01', $tokyo));
            $this->assertSame(-1, $this->calculator($zone)->daysBetween($tokyo, '2026-11-01'));
        }
    }

    #[Test]
    public function shouldCountTheDaysOfTheCalendarWhenADayHasNoMidnightOrHasAnHourMoreOrLess(): void
    {
        // The day starts at 01:00 in Algiers on May 6, 1977, and in Santiago on
        // September 6, 2026: it is a day like the others.
        $this->assertSame(1, $this->calculator('Africa/Algiers')->daysBetween('1977-05-06', '1977-05-07'));
        $this->assertSame(2, $this->calculator('Africa/Algiers')->daysBetween('1977-05-05', '1977-05-07'));
        $this->assertSame(2, $this->calculator('America/Santiago')->daysBetween('2026-09-05', '2026-09-07'));
        $this->assertSame(1, $this->calculator('America/Santiago')->daysBetween('2026-09-06', '2026-09-07'));
        // A day of 25 hours.
        $this->assertSame(1, $this->calculator('Europe/Madrid')->daysBetween('2026-10-25', '2026-10-26'));
    }

    #[Test]
    public function shouldCountTheDaysThatTheDatesShowWhateverTheirTime(): void
    {
        $calculator = $this->calculator('America/Santiago');

        $this->assertSame(1, $calculator->daysBetween('2026-01-01 23:00', '2026-01-02 01:00'));
        $this->assertSame(0, $calculator->daysBetween('2026-01-01 01:00', '2026-01-01 23:00'));
        $this->assertSame(-1, $calculator->daysBetween('2026-01-02 01:00', '2026-01-01 23:00'));
        // The same moment in two zones shows two days.
        $moment = new DateTimeImmutable('2026-11-28 23:30', new DateTimeZone('America/Santiago'));
        $this->assertSame(1, $calculator->daysBetween($moment, $moment->setTimezone(new DateTimeZone('UTC'))));
    }

    #[Test]
    public function shouldCountTheDaysUntilTheDayOfTheClockInTheZoneOfTheCalculator(): void
    {
        // November 28 at 23:30 in Santiago is already November 29 in UTC.
        $now = '2026-11-28T23:30:00-03:00';

        $this->assertSame(0, $this->calculator('America/Santiago', $now)->daysBetween('2026-11-28'));
        $this->assertSame(1, $this->calculator('UTC', $now)->daysBetween('2026-11-28'));
        $this->assertSame(-1, $this->calculator('America/Santiago', $now)->daysBetween('2026-11-29'));
    }

    #[Test]
    public function shouldCalculateTheAgeByTheDaysOfTheCalendar(): void
    {
        $afternoon = new DateTimeImmutable('2006-01-01T15:00:00', new DateTimeZone('America/Santiago'));

        // A person is a year older on the day of the birthday, at any time of it.
        $this->assertSame(20, $this->calculator('America/Santiago', '2026-01-01T10:00:00-03:00')->age($afternoon));
        $this->assertSame(19, $this->calculator('America/Santiago', '2025-12-31T23:59:59-03:00')->age($afternoon));
        // Born on a day that starts at 01:00, on the first minutes of its birthday.
        $this->assertSame(50, $this->calculator('Africa/Algiers', '2027-05-06T00:30:00+01:00')->age('1977-05-06'));
        $this->assertSame(49, $this->calculator('Africa/Algiers', '2027-05-05T23:30:00+01:00')->age('1977-05-06'));
    }

    #[Test]
    public function shouldRefuseAListOfMoreYearsThanTheYearsHave(): void
    {
        $calculator = $this->calculator();

        $this->assertCount(9999, $calculator->years(9999, 9999));
        $this->assertSame([9999, 9998], $calculator->years(2, 9999));
        foreach ([10000, PHP_INT_MAX] as $total) {
            try {
                $calculator->years($total);
                $this->fail('A list of more years than the years have must be refused.');
            } catch (InvalidDateException $e) {
                $this->assertSame(
                    sprintf('The number of years must be 9999 or less, %d was given.', $total),
                    $e->getMessage()
                );
            }
        }
    }

    #[Test]
    public function shouldGiveTheLastInstantOfTheLastDayOfTheYears(): void
    {
        $calculator = $this->calculator('America/Santiago');

        $this->assertSame('9999-12-31T23:59:59.999999-03:00', $calculator->endOfDay('9999-12-31')->format('Y-m-d\TH:i:s.uP'));
        $this->assertSame('9999-12-31T23:59:59.999999-03:00', $calculator->endOfMonth(Month::of(9999, 12))->format('Y-m-d\TH:i:s.uP'));
        $this->assertSame('9999-12-31T23:59:59.999999-03:00', $calculator->endOfPeriod(Period::year(9999))->format('Y-m-d\TH:i:s.uP'));
        $this->assertSame('9999-12-30T23:59:59.999999-03:00', $calculator->endOfDay('9999-12-30')->format('Y-m-d\TH:i:s.uP'));
        $this->assertSame('9999-12-31T00:00:00-03:00', $calculator->startOfDay('9999-12-31')->format('c'));
        $this->assertSame('0001-01-01', $calculator->startOfDay('0001-01-01')->format('Y-m-d'));
        $this->assertSame('0001-01-01', $calculator->endOfDay('0001-01-01')->format('Y-m-d'));
    }

    #[Test]
    public function shouldGiveTheLastInstantOfADayOfTheLastYearThatEndsWithARepeatedHour(): void
    {
        // The clocks go back in Santiago on April 3, 9999 at 24:00, to 23:00: the day ends
        // with the second 23:59:59.999999, with the winter offset.
        $calculator = $this->calculator('America/Santiago');

        $this->assertSame('9999-04-03T23:59:59.999999-04:00', $calculator->endOfDay('9999-04-03')->format('Y-m-d\TH:i:s.uP'));
        $this->assertSame('9999-04-04T00:00:00-04:00', $calculator->startOfDay('9999-04-04')->format('c'));
    }

    /**
     * Days that start with an hour that happens twice, and the instant before
     * their start: the last one of the day before.
     *
     * @return array<string, array{string, string, string, string}>
     */
    public static function provideStartsWithARepeatedHour(): array
    {
        return [
            'Tunis' => ['Africa/Tunis', '1977-09-24', '1977-09-24T00:00:00+02:00', '1977-09-23T23:59:59.999999+02:00'],
            'Casey' => ['Antarctica/Casey', '2019-03-17', '2019-03-17T00:00:00+11:00', '2019-03-16T23:59:59.999999+11:00'],
            'Amman' => ['Asia/Amman', '2015-10-30', '2015-10-30T00:00:00+03:00', '2015-10-29T23:59:59.999999+03:00'],
            'Vostok' => ['Antarctica/Vostok', '2023-12-18', '2023-12-18T00:00:00+07:00', '2023-12-17T23:59:59.999999+07:00'],
            'Havana' => ['America/Havana', '2026-11-01', '2026-11-01T00:00:00-04:00', '2026-10-31T23:59:59.999999-04:00'],
        ];
    }

    #[Test]
    #[DataProvider('provideStartsWithARepeatedHour')]
    public function shouldStartADayThatBeginsWithARepeatedHourAtItsFirstInstant(string $zone, string $day, string $start, string $previousEnd): void
    {
        $calculator = $this->calculator($zone);
        $previous = (new DateTimeImmutable($day, new DateTimeZone('UTC')))->modify('-1 day')->format('Y-m-d');

        $this->assertSame($start, $calculator->startOfDay($day)->format('c'));
        $this->assertSame($previousEnd, $calculator->endOfDay($previous)->format('Y-m-d\TH:i:s.uP'));
    }

    #[Test]
    public function shouldGiveTheFirstAndTheLastInstantOfTheDaysAroundEveryChangeOfTimeOfEveryZone(): void
    {
        $utc = new DateTimeZone('UTC');
        $from = strtotime('1900-01-02');
        $to = strtotime('2100-12-31');
        $checked = 0;
        $wrong = [];

        foreach (DateTimeZone::listIdentifiers() as $id) {
            $zone = new DateTimeZone($id);
            $calculator = $this->calculator($id);
            $transitions = $zone->getTransitions($from, $to);
            $days = [];
            foreach (array_slice($transitions, 1) as $transition) {
                $moment = (new DateTimeImmutable('@' . $transition['ts']))->setTimezone($zone);
                foreach ([-1, 0, 1] as $shift) {
                    $days[$moment->modify($shift . ' day')->format('Y-m-d')] = true;
                }
            }
            $step = max(1, intdiv(count($days), 120));
            foreach (array_slice(array_keys($days), 0, null, true) as $index => $day) {
                if ($index % $step !== 0) {
                    continue;
                }
                try {
                    $first = $calculator->startOfDay($day);
                } catch (SkippedDateException) {
                    continue;
                }
                $last = $calculator->endOfDay($day);
                $before = $first->setTimezone($utc)->modify('-1 microsecond')->setTimezone($zone);
                $after = $last->setTimezone($utc)->modify('+1 microsecond')->setTimezone($zone);
                $checked++;
                if (
                    $first->format('Y-m-d') !== $day
                    || $last->format('Y-m-d') !== $day
                    || $before->format('Y-m-d') >= $day
                    || $after->format('Y-m-d') <= $day
                    || $first > $last
                ) {
                    $wrong[] = $id . ' ' . $day;
                }
            }
        }

        $this->assertGreaterThan(10000, $checked);
        $this->assertSame([], $wrong);
    }

    #[Test]
    #[DataProvider('provideCountMonthsData')]
    public function shouldCountMonths(DateTimeImmutable|string|int $from, DateTimeImmutable|string|int|null $to, int $expected): void
    {
        $this->assertSame($expected, $this->calculator()->monthsBetween($from, $to));
    }

    /**
     * @return array<string, array{DateTimeImmutable|string|int, DateTimeImmutable|string|int|null, int}>
     */
    public static function provideCountMonthsData(): array
    {
        return [
            'string dates' => ['2023-01-15', '2024-01-15', 12],
            'period format' => [202301, 202401, 12],
            'mixed formats' => [202301, '2024-01-15', 12],
            'to current date' => ['2023-01-15', null, 12],
            'same month' => ['2024-01-01', '2024-01-31', 0],
            'partial month' => ['2024-01-15', '2024-02-14', 1],
            'dates' => [new DateTimeImmutable('2024-01-15'), new DateTimeImmutable('2024-03-01'), 2],
            'backwards' => ['2024-03-15', '2024-01-15', -2],
        ];
    }

    #[Test]
    public function shouldGiveTheCurrentMonthThatTheZoneHas(): void
    {
        // The same moment is December 31 in Santiago and January 1 in UTC.
        $now = '2025-12-31T23:30:00-03:00';

        $this->assertSame('2025-12', (string) $this->calculator('America/Santiago', $now)->currentMonth());
        $this->assertSame('2026-01', (string) $this->calculator('UTC', $now)->currentMonth());
        $this->assertSame(0, $this->calculator('America/Santiago', $now)->monthsBetween(202512));
        $this->assertSame(1, $this->calculator('UTC', $now)->monthsBetween(202512));
    }

    /**
     * @param list<string> $days
     */
    #[Test]
    #[DataProvider('provideCountDaysMatchData')]
    public function shouldCountMatchingDays(string $from, string $to, array $days, bool $excludeWeekend, int $expected): void
    {
        $this->assertSame($expected, $this->calculator()->countMatchingDays($from, $to, $days, $excludeWeekend));
    }

    /**
     * @return array<string, array{string, string, list<string>, bool, int}>
     */
    public static function provideCountDaysMatchData(): array
    {
        return [
            'simple range' => ['2024-01-01', '2024-01-05', ['2024-01-02', '2024-01-04'], false, 2],
            'exclude weekends' => ['2024-01-01', '2024-01-07', ['2024-01-06', '2024-01-07'], true, 0],
            'no matches' => ['2024-01-01', '2024-01-05', ['2024-01-10'], false, 0],
            'single day' => ['2024-01-01', '2024-01-01', ['2024-01-01'], false, 1],
            'with weekends included' => ['2024-01-05', '2024-01-08', ['2024-01-06', '2024-01-07'], false, 2],
            'exclude weekends but count a working day' => ['2024-01-05', '2024-01-08', ['2024-01-05', '2024-01-06'], true, 1],
        ];
    }

    #[Test]
    public function shouldCountTheDaysThatTheZoneChangesTheTimeIn(): void
    {
        // September 6, 2026 has no midnight in Santiago, and it is a day.
        $days = ['2026-09-05', '2026-09-06', '2026-09-07'];

        foreach (['America/Santiago', 'UTC', 'Asia/Tokyo'] as $zone) {
            $this->assertSame(3, $this->calculator($zone)->countMatchingDays('2026-09-05', '2026-09-07', $days));
        }
        $this->assertSame(
            3,
            $this->calculator('UTC')->countMatchingDays(
                new DateTimeImmutable('2026-09-05 22:00', new DateTimeZone('America/Santiago')),
                new DateTimeImmutable('2026-09-07 01:00', new DateTimeZone('America/Santiago')),
                $days
            )
        );
    }

    #[Test]
    public function shouldCountTheDaysOfTheCalendarWhateverTheDefaultZoneOfPhpIs(): void
    {
        // Samoa had no December 30, 2011: it is a day of the calendar all the same.
        $calculator = $this->calculator('UTC');
        $days = ['2011-12-29', '2011-12-30', '2011-12-31'];

        $this->assertSame(3, DefaultZone::run(
            'Pacific/Apia',
            static fn (): int => $calculator->countMatchingDays('2011-12-29', '2011-12-31', $days)
        ));
    }

    #[Test]
    public function shouldCountTheMatchingDaysUpToTheLastDayOfTheYears(): void
    {
        // The text of the day after the last one compares before the text of the last one.
        $calculator = $this->calculator();
        $started = microtime(true);

        $this->assertSame(1, $calculator->countMatchingDays('9999-12-30', '9999-12-31', ['9999-12-31']));
        $this->assertSame(1, $calculator->countMatchingDays('9999-12-31', '9999-12-31', ['9999-12-31']));
        $this->assertSame(0, $calculator->countMatchingDays('9999-12-31', '9999-12-31', ['9999-12-30']));
        $this->assertSame(2, $calculator->countMatchingDays('9999-12-25', '9999-12-31', ['9999-12-26', '9999-12-31', '9999-12-24']));
        // It ends with the last day: the days that follow are not counted one by one.
        $this->assertLessThan(5, microtime(true) - $started);
    }

    #[Test]
    #[DataProvider('provideWeekBoundariesData')]
    public function shouldGetWeekBoundaries(?string $date, string $expectedFirst, string $expectedLast): void
    {
        $calculator = $this->calculator();

        $this->assertSame($expectedFirst, $calculator->startOfWeek($date)->format('Y-m-d'));
        $this->assertSame($expectedLast, $calculator->endOfWeek($date)->format('Y-m-d'));
    }

    /**
     * @return array<string, array{string|null, string, string}>
     */
    public static function provideWeekBoundariesData(): array
    {
        return [
            'mid week' => ['2024-01-17', '2024-01-15', '2024-01-21'],
            'start of week' => ['2024-01-15', '2024-01-15', '2024-01-21'],
            'end of week' => ['2024-01-21', '2024-01-15', '2024-01-21'],
            'current week' => [null, '2024-01-15', '2024-01-21'],
        ];
    }

    #[Test]
    public function shouldGiveTheFirstMomentAndTheLastMomentOfTheWeek(): void
    {
        $calculator = $this->calculator();

        $this->assertSame(
            '2024-01-15 00:00:00.000000',
            $calculator->startOfWeek('2024-01-18 15:45:10')->format('Y-m-d H:i:s.u')
        );
        $this->assertSame(
            '2024-01-21 23:59:59.999999',
            $calculator->endOfWeek('2024-01-18 15:45:10')->format('Y-m-d H:i:s.u')
        );
    }

    /**
     * @return array<string, array{string, string, string}>
     */
    public static function provideWeekInZones(): array
    {
        return [
            'origin' => ['UTC', '2026-11-23T00:00:00+00:00', '2026-11-29T23:59:59.999999+00:00'],
            'behind, with daylight saving time' => ['America/Santiago', '2026-11-23T00:00:00-03:00', '2026-11-29T23:59:59.999999-03:00'],
            'ahead' => ['Asia/Tokyo', '2026-11-23T00:00:00+09:00', '2026-11-29T23:59:59.999999+09:00'],
        ];
    }

    #[Test]
    #[DataProvider('provideWeekInZones')]
    public function shouldGiveTheWeekInTheZoneOfTheCalculator(string $zone, string $first, string $last): void
    {
        $calculator = $this->calculator($zone, '2026-11-25T12:00:00+00:00');

        foreach (DefaultZone::ALL as $default) {
            DefaultZone::run($default, function () use ($calculator, $first, $last): void {
                $this->assertSame($first, $calculator->startOfWeek('2026-11-25')->format('c'));
                $this->assertSame($last, $calculator->endOfWeek('2026-11-25')->format('Y-m-d\TH:i:s.uP'));
            });
        }
    }

    #[Test]
    public function shouldGiveTheWeekOfTheDayThatADateShowsAndOfTheCurrentDayOfTheZone(): void
    {
        $calculator = $this->calculator('America/Santiago', '2026-11-29T23:30:00-03:00');
        // Monday, November 30 at 01:00 in Tokyo is still Sunday in Santiago, but
        // the date shows the day that it has in its own zone.
        $tokyo = new DateTimeImmutable('2026-11-30T01:00:00+09:00');

        $this->assertSame('2026-11-30T00:00:00-03:00', $calculator->startOfWeek($tokyo)->format('c'));
        $this->assertSame('2026-11-23T00:00:00-03:00', $calculator->startOfWeek()->format('c'));
        $this->assertSame('2026-11-29T23:59:59.999999-03:00', $calculator->endOfWeek()->format('Y-m-d\TH:i:s.uP'));
        // The current day depends on the zone: for UTC it is already Monday.
        $this->assertSame(
            '2026-11-30T00:00:00+00:00',
            $this->calculator('UTC', '2026-11-29T23:30:00-03:00')->startOfWeek()->format('c')
        );
    }

    #[Test]
    public function shouldGiveTheLastInstantOfASundayThatEndsWithARepeatedHour(): void
    {
        // In Tehran the clocks went back from 00:00 to 23:00 at the end of
        // Sunday, September 20, 2020: the last instant of the day is the second
        // 23:59:59.999999, with the winter offset.
        $calculator = $this->calculator('Asia/Tehran');

        $last = $calculator->endOfWeek('2020-09-16');

        $this->assertSame('2020-09-20T23:59:59.999999+03:30', $last->format('Y-m-d\TH:i:s.uP'));
        $this->assertSame(
            $calculator->startOfWeek('2020-09-23')->getTimestamp() - 1,
            $last->getTimestamp()
        );
    }

    #[Test]
    public function shouldGiveTheWeekAroundAMondayThatHasNoMidnight(): void
    {
        // In Casablanca the clocks went forward on Monday, June 1, 2009 at 00:00.
        $calculator = $this->calculator('Africa/Casablanca');

        $this->assertSame(
            '2009-05-31T23:59:59.999999+00:00',
            $calculator->endOfWeek('2009-05-27')->format('Y-m-d\TH:i:s.uP')
        );
        $this->assertSame('2009-06-01T01:00:00+01:00', $calculator->startOfWeek('2009-06-03')->format('c'));
    }

    /**
     * @param list<int> $expected
     */
    #[Test]
    #[DataProvider('provideYearsData')]
    public function shouldGenerateYears(int $total, ?int $from, array $expected): void
    {
        $this->assertSame($expected, $this->calculator()->years($total, $from));
    }

    /**
     * @return array<string, array{int, int|null, list<int>}>
     */
    public static function provideYearsData(): array
    {
        return [
            'from current year' => [3, null, [2024, 2023, 2022]],
            'specific range' => [5, 2020, [2020, 2019, 2018, 2017, 2016]],
            'single year' => [1, 2024, [2024]],
            'no years' => [0, 2024, []],
        ];
    }

    #[Test]
    public function shouldStartTheListOfYearsInTheCurrentYearOfTheZone(): void
    {
        $now = '2025-12-31T23:30:00-03:00';

        $this->assertSame([2025, 2024], $this->calculator('America/Santiago', $now)->years(2));
        $this->assertSame([2026, 2025], $this->calculator('UTC', $now)->years(2));
    }

    /**
     * The start and the end of November 28, 2026 in each zone.
     *
     * @return array<string, array{string, string, string}>
     */
    public static function provideDayInZones(): array
    {
        return [
            'origin' => ['UTC', '2026-11-28T00:00:00+00:00', '2026-11-28T23:59:59.999999+00:00'],
            'behind, with daylight saving time' => ['America/Santiago', '2026-11-28T00:00:00-03:00', '2026-11-28T23:59:59.999999-03:00'],
            'ahead' => ['Asia/Tokyo', '2026-11-28T00:00:00+09:00', '2026-11-28T23:59:59.999999+09:00'],
        ];
    }

    #[Test]
    #[DataProvider('provideDayInZones')]
    public function shouldGiveTheFirstAndTheLastInstantOfADayInTheZoneOfTheCalculator(string $zone, string $first, string $last): void
    {
        $calculator = $this->calculator($zone);
        $texts = ['2026-11-28', '2026-11-28 15:45:10'];

        foreach (DefaultZone::ALL as $default) {
            DefaultZone::run($default, function () use ($calculator, $texts, $first, $last): void {
                foreach ($texts as $text) {
                    $this->assertSame($first, $calculator->startOfDay($text)->format('c'));
                    $this->assertSame($last, $calculator->endOfDay($text)->format('Y-m-d\TH:i:s.uP'));
                }
            });
        }
    }

    #[Test]
    public function shouldGiveTheInstantsOfTheDayThatADateShowsInItsOwnZone(): void
    {
        $calculator = $this->calculator('America/Santiago');
        // It is Monday, November 30 in Tokyo and still Sunday in Santiago.
        $tokyo = new DateTimeImmutable('2026-11-30T01:00:00+09:00');

        $this->assertSame('2026-11-30T00:00:00-03:00', $calculator->startOfDay($tokyo)->format('c'));
        $this->assertSame('2026-11-30T23:59:59.999999-03:00', $calculator->endOfDay($tokyo)->format('Y-m-d\TH:i:s.uP'));
    }

    /**
     * Days where the clocks change, and the instants that they start and end at.
     *
     * @return array<string, array{string, string, string, string}>
     */
    public static function provideDaysThatTheClocksChangeOn(): array
    {
        return [
            'day that has no midnight' => ['America/Santiago', '2026-09-06', '2026-09-06T01:00:00-03:00', '2026-09-06T23:59:59.999999-03:00'],
            'day before the one that has no midnight' => ['America/Santiago', '2026-09-05', '2026-09-05T00:00:00-04:00', '2026-09-05T23:59:59.999999-04:00'],
            'day that ends with an hour that happens twice' => ['Asia/Tehran', '2020-09-20', '2020-09-20T00:00:00+04:30', '2020-09-20T23:59:59.999999+03:30'],
            'day before a day that the zone skips' => ['Pacific/Apia', '2011-12-29', '2011-12-29T00:00:00-10:00', '2011-12-29T23:59:59.999999-10:00'],
            'day before a day that the zone skips, at the turn of the year' => ['Pacific/Kiritimati', '1994-12-30', '1994-12-30T00:00:00-10:00', '1994-12-30T23:59:59.999999-10:00'],
            'day after a day that the zone skips' => ['Pacific/Apia', '2011-12-31', '2011-12-31T00:00:00+14:00', '2011-12-31T23:59:59.999999+14:00'],
            'day with a change of half an hour' => ['Australia/Lord_Howe', '2026-10-04', '2026-10-04T00:00:00+10:30', '2026-10-04T23:59:59.999999+11:00'],
        ];
    }

    #[Test]
    #[DataProvider('provideDaysThatTheClocksChangeOn')]
    public function shouldGiveTheInstantsOfADayThatTheClocksChangeOn(string $zone, string $day, string $first, string $last): void
    {
        $calculator = $this->calculator($zone);

        $this->assertSame($first, $calculator->startOfDay($day)->format('c'));
        $this->assertSame($last, $calculator->endOfDay($day)->format('Y-m-d\TH:i:s.uP'));
    }

    /**
     * Days, and the day that follows them in the zone: the next one that exists.
     *
     * @return array<string, array{string, string, string}>
     */
    public static function provideDaysAndTheNextOnes(): array
    {
        return [
            'an ordinary day' => ['UTC', '2026-11-28', '2026-11-29'],
            'day before the one that has no midnight' => ['America/Santiago', '2026-09-05', '2026-09-06'],
            'day that has no midnight' => ['America/Santiago', '2026-09-06', '2026-09-07'],
            'day that ends with an hour that happens twice' => ['Asia/Tehran', '2020-09-20', '2020-09-21'],
            'day before a day that the zone skips' => ['Pacific/Apia', '2011-12-29', '2011-12-31'],
            'day before a day that the zone skips, at the turn of the year' => ['Pacific/Kiritimati', '1994-12-30', '1995-01-01'],
            'day with a change of half an hour' => ['Australia/Lord_Howe', '2026-10-04', '2026-10-05'],
        ];
    }

    #[Test]
    #[DataProvider('provideDaysAndTheNextOnes')]
    public function shouldGiveAsTheEndOfADayTheInstantBeforeTheStartOfTheNextOne(string $zone, string $day, string $next): void
    {
        $calculator = $this->calculator($zone);

        $this->assertSame(
            $calculator->startOfDay($next)->format('c'),
            $calculator->endOfDay($day)->modify('+1 microsecond')->format('c')
        );
    }

    #[Test]
    public function shouldRefuseTheInstantsOfADayThatTheZoneSkips(): void
    {
        $calculator = $this->calculator('Pacific/Apia');
        // December 30, 2011 does not exist in Samoa, and a date of another zone can show it.
        $tokyo = new DateTimeImmutable('2011-12-30T10:00:00+09:00');

        $this->expectException(SkippedDateException::class);
        $this->expectExceptionMessage('does not exist in the time zone Pacific/Apia');

        $calculator->startOfDay($tokyo);
    }

    #[Test]
    public function shouldRefuseTheEndOfADayThatTheZoneSkips(): void
    {
        $this->expectException(SkippedDateException::class);
        $this->expectExceptionMessage('does not exist in the time zone Pacific/Apia');

        $this->calculator('Pacific/Apia')->endOfDay(new DateTimeImmutable('2011-12-30T10:00:00+09:00'));
    }

    /**
     * @return array<string, array{string, int, int, string}>
     */
    public static function provideEndsOfMonths(): array
    {
        return [
            'origin' => ['UTC', 2026, 11, '2026-11-30T23:59:59.999999+00:00'],
            'behind, with daylight saving time' => ['America/Santiago', 2026, 11, '2026-11-30T23:59:59.999999-03:00'],
            'ahead' => ['Asia/Tokyo', 2026, 11, '2026-11-30T23:59:59.999999+09:00'],
            'month where the offset changes' => ['America/Santiago', 2026, 9, '2026-09-30T23:59:59.999999-03:00'],
            'february of a leap year' => ['UTC', 2028, 2, '2028-02-29T23:59:59.999999+00:00'],
            'month whose first day has no midnight' => ['Africa/Cairo', 2014, 8, '2014-08-31T23:59:59.999999+03:00'],
        ];
    }

    #[Test]
    #[DataProvider('provideEndsOfMonths')]
    public function shouldGiveTheLastInstantOfAMonth(string $zone, int $year, int $month, string $expected): void
    {
        foreach (DefaultZone::ALL as $default) {
            DefaultZone::run($default, function () use ($zone, $year, $month, $expected): void {
                $this->assertSame(
                    $expected,
                    $this->calculator($zone)->endOfMonth(Month::of($year, $month))->format('Y-m-d\TH:i:s.uP')
                );
            });
        }
    }

    #[Test]
    #[DataProvider('provideEndsOfMonths')]
    public function shouldGiveTheLastInstantOfAPeriod(string $zone, int $year, int $month, string $expected): void
    {
        $this->assertSame(
            $expected,
            $this->calculator($zone)->endOfPeriod(Period::month($year, $month))->format('Y-m-d\TH:i:s.uP')
        );
    }

    #[Test]
    public function shouldGiveTheLastInstantOfAPeriodThatIsNotAMonth(): void
    {
        $calculator = $this->calculator('America/Santiago');

        $this->assertSame(
            '2026-12-14T23:59:59.999999-03:00',
            $calculator->endOfPeriod(Period::between('2026-11-15', '2026-12-14'))->format('Y-m-d\TH:i:s.uP')
        );
        $this->assertSame(
            '2026-09-06T23:59:59.999999-03:00',
            $calculator->endOfPeriod(Period::between('2026-09-01', '2026-09-06'))->format('Y-m-d\TH:i:s.uP')
        );
        $this->assertSame(
            '2020-09-20T23:59:59.999999+03:30',
            $this->calculator('Asia/Tehran')->endOfPeriod(Period::between('2020-09-14', '2020-09-20'))->format('Y-m-d\TH:i:s.uP')
        );
    }

    #[Test]
    #[DataProvider('providePeriodsThatFollowEachOther')]
    public function shouldGiveAsTheEndOfAPeriodTheInstantBeforeTheStartOfTheNextOne(string $zone, Period $period): void
    {
        $calculator = $this->calculator($zone);

        $this->assertSame(
            $calculator->startOfPeriod($period->next())->format('c'),
            $calculator->endOfPeriod($period)->modify('+1 microsecond')->format('c')
        );
    }

    /**
     * @return array<string, array{string, Period}>
     */
    public static function providePeriodsThatFollowEachOther(): array
    {
        return [
            'a month' => ['America/Santiago', Period::month(2026, 11)],
            'a month that ends before the clocks change' => ['America/Santiago', Period::month(2026, 8)],
            'a month that ends after the clocks change' => ['America/Santiago', Period::month(2026, 9)],
            'from the 15th to the 14th' => ['Asia/Tokyo', Period::between('2026-11-15', '2026-12-14')],
            'a quarter' => ['UTC', Period::quarter(2026, 4)],
            'ten days that end on a day that the clocks change on' => ['America/Santiago', Period::between('2026-08-28', '2026-09-06')],
            'a week that ends on a day with an hour that happens twice' => ['Asia/Tehran', Period::between('2020-09-14', '2020-09-20')],
        ];
    }

    /**
     * The first and the last day of November and of September 2026 in each zone
     * (daylight saving time begins in Santiago on September 6), and of August
     * 2014 in Cairo (the first day has no midnight).
     *
     * @return array<string, array{string, int, int, string, string}>
     */
    public static function provideMonthsInZones(): array
    {
        return [
            'origin' => ['UTC', 2026, 11, '2026-11-01T00:00:00+00:00', '2026-11-30T00:00:00+00:00'],
            'behind, with daylight saving time' => ['America/Santiago', 2026, 11, '2026-11-01T00:00:00-03:00', '2026-11-30T00:00:00-03:00'],
            'ahead' => ['Asia/Tokyo', 2026, 11, '2026-11-01T00:00:00+09:00', '2026-11-30T00:00:00+09:00'],
            'month where the offset changes' => ['America/Santiago', 2026, 9, '2026-09-01T00:00:00-04:00', '2026-09-30T00:00:00-03:00'],
            'first day without midnight' => ['Africa/Cairo', 2014, 8, '2014-08-01T01:00:00+03:00', '2014-08-31T00:00:00+03:00'],
        ];
    }

    #[Test]
    #[DataProvider('provideMonthsInZones')]
    public function shouldGiveTheStartOfAMonthAndOfItsLastDayInTheZoneOfTheCalculator(string $zone, int $year, int $month, string $first, string $last): void
    {
        foreach (DefaultZone::ALL as $default) {
            DefaultZone::run($default, function () use ($zone, $year, $month, $first, $last): void {
                $calculator = $this->calculator($zone);

                $this->assertSame($first, $calculator->startOfMonth(Month::of($year, $month))->format('c'));
                $this->assertSame($last, $calculator->startOfDay(Month::of($year, $month)->getLastDay())->format('c'));
            });
        }
    }

    #[Test]
    #[DataProvider('provideMonthsInZones')]
    public function shouldGiveTheStartOfAPeriodAndOfItsLastDayInTheZoneOfTheCalculator(string $zone, int $year, int $month, string $first, string $last): void
    {
        foreach (DefaultZone::ALL as $default) {
            DefaultZone::run($default, function () use ($zone, $year, $month, $first, $last): void {
                $calculator = $this->calculator($zone);
                $period = Period::month($year, $month);

                $this->assertSame($first, $calculator->startOfPeriod($period)->format('c'));
                $this->assertSame($last, $calculator->startOfDay($period->getEndDay())->format('c'));
            });
        }
    }

    #[Test]
    public function shouldGiveTheFirstHourOfTheLastDayOfAPeriodThatHasNoMidnight(): void
    {
        $period = Period::between('2026-09-01', '2026-09-06');

        $this->assertSame(
            '2026-09-06T01:00:00-03:00',
            $this->calculator('America/Santiago')->startOfDay($period->getEndDay())->format('c')
        );
        $this->assertSame(
            '2026-09-06T00:00:00+09:00',
            $this->calculator('Asia/Tokyo')->startOfDay($period->getEndDay())->format('c')
        );
    }

    #[Test]
    public function shouldGiveThePeriodOfDatesInTheDaysThatTheyShow(): void
    {
        $tokyo = new DateTimeImmutable('2026-11-02T00:00:00+09:00');
        $period = Period::between($tokyo, $tokyo->modify('+5 days'));

        $this->assertSame(
            '2026-11-02T00:00:00-03:00',
            $this->calculator('America/Santiago')->startOfPeriod($period)->format('c')
        );
        $this->assertSame(
            '2026-11-07T00:00:00-03:00',
            $this->calculator('America/Santiago')->startOfDay($period->getEndDay())->format('c')
        );
    }

    #[Test]
    public function shouldGiveTheCurrentDayAsTheDayThatTheClockShowsInTheZoneOfTheCalculator(): void
    {
        // The same moment is December 2 in Honolulu and in Santiago, and December 3
        // in UTC and in Tokyo.
        $days = [];
        foreach (['Pacific/Honolulu', 'America/Santiago', 'UTC', 'Asia/Tokyo'] as $zone) {
            $days[$zone] = (string) $this->calculator($zone, '2026-12-03T02:16:00Z')->currentDay();
        }

        $this->assertSame([
            'Pacific/Honolulu' => '2026-12-02',
            'America/Santiago' => '2026-12-02',
            'UTC' => '2026-12-03',
            'Asia/Tokyo' => '2026-12-03',
        ], $days);
    }

    #[Test]
    public function shouldTakeADayAsThatDayOfTheCalendarWhateverTheDefaultZoneOfPhpIs(): void
    {
        $results = [];
        foreach (DefaultZone::ALL as $zone) {
            $results[$zone] = DefaultZone::run($zone, function (): array {
                $calculator = $this->calculator('Pacific/Honolulu', '2026-12-03T02:16:00Z');

                return [
                    $calculator->age(Day::of(2006, 12, 2)),
                    $calculator->age(Day::of(2006, 12, 3)),
                    $calculator->daysBetween(Day::of(2026, 11, 30), Day::of(2026, 12, 25)),
                    $calculator->daysBetween(Day::of(2026, 11, 30)),
                    $calculator->countMatchingDays(Day::of(2026, 12, 1), Day::of(2026, 12, 31), ['2026-12-08', '2026-12-25', '2027-01-01']),
                    $calculator->countMatchingDays(Day::of(2026, 12, 1), Day::of(2026, 12, 31), [Day::of(2026, 12, 31), '2026-12-25', Day::of(2027, 1, 1)]),
                    $calculator->startOfWeek(Day::of(2026, 12, 3))->format('c'),
                    $calculator->endOfWeek(Day::of(2026, 12, 3))->format('Y-m-d\TH:i:s.uP'),
                    $calculator->startOfDay(Day::of(2026, 12, 2))->format('c'),
                    // The last instant of the day that a user in Honolulu chose, in UTC.
                    $calculator->endOfDay(Day::of(2026, 12, 2))->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d\TH:i:s.uP'),
                ];
            });
        }

        foreach (DefaultZone::ALL as $zone) {
            $this->assertSame([
                20,
                19,
                25,
                2,
                2,
                2,
                '2026-11-30T00:00:00-10:00',
                '2026-12-06T23:59:59.999999-10:00',
                '2026-12-02T00:00:00-10:00',
                '2026-12-03T09:59:59.999999+00:00',
            ], $results[$zone], $zone);
        }
    }

    #[Test]
    public function shouldGiveTheInstantsOfADayThatHasNoMidnightInTheZone(): void
    {
        // Santiago skips from 00:00 to 01:00 on September 6, 2026.
        $calculator = $this->calculator('America/Santiago');

        $this->assertSame('2026-09-06T01:00:00-03:00', $calculator->startOfDay(Day::of(2026, 9, 6))->format('c'));
        $this->assertSame('2026-09-05T23:59:59.999999-04:00', $calculator->endOfDay(Day::of(2026, 9, 5))->format('Y-m-d\TH:i:s.uP'));
    }
}
