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
use DateTimeInterface;
use Derafu\Date\Exception\InvalidDateException;
use Derafu\Date\Exception\SkippedDateException;

/**
 * Reads dates from texts, in a time zone.
 *
 * A text that does not say its own zone (`2025-03-09`) is read in the zone of
 * the parser. A text that says it (`2025-03-09T10:00:00Z`, `+09:00`) keeps it.
 */
interface DateParserInterface
{
    /**
     * Reads a date written in any of the formats that PHP understands.
     *
     * It is as lenient as `DateTimeImmutable` is: a day that the month does not
     * have is moved to the following month (`2025-02-31` is March 3) and a time
     * that the zone skips is moved forward. Use `parseStrict()` to refuse them.
     *
     * It accepts the texts that do not say the whole day (`tomorrow`,
     * `next monday`, `+1 week`, `June 5`, `10:00`) and reads them against the
     * current moment of the clock, in the zone of the parser. A text of that kind
     * cannot say a time zone of its own.
     *
     * @throws InvalidDateException If the text is empty, it is not a date, or it
     * does not say the whole day and it says a time zone.
     */
    public function parse(string $date): DateTimeImmutable;

    /**
     * Reads a date written in a format, at the start of the day when the
     * format has no time.
     *
     * The date must exist, have every field of the format, and exist in the
     * zone: a time that the zone skips when the clocks go forward is refused. As
     * PHP reads them, the fields can have fewer digits than the format writes:
     * `2025-1-5` is read as `2025-01-05`, and a year written `24` is the year
     * 24. A time that happens twice when the clocks go back is read as its
     * first occurrence.
     *
     * The start of a day is its first instant: when the zone has no midnight on
     * that day, it is the first hour that the day has.
     *
     * @param string $date The date.
     * @param string $format Format of the date, as `DateTimeImmutable::createFromFormat()`
     * reads it.
     * @throws SkippedDateException If the date exists and has the fields of the
     * format, but the zone skips it.
     * @throws InvalidDateException If the date does not exist or it does not
     * have the fields of the format.
     */
    public function parseStrict(string $date, string $format = 'Y-m-d'): DateTimeImmutable;

    /**
     * Reads an absolute date in ISO 8601, the texts that
     * `DateNotation::isIso8601()` accepts, at the start of the day when it has
     * no time.
     *
     * It is strict in what `parse()` is lenient: the text must be an absolute
     * date (a relative text, another format or a day that the month does not
     * have is refused) and the zone must have it: a time that the zone skips when
     * the clocks go forward is refused, instead of being moved to the hour after
     * it. A time that happens twice is read as its first occurrence. A text
     * without a zone is read in the zone of the parser, and one with `Z` or an
     * offset keeps it.
     *
     * @throws SkippedDateException If the zone skips the date.
     * @throws InvalidDateException If the text is not an absolute date in ISO
     * 8601.
     */
    public function parseIso8601(string $date): DateTimeImmutable;

    /**
     * Gives a date from a date or a text. A date keeps its own zone.
     *
     * @throws InvalidDateException If the text is not a date.
     */
    public function ensure(DateTimeInterface|string $date): DateTimeImmutable;

    /**
     * Tells if a text is a date that exists in the zone and that has the fields
     * of a format, with the digits that `parseStrict()` accepts.
     */
    public function isValid(string $date, string $format = 'Y-m-d'): bool;

    /**
     * Gives the date of the serial number that a spreadsheet gives to it, at
     * the start of the day.
     *
     * Spreadsheets number the days since 1900 (1 is January 1, 1900) and count
     * a day that never existed: February 29, 1900, which is the number 60. That
     * number gives February 28.
     *
     * @param int $serial Serial number of the date.
     */
    public function fromSpreadsheetSerial(int $serial): DateTimeImmutable;
}
