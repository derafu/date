<?php

declare(strict_types=1);

/**
 * Derafu: Date - Months, periods, working days, date parsing and translatable date messages.
 *
 * Copyright (c) 2026 Esteban De La Fuente Rubio / Derafu <https://www.derafu.dev>
 * Licensed under the MIT License.
 * See LICENSE file for more details.
 */

namespace Derafu\Date\Support;

use DateTimeImmutable;
use DateTimeInterface;
use Derafu\Date\Exception\InvalidDateException;
use Exception;

/**
 * Reads and validates dates, and the periods written as numbers.
 *
 * A period written as a number is a year (`2025`) or a year and a month
 * (`202511`).
 */
final class DateParser
{
    /**
     * Lowest year of the periods that are valid by default.
     */
    private const int YEAR_MIN = 2000;

    /**
     * Highest year of the periods that are valid by default.
     */
    private const int YEAR_MAX = 2100;

    /**
     * Reads a date written in any of the formats that PHP understands.
     *
     * It is as lenient as `DateTimeImmutable` is: it accepts relative texts
     * (`tomorrow`) and a day that the month does not have is moved to the
     * following month (`2025-02-31` is March 3). Use `parseStrict()` to refuse
     * them.
     *
     * @throws InvalidDateException If the text is not a date.
     */
    public static function parse(string $date): DateTimeImmutable
    {
        try {
            return new DateTimeImmutable($date);
        } catch (Exception $e) {
            throw new InvalidDateException([
                'Invalid date string: {date}. {detail}',
                'date' => $date,
                'detail' => $e->getMessage(),
            ]);
        }
    }

    /**
     * Reads a date written in a format, at the start of the day.
     *
     * The date must exist and have every field of the format. As PHP reads
     * them, the fields can have fewer digits than the format writes: `2025-1-5`
     * is read as `2025-01-05`, and a year written `24` is the year 24. Write
     * the date with `format()` to get its canonical form, or use `reformat()` to
     * refuse what is not written with all its digits.
     *
     * @param string $date The date.
     * @param string $format Format of the date, as `DateTimeImmutable::createFromFormat()`
     * reads it.
     * @throws InvalidDateException If the date does not exist or it does not
     * have the fields of the format.
     */
    public static function parseStrict(string $date, string $format = 'Y-m-d'): DateTimeImmutable
    {
        $result = self::tryParseStrict($date, $format);
        if ($result === null) {
            throw new InvalidDateException([
                'The date {date} is not valid in the format {format}.',
                'date' => $date,
                'format' => $format,
            ]);
        }

        return $result;
    }

    /**
     * Gives a date from a date or a text.
     *
     * @throws InvalidDateException If the text is not a date.
     */
    public static function ensure(DateTimeInterface|string $date): DateTimeImmutable
    {
        return $date instanceof DateTimeInterface
            ? DateTimeImmutable::createFromInterface($date)
            : self::parse($date)
        ;
    }

    /**
     * Tells if a text is a date that exists and that has the fields of a
     * format, with the digits that `parseStrict()` accepts.
     */
    public static function isValid(string $date, string $format = 'Y-m-d'): bool
    {
        return self::tryParseStrict($date, $format) !== null;
    }

    /**
     * Writes a date that is in `Y-m-d` format in another format.
     *
     * @param string $date The date, exactly as `Y-m-d` (`2025-03-09`).
     * @param string $format Format of the result.
     * @return string|null The date in the format, or `null` if it is not a date
     * that exists in `Y-m-d` format.
     */
    public static function reformat(string $date, string $format = 'd/m/Y'): ?string
    {
        $parsed = self::tryParseStrict($date, 'Y-m-d');
        if ($parsed === null || $parsed->format('Y-m-d') !== $date) {
            return null;
        }

        return $parsed->format($format);
    }

    /**
     * Gives the date of the serial number that a spreadsheet gives to it.
     *
     * Spreadsheets number the days since 1900 (1 is January 1, 1900) and count
     * a day that never existed: February 29, 1900, which is the number 60. That
     * number gives February 28.
     *
     * @param int $serial Serial number of the date.
     */
    public static function fromSpreadsheetSerial(int $serial): DateTimeImmutable
    {
        // The days before the day that does not exist: 1 is January 1, 1900.
        if ($serial < 60) {
            return self::midnight(1899, 12, 31)->modify(sprintf('%+d days', $serial));
        }

        // The day that does not exist, February 29, 1900, is February 28.
        if ($serial === 60) {
            return self::midnight(1900, 2, 28);
        }

        // From March 1, 1900 the number includes the day that does not exist.
        return self::midnight(1899, 12, 30)->modify(sprintf('%+d days', $serial));
    }

    /**
     * Tells if a number is a valid period: a year or a year and a month.
     *
     * @param int $period The period (`2025` or `202511`).
     * @param int $yearFrom Lowest year that is valid.
     * @param int $yearTo Highest year that is valid.
     * @param int|null $length Digits that the period must have (4 or 6), or
     * `null` for any of them.
     */
    public static function isValidPeriod(
        int $period,
        int $yearFrom = self::YEAR_MIN,
        int $yearTo = self::YEAR_MAX,
        ?int $length = null
    ): bool {
        $text = (string) $period;
        $digits = strlen($text);
        if ($length !== null && $length !== $digits) {
            return false;
        }

        if ($digits === 4) {
            return $period >= $yearFrom && $period <= $yearTo;
        }

        if ($digits === 6) {
            $year = (int) substr($text, 0, 4);
            $month = (int) substr($text, 4, 2);

            return $year >= $yearFrom
                && $year <= $yearTo
                && $month >= 1
                && $month <= 12
            ;
        }

        return false;
    }

    /**
     * Tells if a number is a valid year (`2025`).
     */
    public static function isValidYearPeriod(
        int $period,
        int $yearFrom = self::YEAR_MIN,
        int $yearTo = self::YEAR_MAX
    ): bool {
        return self::isValidPeriod($period, $yearFrom, $yearTo, 4);
    }

    /**
     * Tells if a number is a valid year and month (`202511`).
     */
    public static function isValidMonthPeriod(
        int $period,
        int $yearFrom = self::YEAR_MIN,
        int $yearTo = self::YEAR_MAX
    ): bool {
        return self::isValidPeriod($period, $yearFrom, $yearTo, 6);
    }

    /**
     * Reads a date in a format, or gives `null` if it does not exist or it is
     * not written in the format.
     */
    private static function tryParseStrict(string $date, string $format): ?DateTimeImmutable
    {
        $result = DateTimeImmutable::createFromFormat('!' . $format, $date);

        return $result !== false && DateTimeImmutable::getLastErrors() === false
            ? $result
            : null
        ;
    }

    /**
     * Gives the start of a day.
     */
    private static function midnight(int $year, int $month, int $day): DateTimeImmutable
    {
        return (new DateTimeImmutable('today'))->setDate($year, $month, $day)->setTime(0, 0);
    }
}
