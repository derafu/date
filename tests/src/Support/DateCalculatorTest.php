<?php

declare(strict_types=1);

/**
 * Derafu: Date - Months, periods, working days, date parsing and translatable date messages.
 *
 * Copyright (c) 2026 Esteban De La Fuente Rubio / Derafu <https://www.derafu.dev>
 * Licensed under the MIT License.
 * See LICENSE file for more details.
 */

namespace Derafu\TestsDate\Support;

use DateTimeImmutable;
use Derafu\Date\Enum\Weekday;
use Derafu\Date\Service\FixedClock;
use Derafu\Date\Service\SystemClock;
use Derafu\Date\Support\DateCalculator;
use Derafu\Date\Support\DateParser;
use Derafu\Date\ValueObject\Month;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(DateCalculator::class)]
#[UsesClass(DateParser::class)]
#[UsesClass(FixedClock::class)]
#[UsesClass(SystemClock::class)]
#[UsesClass(Month::class)]
#[UsesClass(Weekday::class)]
class DateCalculatorTest extends TestCase
{
    private FixedClock $clock;

    protected function setUp(): void
    {
        $this->clock = new FixedClock('2024-01-15');
    }

    #[Test]
    public function shouldCalculateTheAge(): void
    {
        $this->assertSame(20, DateCalculator::age('2004-01-14', $this->clock));
        $this->assertSame(20, DateCalculator::age('2004-01-15', $this->clock));
        $this->assertSame(19, DateCalculator::age('2004-01-16', $this->clock));
        $this->assertSame(20, DateCalculator::age(new DateTimeImmutable('2004-01-15'), $this->clock));
    }

    #[Test]
    public function shouldUseTheClockOfTheSystemByDefault(): void
    {
        $this->assertSame(0, DateCalculator::age(new DateTimeImmutable('yesterday')));
        $this->assertSame(0, DateCalculator::daysBetween(new DateTimeImmutable()));
        $this->assertSame(0, DateCalculator::monthsBetween(new DateTimeImmutable()));
        $this->assertCount(2, DateCalculator::years(2));
        $this->assertSame(
            DateCalculator::firstDayOfWeek()->format('Y-m-d'),
            DateCalculator::firstDayOfWeek(new DateTimeImmutable())->format('Y-m-d')
        );
    }

    #[Test]
    #[DataProvider('provideCountData')]
    public function shouldCountDays(string $from, ?string $to, int $expected): void
    {
        $this->assertSame($expected, DateCalculator::daysBetween($from, $to, $this->clock));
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
    #[DataProvider('provideCountMonthsData')]
    public function shouldCountMonths(DateTimeImmutable|string|int $from, DateTimeImmutable|string|int|null $to, int $expected): void
    {
        $this->assertSame($expected, DateCalculator::monthsBetween($from, $to, $this->clock));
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

    /**
     * @param list<string> $days
     */
    #[Test]
    #[DataProvider('provideCountDaysMatchData')]
    public function shouldCountMatchingDays(string $from, string $to, array $days, bool $excludeWeekend, int $expected): void
    {
        $this->assertSame($expected, DateCalculator::countMatchingDays($from, $to, $days, $excludeWeekend));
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
    #[DataProvider('provideWeekBoundariesData')]
    public function shouldGetWeekBoundaries(?string $date, string $expectedFirst, string $expectedLast): void
    {
        $this->assertSame($expectedFirst, DateCalculator::firstDayOfWeek($date, $this->clock)->format('Y-m-d'));
        $this->assertSame($expectedLast, DateCalculator::lastDayOfWeek($date, $this->clock)->format('Y-m-d'));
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
        $this->assertSame(
            '2024-01-15 00:00:00',
            DateCalculator::firstDayOfWeek('2024-01-18 15:45:10')->format('Y-m-d H:i:s')
        );
        $this->assertSame(
            '2024-01-21 23:59:59',
            DateCalculator::lastDayOfWeek('2024-01-18 15:45:10')->format('Y-m-d H:i:s')
        );
    }

    /**
     * @param list<int> $expected
     */
    #[Test]
    #[DataProvider('provideYearsData')]
    public function shouldGenerateYears(int $total, ?int $from, array $expected): void
    {
        $this->assertSame($expected, DateCalculator::years($total, $from, $this->clock));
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
}
