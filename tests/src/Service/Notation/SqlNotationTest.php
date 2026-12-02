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
use Derafu\Date\Service\Notation\SqlNotation;
use Derafu\Date\Support\WallTime;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * No standard that can be read for free defines this form. The texts are the
 * ones that MySQL 8.4, MariaDB 13.1, PostgreSQL 18 and SQLite 3.54 gave, with
 * their default settings, to the queries that are written in each case.
 */
#[CoversClass(SqlNotation::class)]
#[CoversClass(AbstractNotation::class)]
#[CoversClass(AbstractMomentNotation::class)]
#[CoversClass(WallTime::class)]
#[UsesClass(DateContext::class)]
#[UsesClass(SkippedDateException::class)]
class SqlNotationTest extends TestCase
{
    private static function notation(): SqlNotation
    {
        return new SqlNotation();
    }

    /**
     * Each text, with how PHP must read it in UTC: the fields, the microseconds
     * and the offset in seconds.
     *
     * @return array<string, array{string, string, int}>
     */
    public static function provideTextsThatTheDatabasesGive(): array
    {
        return [
            // select cast('2025-03-09 10:30:00' as datetime) (MySQL, MariaDB), datetime('now') (SQLite),
            // (timestamp '2025-03-09 10:30:00')::text (PostgreSQL).
            'a date and time' => ['2025-03-09 10:30:00', '2025-03-09 10:30:00.000000', 0],
            // select cast('2025-03-09 10:30:00.123456' as datetime(6)) (MySQL, MariaDB),
            // (timestamp '2025-03-09 10:30:00.123456')::text (PostgreSQL).
            'six digits of fraction' => ['2025-03-09 10:30:00.123456', '2025-03-09 10:30:00.123456', 0],
            // (timestamp '2025-03-09 10:30:00.1')::text (PostgreSQL): the zeros at the end are not given.
            'one digit of fraction' => ['2025-03-09 10:30:00.1', '2025-03-09 10:30:00.100000', 0],
            // select cast('0000-01-01 00:00:00' as datetime) (MySQL, MariaDB), datetime('0000-01-01 00:00:00') (SQLite).
            'the year 0' => ['0000-01-01 00:00:00', '0000-01-01 00:00:00.000000', 0],
            // PostgreSQL, timestamptz with the zone UTC.
            'zone UTC, hours only' => ['2025-03-09 07:30:00+00', '2025-03-09 07:30:00.000000', 0],
            // PostgreSQL, timestamptz with the zone America/Santiago in summer and in winter.
            'behind, hours only' => ['2025-03-09 07:30:00-03', '2025-03-09 07:30:00.000000', -10800],
            'behind in winter, hours only' => ['2025-07-01 08:00:00.5-04', '2025-07-01 08:00:00.500000', -14400],
            // PostgreSQL, the zones Asia/Kolkata, Asia/Kathmandu and Australia/Lord_Howe.
            'ahead, hours and minutes' => ['2025-03-09 16:00:00+05:30', '2025-03-09 16:00:00.000000', 19800],
            'ahead by a quarter of an hour' => ['2025-03-09 16:15:00+05:45', '2025-03-09 16:15:00.000000', 20700],
            'ahead by half an hour in winter' => ['2025-07-01 22:30:00.5+10:30', '2025-07-01 22:30:00.500000', 37800],
            // PostgreSQL, Pacific/Kiritimati and Etc/GMT+12: the biggest offsets that it gives.
            'ahead, the most' => ['2025-03-10 00:30:00+14', '2025-03-10 00:30:00.000000', 50400],
            'behind, the most' => ['2025-03-08 22:30:00-12', '2025-03-08 22:30:00.000000', -43200],
            // PostgreSQL, timestamptz '1800-01-01 ...' in Asia/Kolkata and America/Santiago: the offsets
            // of before the zones had whole minutes.
            'ahead, with seconds' => ['1800-01-01 17:53:28+05:53:28', '1800-01-01 17:53:28.000000', 21208],
            'behind, with seconds' => ['1800-01-01 07:17:15-04:42:45', '1800-01-01 07:17:15.000000', -16965],
        ];
    }

    #[Test]
    #[DataProvider('provideTextsThatTheDatabasesGive')]
    public function shouldAcceptWhatTheDatabasesGiveAndPhpReadsItAsItIsWritten(string $text, string $read, int $offset): void
    {
        $this->assertTrue(self::notation()->isValid($text));

        // The date keeps the offset that was written, so its fields are the ones
        // of the text, and a text without offset is read in the zone of the parser.
        $date = self::notation()->parse($text, new DateContext(new DateTimeZone('UTC')));
        $this->assertSame($read, $date->format('Y-m-d H:i:s.u'));
        $this->assertSame($offset, $date->getOffset());
    }

    /**
     * @return array<string, array{string}>
     */
    public static function provideTextsThatTheDatabasesDoNotGive(): array
    {
        $texts = [
            // Only the space: the T is the one of ISO 8601 (Iso8601Notation), and the
            // databases give the T only in their JSON functions.
            'a T instead of the space' => '2025-03-09T10:30:00',
            'a T and an offset' => '2025-03-09T10:30:00+03:00',
            'two spaces' => '2025-03-09  10:30:00',
            'a tab' => "2025-03-09\t10:30:00",
            'no separator' => '2025-03-0910:30:00',
            // The databases give the seconds always, and the date alone is ISO 8601.
            'a date alone' => '2025-03-09',
            'without the seconds' => '2025-03-09 10:30',
            'only the hour' => '2025-03-09 10',
            // No database gives a Z, a space before the offset or an offset without the sign.
            'a Z' => '2025-03-09 10:30:00Z',
            'a lower case z' => '2025-03-09 10:30:00z',
            'a space before the offset' => '2025-03-09 10:30:00 +03:00',
            'a space and a Z' => '2025-03-09 10:30:00 Z',
            'an offset without the sign' => '2025-03-09 10:30:0003',
            'an offset of the basic format' => '2025-03-09 10:30:00+0300',
            'an offset without the hours' => '2025-03-09 10:30:00+:30',
            'an offset with a letter' => '2025-03-09 10:30:00+03:0a',
            'an offset of four parts' => '2025-03-09 10:30:00+03:00:00:00',
            'an offset with a colon at the end' => '2025-03-09 10:30:00+03:',
            // The time: hours from 00 to 23, minutes and seconds from 00 to 59.
            'the hour 24' => '2025-03-09 24:00:00',
            'the hour 25' => '2025-03-09 25:00:00',
            'the minute 60' => '2025-03-09 10:60:00',
            'the second 60' => '2025-03-09 10:30:60',
            'the second 99' => '2025-03-09 10:30:99',
            'an offset of 24 hours' => '2025-03-09 10:30:00+24',
            'an offset of 60 minutes' => '2025-03-09 10:30:00+03:60',
            'an offset of 60 seconds' => '2025-03-09 10:30:00+03:00:60',
            // The date must exist.
            'a day that the month does not have' => '2025-02-30 10:30:00',
            'february 29 of a year that is not leap' => '2025-02-29 10:30:00',
            'february 29 of the year 1' => '0001-02-29 10:30:00',
            'month 13' => '2025-13-01 10:30:00',
            'month 0' => '2025-00-01 10:30:00',
            'day 0' => '2025-03-00 10:30:00',
            // The zero date of MySQL without the strict mode is not a date.
            'the zero date' => '0000-00-00 00:00:00',
            // The fraction: a point and one to six digits.
            'a fraction without digits' => '2025-03-09 10:30:00.',
            'a fraction of seven digits' => '2025-03-09 10:30:00.1234567',
            'a fraction with a comma' => '2025-03-09 10:30:00,5',
            'a fraction with a letter' => '2025-03-09 10:30:00.5a',
            // What PostgreSQL gives for what is not in the range of the other
            // databases: the era, the years of five digits and the infinite dates.
            'the era' => '0001-01-01 00:00:00 BC',
            'a year of five digits' => '12345-01-01 00:00:00',
            'infinity' => 'infinity',
            'minus infinity' => '-infinity',
            // The other styles of PostgreSQL, of the DateStyle that is not ISO.
            'the style SQL' => '09/03/2025 10:30:00',
            'the style Postgres' => 'Sun Mar 09 10:30:00 2025',
            'the style German' => '09.03.2025 10:30:00',
            'a zone with the name' => '09/03/2025 10:30:00 UTC',
            // The characters around it.
            'a line break at the end' => "2025-03-09 10:30:00\n",
            'a space at the start' => ' 2025-03-09 10:30:00',
            'a space at the end' => '2025-03-09 10:30:00 ',
            'a null byte' => "2025-03-09 10:30:00\0",
            'a year of three digits' => '025-03-09 10:30:00',
            'a month of one digit' => '2025-3-09 10:30:00',
            'digits that are not ASCII' => '٢٠٢٥-٠٣-٠٩ ١٠:٣٠:٠٠',
            'a relative text' => 'tomorrow',
            'a timestamp' => '@1700000000',
            'empty' => '',
        ];

        return array_map(static fn (string $text): array => [$text], $texts);
    }

    #[Test]
    #[DataProvider('provideTextsThatTheDatabasesDoNotGive')]
    public function shouldRefuseWhatTheDatabasesDoNotGive(string $text): void
    {
        $this->assertFalse(self::notation()->isValid($text));
    }

    /**
     * The days of each year: the reference is the rule of the Gregorian calendar,
     * written here again, in each of the years 0000 to 9999.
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
                    $text = sprintf('%04d-%02d-%02d 10:30:00', $year, $month, $day);
                    if (self::notation()->isValid($text) !== ($day >= 1 && $day <= $days[$month - 1])) {
                        $found[] = $text;
                    }
                }
            }
            foreach ([0, 13] as $month) {
                $text = sprintf('%04d-%02d-10 10:30:00', $year, $month);
                if (self::notation()->isValid($text)) {
                    $found[] = $text;
                }
            }
        }

        $this->assertSame([], $found);
    }

    /**
     * Hours from 00 to 23, minutes and seconds from 00 to 59, in every value of
     * two digits.
     */
    #[Test]
    public function shouldAcceptTheTimesThatTheClockHasAndOnlyThose(): void
    {
        $found = [];
        for ($hour = 0; $hour <= 99; $hour++) {
            for ($minute = 0; $minute <= 99; $minute++) {
                foreach ([0, 1, 59, 60, 61, 99] as $second) {
                    $text = sprintf('2025-03-09 %02d:%02d:%02d', $hour, $minute, $second);
                    if (self::notation()->isValid($text) !== ($hour <= 23 && $minute <= 59 && $second <= 59)) {
                        $found[] = $text;
                    }
                }
            }
        }

        $this->assertSame([], $found);
    }

    /**
     * The offsets, in hours, in hours and minutes, and in hours, minutes and
     * seconds, with both signs.
     */
    #[Test]
    public function shouldAcceptTheOffsetsThatTheDatabasesGiveAndOnlyThose(): void
    {
        $found = [];
        foreach (['+', '-'] as $sign) {
            for ($hour = 0; $hour <= 99; $hour++) {
                $text = sprintf('2025-03-09 10:30:00%s%02d', $sign, $hour);
                if (self::notation()->isValid($text) !== ($hour <= 23)) {
                    $found[] = $text;
                }
                for ($minute = 0; $minute <= 99; $minute++) {
                    $valid = $hour <= 23 && $minute <= 59;
                    $text = sprintf('2025-03-09 10:30:00%s%02d:%02d', $sign, $hour, $minute);
                    if (self::notation()->isValid($text) !== $valid) {
                        $found[] = $text;
                    }
                    foreach ([0, 59, 60, 99] as $second) {
                        $text = sprintf('2025-03-09 10:30:00%s%02d:%02d:%02d', $sign, $hour, $minute, $second);
                        if (self::notation()->isValid($text) !== ($valid && $second <= 59)) {
                            $found[] = $text;
                        }
                    }
                }
            }
        }

        $this->assertSame([], $found);
    }

    /**
     * Every byte in every position of valid texts: only another digit, in a
     * place where there is one, or the other sign of the offset, can keep it
     * valid.
     */
    #[Test]
    public function shouldRefuseEveryByteThatIsNotTheOneOfTheFormInEveryPosition(): void
    {
        $valid = ['2025-03-09 10:30:00', '2025-03-09 10:30:00.5+03:00', '2025-03-09 10:30:00-03:30', '2025-03-09 10:30:00+05:53:28'];
        $found = [];
        foreach ($valid as $text) {
            $this->assertTrue(self::notation()->isValid($text), $text);
            for ($position = 0; $position < strlen($text); $position++) {
                for ($byte = 0; $byte <= 255; $byte++) {
                    $changed = $text;
                    $changed[$position] = chr($byte);
                    if ($changed === $text || !self::notation()->isValid($changed)) {
                        continue;
                    }
                    $before = $text[$position];
                    $after = chr($byte);
                    $isDigitForDigit = ctype_digit($before) && ctype_digit($after);
                    $isOtherSign = ($before === '+' && $after === '-') || ($before === '-' && $after === '+');
                    if (!$isDigitForDigit && !$isOtherSign) {
                        $found[] = $changed;
                    }
                }
            }
        }

        $this->assertSame([], $found);
    }

    /**
     * @return array<string, array{string, string, string}>
     */
    public static function provideTextsInAZone(): array
    {
        return [
            'without an offset, in the zone of the context' => ['America/Santiago', '2026-11-28 10:30:15', '2026-11-28T10:30:15-03:00'],
            'in another zone' => ['Asia/Tokyo', '2026-11-28 10:30:15', '2026-11-28T10:30:15+09:00'],
            'with an offset that is only the hours' => ['UTC', '2026-11-28 10:30:15+03', '2026-11-28T10:30:15+03:00'],
            'with an offset behind' => ['America/Santiago', '2026-11-28 10:30:15-03:30', '2026-11-28T10:30:15-03:30'],
            'with the zero offset' => ['America/Santiago', '2026-11-28 10:30:15+00', '2026-11-28T10:30:15+00:00'],
            'the year 0' => ['UTC', '0000-01-01 10:30:00', '0000-01-01T10:30:00+00:00'],
            'a time that happens twice is the first one' => ['America/Santiago', '2026-04-04 23:30:00', '2026-04-04T23:30:00-03:00'],
            'the hour that happens twice, in Tunis' => ['Africa/Tunis', '1977-09-24 00:30:00', '1977-09-24T00:30:00+02:00'],
        ];
    }

    #[Test]
    #[DataProvider('provideTextsInAZone')]
    public function shouldReadTheDateAndTimeInTheZoneOfTheContext(string $zone, string $text, string $expected): void
    {
        $context = new DateContext(new DateTimeZone($zone));

        $this->assertSame($expected, self::notation()->parse($text, $context)->format('c'));
        $this->assertTrue(self::notation()->isValid($text, $context));
        $this->assertTrue(self::notation()->isValid($text));
    }

    #[Test]
    public function shouldKeepTheMicrosecondsAndTheSecondsOfTheOffset(): void
    {
        $context = new DateContext(new DateTimeZone('UTC'));

        $date = self::notation()->parse('2026-11-28 10:30:15.123456+05:53:28', $context);

        $this->assertSame('2026-11-28 10:30:15.123456', $date->format('Y-m-d H:i:s.u'));
        $this->assertSame(5 * 3600 + 53 * 60 + 28, $date->getOffset());
    }

    #[Test]
    #[DataProvider('provideTextsThatTheDatabasesDoNotGive')]
    public function shouldNotReadWhatTheDatabasesDoNotGive(string $text): void
    {
        $context = new DateContext(new DateTimeZone('UTC'));

        $this->assertFalse(self::notation()->isValid($text, $context));
        try {
            self::notation()->parse($text, $context);
            $this->fail('A text that the databases do not give must be refused.');
        } catch (InvalidDateException $e) {
            $this->assertSame(sprintf('The date %s is not written in the notation SQL.', $text), $e->getMessage());
            $this->assertNotInstanceOf(SkippedDateException::class, $e);
        }
    }

    #[Test]
    public function shouldRefuseATimeThatTheZoneSkips(): void
    {
        $context = new DateContext(new DateTimeZone('America/Santiago'));

        // With its own offset the time exists: the zone is not the one that reads it.
        $this->assertSame('2026-09-06T00:30:00-03:00', self::notation()->parse('2026-09-06 00:30:00-03', $context)->format('c'));
        $this->assertTrue(self::notation()->isValid('2026-09-06 00:30:00'));
        $this->assertFalse(self::notation()->isValid('2026-09-06 00:30:00', $context));
        try {
            self::notation()->parse('2026-09-06 00:30:00', $context);
            $this->fail('A time that the zone skips must be refused.');
        } catch (SkippedDateException $e) {
            $this->assertSame('America/Santiago', $e->getZone());
            $this->assertSame('The date 2026-09-06 00:30:00 does not exist in the time zone America/Santiago.', $e->getMessage());
        }
    }

    /**
     * @return array<string, array{string, string, string}>
     */
    public static function provideDatesToWrite(): array
    {
        return [
            'the time of the clock, without the zone' => ['Asia/Tokyo', '2026-11-28 10:30:15', '2026-11-28 10:30:15'],
            'a zone behind' => ['America/Santiago', '2026-11-28 10:30:15', '2026-11-28 10:30:15'],
            'a fraction without the zeros at the end' => ['UTC', '2026-11-28 10:30:15.500000', '2026-11-28 10:30:15.5'],
            'the whole fraction' => ['UTC', '2026-11-28 10:30:15.123456', '2026-11-28 10:30:15.123456'],
            'a small fraction' => ['UTC', '2026-11-28 10:30:15.000001', '2026-11-28 10:30:15.000001'],
            'the year 0' => ['UTC', '0000-01-01 00:00:00', '0000-01-01 00:00:00'],
            'the year 9999' => ['UTC', '9999-12-31 23:59:59', '9999-12-31 23:59:59'],
        ];
    }

    #[Test]
    #[DataProvider('provideDatesToWrite')]
    public function shouldWriteTheTimeOfTheClockAndReadItAgainInTheSameZone(string $zone, string $text, string $expected): void
    {
        $date = new DateTimeImmutable($text, new DateTimeZone($zone));

        $written = self::notation()->format($date);

        $this->assertSame($expected, $written);
        $this->assertTrue(self::notation()->isValid($written));
        $read = self::notation()->parse($written, new DateContext(new DateTimeZone($zone)));
        $this->assertSame($date->format('Y-m-d H:i:s.u'), $read->format('Y-m-d H:i:s.u'));
        $this->assertSame($date->getTimestamp(), $read->getTimestamp());
    }

    #[Test]
    public function shouldWriteTheSecondOccurrenceOfAHourThatHappensTwiceAsTheFirstOne(): void
    {
        // The text has no offset: the two times that have the same clock are the same text,
        // and reading it gives the first one.
        $zone = new DateTimeZone('America/Santiago');
        $first = new DateTimeImmutable('2026-04-04T23:30:00-03:00');
        $second = new DateTimeImmutable('2026-04-04T22:30:00-04:00');

        $this->assertSame(self::notation()->format($first->setTimezone($zone)), self::notation()->format($second->setTimezone($zone)));
        $this->assertSame(
            $first->getTimestamp(),
            self::notation()->parse(self::notation()->format($second->setTimezone($zone)), new DateContext($zone))->getTimestamp()
        );
    }

    #[Test]
    public function shouldRefuseADateWhoseYearItCannotWrite(): void
    {
        $utc = new DateTimeZone('UTC');

        foreach ([10000, -1] as $year) {
            try {
                self::notation()->format((new DateTimeImmutable('2026-01-01', $utc))->setDate($year, 1, 1));
                $this->fail('A year that the databases do not give must be refused.');
            } catch (InvalidDateException $e) {
                $this->assertStringContainsString('The year of the date', $e->getMessage());
                $this->assertStringContainsString('SQL', $e->getMessage());
            }
        }
    }
}
