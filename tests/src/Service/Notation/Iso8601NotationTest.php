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
use Derafu\Date\Exception\InvalidDateException;
use Derafu\Date\Exception\SkippedDateException;
use Derafu\Date\Service\DateContext;
use Derafu\Date\Service\Notation\AbstractMomentNotation;
use Derafu\Date\Service\Notation\AbstractNotation;
use Derafu\Date\Service\Notation\Iso8601Notation;
use Derafu\Date\Support\WallTime;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * The rules are the ones of the working draft ISO/WD 8601-1 (2016-02-16, the
 * draft of the edition 2019, published by the Library of Congress): the
 * sections are named in each case. The standard itself is not free, so what the
 * draft says is what these tests can check.
 */
#[CoversClass(Iso8601Notation::class)]
#[CoversClass(AbstractNotation::class)]
#[CoversClass(AbstractMomentNotation::class)]
#[CoversClass(WallTime::class)]
#[UsesClass(DateContext::class)]
#[UsesClass(SkippedDateException::class)]
class Iso8601NotationTest extends TestCase
{
    private static function notation(): Iso8601Notation
    {
        return new Iso8601Notation();
    }

    /**
     * Each text, with how PHP must read it in UTC: the date and time, the
     * microseconds and the offset in seconds.
     *
     * @return array<string, array{string, string, int}>
     */
    public static function provideIso8601Texts(): array
    {
        return [
            // 4.1.2: calendar date, extended format.
            'a date' => ['2026-11-28', '2026-11-28 00:00:00.000000', 0],
            'a leap day' => ['2024-02-29', '2024-02-29 00:00:00.000000', 0],
            // 4.1.2.1: the years 0000 to 9999, and the year 0000 is a leap year.
            'the first year' => ['0000-01-01', '0000-01-01 00:00:00.000000', 0],
            'the leap day of the year 0' => ['0000-02-29', '0000-02-29 00:00:00.000000', 0],
            'the last year' => ['9999-12-31', '9999-12-31 00:00:00.000000', 0],
            // 4.2.2: local time and the designator T (4.2.2.5, 4.3.2).
            'hour and minute' => ['2026-11-28T10:30', '2026-11-28 10:30:00.000000', 0],
            'hour, minute and second' => ['2026-11-28T10:30:15', '2026-11-28 10:30:15.000000', 0],
            'the start of the day' => ['2026-11-28T00:00:00', '2026-11-28 00:00:00.000000', 0],
            'the end of the day' => ['2026-11-28T23:59:59', '2026-11-28 23:59:59.000000', 0],
            // 4.2.2.4: the decimal sign is a point or a comma, with one or more digits.
            'a fraction with a point' => ['2026-11-28T10:30:15.5', '2026-11-28 10:30:15.500000', 0],
            'a fraction with a comma' => ['2026-11-28T10:30:15,5', '2026-11-28 10:30:15.500000', 0],
            'a fraction of six digits' => ['2026-11-28T10:30:15.123456', '2026-11-28 10:30:15.123456', 0],
            'a fraction of nine digits' => ['2026-11-28T10:30:15.123456789', '2026-11-28 10:30:15.123456', 0],
            'a fraction of twenty digits' => ['2026-11-28T10:30:15.12345678901234567890', '2026-11-28 10:30:15.123456', 0],
            'a fraction of zeros' => ['2026-11-28T10:30:15.000', '2026-11-28 10:30:15.000000', 0],
            // 4.2.4: UTC of day, the designator Z.
            'UTC' => ['2026-11-28T10:30:15Z', '2026-11-28 10:30:15.000000', 0],
            'UTC without seconds' => ['2026-11-28T10:30Z', '2026-11-28 10:30:00.000000', 0],
            // 4.2.5: the difference with UTC, in hours and minutes or in hours only.
            'ahead, hours and minutes' => ['2026-11-28T10:30:15+03:00', '2026-11-28 10:30:15.000000', 10800],
            'ahead, hours only' => ['2026-11-28T10:30:15+03', '2026-11-28 10:30:15.000000', 10800],
            'ahead, with minutes' => ['2026-11-28T10:30:15+05:30', '2026-11-28 10:30:15.000000', 19800],
            'ahead, the most' => ['2026-11-28T10:30:15+14:00', '2026-11-28 10:30:15.000000', 50400],
            'ahead, the most of the pattern' => ['2026-11-28T10:30:15+23:59', '2026-11-28 10:30:15.000000', 86340],
            'behind, hours and minutes' => ['2026-11-28T10:30:15-03:30', '2026-11-28 10:30:15.000000', -12600],
            'behind, hours only' => ['2026-11-28T10:30:15-05', '2026-11-28 10:30:15.000000', -18000],
            'behind, the most' => ['2026-11-28T10:30:15-12:00', '2026-11-28 10:30:15.000000', -43200],
            // 4.2.5.1: the plus sign when the local time is equal to UTC.
            'equal to UTC, hours and minutes' => ['2026-11-28T10:30:15+00:00', '2026-11-28 10:30:15.000000', 0],
            'equal to UTC, hours only' => ['2026-11-28T10:30:15+00', '2026-11-28 10:30:15.000000', 0],
            // 4.2.5.2: a time with fraction and difference.
            'fraction and offset' => ['2026-11-28T10:30:15,25+03:00', '2026-11-28 10:30:15.250000', 10800],
            'hour and minute with offset' => ['2026-11-28T10:30-03:00', '2026-11-28 10:30:00.000000', -10800],
        ];
    }

    #[Test]
    #[DataProvider('provideIso8601Texts')]
    public function shouldAcceptAnAbsoluteDateInIso8601AndReadItAsItIsWritten(string $text, string $read, int $offset): void
    {
        $this->assertTrue(self::notation()->isValid($text));

        // The date keeps the offset that was written, so its fields are the ones
        // of the text.
        $date = self::notation()->parse($text, new DateContext(new DateTimeZone('UTC')));
        $this->assertSame($read, $date->format('Y-m-d H:i:s.u'));
        $this->assertSame($offset, $date->getOffset());
    }

    /**
     * @return array<string, array{string}>
     */
    public static function provideTextsThatAreNotIso8601(): array
    {
        $texts = [
            // 3.4.1: the space shall not be used unless the standard allows it, and
            // it does not allow it between the date and the time (4.3.2 asks for [T]).
            'a space instead of the T' => '2026-11-28 10:30:15',
            'a space instead of the T, without seconds' => '2026-11-28 10:30',
            'a space before the offset' => '2026-11-28T10:30:15 +03:00',
            'a space before the Z' => '2026-11-28T10:30:15 Z',
            // 3.4.1 note 1: lower case only when the upper case is not available.
            'a lower case t' => '2026-11-28t10:30:15',
            'a lower case z' => '2026-11-28T10:30:15z',
            // 4.2.2 and 4.3.2: the time is written with the designator T, and an
            // offset (4.2.5.2) is appended to a time, not to a date.
            'a time without the T' => '2026-11-2810:30',
            'a date and a T without time' => '2026-11-28T',
            'an offset without a time' => '2026-11-28+03:00',
            'a Z without a time' => '2026-11-28Z',
            // 4.4.4: the extended format uses the colon: an extended time does not
            // take the offset of the basic format.
            'an offset of the basic format' => '2026-11-28T10:30:15+0300',
            'an offset of the basic format, with the minutes' => '2026-11-28T10:30:15+0530',
            'a time of the basic format' => '2026-11-28T103015',
            'a time of the basic format, and an offset' => '2026-11-28T103015+0300',
            // 4.2.5.1: the minus sign is for a local time behind UTC: the zero is plus.
            'a zero offset with the minus sign' => '2026-11-28T10:30:15-00:00',
            'a zero offset in hours with the minus sign' => '2026-11-28T10:30:15-00',
            // 4.2.2.2 and 4.2.5.1: the hours go from 00 to 23, the minutes and
            // the seconds from 00 to 59.
            'the hour 24, the end of the day, is only for intervals' => '2026-11-28T24:00',
            'the hour 24 with seconds' => '2026-11-28T24:00:00',
            'the hour 25' => '2026-11-28T25:00',
            'the minute 60' => '2026-11-28T10:60',
            'the second 60, only for a positive leap second' => '2026-11-28T23:59:60',
            'an offset of 24 hours' => '2026-11-28T10:30:15+24:00',
            'an offset of 25 hours' => '2026-11-28T10:30:15+25:00',
            'an offset of 99 hours' => '2026-11-28T10:30:15-99:00',
            'an offset of 60 minutes' => '2026-11-28T10:30:15+03:60',
            'an offset of 99 minutes' => '2026-11-28T10:30:15+14:99',
            // 4.1.2.2: the day must exist in the month and the year.
            'a day that the month does not have' => '2026-02-30',
            'february 29 of a year that is not leap' => '2026-02-29',
            'february 29 of the year 1' => '0001-02-29',
            'february 29 of a year of 100' => '1900-02-29',
            'month 13' => '2026-13-01',
            'month 0' => '2026-00-10',
            'day 0' => '2026-11-00',
            'day 32' => '2026-12-32',
            // 4.2.2.4: a decimal fraction has at least one digit and it goes after
            // the lowest order element: there is no fraction without the seconds.
            'a fraction without digits, a point' => '2026-11-28T10:30:15.',
            'a fraction without digits, a comma' => '2026-11-28T10:30:15,',
            'a fraction of the minute' => '2026-11-28T10:30,5',
            'a fraction of the hour' => '2026-11-28T10,5',
            'a fraction of the date' => '2026-11-28.5',
            'a fraction with a sign' => '2026-11-28T10:30:15.-5',
            'a fraction with a letter' => '2026-11-28T10:30:15.5a',
            // 4.2.2.3: only the hour is a reduced representation, not read here.
            'only the hour' => '2026-11-28T10',
            'only the hour and the colon' => '2026-11-28T10:',
            // The forms of the standard that are not read: basic format,
            // reduced dates, ordinal date, week date, intervals and durations.
            'a date of the basic format' => '20261128',
            'a date of the basic format and a time' => '20261128T103015',
            'a month' => '2026-11',
            'a year' => '2026',
            'an ordinal date' => '2026-332',
            'a week date' => '2026-W48-6',
            'a week' => '2026-W48',
            'an interval' => '2026-11-28/2026-11-29',
            'a duration' => 'P1D',
            'a recurring interval' => 'R5/2026-11-28/P1D',
            // The characters around it.
            'a line break at the end' => "2026-11-28\n",
            'a line break after the time' => "2026-11-28T10:30\n",
            'a space at the start' => ' 2026-11-28',
            'a space at the end' => '2026-11-28 ',
            'a null byte' => "2026-11-28\0",
            'a year of five digits' => '12026-11-28',
            'a year of three digits' => '026-11-28',
            'a year of two digits' => '26-11-28',
            'a year with a sign' => '+2026-11-28',
            'a negative year' => '-0001-11-28',
            'a month of one digit' => '2026-1-28',
            'a day of one digit' => '2026-11-8',
            'a point as the separator' => '2026.11.28',
            'a slash as the separator' => '2026/11/28',
            'other format' => '01/02/2024',
            'other format with dots' => '28.11.2026',
            'digits that are not ASCII' => "٢٠٢٦-١١-٢٨",
            'a relative text' => 'tomorrow',
            'a relative change' => '+1 day',
            'a date and a change' => '2026-11-28 +1 day',
            'a timestamp' => '@1700000000',
            'empty' => '',
        ];

        return array_map(static fn (string $text): array => [$text], $texts);
    }

    #[Test]
    #[DataProvider('provideTextsThatAreNotIso8601')]
    public function shouldRefuseWhatIsNotAnAbsoluteDateInIso8601(string $text): void
    {
        $this->assertFalse(self::notation()->isValid($text));
    }

    /**
     * 4.1.2.1 and 4.1.2.2: what depends on the year is the last day of February
     * and of the other months. The reference is the rule of the Gregorian
     * calendar, written here again, in each of the years 0000 to 9999.
     */
    #[Test]
    public function shouldAcceptTheDaysThatEveryYearHasAndOnlyThose(): void
    {
        $found = [];
        for ($year = 0; $year <= 9999; $year++) {
            $leap = $year % 4 === 0 && ($year % 100 !== 0 || $year % 400 === 0);
            $days = [31, $leap ? 29 : 28, 31, 30, 31, 30, 31, 31, 30, 31, 30, 31];
            foreach ([1, 2, 4, 12] as $month) {
                foreach ([0, 1, 28, 29, 30, 31, 32] as $day) {
                    $text = sprintf('%04d-%02d-%02d', $year, $month, $day);
                    if (self::notation()->isValid($text) !== ($day >= 1 && $day <= $days[$month - 1])) {
                        $found[] = $text;
                    }
                }
            }
            foreach ([0, 13] as $month) {
                if (self::notation()->isValid(sprintf('%04d-%02d-10', $year, $month))) {
                    $found[] = sprintf('%04d-%02d-10', $year, $month);
                }
            }
        }

        $this->assertSame([], $found);
    }

    /**
     * 4.2.2.2: the hour goes from 00 to 23, the minute and the second from 00 to
     * 59, and the time without the seconds (4.2.2.3) is accepted.
     */
    #[Test]
    public function shouldAcceptTheTimesThatTheClockHasAndOnlyThose(): void
    {
        $found = [];
        for ($hour = 0; $hour <= 99; $hour++) {
            for ($minute = 0; $minute <= 99; $minute++) {
                $valid = $hour <= 23 && $minute <= 59;
                $text = sprintf('2026-11-28T%02d:%02d', $hour, $minute);
                if (self::notation()->isValid($text) !== $valid) {
                    $found[] = $text;
                }
                foreach ([0, 1, 59, 60, 61, 99] as $second) {
                    $text = sprintf('2026-11-28T%02d:%02d:%02d', $hour, $minute, $second);
                    if (self::notation()->isValid($text) !== ($valid && $second <= 59)) {
                        $found[] = $text;
                    }
                }
            }
        }

        $this->assertSame([], $found);
    }

    /**
     * 4.2.5.1: the difference with UTC goes from 00 to 23 hours and from 00 to
     * 59 minutes, with the plus sign when it is zero (the minus sign is for
     * the times behind UTC), in hours only or in hours and minutes.
     */
    #[Test]
    public function shouldAcceptTheOffsetsThatAreWrittenAsTheStandardSaysAndOnlyThose(): void
    {
        $found = [];
        foreach (['+', '-'] as $sign) {
            for ($hour = 0; $hour <= 99; $hour++) {
                $text = sprintf('2026-11-28T10:30:15%s%02d', $sign, $hour);
                if (self::notation()->isValid($text) !== ($hour <= 23 && !($sign === '-' && $hour === 0))) {
                    $found[] = $text;
                }
                for ($minute = 0; $minute <= 99; $minute++) {
                    $valid = $hour <= 23 && $minute <= 59 && !($sign === '-' && $hour === 0 && $minute === 0);
                    $text = sprintf('2026-11-28T10:30:15%s%02d:%02d', $sign, $hour, $minute);
                    if (self::notation()->isValid($text) !== $valid) {
                        $found[] = $text;
                    }
                }
            }
        }

        $this->assertSame([], $found);
    }

    /**
     * Everything the standard writes with a letter or a sign is tried with every
     * other byte in its place, in every position, over valid texts.
     */
    #[Test]
    public function shouldRefuseEveryByteThatIsNotTheOneOfTheStandardInEveryPosition(): void
    {
        $valid = ['2026-11-28T10:30:15.5+03:00', '2026-11-28T10:30:15Z', '2026-11-28T10:30', '2026-11-28'];
        $found = [];
        foreach ($valid as $text) {
            $this->assertTrue(self::notation()->isValid($text), $text);
            for ($position = 0; $position < strlen($text); $position++) {
                for ($byte = 0; $byte <= 255; $byte++) {
                    $changed = $text;
                    $changed[$position] = chr($byte);
                    if ($changed === $text) {
                        continue;
                    }
                    // What may stay valid when one byte changes: another digit that
                    // keeps the date and the time existing, the point and the comma
                    // of the fraction, and the sign of the offset.
                    if (self::notation()->isValid($changed) && !self::isAnotherValidWriting($text, $changed, $position)) {
                        $found[] = $changed;
                    }
                }
            }
        }

        $this->assertSame([], $found);
    }

    private static function isAnotherValidWriting(string $text, string $changed, int $position): bool
    {
        $before = $text[$position];
        $after = $changed[$position];

        // A digit by another digit, in a place where there is a digit.
        if (ctype_digit($before) && ctype_digit($after)) {
            return true;
        }

        // The decimal sign of the fraction: a point or a comma.
        return ($before === '.' && $after === ',') || ($before === ',' && $after === '.')
            // The sign of an offset: plus or minus.
            || ($before === '+' && $after === '-') || ($before === '-' && $after === '+');
    }

    /**
     * @return array<string, array{string, string, string}>
     */
    public static function provideTextsInAZone(): array
    {
        return [
            'a date' => ['America/Santiago', '2026-11-28', '2026-11-28T00:00:00-03:00'],
            'a date and a time' => ['America/Santiago', '2026-11-28T10:30', '2026-11-28T10:30:00-03:00'],
            'with seconds' => ['America/Santiago', '2026-11-28T10:30:15', '2026-11-28T10:30:15-03:00'],
            'with a fraction' => ['America/Santiago', '2026-11-28T10:30:15.123456', '2026-11-28T10:30:15-03:00'],
            'with a fraction that has a comma' => ['America/Santiago', '2026-11-28T10:30:15,123456', '2026-11-28T10:30:15-03:00'],
            'the year 0' => ['UTC', '0000-01-01T10:30:00Z', '0000-01-01T10:30:00+00:00'],
            'in UTC' => ['America/Santiago', '2026-11-28T10:30:00Z', '2026-11-28T10:30:00+00:00'],
            'with an offset' => ['UTC', '2026-11-28T10:30:00+09:00', '2026-11-28T10:30:00+09:00'],
            'in another zone' => ['Asia/Tokyo', '2026-11-28', '2026-11-28T00:00:00+09:00'],
            'a day that has no midnight' => ['America/Santiago', '2026-09-06', '2026-09-06T01:00:00-03:00'],
            'a time that happens twice' => ['America/Santiago', '2026-04-04T23:30', '2026-04-04T23:30:00-03:00'],
            'the day that starts with an hour that happens twice, in Tunis' => ['Africa/Tunis', '1977-09-24', '1977-09-24T00:00:00+02:00'],
            'the day that starts with an hour that happens twice, in Casey' => ['Antarctica/Casey', '2019-03-17', '2019-03-17T00:00:00+11:00'],
            'an offset in a zone that changes its time' => ['Africa/Tunis', '1977-09-24T00:30:00+01:00', '1977-09-24T00:30:00+01:00'],
        ];
    }

    #[Test]
    #[DataProvider('provideTextsInAZone')]
    public function shouldReadAnAbsoluteDateInTheZoneOfTheContext(string $zone, string $text, string $expected): void
    {
        $context = new DateContext(new DateTimeZone($zone));

        $this->assertSame($expected, self::notation()->parse($text, $context)->format('c'));
        $this->assertTrue(self::notation()->isValid($text, $context));
        $this->assertTrue(self::notation()->isValid($text));
    }

    #[Test]
    #[DataProvider('provideTextsThatAreNotIso8601')]
    public function shouldNotReadWhatIsNotAnAbsoluteDateInIso8601(string $text): void
    {
        $context = new DateContext(new DateTimeZone('UTC'));

        $this->assertFalse(self::notation()->isValid($text));
        $this->assertFalse(self::notation()->isValid($text, $context));
        try {
            self::notation()->parse($text, $context);
            $this->fail('A text that is not an absolute date in ISO 8601 must be refused.');
        } catch (InvalidDateException $e) {
            $this->assertSame(sprintf('The date %s is not written in the notation ISO 8601.', $text), $e->getMessage());
            $this->assertNotInstanceOf(SkippedDateException::class, $e);
        }
    }

    #[Test]
    public function shouldRefuseAnAbsoluteDateThatTheZoneSkips(): void
    {
        $context = new DateContext(new DateTimeZone('America/Santiago'));

        // With its own offset the time exists: the zone is not the one that reads it.
        $this->assertSame('2026-09-06T00:30:00-03:00', self::notation()->parse('2026-09-06T00:30:00-03:00', $context)->format('c'));
        $this->assertTrue(self::notation()->isValid('2026-09-06T00:30', null));
        $this->assertFalse(self::notation()->isValid('2026-09-06T00:30', $context));
        try {
            self::notation()->parse('2026-09-06T00:30', $context);
            $this->fail('A time that the zone skips must be refused.');
        } catch (SkippedDateException $e) {
            $this->assertSame('America/Santiago', $e->getZone());
            $this->assertSame('The date 2026-09-06T00:30 does not exist in the time zone America/Santiago.', $e->getMessage());
        }
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function provideDatesToWrite(): array
    {
        return [
            'an offset ahead' => ['2026-11-28 10:30:15+03:00', '2026-11-28T10:30:15+03:00'],
            'an offset behind' => ['2026-11-28 10:30:15-04:30', '2026-11-28T10:30:15-04:30'],
            'UTC is written with the Z' => ['2026-11-28 10:30:15+00:00', '2026-11-28T10:30:15Z'],
            'a fraction without the zeros at the end' => ['2026-11-28 10:30:15.500000+00:00', '2026-11-28T10:30:15.5Z'],
            'the whole fraction' => ['2026-11-28 10:30:15.123456+00:00', '2026-11-28T10:30:15.123456Z'],
            'a small fraction' => ['2026-11-28 10:30:15.000001+00:00', '2026-11-28T10:30:15.000001Z'],
            'the year 0' => ['0000-01-01 00:00:00+00:00', '0000-01-01T00:00:00Z'],
            'the year 9999' => ['9999-12-31 23:59:59+00:00', '9999-12-31T23:59:59Z'],
            'a zone with a name' => ['2026-11-28 10:30:15 America/Santiago', '2026-11-28T10:30:15-03:00'],
        ];
    }

    #[Test]
    #[DataProvider('provideDatesToWrite')]
    public function shouldWriteADateInIso8601AndReadItAsTheSameMoment(string $date, string $expected): void
    {
        $date = new DateTimeImmutable($date);

        $text = self::notation()->format($date);

        $this->assertSame($expected, $text);
        $this->assertTrue(self::notation()->isValid($text));
        $read = self::notation()->parse($text, new DateContext(new DateTimeZone('Asia/Tokyo')));
        $this->assertSame($date->format('Y-m-d H:i:s.u'), $read->format('Y-m-d H:i:s.u'));
        $this->assertSame($date->getOffset(), $read->getOffset());
    }

    /**
     * @return array<string, array{DateTimeImmutable, string}>
     */
    public static function provideDatesThatCannotBeWritten(): array
    {
        $utc = new DateTimeZone('UTC');

        return [
            'the year 10000' => [(new DateTimeImmutable('2026-01-01', $utc))->setDate(10000, 1, 1), 'The year of the date'],
            'a year before 0' => [(new DateTimeImmutable('2026-01-01', $utc))->setDate(-1, 1, 1), 'The year of the date'],
            'an offset with seconds' => [new DateTimeImmutable('1890-01-01 00:00', new DateTimeZone('America/Santiago')), 'has seconds'],
        ];
    }

    #[Test]
    #[DataProvider('provideDatesThatCannotBeWritten')]
    public function shouldRefuseADateThatItCannotWriteExactly(DateTimeImmutable $date, string $reason): void
    {
        try {
            self::notation()->format($date);
            $this->fail('A date that ISO 8601 cannot write must be refused.');
        } catch (InvalidDateException $e) {
            $this->assertStringContainsString($reason, $e->getMessage());
            $this->assertStringContainsString('ISO 8601', $e->getMessage());
        }
    }
}
