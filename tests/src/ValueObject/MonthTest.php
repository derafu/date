<?php

declare(strict_types=1);

/**
 * Derafu: Date - Months, periods, working days, date parsing and translatable date messages.
 *
 * Copyright (c) 2026 Esteban De La Fuente Rubio / Derafu <https://www.derafu.dev>
 * Licensed under the MIT License.
 * See LICENSE file for more details.
 */

namespace Derafu\TestsDate\ValueObject;

use DateTimeImmutable;
use Derafu\Date\Enum\DateUnit;
use Derafu\Date\Exception\InvalidMonthException;
use Derafu\Date\Service\FixedClock;
use Derafu\Date\Service\SystemClock;
use Derafu\Date\Support\DateParser;
use Derafu\Date\ValueObject\Month;
use Derafu\Date\ValueObject\Period;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(Month::class)]
#[UsesClass(FixedClock::class)]
#[UsesClass(Period::class)]
#[UsesClass(DateParser::class)]
#[UsesClass(SystemClock::class)]
#[UsesClass(DateUnit::class)]
class MonthTest extends TestCase
{
    #[Test]
    public function shouldCreateAMonthInEveryWay(): void
    {
        $expected = Month::of(2025, 11);

        $this->assertTrue($expected->equals(Month::fromString('2025-11')));
        $this->assertTrue($expected->equals(Month::fromInt(202511)));
        $this->assertTrue($expected->equals(Month::fromDate(new DateTimeImmutable('2025-11-30 23:59:59'))));
        $this->assertTrue($expected->equals(Month::current(new FixedClock('2025-11-05'))));
        $this->assertSame(2025, $expected->getYear());
        $this->assertSame(11, $expected->getMonth());
    }

    #[Test]
    public function shouldUseTheClockOfTheSystemByDefault(): void
    {
        $this->assertTrue(Month::current()->equals(Month::fromDate(new DateTimeImmutable())));
    }

    #[Test]
    #[DataProvider('provideInvalidMonths')]
    public function shouldRejectWhatIsNotAMonth(callable $create): void
    {
        $this->expectException(InvalidMonthException::class);

        $create();
    }

    /**
     * @return array<string, array{callable}>
     */
    public static function provideInvalidMonths(): array
    {
        return [
            'month 13' => [fn () => Month::of(2025, 13)],
            'month 0' => [fn () => Month::of(2025, 0)],
            'year 0' => [fn () => Month::of(0, 1)],
            'year 10000' => [fn () => Month::of(10000, 1)],
            'text without month' => [fn () => Month::fromString('2025')],
            'text with a day' => [fn () => Month::fromString('2025-11-01')],
            'text with one digit' => [fn () => Month::fromString('2025-1')],
            'number of a year' => [fn () => Month::fromInt(2025)],
            'number with month 13' => [fn () => Month::fromInt(202513)],
            'number with month 0' => [fn () => Month::fromInt(202500)],
            'number of the year 0' => [fn () => Month::fromInt(100)],
            'next after the last year' => [fn () => Month::of(9999, 12)->next()],
        ];
    }

    #[Test]
    public function shouldTryToCreateFromANumber(): void
    {
        $this->assertSame('2024-01', Month::tryFromInt(202401)?->toString());
        $this->assertNull(Month::tryFromInt(202413));
        $this->assertNull(Month::tryFromInt(2024));
    }

    #[Test]
    #[DataProvider('provideDaysData')]
    public function shouldGiveTheDaysOfTheMonth(int $period, string $first, string $last, int $days): void
    {
        $month = Month::fromInt($period);

        $this->assertSame($first, $month->getFirstDay()->format('Y-m-d'));
        $this->assertSame($last, $month->getLastDay()->format('Y-m-d'));
        $this->assertSame($days, $month->getDays());
        $this->assertSame('00:00:00', $month->getFirstDay()->format('H:i:s'));
        $this->assertSame('00:00:00', $month->getLastDay()->format('H:i:s'));
    }

    /**
     * @return array<string, array{int, string, string, int}>
     */
    public static function provideDaysData(): array
    {
        return [
            'January' => [202401, '2024-01-01', '2024-01-31', 31],
            'February normal' => [202302, '2023-02-01', '2023-02-28', 28],
            'February leap' => [202402, '2024-02-01', '2024-02-29', 29],
            'April' => [202404, '2024-04-01', '2024-04-30', 30],
            'December' => [202412, '2024-12-01', '2024-12-31', 31],
        ];
    }

    #[Test]
    public function shouldTellIfADateIsInTheMonth(): void
    {
        $month = Month::of(2024, 2);

        $this->assertTrue($month->contains(new DateTimeImmutable('2024-02-29 23:59:59')));
        $this->assertFalse($month->contains(new DateTimeImmutable('2024-03-01')));
        $this->assertFalse($month->contains(new DateTimeImmutable('2023-02-15')));
    }

    #[Test]
    #[DataProvider('provideMovesData')]
    public function shouldMoveByMonths(int $period, int $steps, int $next, int $previous): void
    {
        $month = Month::fromInt($period);

        $this->assertSame($next, $month->next($steps)->toInt());
        $this->assertSame($previous, $month->previous($steps)->toInt());
    }

    /**
     * @return array<string, array{int, int, int, int}>
     */
    public static function provideMovesData(): array
    {
        return [
            'one month' => [202401, 1, 202402, 202312],
            'multiple months' => [202401, 3, 202404, 202310],
            'year change' => [202412, 1, 202501, 202411],
            'no movement' => [202401, 0, 202401, 202401],
            'more than a year' => [202401, 14, 202503, 202211],
            'negative steps' => [202401, -1, 202312, 202402],
        ];
    }

    #[Test]
    public function shouldCountTheMonthsUntilAnotherOne(): void
    {
        $this->assertSame(12, Month::of(2023, 1)->monthsUntil(Month::of(2024, 1)));
        $this->assertSame(-3, Month::of(2024, 4)->monthsUntil(Month::of(2024, 1)));
        $this->assertSame(0, Month::of(2024, 4)->monthsUntil(Month::of(2024, 4)));
    }

    #[Test]
    public function shouldCompareMonths(): void
    {
        $january = Month::of(2024, 1);
        $february = Month::of(2024, 2);
        $nextJanuary = Month::of(2025, 1);

        $this->assertTrue($january->isBefore($february));
        $this->assertTrue($february->isBefore($nextJanuary));
        $this->assertTrue($nextJanuary->isAfter($february));
        $this->assertFalse($january->isAfter($january));
        $this->assertTrue($january->equals(Month::of(2024, 1)));
        $this->assertLessThan(0, $january->compareTo($february));
        $this->assertGreaterThan(0, $nextJanuary->compareTo($january));
        $this->assertSame(0, $january->compareTo(Month::of(2024, 1)));
    }

    #[Test]
    public function shouldBeWrittenAsText(): void
    {
        $month = Month::of(2024, 3);

        $this->assertSame('2024-03', $month->toString());
        $this->assertSame('2024-03', (string) $month);
        $this->assertSame(202403, $month->toInt());
        $this->assertSame('"2024-03"', json_encode($month));
        $this->assertSame('0999-01', Month::of(999, 1)->toString());
    }

    #[Test]
    public function shouldGiveThePeriodOfTheMonth(): void
    {
        $period = Month::of(2024, 2)->toPeriod();

        $this->assertSame('2024-02-01/2024-02-29', $period->toString());
    }
}
