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
}
