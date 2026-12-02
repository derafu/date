<?php

declare(strict_types=1);

/**
 * Derafu: Date - Months, periods, working days, date parsing and translatable date messages.
 *
 * Copyright (c) 2026 Esteban De La Fuente Rubio / Derafu <https://www.derafu.dev>
 * Licensed under the MIT License.
 * See LICENSE file for more details.
 */

namespace Derafu\TestsDate\Service\Notation;

use DateTimeImmutable;
use DateTimeZone;
use Derafu\Date\Service\DateContext;
use Derafu\Date\Service\Notation\AbstractMomentNotation;
use Derafu\Date\Service\Notation\AbstractNotation;
use Derafu\Date\Service\Notation\HtmlDateNotation;
use Derafu\Date\Service\Notation\HtmlDateTimeLocalNotation;
use Derafu\Date\Service\Notation\HtmlGrammar;
use Derafu\Date\Service\Notation\HtmlMonthNotation;
use Derafu\Date\Service\Notation\HtmlTimeNotation;
use Derafu\Date\Service\Notation\HtmlWeekNotation;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\CoversTrait;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * `HtmlNotation` against the HTML standard, section "Dates and times" (the
 * "valid ... string" of the month, the date, the week, the time and the local
 * date and time).
 *
 * The reference of this test reads each text one character at a time, as the
 * rules of the standard are written ("collect a sequence of ASCII digits", "the
 * character at position is a hyphen-minus", ...), and it shares nothing with the
 * regular expressions of the class. Both are compared over every value of the
 * fields of each notation, over every character in every position, and over
 * seeded random texts.
 */
#[CoversClass(HtmlMonthNotation::class)]
#[CoversClass(HtmlDateNotation::class)]
#[CoversClass(HtmlWeekNotation::class)]
#[CoversClass(HtmlTimeNotation::class)]
#[CoversClass(HtmlDateTimeLocalNotation::class)]
#[CoversTrait(HtmlGrammar::class)]
#[CoversClass(AbstractNotation::class)]
#[CoversClass(AbstractMomentNotation::class)]
#[UsesClass(DateContext::class)]
class HtmlNotationStandardTest extends TestCase
{
    // =========================================================================
    // The reference: the rules of the standard, one character at a time.
    // =========================================================================

    private static function isAsciiDigit(string $char): bool
    {
        return $char !== '' && ord($char) >= 0x30 && ord($char) <= 0x39;
    }

    /**
     * "Collect a sequence of code points that are ASCII digits from input given
     * position".
     *
     * @return array{string, int} The digits and the position after them.
     */
    private static function collectDigits(string $input, int $position): array
    {
        $digits = '';
        $length = strlen($input);
        while ($position < $length && self::isAsciiDigit($input[$position])) {
            $digits .= $input[$position];
            $position++;
        }

        return [$digits, $position];
    }

    /**
     * The remainder of a number written in decimal digits, one digit at a time
     * (a year can have more digits than an integer holds).
     */
    private static function remainder(string $digits, int $divisor): int
    {
        $remainder = 0;
        foreach (str_split($digits) as $digit) {
            $remainder = ($remainder * 10 + (int) $digit) % $divisor;
        }

        return $remainder;
    }

    /**
     * "A number greater than zero": at least one digit that is not zero.
     */
    private static function isGreaterThanZero(string $digits): bool
    {
        foreach (str_split($digits) as $digit) {
            if ($digit !== '0') {
                return true;
            }
        }

        return false;
    }

    /**
     * "A year year in the proleptic Gregorian calendar ... divisible by 400, or a
     * number divisible by 4 but not by 100".
     */
    private static function isLeapYear(string $year): bool
    {
        return self::remainder($year, 400) === 0
            || (self::remainder($year, 4) === 0 && self::remainder($year, 100) !== 0);
    }

    private static function daysInMonth(string $year, int $month): int
    {
        return match ($month) {
            4, 6, 9, 11 => 30,
            2 => self::isLeapYear($year) ? 29 : 28,
            default => 31,
        };
    }

    /**
     * "Maxweek: the week number of the last day of the week-year".
     *
     * The ISO calendar of PHP gives it for the years it has (1 to 9999). The
     * Gregorian calendar repeats every 400 years, and 2000 is a multiple of 400.
     */
    private static function weeksInYear(string $year): int
    {
        $number = strlen($year) <= 4 ? (int) $year : 2000 + self::remainder($year, 400);
        $date = (new DateTimeImmutable('2000-01-01', new DateTimeZone('UTC')))->setISODate($number, 53);

        return (int) $date->format('o') === $number ? 53 : 52;
    }

    /**
     * "Parse a month component": the year, a hyphen-minus and the month.
     *
     * @return array{string, int, int}|null The year, the month and the position.
     */
    private static function monthComponent(string $input, int $position): ?array
    {
        [$year, $position] = self::collectDigits($input, $position);
        if (strlen($year) < 4 || !self::isGreaterThanZero($year)) {
            return null;
        }
        if ($position >= strlen($input) || $input[$position] !== '-') {
            return null;
        }
        [$month, $position] = self::collectDigits($input, $position + 1);
        if (strlen($month) !== 2 || (int) $month < 1 || (int) $month > 12) {
            return null;
        }

        return [$year, (int) $month, $position];
    }

    private static function referenceMonth(string $input): bool
    {
        $month = self::monthComponent($input, 0);

        return $month !== null && $month[2] === strlen($input);
    }

    /**
     * "Parse a date component".
     *
     * @return int|null The position after the date.
     */
    private static function dateComponent(string $input, int $position): ?int
    {
        $month = self::monthComponent($input, $position);
        if ($month === null) {
            return null;
        }
        [$year, $monthNumber, $position] = $month;
        if ($position >= strlen($input) || $input[$position] !== '-') {
            return null;
        }
        [$day, $position] = self::collectDigits($input, $position + 1);
        if (strlen($day) !== 2 || (int) $day < 1 || (int) $day > self::daysInMonth($year, $monthNumber)) {
            return null;
        }

        return $position;
    }

    private static function referenceDate(string $input): bool
    {
        return self::dateComponent($input, 0) === strlen($input);
    }

    /**
     * "A string is a valid week string": the year, "-W" and the week.
     */
    private static function referenceWeek(string $input): bool
    {
        [$year, $position] = self::collectDigits($input, 0);
        if (strlen($year) < 4 || !self::isGreaterThanZero($year)) {
            return false;
        }
        if (substr($input, $position, 2) !== '-W') {
            return false;
        }
        [$week, $position] = self::collectDigits($input, $position + 2);

        return strlen($week) === 2
            && (int) $week >= 1
            && (int) $week <= self::weeksInYear($year)
            && $position === strlen($input)
        ;
    }

    /**
     * "A string is a valid time string": the hour, the minute and, optionally,
     * the second with, optionally, a fraction of one, two or three digits.
     *
     * @return int|null The position after the time.
     */
    private static function timeComponent(string $input, int $position): ?int
    {
        $length = strlen($input);

        [$hour, $position] = self::collectDigits($input, $position);
        if (strlen($hour) !== 2 || (int) $hour > 23) {
            return null;
        }
        if ($position >= $length || $input[$position] !== ':') {
            return null;
        }
        [$minute, $position] = self::collectDigits($input, $position + 1);
        if (strlen($minute) !== 2 || (int) $minute > 59) {
            return null;
        }
        if ($position < $length && $input[$position] === ':') {
            [$second, $position] = self::collectDigits($input, $position + 1);
            if (strlen($second) !== 2 || (int) $second > 59) {
                return null;
            }
            if ($position < $length && $input[$position] === '.') {
                [$fraction, $position] = self::collectDigits($input, $position + 1);
                if (strlen($fraction) < 1 || strlen($fraction) > 3) {
                    return null;
                }
            }
        }

        return $position;
    }

    private static function referenceTime(string $input): bool
    {
        return self::timeComponent($input, 0) === strlen($input);
    }

    /**
     * "A string is a valid local date and time string": a date, a "T" or a space
     * and a time.
     */
    private static function referenceLocalDateTime(string $input): bool
    {
        $position = self::dateComponent($input, 0);
        if ($position === null || $position >= strlen($input)) {
            return false;
        }
        if ($input[$position] !== 'T' && $input[$position] !== ' ') {
            return false;
        }

        return self::timeComponent($input, $position + 1) === strlen($input);
    }

    // =========================================================================
    // The comparison.
    // =========================================================================

    /**
     * Compares the class with the reference over some texts.
     *
     * @param iterable<string> $texts
     * @return list<string> The notations and the texts where they disagree.
     */
    private static function disagreements(iterable $texts): array
    {
        $found = [];
        foreach ($texts as $text) {
            $expected = [
                'month' => self::referenceMonth($text),
                'date' => self::referenceDate($text),
                'week' => self::referenceWeek($text),
                'time' => self::referenceTime($text),
                'local date and time' => self::referenceLocalDateTime($text),
            ];
            $actual = [
                'month' => (new HtmlMonthNotation())->isValid($text),
                'date' => (new HtmlDateNotation())->isValid($text),
                'week' => (new HtmlWeekNotation())->isValid($text),
                'time' => (new HtmlTimeNotation())->isValid($text),
                'local date and time' => (new HtmlDateTimeLocalNotation())->isValid($text),
            ];
            foreach ($expected as $notation => $valid) {
                if ($valid !== $actual[$notation]) {
                    $found[] = sprintf('%s: %s (the standard says %s)', $notation, json_encode($text), $valid ? 'valid' : 'not valid');
                    if (count($found) >= 20) {
                        return $found;
                    }
                }
            }
        }

        return $found;
    }

    /**
     * @param list<string> $found
     */
    private function assertNoDisagreements(array $found): void
    {
        $this->assertSame([], $found, "The class and the standard disagree:\n" . implode("\n", $found));
    }

    // =========================================================================
    // The reference itself says what the standard says.
    // =========================================================================

    #[Test]
    public function shouldHaveAReferenceThatSaysWhatTheStandardSays(): void
    {
        // The examples that the standard gives, and the limits of each rule.
        $this->assertTrue(self::referenceMonth('2004-12'));
        $this->assertTrue(self::referenceDate('2011-11-18'));
        $this->assertTrue(self::referenceDate('2012-02-29'));
        $this->assertFalse(self::referenceDate('2011-02-29'));
        $this->assertFalse(self::referenceDate('1900-02-29'));
        $this->assertTrue(self::referenceDate('2000-02-29'));
        $this->assertTrue(self::referenceWeek('2004-W53'));
        $this->assertFalse(self::referenceWeek('2005-W53'));
        $this->assertTrue(self::referenceTime('23:59:59.999'));
        $this->assertFalse(self::referenceTime('23:59:59.9999'));
        $this->assertTrue(self::referenceLocalDateTime('2011-11-18T14:54:39.929'));
        $this->assertTrue(self::referenceLocalDateTime('2011-11-18 14:54'));
    }

    // =========================================================================
    // Every value of the fields.
    // =========================================================================

    #[Test]
    public function shouldAgreeWithTheStandardOverEveryTimeOfTheDay(): void
    {
        $texts = function (): iterable {
            for ($hour = 0; $hour <= 99; $hour++) {
                for ($minute = 0; $minute <= 99; $minute++) {
                    $base = sprintf('%02d:%02d', $hour, $minute);
                    yield $base;
                    if ($hour <= 23 && $minute <= 59) {
                        for ($second = 0; $second <= 99; $second++) {
                            yield sprintf('%s:%02d', $base, $second);
                        }
                    }
                }
            }

            // Every length of fraction, with every digit in the first place.
            foreach (['10:30:00', '10:30:59', '00:00:00', '23:59:59', '10:30:60'] as $base) {
                for ($digits = 0; $digits <= 6; $digits++) {
                    for ($first = 0; $first <= 9; $first++) {
                        yield $base . '.' . ($digits === 0 ? '' : $first . str_repeat('7', $digits - 1));
                    }
                }
            }
        };

        $this->assertNoDisagreements(self::disagreements($texts()));
    }

    #[Test]
    public function shouldAgreeWithTheStandardOverEveryYear(): void
    {
        // What depends on the year is the last day of February and of the other months, and
        // the limits of the month and of the day: they are tried in every year.
        $endings = ['-00', '-01', '-02-28', '-02-29', '-02-30', '-04-31', '-12-31', '-13-10', '-01-00'];
        $texts = function () use ($endings): iterable {
            for ($year = 0; $year <= 9999; $year++) {
                $text = sprintf('%04d', $year);
                foreach ($endings as $ending) {
                    yield $text . $ending;
                }
                yield $text . '-02-29T10:30';
                yield $text . '-02-30 10:30';
            }
        };

        $this->assertNoDisagreements(self::disagreements($texts()));
    }

    #[Test]
    public function shouldHaveTheDaysOfTheCalendarOfPhpInEveryYearUpToTheLimitOfItsFunction(): void
    {
        // `checkdate()` has the Gregorian calendar, with the years from 1 to 32767.
        $found = [];
        for ($year = 1; $year <= 32767; $year++) {
            foreach ([[2, 28], [2, 29], [2, 30], [4, 31], [12, 31]] as [$month, $day]) {
                $text = sprintf('%04d-%02d-%02d', $year, $month, $day);
                if ((new HtmlDateNotation())->isValid($text) !== checkdate($month, $day, $year)) {
                    $found[] = $text;
                }
            }
        }

        $this->assertSame([], $found);
    }

    #[Test]
    public function shouldAgreeWithTheStandardOverEveryMonthAndDayOfTheYearsWithADifferentCalendar(): void
    {
        // The first year, the years that are leap by 4, not by 100, and by 400, and the last one.
        $texts = function (): iterable {
            foreach (['0001', '0004', '0100', '0400', '1900', '2000', '2024', '2026', '2100', '9999'] as $year) {
                for ($month = 0; $month <= 99; $month++) {
                    yield sprintf('%s-%02d', $year, $month);
                    for ($day = 0; $day <= 99; $day++) {
                        yield sprintf('%s-%02d-%02d', $year, $month, $day);
                    }
                }
            }
        };

        $this->assertNoDisagreements(self::disagreements($texts()));
    }

    #[Test]
    public function shouldAgreeWithTheStandardOverEveryDayOfEveryMonthOfTheYearsThatDifferInTheirLeapRule(): void
    {
        // The years of five or more digits, with the rules of 4, 100 and 400.
        $years = ['10000', '10001', '10004', '10100', '10400', '11900', '12000', '12100', '12400', '19999', '20000', '40000', '100000', '1000000', '99999999999999999999999', '99999999999999999999996', '99999999999999999999600'];
        $texts = function () use ($years): iterable {
            foreach ($years as $year) {
                for ($month = 0; $month <= 13; $month++) {
                    yield sprintf('%s-%02d', $year, $month);
                    for ($day = 0; $day <= 32; $day++) {
                        yield sprintf('%s-%02d-%02d', $year, $month, $day);
                        yield sprintf('%s-%02d-%02d 10:30:15.5', $year, $month, $day);
                    }
                }
            }
        };

        $this->assertNoDisagreements(self::disagreements($texts()));
    }

    #[Test]
    public function shouldAgreeWithTheStandardOverEveryWeekOfEveryYear(): void
    {
        $texts = function (): iterable {
            for ($year = 0; $year <= 9999; $year++) {
                foreach ([0, 1, 51, 52, 53, 54, 99] as $week) {
                    yield sprintf('%04d-W%02d', $year, $week);
                }
            }
            // The years of five or more digits repeat the weeks of the years of the cycle of 400 years.
            foreach (['10000', '10004', '12026', '12400', '40000', '99999999999999999999999'] as $year) {
                for ($week = 0; $week <= 99; $week++) {
                    yield sprintf('%s-W%02d', $year, $week);
                }
            }
        };

        $this->assertNoDisagreements(self::disagreements($texts()));
    }

    // =========================================================================
    // Every character in every position.
    // =========================================================================

    /**
     * @return array<string, string>
     */
    private static function validTexts(): array
    {
        return [
            'month' => '2026-09',
            'month, five digits' => '12026-09',
            'date' => '2026-09-06',
            'week' => '2026-W36',
            'week 53' => '2026-W53',
            'time' => '10:30',
            'time with seconds' => '10:30:15',
            'time with a fraction' => '10:30:15.123',
            'local date and time' => '2026-09-06T10:30',
            'local date and time with a space' => '2026-09-06 10:30',
            'local date and time with a fraction' => '2026-09-06T10:30:15.123',
        ];
    }

    #[Test]
    public function shouldAgreeWithTheStandardWithEveryByteInEveryPositionOfAValidText(): void
    {
        $texts = function (): iterable {
            foreach (self::validTexts() as $valid) {
                yield $valid;
                for ($position = 0; $position < strlen($valid); $position++) {
                    for ($byte = 0; $byte <= 255; $byte++) {
                        // The byte instead of the one of the text.
                        yield substr($valid, 0, $position) . chr($byte) . substr($valid, $position + 1);
                        // The byte added in that place.
                        yield substr($valid, 0, $position) . chr($byte) . substr($valid, $position);
                    }
                    // The character removed.
                    yield substr($valid, 0, $position) . substr($valid, $position + 1);
                }
                for ($byte = 0; $byte <= 255; $byte++) {
                    yield $valid . chr($byte);
                    yield chr($byte) . $valid;
                }
            }
        };

        $this->assertNoDisagreements(self::disagreements($texts()));
    }

    #[Test]
    public function shouldRefuseTheDigitsThatAreNotAscii(): void
    {
        // "Two ASCII digits": the digits of other scripts are not digits here.
        $others = ['٠', '١', '٢', '٣', '٤', '٥', '٦', '٧', '٨', '٩', '０', '１', '２', '３', '²', '①', '𝟐', '१', '२'];
        $found = [];
        foreach (self::validTexts() as $valid) {
            foreach (str_split($valid) as $position => $char) {
                if (!self::isAsciiDigit($char)) {
                    continue;
                }
                foreach ($others as $other) {
                    $text = substr($valid, 0, $position) . $other . substr($valid, $position + 1);
                    foreach ([new HtmlMonthNotation(), new HtmlDateNotation(), new HtmlWeekNotation(), new HtmlTimeNotation(), new HtmlDateTimeLocalNotation()] as $notation) {
                        if ($notation->isValid($text)) {
                            $found[] = $notation::class . ': ' . json_encode($text);
                        }
                    }
                }
            }
        }

        $this->assertSame([], $found);
    }

    #[Test]
    public function shouldRefuseTheTextsThatTheLanguageReadsAsNumbers(): void
    {
        // Texts that PHP reads as a number or as a date are not for that: they are not valid strings.
        $texts = ['1e3', '0x1A', ' 2026-09-06', '2026-09-06 ', "2026-09-06\n", "\n2026-09-06", "2026-09-06\0", '+2026-09-06', '-2026-09-06', '2026-09-06T', '2026-09-06T10', '10:30:', '10:30:15.', '10:30:15,5', '2026-W36-1', '2026-36', '2026W36', '2026-w36'];
        $this->assertNoDisagreements(self::disagreements($texts));
        foreach ($texts as $text) {
            $this->assertFalse((new HtmlDateNotation())->isValid($text) && (new HtmlTimeNotation())->isValid($text), $text);
        }
        $this->assertFalse((new HtmlDateNotation())->isValid("2026-09-06\n"));
        $this->assertFalse((new HtmlDateTimeLocalNotation())->isValid("2026-09-06T10:30\n"));
        $this->assertFalse((new HtmlTimeNotation())->isValid("10:30\n"));
        $this->assertFalse((new HtmlWeekNotation())->isValid("2026-W36\n"));
        $this->assertFalse((new HtmlMonthNotation())->isValid("2026-09\n"));
    }

    // =========================================================================
    // Seeded random texts.
    // =========================================================================

    #[Test]
    public function shouldAgreeWithTheStandardOverRandomTexts(): void
    {
        mt_srand(8601);

        $alphabet = ['0', '0', '1', '1', '2', '2', '3', '5', '6', '9', '-', '-', ':', ':', '.', 'T', ' ', 'W', 'Z', '+', 'a', "\n"];
        $pieces = ['2026', '12026', '0000', '2024', '1900', '-', '-', '09', '02', '29', '31', '30', 'T', ' ', 'W', 'W53', '10', '23', '24', '59', '60', ':', ':', '.', '5', '123', '1234', '-W', '53', '00', 'Z', '+03:00'];

        $texts = function () use ($alphabet, $pieces): iterable {
            for ($i = 0; $i < 40000; $i++) {
                // Characters at random.
                $length = mt_rand(0, 14);
                $text = '';
                for ($j = 0; $j < $length; $j++) {
                    $text .= $alphabet[mt_rand(0, count($alphabet) - 1)];
                }
                yield $text;

                // Pieces of the notations put together at random.
                $count = mt_rand(1, 8);
                $text = '';
                for ($j = 0; $j < $count; $j++) {
                    $text .= $pieces[mt_rand(0, count($pieces) - 1)];
                }
                yield $text;
            }
        };

        $this->assertNoDisagreements(self::disagreements($texts()));
    }
}
