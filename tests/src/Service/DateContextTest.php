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

#[CoversClass(DateContext::class)]
#[UsesClass(SystemClock::class)]
#[UsesClass(FixedClock::class)]
#[UsesClass(DateParser::class)]
#[UsesClass(WallTime::class)]
class DateContextTest extends TestCase
{
    #[Test]
    public function shouldWorkInTheZoneThatItIsGiven(): void
    {
        $context = new DateContext(new DateTimeZone('America/Santiago'));

        $this->assertSame('America/Santiago', $context->getZone()->getName());
    }

    #[Test]
    public function shouldWorkInTheZoneOfTheClockWhenItIsNotGivenOne(): void
    {
        $clock = new FixedClock(new DateTimeImmutable('2026-01-01 00:30:00', new DateTimeZone('Asia/Tokyo')));

        $this->assertSame('Asia/Tokyo', (new DateContext(clock: $clock))->getZone()->getName());
    }

    #[Test]
    public function shouldPreferTheZoneThatItIsGivenToTheZoneOfTheClock(): void
    {
        $clock = new FixedClock(new DateTimeImmutable('2026-01-01 00:30:00', new DateTimeZone('Asia/Tokyo')));
        $context = new DateContext(new DateTimeZone('America/Santiago'), $clock);

        $this->assertSame('America/Santiago', $context->getZone()->getName());
    }

    #[Test]
    public function shouldWorkInTheDefaultZoneOfPhpWithTheClockOfTheSystem(): void
    {
        foreach (DefaultZone::ALL as $zone) {
            $this->assertSame(
                $zone,
                DefaultZone::run($zone, static fn (): string => (new DateContext())->getZone()->getName())
            );
        }
    }

    #[Test]
    public function shouldReadTheDefaultZoneOnlyWhenItIsCreated(): void
    {
        $context = DefaultZone::run('America/Santiago', static fn (): DateContext => new DateContext());

        $this->assertSame('America/Santiago', DefaultZone::run(
            'Asia/Tokyo',
            static fn (): string => $context->getZone()->getName()
        ));
        $this->assertSame('America/Santiago', DefaultZone::run(
            'Asia/Tokyo',
            static fn (): string => $context->now()->getTimezone()->getName()
        ));
    }

    #[Test]
    public function shouldGiveTheMomentOfTheClockInItsZone(): void
    {
        $clock = new FixedClock('2026-01-01T00:30:00+09:00');
        $context = new DateContext(new DateTimeZone('UTC'), $clock);

        $this->assertSame('2025-12-31T15:30:00+00:00', $context->now()->format('c'));
        $this->assertSame($clock->now()->getTimestamp(), $context->now()->getTimestamp());
    }

    #[Test]
    public function shouldGiveTheCurrentMomentOfTheSystemWithoutAClock(): void
    {
        $context = new DateContext(new DateTimeZone('America/Santiago'));

        $before = new DateTimeImmutable();
        $now = $context->now();
        $after = new DateTimeImmutable();

        $this->assertGreaterThanOrEqual($before->getTimestamp(), $now->getTimestamp());
        $this->assertLessThanOrEqual($after->getTimestamp(), $now->getTimestamp());
        $this->assertSame('America/Santiago', $now->getTimezone()->getName());
    }
}
