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
use Derafu\Date\Service\OffsetClock;
use Derafu\Date\Service\ScaleClock;
use Derafu\Date\Service\SystemClock;
use Derafu\Date\Support\Microseconds;
use Derafu\Date\Support\WallTime;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(ScaleClock::class)]
#[CoversClass(Microseconds::class)]
#[UsesClass(FixedClock::class)]
#[UsesClass(OffsetClock::class)]
#[UsesClass(SystemClock::class)]
#[UsesClass(DateContext::class)]
#[UsesClass(DateParser::class)]
#[UsesClass(WallTime::class)]
class ScaleClockTest extends TestCase
{
    /**
     * @return array<string, array{int}>
     */
    public static function provideScales(): array
    {
        return [
            'an hour for each second' => [3600],
            'the same pace' => [1],
            'backwards' => [-60],
        ];
    }

    #[Test]
    #[DataProvider('provideScales')]
    public function shouldPassTheTimeOfTheOtherClockTimesTheScaleFromItsStart(int $scale): void
    {
        $system = new SystemClock();

        $before = Microseconds::of($system->now());
        $clock = new ScaleClock($system, $scale);
        $afterStart = Microseconds::of($system->now());
        usleep(100_000);
        $beforeRead = Microseconds::of($system->now());
        $now = Microseconds::of($clock->now());
        $afterRead = Microseconds::of($system->now());

        // The clock starts between $before and $afterStart, and it is read
        // between $beforeRead and $afterRead: its moment is the start plus the
        // time that passed since it times the scale.
        $bounds = [
            $before + ($beforeRead - $before) * $scale,
            $before + ($afterRead - $before) * $scale,
            $afterStart + ($beforeRead - $afterStart) * $scale,
            $afterStart + ($afterRead - $afterStart) * $scale,
        ];
        $this->assertGreaterThanOrEqual(min($bounds), $now);
        $this->assertLessThanOrEqual(max($bounds), $now);
    }

    #[Test]
    public function shouldStayAtItsStartWithAScaleOfZero(): void
    {
        $system = new SystemClock();

        $before = $system->now();
        $clock = new ScaleClock($system, 0);
        $after = $system->now();
        $first = $clock->now();
        usleep(50_000);

        $this->assertSame($first->format('Y-m-d\TH:i:s.uP'), $clock->now()->format('Y-m-d\TH:i:s.uP'));
        $this->assertGreaterThanOrEqual($before, $first);
        $this->assertLessThanOrEqual($after, $first);
    }

    #[Test]
    public function shouldStartAtTheMomentOfTheOtherClockAndKeepItsZone(): void
    {
        $clock = new ScaleClock(new FixedClock(new DateTimeImmutable('2026-11-28 10:00:00.250000', new DateTimeZone('Asia/Tokyo'))), 3600);

        $this->assertSame('2026-11-28T10:00:00.250000+09:00', $clock->now()->format('Y-m-d\TH:i:s.uP'));
    }

    #[Test]
    public function shouldScaleTheTimeOfAClockThatRunsFromAnotherMoment(): void
    {
        // Scaled after a travel: from December 31 at 23:59:59.990, an hour for
        // each second reaches the next year at once.
        $clock = new ScaleClock(OffsetClock::travelTo('2026-12-31T23:59:59.990000-03:00'), 3600);
        usleep(10_000);

        $this->assertSame('2027', $clock->now()->format('Y'));
    }
}
