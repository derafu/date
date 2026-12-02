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
 * The dates that are written in ISO 8601 and that are absolute: they say the
 * whole day, and they do not depend on the clock.
 *
 * The values of the fields of a form are not defined here but by the HTML
 * standard (see `HtmlDateNotation` and the other `Html*Notation`), and the dates
 * that a database gives are not defined here either (see `SqlNotation`).
 */
final class Iso8601Notation extends AbstractMomentNotation implements NotationFormatterInterface
{
    /**
     * The texts that are an absolute date in ISO 8601, in the extended format:
     * `YYYY-MM-DD`, with a time (`THH:MM`, `THH:MM:SS` or `THH:MM:SS.fraction`,
     * the fraction with a point or a comma) and, when it has a time, with `Z` or
     * an offset (`+03:00` or `+03`).
     *
     * The letters `T` and `Z` are the capital ones, the offset has the colon of
     * the extended format, and nothing else (a space, for example) goes between
     * the parts.
     */
    private const string ISO_8601 = '/^(?<year>\d{4})-(?<month>\d{2})-(?<day>\d{2})'
        . '(?:T(?<hour>\d{2}):(?<minute>\d{2})(?::(?<second>\d{2})(?:[.,]\d+)?)?'
        . '(?:Z|(?<sign>[+-])(?<offsetHour>\d{2})(?::(?<offsetMinute>\d{2}))?)?)?$/D';

    /**
     * Reads an absolute date in ISO 8601, at the start of the day when it has
     * no time.
     *
     * It is strict in what `DateParser::parse()` is lenient: the text must be an
     * absolute date (a relative text, another format or a day that the month
     * does not have is refused) and the zone must have it. The fraction is kept
     * up to the microsecond.
     *
     * {@inheritDoc}
     */
    public function parse(string $text, DateContext $context): DateTimeImmutable
    {
        if (!$this->isWellFormed($text)) {
            throw $this->invalid($text);
        }

        // ISO 8601 writes the decimal sign of the fraction as a point or as a
        // comma, they are the same, and PHP reads only the point. The comma can
        // only be in the fraction: the text was accepted.
        $readable = str_replace(',', '.', $text);

        // PHP reads what is accepted without moving the day, so what can differ
        // from what was written is a time that the zone skips.
        $date = new DateTimeImmutable($readable, $context->getZone());

        /** @var array{year: int|false, month: int|false, day: int|false, hour: int|false, minute: int|false, second: int|false} $written */
        $written = date_parse($readable);

        return $this->settle($text, $date, $written);
    }

    /**
     * Writes a date as `YYYY-MM-DDTHH:MM:SS`, with the fraction of the second
     * when it has one (up to the microsecond, without the zeros at the end) and
     * its offset: `Z` when it is zero, `+03:00` or `-04:30` otherwise.
     *
     * The year must be from 0000 to 9999 and the offset must be of whole
     * minutes: ISO 8601 has no other.
     *
     * {@inheritDoc}
     */
    public function format(DateTimeInterface $date): string
    {
        $this->requireYear($date, 0, 9999);
        $this->requireWholeMinutes($date);

        return $date->format('Y-m-d\TH:i:s')
            . $this->fraction($date)
            . ($date->getOffset() === 0 ? 'Z' : $date->format('P'))
        ;
    }

    /**
     * The date, the time and the offset must exist: February 30, the hour 24
     * (and the second 60) and an offset of 24 hours are not accepted. The year
     * can be `0000`, which in the Gregorian calendar of ISO 8601 is a leap year.
     * A relative text (`tomorrow`, `+1 day`), a date in another format
     * (`01/02/2024`) and a text with something else before or after it (even a
     * line break) are not accepted either, because what they say depends on the
     * clock or on how they are read.
     *
     * The accepted forms are `YYYY-MM-DD`, `YYYY-MM-DDTHH:MM`,
     * `YYYY-MM-DDTHH:MM:SS` and `YYYY-MM-DDTHH:MM:SS.fraction` (with any number
     * of digits), each one with `Z` or an offset at the end if it has a time.
     * The offset is positive or zero with `+` (`+00:00`, not `-00:00`): the
     * sign `-` is for the zones that are behind UTC. The basic format
     * (`20250309T103000`), the fractions of an hour or a minute, the ordinal and
     * week dates, the intervals and the durations are not read here.
     */
    protected function isWellFormed(string $text): bool
    {
        if (preg_match(self::ISO_8601, $text, $parts, PREG_UNMATCHED_AS_NULL) !== 1) {
            return false;
        }

        // The year 0000 is leap, as the year 4: checkdate() does not read it.
        $year = (int) $parts['year'];

        // The parts that the text does not have are `null`, and they are zero.
        return checkdate((int) $parts['month'], (int) $parts['day'], $year === 0 ? 4 : $year)
            && (int) $parts['hour'] < 24
            && (int) $parts['minute'] < 60
            && (int) $parts['second'] < 60
            && (int) $parts['offsetHour'] < 24
            && (int) $parts['offsetMinute'] < 60
            && !($parts['sign'] === '-' && (int) $parts['offsetHour'] === 0 && (int) $parts['offsetMinute'] === 0)
        ;
    }

    /**
     * {@inheritDoc}
     */
    protected function name(): string
    {
        return 'ISO 8601';
    }
}
