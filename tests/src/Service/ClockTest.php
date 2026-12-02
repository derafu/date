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
use Derafu\Date\Exception\InvalidDateException;
use Derafu\Date\Service\DateContext;
use Derafu\Date\Service\DateParser;
use Derafu\Date\Service\FixedClock;
use Derafu\Date\Service\SystemClock;
use Derafu\Date\Support\WallTime;
use Derafu\TestsDate\Fixture\DefaultZone;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(SystemClock::class)]
#[CoversClass(FixedClock::class)]
#[UsesClass(DateParser::class)]
#[UsesClass(DateContext::class)]
#[UsesClass(WallTime::class)]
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
    public function shouldGiveTheCurrentMomentInTheDefaultZoneOfPhp(): void
    {
        foreach (DefaultZone::ALL as $zone) {
            $this->assertSame(
                $zone,
                DefaultZone::run($zone, static fn (): string => (new SystemClock())->now()->getTimezone()->getName())
            );
        }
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

    #[Test]
    public function shouldReadATextWithoutAZoneInTheDefaultZoneOfPhp(): void
    {
        $timestamps = [];
        foreach (DefaultZone::ALL as $zone) {
            $timestamps[$zone] = DefaultZone::run(
                $zone,
                static fn (): int => (new FixedClock('2026-11-28'))->now()->getTimestamp()
            );
        }

        $this->assertSame(
            ['UTC' => 1795824000, 'America/Santiago' => 1795834800, 'Asia/Tokyo' => 1795791600],
            $timestamps
        );
    }

    #[Test]
    public function shouldKeepTheZoneOfAMomentThatHasOne(): void
    {
        $this->assertSame(
            '2026-11-28T10:00:00+09:00',
            (new FixedClock('2026-11-28T10:00:00+09:00'))->now()->format('c')
        );
        $this->assertSame(
            'Asia/Tokyo',
            (new FixedClock(new DateTimeImmutable('2026-11-28', new DateTimeZone('Asia/Tokyo'))))
                ->now()->getTimezone()->getName()
        );
    }

    #[Test]
    public function shouldRejectATextThatIsNotAMoment(): void
    {
        $this->expectException(InvalidDateException::class);

        new FixedClock('not a moment');
    }
}
