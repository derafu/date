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
use DateTimeZone;
use Psr\Clock\ClockInterface;

/**
 * The time zone and the clock that the services of the package work with.
 *
 * A date has a time zone, and what the services read from a text without one
 * (`2025-03-09`), the first instant of a day and the current moment depend on
 * it. The context says it once, and the parser, the calculator and the
 * formatter take it in their constructors instead of receiving it in every
 * method.
 *
 * It does not change: another zone or another clock is another context.
 */
final readonly class DateContext
{
    /**
     * Time zone of the context.
     */
    private DateTimeZone $zone;

    /**
     * Gives the current moment.
     */
    private ClockInterface $clock;

    /**
     * @param DateTimeZone|null $zone Time zone. Without it, the zone of the
     * moment that the clock gives, which for the clock of the system is the
     * default zone of PHP. It is read once, here.
     * @param ClockInterface|null $clock Gives the current moment. Without it,
     * the clock of the system.
     */
    public function __construct(?DateTimeZone $zone = null, ?ClockInterface $clock = null)
    {
        $this->clock = $clock ?? new SystemClock();
        $this->zone = $zone ?? $this->clock->now()->getTimezone();
    }

    /**
     * Gives the time zone of the context.
     */
    public function getZone(): DateTimeZone
    {
        return $this->zone;
    }

    /**
     * Gives the current moment, in the time zone of the context.
     */
    public function now(): DateTimeImmutable
    {
        return $this->clock->now()->setTimezone($this->zone);
    }
}
