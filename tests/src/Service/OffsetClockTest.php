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
use Derafu\Date\Service\DateCalculator;
use Derafu\Date\Service\DateContext;
use Derafu\Date\Service\DateParser;
use Derafu\Date\Service\FixedClock;
use Derafu\Date\Service\Notation\FormatNotation;
use Derafu\Date\Service\OffsetClock;
use Derafu\Date\Service\SystemClock;
use Derafu\Date\Support\Microseconds;
use Derafu\Date\Support\WallTime;
use Derafu\Date\ValueObject\Month;
use Derafu\TestsDate\Fixture\DefaultZone;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(OffsetClock::class)]
#[CoversClass(Microseconds::class)]
#[UsesClass(FixedClock::class)]
#[UsesClass(SystemClock::class)]
#[UsesClass(DateParser::class)]
#[UsesClass(DateContext::class)]
#[UsesClass(DateCalculator::class)]
#[UsesClass(Month::class)]
#[UsesClass(FormatNotation::class)]
#[UsesClass(WallTime::class)]
class OffsetClockTest extends TestCase
{
    #[Test]
    public function shouldMoveTheMomentsOfTheOtherClockForwardAndBack(): void
    {
        $clock = new FixedClock('2026-11-28T10:00:00+09:00');

        $this->assertSame('2026-11-28T10:01:30.500000+09:00', (new OffsetClock($clock, 90.5))->now()->format('Y-m-d\TH:i:s.uP'));
        $this->assertSame('2026-11-28T09:59:59.999999+09:00', (new OffsetClock($clock, -0.000001))->now()->format('Y-m-d\TH:i:s.uP'));
        $this->assertSame('2026-11-25T10:00:00.000000+09:00', (new OffsetClock($clock, -3 * 86400))->now()->format('Y-m-d\TH:i:s.uP'));
    }

    #[Test]
    public function shouldMoveTheMomentsUpToTheNearestMicrosecond(): void
    {
        $clock = new FixedClock('2026-11-28T10:00:00+09:00');

        // 1.000001 seconds are 1000000.9999999999 microseconds as a float.
        $this->assertSame('10:00:01.000001', (new OffsetClock($clock, 1.000001))->now()->format('H:i:s.u'));
        $this->assertSame('10:00:00.000000', (new OffsetClock($clock, 0.0000004))->now()->format('H:i:s.u'));
        $this->assertSame('10:00:00.000001', (new OffsetClock($clock, 0.0000006))->now()->format('H:i:s.u'));
    }

    #[Test]
    public function shouldMoveTheMomentAndNotTheTimeOfTheWallWhenTheClocksChange(): void
    {
        // On September 6, 2026 the clocks of Santiago skip from 00:00 to 01:00:
        // two minutes after 23:59 are 01:01.
        $clock = new FixedClock(new DateTimeImmutable('2026-09-05 23:59:00', new DateTimeZone('America/Santiago')));

        $this->assertSame('2026-09-06T01:01:00-03:00', (new OffsetClock($clock, 120))->now()->format('c'));
    }

    #[Test]
    public function shouldMoveTheMomentsBeforeTheEpoch(): void
    {
        $clock = new FixedClock('1969-12-31T23:59:59.750000+00:00');

        $this->assertSame('1970-01-01T00:00:00.250000+00:00', (new OffsetClock($clock, 0.5))->now()->format('Y-m-d\TH:i:s.uP'));
        $this->assertSame('1969-12-31T23:59:58.500000+00:00', (new OffsetClock($clock, -1.25))->now()->format('Y-m-d\TH:i:s.uP'));
    }

    #[Test]
    public function shouldGiveTheMomentsInTheZoneOfTheOtherClockOrInTheOneGiven(): void
    {
        $clock = new FixedClock('2026-11-28T10:00:00+09:00');

        $this->assertSame('+09:00', (new OffsetClock($clock, 60))->now()->format('P'));
        $this->assertSame(
            '2026-11-27T22:01:00-03:00',
            (new OffsetClock($clock, 60, new DateTimeZone('America/Santiago')))->now()->format('c')
        );
    }

    #[Test]
    public function shouldBeNowAtTheMomentOfTheTravelAndInItsZone(): void
    {
        $clock = OffsetClock::travelTo('2026-12-31T23:59:58.250000-03:00', new FixedClock('2026-11-28T10:00:00+09:00'));

        $this->assertSame('2026-12-31T23:59:58.250000-03:00', $clock->now()->format('Y-m-d\TH:i:s.uP'));
    }

    #[Test]
    public function shouldKeepRunningFromTheMomentOfTheTravel(): void
    {
        $system = new SystemClock();
        $target = new DateTimeImmutable('2026-12-31 23:59:59.900000', new DateTimeZone('America/Santiago'));

        $before = Microseconds::of($system->now());
        $clock = OffsetClock::travelTo($target);
        $afterTravel = Microseconds::of($system->now());
        usleep(200_000);
        $beforeRead = Microseconds::of($system->now());
        $now = $clock->now();
        $afterRead = Microseconds::of($system->now());

        // The clock is at the target when the travel happens, and from there it
        // runs what the clock of the system runs.
        $passed = Microseconds::of($now) - Microseconds::of($target);
        $this->assertGreaterThanOrEqual($beforeRead - $afterTravel, $passed);
        $this->assertLessThanOrEqual($afterRead - $before, $passed);
        $this->assertSame('2027-01', (string) (new DateCalculator(new DateContext(clock: $clock)))->currentMonth());
    }

    #[Test]
    public function shouldReadATextWithoutAZoneInTheDefaultZoneOfPhp(): void
    {
        $clock = new FixedClock('2026-11-28T10:00:00+00:00');
        $moments = [];
        foreach (DefaultZone::ALL as $zone) {
            $moments[$zone] = DefaultZone::run(
                $zone,
                static fn (): string => OffsetClock::travelTo('2026-12-31 23:00:00', $clock)->now()->format('c')
            );
        }

        $this->assertSame([
            'UTC' => '2026-12-31T23:00:00+00:00',
            'America/Santiago' => '2026-12-31T23:00:00-03:00',
            'Asia/Tokyo' => '2026-12-31T23:00:00+09:00',
        ], $moments);
    }

    #[Test]
    public function shouldRejectATextThatIsNotAMoment(): void
    {
        $this->expectException(InvalidDateException::class);

        OffsetClock::travelTo('not a moment');
    }
}
