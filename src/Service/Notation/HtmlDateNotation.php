<?php

declare(strict_types=1);

/**
 * Derafu: Date - Months, periods, working days, date parsing and translatable date messages.
 *
 * Copyright (c) 2026 Esteban De La Fuente Rubio / Derafu <https://www.derafu.dev>
 * Licensed under the MIT License.
 * See LICENSE file for more details.
 */

namespace Derafu\Date\Service\Notation;

use DateTimeImmutable;
use DateTimeInterface;
use Derafu\Date\Contract\NotationFormatterInterface;
use Derafu\Date\Service\DateContext;

/**
 * The value of `<input type="date">`: `YYYY-MM-DD`. The day must exist in the
 * month of the year (February 29 only in the leap years).
 */
final class HtmlDateNotation extends AbstractMomentNotation implements NotationFormatterInterface
{
    use HtmlGrammar;

    /**
     * Reads a date at the start of its day in the zone of the context: its first
     * instant, which is the first hour of the day when the zone has no midnight.
     *
     * A year that PHP cannot represent (one that does not fit in its integers)
     * is refused, though the standard accepts it.
     *
     * {@inheritDoc}
     */
    public function parse(string $text, DateContext $context): DateTimeImmutable
    {
        if (!$this->isWellFormed($text)) {
            throw $this->invalid($text);
        }

        // PHP reads the zeros before the year, and the digits of the year are what it must keep.
        $year = $this->readableYear((string) strstr($text, '-', true));
        $date = DateTimeImmutable::createFromFormat('!X-m-d', $text, $context->getZone());

        // A year that does not fit in a PHP integer is read as another year.
        if ($date === false || $date->format('Y') !== $year) {
            throw $this->invalid($text);
        }

        $written = date_parse_from_format('X-m-d', $text);

        return $this->settle($text, $date, $written);
    }

    /**
     * Writes the day of a date, in its own zone: `YYYY-MM-DD`, with the year of
     * four or more digits. The year must be 1 or later: the standard has no
     * year zero or before it.
     *
     * {@inheritDoc}
     */
    public function format(DateTimeInterface $date): string
    {
        $this->requireYear($date, 1, PHP_INT_MAX);

        return $date->format('Y-m-d');
    }

    /**
     * {@inheritDoc}
     */
    protected function isWellFormed(string $text): bool
    {
        if (preg_match('/^(\d{4,})-(\d{2})-(\d{2})$/D', $text, $parts) !== 1) {
            return false;
        }

        return $this->isDay($parts[1], (int) $parts[2], (int) $parts[3]);
    }

    /**
     * {@inheritDoc}
     */
    protected function name(): string
    {
        return 'HTML date';
    }
}
