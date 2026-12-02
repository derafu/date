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
use DateTimeZone;
use Derafu\Date\Contract\NotationFormatterInterface;
use Derafu\Date\Exception\InvalidDateException;
use Derafu\Date\Service\DateContext;

/**
 * The dates that are written as a format of PHP says (`Y-m-d`, `d/m/Y H:i`,
 * as `DateTimeImmutable::createFromFormat()` reads it and `DateTimeInterface::format()`
 * writes it).
 */
final class FormatNotation extends AbstractMomentNotation implements NotationFormatterInterface
{
    /**
     * @param string $format Format of the dates.
     */
    public function __construct(private readonly string $format = 'Y-m-d')
    {
    }

    /**
     * Reads a date written in the format, at the start of the day when the
     * format has no time.
     *
     * The date must exist, have every field of the format, and exist in the
     * zone, and an offset that the text says is less than 24 hours. As PHP reads them, the fields can have fewer digits than the format
     * writes: `2025-1-5` is read as `2025-01-05`, and a year written `24` is the
     * year 24.
     *
     * {@inheritDoc}
     */
    public function parse(string $text, DateContext $context): DateTimeImmutable
    {
        // PHP refuses a text with a null byte with an error, and it is not a date.
        $date = str_contains($text, "\0") || str_contains($this->format, "\0")
            ? false
            : DateTimeImmutable::createFromFormat('!' . $this->format, $text, $context->getZone());
        if ($date === false || DateTimeImmutable::getLastErrors() !== false) {
            throw $this->invalid($text);
        }

        // PHP reads an offset of any number of hours (`+25:00`, `+99:99`): no zone
        // has one of a day or more, so it is not an offset that exists.
        if (abs($date->getOffset()) >= 86400) {
            throw $this->invalid($text);
        }

        $written = date_parse_from_format($this->format, $text);

        return $this->settle($text, $date, $written);
    }

    /**
     * Writes a date in the format.
     *
     * {@inheritDoc}
     */
    public function format(DateTimeInterface $date): string
    {
        return $date->format($this->format);
    }

    /**
     * The date must exist and have the fields of the format.
     */
    protected function isWellFormed(string $text): bool
    {
        // Without a zone, the zone that has no changes of time: it only reads the
        // text and the calendar.
        try {
            $this->parse($text, new DateContext(new DateTimeZone('UTC')));
        } catch (InvalidDateException) {
            return false;
        }

        return true;
    }

    /**
     * {@inheritDoc}
     */
    protected function name(): string
    {
        return $this->format;
    }
}
