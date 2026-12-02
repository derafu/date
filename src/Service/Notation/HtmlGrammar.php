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

/**
 * The dates and times as the HTML standard writes them, in the value of the
 * fields `<input type="date">`, `month`, `week`, `time` and `datetime-local`
 * (section "Dates and times" of the standard: the "valid ... string" of each
 * one).
 *
 * The text of these fields has no time zone: it says a date or a time of the
 * clock of the wall. Whether that time exists in a zone depends on the zone
 * where the text is read, and the notations that read are the ones that decide
 * it. The year has four or more digits and is not zero, whatever the length is.
 */
trait HtmlGrammar
{
    /**
     * A year is a number of four or more digits that is not zero.
     */
    private function isYear(string $digits): bool
    {
        return trim($digits, '0') !== '';
    }

    private function isMonthNumber(int $month): bool
    {
        return $month >= 1 && $month <= 12;
    }

    /**
     * Tells if a day exists in a month of a year.
     */
    private function isDay(string $year, int $month, int $day): bool
    {
        if (!$this->isYear($year) || !$this->isMonthNumber($month) || $day < 1) {
            return false;
        }

        $days = [31, $this->isLeap($year) ? 29 : 28, 31, 30, 31, 30, 31, 31, 30, 31, 30, 31];

        return $day <= $days[$month - 1];
    }

    /**
     * Tells if a year is a leap year of the Gregorian calendar.
     *
     * The calendar repeats every 400 years, and 10000 is a multiple of 400:
     * the last four digits are enough, whatever the length of the year is.
     */
    private function isLeap(string $year): bool
    {
        $last = (int) substr($year, -4);

        return $last % 4 === 0 && ($last % 100 !== 0 || $last % 400 === 0);
    }

    /**
     * The weeks of a week-year: 53 if it has a Thursday as the first day of the
     * year, or a Wednesday if it is a leap year, and 52 if not.
     *
     * The weekday of January 1 also repeats every 400 years (146097 days are
     * 20871 weeks), so the year modulo 400 is enough, whatever the length of the
     * year is. It is the weekday of January 1 of the Gregorian calendar, from 0
     * (Sunday) to 6.
     */
    private function weeksOf(string $year): int
    {
        $previous = (int) substr($year, -4) % 400 + 399;
        $first = (1 + 5 * ($previous % 4) + 4 * ($previous % 100) + 6 * ($previous % 400)) % 7;

        return $first === 4 || ($first === 3 && $this->isLeap($year)) ? 53 : 52;
    }

    /**
     * Gives the year of a text with the four digits that PHP reads: without the
     * zeros that are before the fourth digit, as the standard reads it.
     */
    private function readableYear(string $digits): string
    {
        return str_pad(ltrim($digits, '0'), 4, '0', STR_PAD_LEFT);
    }
}
