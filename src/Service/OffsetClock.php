<?php

declare(strict_types=1);

/**
 * Derafu: Date - Months, periods, working days, date parsing and translatable date messages.
 *
 * Copyright (c) 2026 Esteban De La Fuente Rubio / Derafu <https://www.derafu.dev>
 * Licensed under the MIT License.
 * See LICENSE file for more details.
 */

namespace Derafu\Date\Service;

use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;
use Derafu\Date\Support\Microseconds;
use Psr\Clock\ClockInterface;

/**
 * Clock that gives the moment of another clock moved by a fixed time: the time
 * keeps running, from another moment.
 *
 * It is for what must happen as of another date while the time passes (a test
 * of what measures the time that passed, a demonstration of the end of a
 * month), and for working with the time of a system whose clock is ahead or
 * behind.
 */
final class OffsetClock implements ClockInterface
{
    /**
     * Microseconds that the moments of the clock are moved.
     */
    private readonly int $offset;

    /**
     * @param ClockInterface $clock Clock whose moments are moved.
     * @param int|float $seconds Seconds that its moments are moved: forward
     * when positive, back when negative. Up to the microsecond.
     * @param DateTimeZone|null $zone Zone of the moments that the clock gives,
     * or `null` for the zone of the moments of the other clock.
     */
    public function __construct(
        private readonly ClockInterface $clock,
        int|float $seconds,
        private readonly ?DateTimeZone $zone = null
    ) {
        $this->offset = (int) round($seconds * 1_000_000);
    }

    /**
     * Creates a clock that is at a moment now and runs from it.
     *
     * @param DateTimeInterface|string $moment Moment where the clock is now,
     * which also gives the zone of its moments. A text that does not say its
     * zone is read in the default zone of PHP.
     * @param ClockInterface|null $clock Clock whose time runs, or `null` for
     * the clock of the system.
     */
    public static function travelTo(DateTimeInterface|string $moment, ?ClockInterface $clock = null): self
    {
        $clock ??= new SystemClock();
        $moment = (new DateParser())->ensure($moment);

        return new self(
            $clock,
            (Microseconds::of($moment) - Microseconds::of($clock->now())) / 1_000_000,
            $moment->getTimezone()
        );
    }

    /**
     * {@inheritDoc}
     */
    public function now(): DateTimeImmutable
    {
        $now = $this->clock->now();

        return Microseconds::toMoment(Microseconds::of($now) + $this->offset, $this->zone ?? $now->getTimezone());
    }
}
