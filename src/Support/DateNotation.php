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
use DateTimeZone;

/**
 * Dates written in their canonical notations: the text `Y-m-d`, and the
 * periods written as numbers (a year, `2025`, or a year and a month,
 * `202511`).
 *
 * It does not depend on a time zone or on the current moment: it only reads
 * the characters and the numbers.
 */
final class DateNotation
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
     * The texts that are an absolute date in ISO 8601: `YYYY-MM-DD`, with a time
     * (`THH:MM`, `THH:MM:SS` or `THH:MM:SS.fraction`, with a space instead of
     * the `T` if wanted) and with `Z` or an offset (`+03:00`, `+0300`, `+03`).
     */
    private const string ISO_8601 = '/^(\d{4})-(\d{2})-(\d{2})'
        . '(?:[T ](\d{2}):(\d{2})(?::(\d{2})(?:\.\d{1,9})?)?'
        . '(?:Z|[+-](\d{2})(?::?(\d{2}))?)?)?$/Di';

    /**
     * Tells if a text is an absolute date in ISO 8601.
     *
     * The date, the time and the offset must exist: February 30, the hour 24
     * (and the second 60) and an offset of 25 hours are not accepted. A relative
     * text (`tomorrow`, `+1 day`), a date in another format (`01/02/2024`) and a
     * text with something else before or after it (even a line break) are not
     * accepted either, because what they say depends on the clock or on how
     * they are read. What it accepts is read as it is written by
     * `DateTimeImmutable`, and by `DateParser::parse()`.
     *
     * The accepted forms are `YYYY-MM-DD`, `YYYY-MM-DDTHH:MM`,
     * `YYYY-MM-DDTHH:MM:SS` and `YYYY-MM-DDTHH:MM:SS.fraction` (up to nine
     * digits), each one with `Z` or an offset at the end if wanted.
     */
    public static function isIso8601(string $text): bool
    {
        if (preg_match(self::ISO_8601, $text, $parts) !== 1) {
            return false;
        }

        return checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1])
            && (int) ($parts[4] ?? 0) < 24
            && (int) ($parts[5] ?? 0) < 60
            && (int) ($parts[6] ?? 0) < 60
            && (int) ($parts[7] ?? 0) < 24
            && (int) ($parts[8] ?? 0) < 60
        ;
    }

    /**
     * Tells if a text is a week of the year in ISO 8601: `YYYY-Www`. The week
     * must exist: the week 53 only exists in the years that have it.
     */
    public static function isIso8601Week(string $text): bool
    {
        if (preg_match('/^(?!0000)(\d{4})-W(\d{2})$/D', $text, $parts) !== 1) {
            return false;
        }

        $year = (int) $parts[1];
        $week = (int) $parts[2];

        // The week 53 exists only if its Thursday is still in the same year.
        $last = (new DateTimeImmutable('2000-01-01', new DateTimeZone('UTC')))->setISODate($year, 53);
        $weeks = (int) $last->format('o') === $year ? 53 : 52;

        return $week >= 1 && $week <= $weeks;
    }

    /**
     * Tells if a text is a time of the day in ISO 8601: `HH:MM` or `HH:MM:SS`.
     */
    public static function isIso8601Time(string $text): bool
    {
        return preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d(?::[0-5]\d)?$/D', $text) === 1;
    }

    /**
     * Tells if a text is a date with a time and without a time zone in ISO 8601:
     * `YYYY-MM-DDTHH:MM` or `YYYY-MM-DDTHH:MM:SS`. The date must exist.
     */
    public static function isIso8601LocalDateTime(string $text): bool
    {
        $pattern = '/^(\d{4})-(\d{2})-(\d{2})T(?:[01]\d|2[0-3]):[0-5]\d(?::[0-5]\d)?$/D';

        return preg_match($pattern, $text, $parts) === 1
            && checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1])
        ;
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
        // PHP refuses a text with a null byte with an error, and it is not a date.
        if (str_contains($date, "\0")) {
            return null;
        }

        // A day that the month does not have is moved to the next month, so
        // writing it again does not give the same text.
        $parsed = DateTimeImmutable::createFromFormat('!Y-m-d', $date, new DateTimeZone('UTC'));
        if ($parsed === false || $parsed->format('Y-m-d') !== $date) {
            return null;
        }

        return $parsed->format($format);
    }

    /**
     * Tells if a number is a year or a year and a month, within some years.
     *
     * @param int $period The period, written as `AAAA` or `AAAAMM`.
     * @param int $yearFrom Lowest year.
     * @param int $yearTo Highest year.
     * @param int|null $length Digits that the period must have (4 or 6), or
     * `null` for either.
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
     * Tells if a number is a year (`AAAA`), within some years.
     */
    public static function isValidYearPeriod(
        int $period,
        int $yearFrom = self::YEAR_MIN,
        int $yearTo = self::YEAR_MAX
    ): bool {
        return self::isValidPeriod($period, $yearFrom, $yearTo, 4);
    }

    /**
     * Tells if a number is a year and a month (`AAAAMM`), within some years.
     */
    public static function isValidMonthPeriod(
        int $period,
        int $yearFrom = self::YEAR_MIN,
        int $yearTo = self::YEAR_MAX
    ): bool {
        return self::isValidPeriod($period, $yearFrom, $yearTo, 6);
    }
}
