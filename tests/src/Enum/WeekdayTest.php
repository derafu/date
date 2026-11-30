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
use Derafu\Date\Enum\Weekday;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(Weekday::class)]
class WeekdayTest extends TestCase
{
    #[Test]
    public function shouldGiveTheDayOfTheWeekOfADate(): void
    {
        // January 15, 2024 is a Monday.
        $this->assertSame(Weekday::MONDAY, Weekday::fromDate(new DateTimeImmutable('2024-01-15')));
        $this->assertSame(Weekday::FRIDAY, Weekday::fromDate(new DateTimeImmutable('2024-01-19')));
        $this->assertSame(Weekday::SATURDAY, Weekday::fromDate(new DateTimeImmutable('2024-01-20')));
        $this->assertSame(Weekday::SUNDAY, Weekday::fromDate(new DateTimeImmutable('2024-01-21')));
        $this->assertSame(7, Weekday::SUNDAY->value);
    }

    #[Test]
    public function shouldTellWhichDaysAreTheWeekend(): void
    {
        $weekend = array_filter(Weekday::cases(), static fn (Weekday $day): bool => $day->isWeekend());

        $this->assertSame([Weekday::SATURDAY, Weekday::SUNDAY], array_values($weekend));
        $this->assertSame([Weekday::SATURDAY, Weekday::SUNDAY], Weekday::WEEKEND);
        $this->assertFalse(Weekday::MONDAY->isWeekend());
        $this->assertFalse(Weekday::FRIDAY->isWeekend());
        $this->assertTrue(Weekday::SATURDAY->isWeekend());
        $this->assertTrue(Weekday::SUNDAY->isWeekend());
    }
}
