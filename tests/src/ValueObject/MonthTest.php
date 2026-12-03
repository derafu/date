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
use Derafu\Date\Support\WallTime;
use Derafu\Date\ValueObject\Day;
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
#[UsesClass(WallTime::class)]
#[UsesClass(Day::class)]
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
    #[DataProvider('provideStepsFromTheLimits')]
    public function shouldMoveUpToTheLimitsOfTheYears(int $year, int $month, int $steps, ?string $expected): void
    {
        $month = Month::of($year, $month);

        if ($expected === null) {
            $this->expectException(InvalidMonthException::class);
            $month->next($steps);
        }

        $this->assertSame($expected, $month->next($steps)->toString());
        // The same number of steps the other way gives the month that is the opposite.
        $this->assertSame($expected, $month->previous(-$steps)->toString());
    }

    /**
     * 9999-12 is the month 119999 from the year 0 and 0001-01 is the month 12.
     *
     * @return array<string, array{int, int, int, string|null}>
     */
    public static function provideStepsFromTheLimits(): array
    {
        return [
            'no steps' => [2026, 11, 0, '2026-11'],
            'a year' => [2026, 11, 12, '2027-11'],
            'across a year' => [2026, 11, 2, '2027-01'],
            'back across a year' => [2026, 11, -11, '2025-12'],
            'to the last month' => [9999, 1, 11, '9999-12'],
            'to the first month' => [1, 12, -11, '0001-01'],
            'from the last month to the first one' => [9999, 12, -119987, '0001-01'],
            'from the first month to the last one' => [1, 1, 119987, '9999-12'],
            'one month after the last one' => [9999, 12, 1, null],
            'one month before the first one' => [1, 1, -1, null],
            'one month more than the years have' => [1, 1, 119988, null],
            'the highest integer' => [2026, 11, PHP_INT_MAX, null],
        ];
    }

    #[Test]
    public function shouldRefuseTheLowestAndTheHighestNumberOfStepsInBothDirections(): void
    {
        $month = Month::of(2026, 11);

        foreach ([PHP_INT_MAX, PHP_INT_MIN] as $steps) {
            foreach (['next', 'previous'] as $method) {
                try {
                    $month->$method($steps);
                    $this->fail('A number of months that leaves the years must be refused.');
                } catch (InvalidMonthException $e) {
                    $this->assertStringStartsWith('Invalid month: ', $e->getMessage());
                }
            }
        }
    }

    #[Test]
    public function shouldRefuseATextWithALineBreakAtTheEnd(): void
    {
        $this->assertSame('2026-11', Month::fromString('2026-11')->toString());

        $this->expectException(InvalidMonthException::class);
        $this->expectExceptionMessage('Invalid month text: 2026-11');

        Month::fromString("2026-11\n");
    }

    #[Test]
    public function shouldWriteAsANumberOnlyAMonthThatHasFourDigitsForTheYear(): void
    {
        $this->assertSame(100001, Month::of(1000, 1)->toInt());
        $this->assertSame(Month::of(1000, 1)->toInt(), Month::fromInt(100001)->toInt());

        $this->expectException(InvalidMonthException::class);
        $this->expectExceptionMessage(
            'The month 0999-12 cannot be written as a number AAAAMM: its year has less than four digits.'
        );

        Month::of(999, 12)->toInt();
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

    #[Test]
    #[DataProvider('provideTextsThatAreNotMonths')]
    public function shouldRefuseATextThatIsNotExactlyAMonth(string $text): void
    {
        try {
            Month::fromString($text);
            $this->fail('A text that is not a month must be refused.');
        } catch (InvalidMonthException $e) {
            $this->assertSame(sprintf('Invalid month text: %s.', $text), $e->getMessage());
        }
    }

    /**
     * @return array<string, array{string}>
     */
    public static function provideTextsThatAreNotMonths(): array
    {
        return [
            'something before the year' => ['x2026-11'],
            'a space before the year' => [' 2026-11'],
            'something after the month' => ['2026-11x'],
            'a line break after the month' => ["2026-11\n"],
            'a day' => ['2026-11-28'],
            'a year of five digits' => ['12026-11'],
        ];
    }

    #[Test]
    #[DataProvider('provideNumbersThatAreNotMonths')]
    public function shouldRefuseANumberThatIsNotSixDigitsOfAMonth(int $number): void
    {
        try {
            Month::fromInt($number);
            $this->fail('A number that is not a month must be refused.');
        } catch (InvalidMonthException $e) {
            $this->assertSame(sprintf('Invalid month period: %d.', $number), $e->getMessage());
        }
        $this->assertNull(Month::tryFromInt($number));
    }

    /**
     * @return array<string, array{int}>
     */
    public static function provideNumbersThatAreNotMonths(): array
    {
        return [
            'five digits that end in a valid month' => [20241],
            'seven digits' => [2024011],
            'four digits' => [2024],
            'a month 0' => [202400],
            'a month 13' => [202413],
            'a negative number of six digits' => [-12345],
            'zero' => [0],
        ];
    }

    #[Test]
    public function shouldMoveOneMonthByDefault(): void
    {
        $month = Month::of(2026, 11);

        $this->assertSame('2026-12', $month->next()->toString());
        $this->assertSame('2026-10', $month->previous()->toString());
        $this->assertTrue($month->equals($month->previous(0)));
        $this->assertTrue($month->equals($month->next(0)));
    }

    #[Test]
    public function shouldNotBeBeforeOrAfterItself(): void
    {
        $month = Month::of(2026, 11);
        $same = Month::of(2026, 11);

        $this->assertFalse($month->isBefore($same));
        $this->assertFalse($month->isAfter($same));
        $this->assertSame(0, $month->compareTo($same));
    }

    #[Test]
    public function shouldReadTheFirstAndTheLastMonthThatSixDigitsCanSay(): void
    {
        // The year has four digits and the first one is not zero: from 1000 to 9999.
        $this->assertSame('1000-01', Month::fromInt(100001)->toString());
        $this->assertSame('9999-12', Month::fromInt(999912)->toString());
        $this->assertNull(Month::tryFromInt(99912));
        $this->assertNull(Month::tryFromInt(1000000));
        $this->assertNull(Month::tryFromInt(100000));
        $this->assertNull(Month::tryFromInt(999999));
    }

    /**
     * @return array<string, array{int, int, string, string}>
     */
    public static function provideFirstAndLastDays(): array
    {
        return [
            'a month of 31 days' => [2026, 12, '2026-12-01', '2026-12-31'],
            'a month of 30 days' => [2026, 11, '2026-11-01', '2026-11-30'],
            'February of a common year' => [2027, 2, '2027-02-01', '2027-02-28'],
            'February of a leap year' => [2028, 2, '2028-02-01', '2028-02-29'],
            'the first month of the years' => [1, 1, '0001-01-01', '0001-01-31'],
            'the last month of the years' => [9999, 12, '9999-12-01', '9999-12-31'],
        ];
    }

    #[Test]
    #[DataProvider('provideFirstAndLastDays')]
    public function shouldGiveItsFirstAndItsLastDay(int $year, int $month, string $first, string $last): void
    {
        $this->assertSame($first, (string) Month::of($year, $month)->getFirstDay());
        $this->assertSame($last, (string) Month::of($year, $month)->getLastDay());
    }

    #[Test]
    public function shouldTellIfADayIsInTheMonth(): void
    {
        $month = Month::of(2028, 2);

        $this->assertTrue($month->contains(Day::of(2028, 2, 1)));
        $this->assertTrue($month->contains(Day::of(2028, 2, 29)));
        $this->assertFalse($month->contains(Day::of(2028, 1, 31)));
        $this->assertFalse($month->contains(Day::of(2028, 3, 1)));
        $this->assertFalse($month->contains(Day::of(2027, 2, 1)));
    }
}
