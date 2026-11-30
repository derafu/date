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
use Derafu\Date\Service\DateContext;
use Derafu\Date\Service\DateParser;
use Derafu\Date\Service\FixedClock;
use Derafu\Date\Service\SystemClock;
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
#[UsesClass(DateContext::class)]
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
        // The month is the one that the moment of the clock shows in its own zone.
        $this->assertSame('2025-12', (string) Month::current(new FixedClock('2025-12-31T23:30:00-03:00')));
        $this->assertSame('2026-01', (string) Month::current(new FixedClock('2026-01-01T00:30:00+09:00')));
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
    public function shouldGiveTheNumberOfDaysOfTheMonth(int $period, int $days): void
    {
        $this->assertSame($days, Month::fromInt($period)->getDays());
    }

    /**
     * @return array<string, array{int, int}>
     */
    public static function provideDaysData(): array
    {
        return [
            'January' => [202401, 31],
            'February normal' => [202302, 28],
            'February leap' => [202402, 29],
            'April' => [202404, 30],
            'December' => [202412, 31],
            'a month of the year 1' => [100101, 31],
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
