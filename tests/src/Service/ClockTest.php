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
use Derafu\Date\Service\FixedClock;
use Derafu\Date\Service\SystemClock;
use Derafu\Date\Support\DateParser;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(SystemClock::class)]
#[CoversClass(FixedClock::class)]
#[UsesClass(DateParser::class)]
class ClockTest extends TestCase
{
    #[Test]
    public function shouldGiveTheCurrentMoment(): void
    {
        $before = new DateTimeImmutable();
        $now = (new SystemClock())->now();
        $after = new DateTimeImmutable();

        $this->assertGreaterThanOrEqual($before, $now);
        $this->assertLessThanOrEqual($after, $now);
    }

    #[Test]
    public function shouldGiveAlwaysTheSameMoment(): void
    {
        $clock = new FixedClock('2024-01-15 12:30:00');

        $this->assertSame('2024-01-15 12:30:00', $clock->now()->format('Y-m-d H:i:s'));
        $this->assertSame($clock->now(), $clock->now());
        $this->assertSame(
            '2025-05-01',
            (new FixedClock(new DateTimeImmutable('2025-05-01')))->now()->format('Y-m-d')
        );
    }
}
