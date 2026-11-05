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
use Derafu\Date\Support\DateParser;
use Psr\Clock\ClockInterface;

/**
 * Clock that always gives the same moment, for tests and for calculations that
 * must be made as of a date.
 */
final class FixedClock implements ClockInterface
{
    private DateTimeImmutable $now;

    /**
     * @param DateTimeInterface|string $now The moment that the clock gives.
     */
    public function __construct(DateTimeInterface|string $now)
    {
        $this->now = DateParser::ensure($now);
    }

    /**
     * {@inheritDoc}
     */
    public function now(): DateTimeImmutable
    {
        return $this->now;
    }
}
