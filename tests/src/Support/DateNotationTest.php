<?php

declare(strict_types=1);

/**
 * Derafu: Date - Months, periods, working days, date parsing and translatable date messages.
 *
 * Copyright (c) 2026 Esteban De La Fuente Rubio / Derafu <https://www.derafu.dev>
 * Licensed under the MIT License.
 * See LICENSE file for more details.
 */

namespace Derafu\TestsDate\Support;

use DateTimeImmutable;
use Derafu\Date\Support\DateNotation;
use Derafu\TestsDate\Fixture\DefaultZone;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(DateNotation::class)]
class DateNotationTest extends TestCase
{
    /**
     * @return array<string, array{string}>
     */
    public static function provideIso8601Texts(): array
    {
        $texts = [];
        foreach (['2026-11-28', '2024-02-29'] as $date) {
            foreach ([null, '10:30', '10:30:15', '10:30:15.1', '10:30:15.123456789', '00:00', '23:59:59'] as $time) {
                foreach ($time === null ? [''] : ['T', ' ', 't'] as $separator) {
                    foreach ([null, 'Z', 'z', '+03:00', '-12:00', '+0530', '+14', '+23:59', '-00:00'] as $offset) {
                        if ($time === null && $offset !== null) {
                            continue;
                        }
                        $text = $date . ($time === null ? '' : $separator . $time) . ($offset ?? '');
                        $texts[$text] = [$text];
                    }
                }
            }
        }

        return $texts;
    }

    #[Test]
    #[DataProvider('provideIso8601Texts')]
    public function shouldAcceptAnAbsoluteDateInIso8601AndPhpReadsItAsItIsWritten(string $text): void
    {
        $this->assertTrue(DateNotation::isIso8601($text));

        // What it accepts is a date that PHP reads without moving anything.
        $date = new DateTimeImmutable($text);
        $this->assertFalse(DateTimeImmutable::getLastErrors());
        $this->assertSame(substr($text, 0, 10), $date->format('Y-m-d'));
        if (strlen($text) >= 16) {
            $this->assertSame(substr($text, 11, 5), $date->format('H:i'));
        }
    }

    /**
     * @return array<string, array{string}>
     */
    public static function provideTextsThatAreNotIso8601(): array
    {
        $texts = [
            'a day that the month does not have' => '2026-02-30',
            'february 29 of a year that is not leap' => '2026-02-29',
            'month 13' => '2026-13-01',
            'month 0' => '2026-00-10',
            'day 0' => '2026-11-00',
            'the year 0' => '0000-01-01',
            'the hour 24' => '2026-11-28T24:00',
            'the minute 60' => '2026-11-28T10:60',
            'the second 60' => '2026-11-28T23:59:60',
            'an offset of 24 hours' => '2026-11-28T10:30:15+24:00',
            'an offset of 25 hours' => '2026-11-28T10:30:15+25:00',
            'an offset of 99 hours' => '2026-11-28T10:30:15-99:00',
            'an offset of 60 minutes' => '2026-11-28T10:30:15+03:60',
            'an offset of 99 minutes' => '2026-11-28T10:30:15+14:99',
            'only the hour' => '2026-11-28T10',
            'a fraction without digits' => '2026-11-28T10:30:15.',
            'a fraction with a comma' => '2026-11-28T10:30:15,5',
            'a fraction of ten digits' => '2026-11-28T10:30:15.1234567890',
            'an offset without a time' => '2026-11-28+03:00',
            'a line break at the end' => "2026-11-28\n",
            'a space at the start' => ' 2026-11-28',
            'a space at the end' => '2026-11-28 ',
            'other format' => '01/02/2024',
            'other format with dots' => '28.11.2026',
            'a year of two digits' => '26-11-28',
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
        $this->assertFalse(DateNotation::isIso8601($text));
    }

    #[Test]
    public function shouldNotReformatATextWithANullByte(): void
    {
        $this->assertNull(DateNotation::reformat("2026-11-28\0"));
        $this->assertNull(DateNotation::reformat("\0"));
    }

    /**
     * @return array<string, array{string, bool}>
     */
    public static function provideWeeks(): array
    {
        return [
            'first week' => ['2026-W01', true],
            'week 52' => ['2025-W52', true],
            'week 53 of a year that has it (it starts on a Thursday)' => ['2026-W53', true],
            'week 53 of a leap year that has it' => ['2020-W53', true],
            'week 53 of a year that does not have it' => ['2025-W53', false],
            'week 53 of another year that does not have it' => ['2024-W53', false],
            'week 0' => ['2026-W00', false],
            'week 54' => ['2026-W54', false],
            'the year 0' => ['0000-W01', false],
            'one digit' => ['2026-W1', false],
            'without the hyphen' => ['2026W01', false],
            'lower case' => ['2026-w01', false],
            'a line break at the end' => ["2026-W01\n", false],
            'a date' => ['2026-11-28', false],
            'empty' => ['', false],
        ];
    }

    #[Test]
    #[DataProvider('provideWeeks')]
    public function shouldValidateAWeekInIso8601(string $text, bool $expected): void
    {
        $this->assertSame($expected, DateNotation::isIso8601Week($text));
    }

    /**
     * @return array<string, array{string, bool}>
     */
    public static function provideTimes(): array
    {
        return [
            'midnight' => ['00:00', true],
            'the last minute' => ['23:59', true],
            'with seconds' => ['10:30:15', true],
            'the last second' => ['23:59:59', true],
            'the hour 24' => ['24:00', false],
            'the minute 60' => ['10:60', false],
            'the second 60' => ['10:30:60', false],
            'one digit' => ['1:30', false],
            'only the hour' => ['10', false],
            'a colon at the end' => ['10:30:', false],
            'a fraction' => ['10:30:15.5', false],
            'a space at the end' => ['10:30 ', false],
            'a line break at the end' => ["10:30\n", false],
            'with a zone' => ['10:30Z', false],
            'empty' => ['', false],
        ];
    }

    #[Test]
    #[DataProvider('provideTimes')]
    public function shouldValidateATimeInIso8601(string $text, bool $expected): void
    {
        $this->assertSame($expected, DateNotation::isIso8601Time($text));
    }

    /**
     * @return array<string, array{string, bool}>
     */
    public static function provideLocalDateTimes(): array
    {
        return [
            'a date and a time' => ['2026-11-28T10:30', true],
            'with seconds' => ['2026-11-28T10:30:15', true],
            'a leap day' => ['2024-02-29T00:00', true],
            'a space instead of the T' => ['2026-11-28 10:30', false],
            'the hour 24' => ['2026-11-28T24:00', false],
            'a day that the month does not have' => ['2026-02-30T10:30', false],
            'a leap day of a year that is not' => ['2026-02-29T10:30', false],
            'with a zone' => ['2026-11-28T10:30Z', false],
            'with an offset' => ['2026-11-28T10:30+03:00', false],
            'without a time' => ['2026-11-28', false],
            'with a fraction' => ['2026-11-28T10:30:15.5', false],
            'the year 0' => ['0000-01-01T10:30', false],
            'a line break at the end' => ["2026-11-28T10:30\n", false],
            'empty' => ['', false],
        ];
    }

    #[Test]
    #[DataProvider('provideLocalDateTimes')]
    public function shouldValidateALocalDateAndTimeInIso8601(string $text, bool $expected): void
    {
        $this->assertSame($expected, DateNotation::isIso8601LocalDateTime($text));
    }

    #[Test]
    #[DataProvider('provideReformatData')]
    public function shouldReformatADate(string $date, string $format, ?string $expected): void
    {
        $this->assertSame($expected, DateNotation::reformat($date, $format));
    }

    /**
     * @return array<string, array{string, string, string|null}>
     */
    public static function provideReformatData(): array
    {
        return [
            'valid date' => ['2024-01-15', 'd/m/Y', '15/01/2024'],
            'invalid format' => ['2024-13-45', 'd/m/Y', null],
            'invalid date string' => ['not-a-date', 'd/m/Y', null],
            'custom format' => ['2024-01-15', 'Y.m.d', '2024.01.15'],
            'without zeros' => ['2024-1-5', 'd/m/Y', null],
            'day that the month does not have' => ['2025-02-31', 'd/m/Y', null],
            'with a time' => ['2024-01-15 10:00', 'd/m/Y', null],
        ];
    }

    #[Test]
    public function shouldReformatWithTheDefaultFormat(): void
    {
        $this->assertSame('12/03/2023', DateNotation::reformat('2023-03-12'));
        $this->assertSame('31/12/2022', DateNotation::reformat('2022-12-31'));
        $this->assertSame('01/01/2020', DateNotation::reformat('2020-01-01'));
    }

    #[Test]
    public function shouldNotReformatWhatIsNotInYearMonthDayFormat(): void
    {
        $this->assertNull(DateNotation::reformat('2023-13-12'));
        $this->assertNull(DateNotation::reformat('not-a-date'));
        $this->assertNull(DateNotation::reformat('2023/03/12'));
        $this->assertNull(DateNotation::reformat('2023.03.12'));
        $this->assertNull(DateNotation::reformat('12/03/2023'));
    }

    #[Test]
    public function shouldNotDependOnTheDefaultZoneOfPhp(): void
    {
        // December 30, 2011 did not exist in Samoa and December 31, 1994 did
        // not exist in Kiribati: they are days of the calendar all the same.
        foreach (['Pacific/Apia' => ['2011-12-30', '30/12/2011'], 'Pacific/Kiritimati' => ['1994-12-31', '31/12/1994']] as $zone => [$date, $expected]) {
            $this->assertSame($expected, DefaultZone::run($zone, static fn (): ?string => DateNotation::reformat($date)));
        }
    }

    #[Test]
    #[DataProvider('providePeriodValidationData')]
    public function shouldValidatePeriods(int $period, int $yearFrom, int $yearTo, ?int $length, bool $expected): void
    {
        $this->assertSame($expected, DateNotation::isValidPeriod($period, $yearFrom, $yearTo, $length));
    }

    /**
     * @return array<string, array{int, int, int, int|null, bool}>
     */
    public static function providePeriodValidationData(): array
    {
        return [
            'valid year' => [2024, 2000, 2100, 4, true],
            'valid month' => [202401, 2000, 2100, 6, true],
            'invalid year range' => [1999, 2000, 2100, 4, false],
            'invalid month' => [202413, 2000, 2100, 6, false],
            'invalid length' => [2024, 2000, 2100, 6, false],
            'first year of the range' => [2000, 2000, 2100, 4, true],
            'last year of the range' => [2100, 2000, 2100, 4, true],
            'first month of the range' => [200001, 2000, 2100, 6, true],
            'last month of the range' => [210012, 2000, 2100, 6, true],
            'month before the range' => [199912, 2000, 2100, 6, false],
            'month after the range' => [210101, 2000, 2100, 6, false],
            'month 0' => [202400, 2000, 2100, 6, false],
            'month 12' => [202412, 2000, 2100, 6, true],
            'any length year' => [2024, 2000, 2100, null, true],
            'any length month' => [202401, 2000, 2100, null, true],
            'five digits' => [20241, 2000, 2100, null, false],
            'seven digits' => [2024011, 2000, 2100, null, false],
        ];
    }

    #[Test]
    public function shouldValidateYearsAndMonthsWithTheDefaultRange(): void
    {
        $this->assertTrue(DateNotation::isValidYearPeriod(2024));
        $this->assertFalse(DateNotation::isValidYearPeriod(1999));
        $this->assertFalse(DateNotation::isValidYearPeriod(2101));
        $this->assertFalse(DateNotation::isValidYearPeriod(202401));
        $this->assertTrue(DateNotation::isValidYearPeriod(1999, 1900, 2000));

        $this->assertTrue(DateNotation::isValidMonthPeriod(202401));
        $this->assertFalse(DateNotation::isValidMonthPeriod(202413));
        $this->assertFalse(DateNotation::isValidMonthPeriod(199912));
        $this->assertFalse(DateNotation::isValidMonthPeriod(210101));
        $this->assertFalse(DateNotation::isValidMonthPeriod(2024));
        $this->assertTrue(DateNotation::isValidMonthPeriod(199912, 1990, 2000));
    }
}
