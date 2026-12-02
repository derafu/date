<?php

declare(strict_types=1);

/**
 * Derafu: Date - Months, periods, working days, date parsing and translatable date messages.
 *
 * Copyright (c) 2026 Esteban De La Fuente Rubio / Derafu <https://www.derafu.dev>
 * Licensed under the MIT License.
 * See LICENSE file for more details.
 */

namespace Derafu\TestsDate\Enum;

use DateTimeImmutable;
use DateTimeZone;
use Derafu\Date\Enum\DateUnit;
use Derafu\Date\Exception\InvalidDateException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(DateUnit::class)]
class DateUnitTest extends TestCase
{
    #[Test]
    #[DataProvider('provideAddData')]
    public function shouldMoveForwardByUnits(string $date, string $unit, int $steps, string $expected): void
    {
        $result = DateUnit::fromCode($unit)->add(new DateTimeImmutable($date), $steps);

        $this->assertSame($expected, $result->format('Y-m-d'));
    }

    /**
     * @return array<string, array{string, string, int, string}>
     */
    public static function provideAddData(): array
    {
        return [
            'days' => ['2024-01-15', 'D', 10, '2024-01-25'],
            'weeks' => ['2024-01-15', 'W', 1, '2024-01-22'],
            'months' => ['2024-01-15', 'M', 1, '2024-02-15'],
            'several months' => ['2024-01-15', 'M', 13, '2025-02-15'],
            'quarters' => ['2024-01-15', 'Q', 1, '2024-04-15'],
            'semesters' => ['2024-01-15', 'S', 1, '2024-07-15'],
            'years' => ['2024-01-15', 'Y', 1, '2025-01-15'],
            'the unit in lowercase' => ['2024-01-15', 'm', 1, '2024-02-15'],
            'no steps' => ['2024-01-15', 'M', 0, '2024-01-15'],
            'negative steps go back' => ['2024-03-15', 'M', -1, '2024-02-15'],
            // The day that the month does not have is the last day of the month.
            'january 31 plus a month, leap year' => ['2024-01-31', 'M', 1, '2024-02-29'],
            'january 31 plus a month' => ['2023-01-31', 'M', 1, '2023-02-28'],
            'january 31 plus two months' => ['2024-01-31', 'M', 2, '2024-03-31'],
            'may 31 plus a month' => ['2024-05-31', 'M', 1, '2024-06-30'],
            'january 31 plus a quarter' => ['2024-01-31', 'Q', 1, '2024-04-30'],
            'august 31 plus a semester' => ['2024-08-31', 'S', 1, '2025-02-28'],
            'february 29 plus a year' => ['2024-02-29', 'Y', 1, '2025-02-28'],
            'february 29 plus four years' => ['2024-02-29', 'Y', 4, '2028-02-29'],
            'march 31 minus a month with negative steps' => ['2024-03-31', 'M', -1, '2024-02-29'],
        ];
    }

    #[Test]
    #[DataProvider('provideSubtractData')]
    public function shouldMoveBackByUnits(string $date, string $unit, int $steps, string $expected): void
    {
        $result = DateUnit::fromCode($unit)->subtract(new DateTimeImmutable($date), $steps);

        $this->assertSame($expected, $result->format('Y-m-d'));
    }

    /**
     * @return array<string, array{string, string, int, string}>
     */
    public static function provideSubtractData(): array
    {
        return [
            'days' => ['2024-01-15', 'D', 10, '2024-01-05'],
            'weeks' => ['2024-01-15', 'W', 2, '2024-01-01'],
            'months' => ['2024-03-15', 'M', 1, '2024-02-15'],
            'quarters' => ['2024-07-15', 'Q', 1, '2024-04-15'],
            'semesters' => ['2024-07-15', 'S', 1, '2024-01-15'],
            'years' => ['2024-01-15', 'Y', 1, '2023-01-15'],
            'the unit in lowercase' => ['2024-03-15', 'm', 1, '2024-02-15'],
            'march 31 minus a month, leap year' => ['2024-03-31', 'M', 1, '2024-02-29'],
            'march 31 minus a month' => ['2023-03-31', 'M', 1, '2023-02-28'],
            'may 31 minus a quarter' => ['2024-05-31', 'Q', 1, '2024-02-29'],
            'august 31 minus a semester' => ['2024-08-31', 'S', 1, '2024-02-29'],
            'february 29 minus a year' => ['2024-02-29', 'Y', 1, '2023-02-28'],
            'december 31 minus a month' => ['2024-12-31', 'M', 1, '2024-11-30'],
        ];
    }

    #[Test]
    public function shouldKeepTheTimeOfTheDate(): void
    {
        $this->assertSame(
            '2024-02-29 10:30:15',
            DateUnit::MONTH->add(new DateTimeImmutable('2024-01-31 10:30:15'))->format('Y-m-d H:i:s')
        );
        $this->assertSame(
            '2024-02-29 10:30:15',
            DateUnit::MONTH->subtract(new DateTimeImmutable('2024-03-31 10:30:15'))->format('Y-m-d H:i:s')
        );
    }

    #[Test]
    public function shouldNotChangeTheDateThatIsGiven(): void
    {
        $date = new DateTimeImmutable('2024-01-31 10:30:00');

        $next = DateUnit::MONTH->add($date);
        $previous = DateUnit::YEAR->subtract($date, 2);

        $this->assertSame('2024-01-31 10:30:00', $date->format('Y-m-d H:i:s'));
        $this->assertSame('2024-02-29', $next->format('Y-m-d'));
        $this->assertSame('2022-01-31', $previous->format('Y-m-d'));
    }

    #[Test]
    public function shouldMoveByOneUnitByDefault(): void
    {
        $this->assertSame('2024-02-15', DateUnit::MONTH->add(new DateTimeImmutable('2024-01-15'))->format('Y-m-d'));
        $this->assertSame('2023-12-15', DateUnit::MONTH->subtract(new DateTimeImmutable('2024-01-15'))->format('Y-m-d'));
    }

    #[Test]
    public function shouldKeepTheZoneAndTheTimeOfTheDate(): void
    {
        $date = new DateTimeImmutable('2026-11-28 10:30:00', new DateTimeZone('America/Santiago'));

        foreach (DateUnit::cases() as $unit) {
            $this->assertSame('America/Santiago', $unit->add($date)->getTimezone()->getName());
            $this->assertSame('10:30:00', $unit->add($date)->format('H:i:s'));
            $this->assertSame('10:30:00', $unit->subtract($date, 2)->format('H:i:s'));
        }
    }

    #[Test]
    public function shouldGiveTheHourAfterTheOneThatTheZoneSkips(): void
    {
        // Clocks go forward in Santiago on September 6, 2026 at 00:00, to 01:00.
        $santiago = new DateTimeZone('America/Santiago');
        $date = new DateTimeImmutable('2026-09-05 00:30', $santiago);

        $this->assertSame('2026-09-06T01:30:00-03:00', DateUnit::DAY->add($date)->format('c'));
        $this->assertSame(
            '2026-09-06T01:30:00-03:00',
            DateUnit::WEEK->add(new DateTimeImmutable('2026-08-30 00:30', $santiago))->format('c')
        );
        $this->assertSame(
            '2026-09-06T01:30:00-03:00',
            DateUnit::MONTH->add(new DateTimeImmutable('2026-08-06 00:30', $santiago))->format('c')
        );
        // Moving it back does not give the time that it had.
        $this->assertSame('2026-09-05T01:30:00-04:00', DateUnit::DAY->subtract(DateUnit::DAY->add($date))->format('c'));
    }

    #[Test]
    public function shouldMoveUpToTheLimitsOfTheYearsAndNotBeyond(): void
    {
        $utc = new DateTimeZone('UTC');

        $this->assertSame('9999-12-31', DateUnit::DAY->add(new DateTimeImmutable('9999-12-30', $utc))->format('Y-m-d'));
        $this->assertSame('0001-01-01', DateUnit::DAY->subtract(new DateTimeImmutable('0001-01-02', $utc))->format('Y-m-d'));
        $this->assertSame('0001-06-15', DateUnit::YEAR->subtract(new DateTimeImmutable('0002-06-15', $utc))->format('Y-m-d'));
        $this->assertSame('9999-12-30', DateUnit::MONTH->add(new DateTimeImmutable('9999-11-30', $utc))->format('Y-m-d'));
    }

    /**
     * @return array<string, array{DateUnit, string, int, string}>
     */
    public static function provideMovesOutOfTheYears(): array
    {
        return [
            'a day after the last day' => [DateUnit::DAY, '9999-12-31', 1, '10000-01-01'],
            'a day before the first day' => [DateUnit::DAY, '0001-01-01', -1, '0000-12-31'],
            'a week after the last day' => [DateUnit::WEEK, '9999-12-31', 1, '10000-01-07'],
            'a month after the last month' => [DateUnit::MONTH, '9999-12-15', 1, '10000-01-15'],
            'a quarter before the first one' => [DateUnit::QUARTER, '0001-02-10', -1, '0000-11-10'],
            'two thousand years after the year 9000' => [DateUnit::YEAR, '9000-01-01', 2000, '11000-01-01'],
            'as many years as the limit allows' => [DateUnit::YEAR, '2026-01-01', 10000, '12026-01-01'],
        ];
    }

    #[Test]
    #[DataProvider('provideMovesOutOfTheYears')]
    public function shouldRefuseAMoveThatLeavesTheYears1To9999(DateUnit $unit, string $date, int $steps, string $result): void
    {
        $this->expectException(InvalidDateException::class);
        $this->expectExceptionMessage(sprintf('The date %s is out of the years 1 to 9999.', $result));

        $unit->add(new DateTimeImmutable($date, new DateTimeZone('UTC')), $steps);
    }

    /**
     * @return array<string, array{DateUnit, int}>
     */
    public static function provideNumbersOfStepsThatAreTooLarge(): array
    {
        return [
            'days, the highest integer' => [DateUnit::DAY, PHP_INT_MAX],
            'days, more than the days of the years' => [DateUnit::DAY, 3_660_001],
            'weeks, more than the weeks of the years' => [DateUnit::WEEK, 522_858],
            'months, the lowest integer' => [DateUnit::MONTH, PHP_INT_MIN],
            'months, more than the months of the years' => [DateUnit::MONTH, 120_001],
            'quarters, more than the quarters of the years' => [DateUnit::QUARTER, 40_001],
            'semesters, more than the semesters of the years' => [DateUnit::SEMESTER, 20_001],
            'years, more than the years' => [DateUnit::YEAR, 10_001],
        ];
    }

    #[Test]
    #[DataProvider('provideNumbersOfStepsThatAreTooLarge')]
    public function shouldRefuseANumberOfStepsThatLeavesTheYearsWhateverTheDateIs(DateUnit $unit, int $steps): void
    {
        $date = new DateTimeImmutable('2026-01-01', new DateTimeZone('UTC'));
        // The lowest integer has no opposite.
        $numbers = $steps === PHP_INT_MIN ? [$steps] : [$steps, -$steps];

        foreach ($numbers as $number) {
            foreach (['add', 'subtract'] as $method) {
                try {
                    $unit->$method($date, $number);
                    $this->fail('A number of steps that leaves the years must be refused.');
                } catch (InvalidDateException $e) {
                    $this->assertSame(
                        sprintf('The number of steps %d leaves the years 1 to 9999.', $number),
                        $e->getMessage()
                    );
                }
            }
        }
    }

    #[Test]
    public function shouldGiveTheMonthsOfTheUnit(): void
    {
        $this->assertNull(DateUnit::DAY->getMonths());
        $this->assertNull(DateUnit::WEEK->getMonths());
        $this->assertSame(1, DateUnit::MONTH->getMonths());
        $this->assertSame(3, DateUnit::QUARTER->getMonths());
        $this->assertSame(6, DateUnit::SEMESTER->getMonths());
        $this->assertSame(12, DateUnit::YEAR->getMonths());
    }

    #[Test]
    public function shouldRejectAnUnknownCode(): void
    {
        $this->expectException(InvalidDateException::class);
        $this->expectExceptionMessage('Invalid time unit: X.');

        DateUnit::fromCode('X');
    }

    /**
     * @return array<string, array{DateUnit, int}>
     */
    public static function provideLimitsOfSteps(): array
    {
        return [
            'days' => [DateUnit::DAY, 3_660_000],
            'weeks' => [DateUnit::WEEK, 522_857],
            'months' => [DateUnit::MONTH, 120_000],
            'quarters' => [DateUnit::QUARTER, 40_000],
            'semesters' => [DateUnit::SEMESTER, 20_000],
            'years' => [DateUnit::YEAR, 10_000],
        ];
    }

    #[Test]
    #[DataProvider('provideLimitsOfSteps')]
    public function shouldRefuseOneStepMoreThanTheLimitAndTellItAsSuch(DateUnit $unit, int $limit): void
    {
        $date = new DateTimeImmutable('2026-11-28');

        foreach ([$limit + 1, -$limit - 1] as $steps) {
            foreach (['add', 'subtract'] as $method) {
                try {
                    $unit->$method($date, $steps);
                    $this->fail('A number of steps above the limit must be refused.');
                } catch (InvalidDateException $e) {
                    $this->assertSame(sprintf('The number of steps %d leaves the years 1 to 9999.', $steps), $e->getMessage());
                }
            }
        }

        // The limit itself is a number of steps that is accepted: it is the date of
        // the result that is out of the years.
        foreach ([$limit, -$limit] as $steps) {
            try {
                $unit->add($date, $steps);
                $this->fail('A move of the limit leaves the years.');
            } catch (InvalidDateException $e) {
                $this->assertStringStartsWith('The date ', $e->getMessage());
                $this->assertStringContainsString('is out of the years 1 to 9999', $e->getMessage());
            }
        }
    }
}
