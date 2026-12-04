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
use Derafu\Date\ValueObject\Day;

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
     * that the zone skips is moved forward. The notations (`Iso8601Notation`,
     * `FormatNotation` and the others) refuse them.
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
     * Gives a date from a date or a text. A date keeps its own zone.
     *
     * @throws InvalidDateException If the text is not a date.
     */
    public function ensure(DateTimeInterface|string $date): DateTimeImmutable;

    /**
     * Gives the day of the serial number that a spreadsheet gives to it.
     *
     * Spreadsheets number the days since 1900 (1 is January 1, 1900) and count
     * a day that never existed: February 29, 1900, which is the number 60. That
     * number gives February 28.
     *
     * @param int $serial Serial number of the day.
     * @throws InvalidDateException If the day is out of the years 1 to 9999.
     */
    public function fromSpreadsheetSerial(int $serial): Day;
}
