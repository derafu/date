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
use Derafu\Date\Support\Microseconds;
use Psr\Clock\ClockInterface;

/**
 * Clock whose time passes at another pace than the one of another clock, from
 * the moment when it is created.
 *
 * It is for seeing in minutes what takes hours or days (reminders, expirations,
 * the processes of each day) and for checking what happens when the time goes
 * back. It only changes the moments that are read from it: a wait (`sleep()`)
 * still takes its real time.
 */
final class ScaleClock implements ClockInterface
{
    /**
     * Moment of the other clock when this one was created, where its time
     * starts.
     */
    private readonly DateTimeImmutable $start;

    /**
     * @param ClockInterface $clock Clock whose time is scaled.
     * @param int $scale Times that the time of this clock passes for each one
     * of the other clock: more than 1 faster, 1 at the same pace, 0 stopped at
     * the start and less than 0 backwards.
     */
    public function __construct(
        private readonly ClockInterface $clock,
        private readonly int $scale
    ) {
        $this->start = $clock->now();
    }

    /**
     * {@inheritDoc}
     */
    public function now(): DateTimeImmutable
    {
        $now = $this->clock->now();
        $start = Microseconds::of($this->start);

        return Microseconds::toMoment($start + (Microseconds::of($now) - $start) * $this->scale, $now->getTimezone());
    }
}
