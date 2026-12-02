<?php

declare(strict_types=1);

/**
 * Derafu: Date - Months, periods, working days, date parsing and translatable date messages.
 *
 * Copyright (c) 2026 Esteban De La Fuente Rubio / Derafu <https://www.derafu.dev>
 * Licensed under the MIT License.
 * See LICENSE file for more details.
 */

namespace Derafu\Date\Contract;

use DateTimeImmutable;
use Derafu\Date\Exception\InvalidDateException;
use Derafu\Date\Exception\SkippedDateException;
use Derafu\Date\Service\DateContext;

/**
 * A notation that says a moment, and that reads it from a text.
 */
interface NotationParserInterface extends NotationInterface
{
    /**
     * Reads a text written in the notation, at the start of the day when it has
     * no time.
     *
     * The text must be written in the notation and the zone must have it: a
     * time that the zone skips when the clocks go forward is refused, instead of
     * being moved to the hour after it. A time that happens twice, when the
     * clocks go back, is read as its first occurrence. A text without a zone is
     * read in the zone of the context, and one that says its own (`Z`, an
     * offset) keeps it.
     *
     * The start of a day is its first instant: when the zone has no midnight on
     * that day, it is the first hour that the day has.
     *
     * @throws SkippedDateException If the zone skips the date.
     * @throws InvalidDateException If the text is not written in the notation.
     */
    public function parse(string $text, DateContext $context): DateTimeImmutable;
}
