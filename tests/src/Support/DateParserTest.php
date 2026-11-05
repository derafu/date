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

use DateTime;
use DateTimeImmutable;
use Derafu\Date\Exception\InvalidDateException;
use Derafu\Date\Support\DateParser;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(DateParser::class)]
class DateParserTest extends TestCase
{
    #[Test]
    public function shouldParseDatesLikePhpDoes(): void
    {
        $this->assertSame('2024-01-15', DateParser::parse('2024-01-15')->format('Y-m-d'));
        $this->assertSame('2024-01-15 10:30:00', DateParser::parse('2024-01-15 10:30')->format('Y-m-d H:i:s'));
        // A day that the month does not have is moved to the next month.
        $this->assertSame('2025-03-03', DateParser::parse('2025-02-31')->format('Y-m-d'));
        // Relative texts are accepted.
        $this->assertSame((new DateTimeImmutable('tomorrow'))->format('Y-m-d'), DateParser::parse('tomorrow')->format('Y-m-d'));
    }

    #[Test]
    public function shouldRejectATextThatIsNotADate(): void
    {
        $this->expectException(InvalidDateException::class);
        $this->expectExceptionMessage('Invalid date string: invalid-date.');

        DateParser::parse('invalid-date');
    }

    #[Test]
    public function shouldParseStrictAtTheStartOfTheDay(): void
    {
        $this->assertSame('2024-01-15 00:00:00', DateParser::parseStrict('2024-01-15')->format('Y-m-d H:i:s'));
        $this->assertSame('2024-01-15 00:00:00', DateParser::parseStrict('15/01/2024', 'd/m/Y')->format('Y-m-d H:i:s'));
    }

    #[Test]
    public function shouldReadTheFieldsWithFewerDigitsThanTheFormat(): void
    {
        // Reading is as tolerant as PHP is; format() gives the canonical form.
        $this->assertSame('2024-01-05', DateParser::parseStrict('2024-1-5')->format('Y-m-d'));
        $this->assertTrue(DateParser::isValid('2024-1-5'));
        $this->assertSame('0024-01-05', DateParser::parseStrict('24-01-05')->format('Y-m-d'));
        // What refuses them is reformat(), which writes.
        $this->assertNull(DateParser::reformat('2024-1-5'));
    }

    #[Test]
    #[DataProvider('provideInvalidStrictDates')]
    public function shouldRejectWhatIsNotExactlyADateInTheFormat(string $date, string $format): void
    {
        $this->expectException(InvalidDateException::class);

        DateParser::parseStrict($date, $format);
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function provideInvalidStrictDates(): array
    {
        return [
            'day that does not exist' => ['2025-02-31', 'Y-m-d'],
            'month 13' => ['2024-13-01', 'Y-m-d'],
            'other format' => ['2024-01-15', 'd/m/Y'],
            'not a date' => ['not a date', 'Y-m-d'],
            'relative text' => ['tomorrow', 'Y-m-d'],
        ];
    }

    #[Test]
    public function shouldGiveADateFromADateOrAText(): void
    {
        $date = new DateTimeImmutable('2024-01-15 10:30:00');

        $this->assertSame('2024-01-15 10:30:00', DateParser::ensure($date)->format('Y-m-d H:i:s'));
        $this->assertSame('2024-01-15 10:30:00', DateParser::ensure('2024-01-15 10:30')->format('Y-m-d H:i:s'));
        $this->assertSame('2024-01-15', DateParser::ensure(new DateTime('2024-01-15'))->format('Y-m-d'));
    }

    #[Test]
    #[DataProvider('provideValidationData')]
    public function shouldValidateDates(string $date, string $format, bool $expected): void
    {
        $this->assertSame($expected, DateParser::isValid($date, $format));
    }

    /**
     * @return array<string, array{string, string, bool}>
     */
    public static function provideValidationData(): array
    {
        return [
            'valid date standard format' => ['2024-01-15', 'Y-m-d', true],
            'valid date custom format' => ['15/01/2024', 'd/m/Y', true],
            'invalid day' => ['2024-02-30', 'Y-m-d', false],
            'invalid month' => ['2024-13-01', 'Y-m-d', false],
            'invalid format' => ['2024-01-15', 'd/m/Y', false],
            'non-date string' => ['not a date', 'Y-m-d', false],
        ];
    }

    #[Test]
    #[DataProvider('provideReformatData')]
    public function shouldReformatADate(string $date, string $format, ?string $expected): void
    {
        $this->assertSame($expected, DateParser::reformat($date, $format));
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
        ];
    }

    #[Test]
    public function shouldReformatWithTheDefaultFormat(): void
    {
        $this->assertSame('12/03/2023', DateParser::reformat('2023-03-12'));
        $this->assertSame('31/12/2022', DateParser::reformat('2022-12-31'));
        $this->assertSame('01/01/2020', DateParser::reformat('2020-01-01'));
    }

    #[Test]
    public function shouldNotReformatWhatIsNotInYearMonthDayFormat(): void
    {
        $this->assertNull(DateParser::reformat('2023-13-12'));
        $this->assertNull(DateParser::reformat('not-a-date'));
        $this->assertNull(DateParser::reformat('2023/03/12'));
        $this->assertNull(DateParser::reformat('2023.03.12'));
        $this->assertNull(DateParser::reformat('12/03/2023'));
    }

    #[Test]
    #[DataProvider('provideSerialNumberData')]
    public function shouldConvertFromASpreadsheetSerialNumber(int $serial, string $expected): void
    {
        $result = DateParser::fromSpreadsheetSerial($serial);

        $this->assertSame($expected, $result->format('Y-m-d'));
        $this->assertSame('00:00:00', $result->format('H:i:s'));
    }

    /**
     * The numbers are the ones that Excel gives to those dates.
     *
     * @return array<string, array{int, string}>
     */
    public static function provideSerialNumberData(): array
    {
        return [
            'first day of excel' => [1, '1900-01-01'],
            'last day before the one that does not exist' => [59, '1900-02-28'],
            'the day that does not exist (February 29, 1900)' => [60, '1900-02-28'],
            'first day after the one that does not exist' => [61, '1900-03-01'],
            'unix epoch' => [25569, '1970-01-01'],
            'year 2000' => [36526, '2000-01-01'],
            'regular date' => [44927, '2023-01-01'],
            'leap year date' => [45292, '2024-01-01'],
            'leap day' => [45351, '2024-02-29'],
            'end of month' => [45322, '2024-01-31'],
        ];
    }

    #[Test]
    #[DataProvider('providePeriodValidationData')]
    public function shouldValidatePeriods(int $period, int $yearFrom, int $yearTo, ?int $length, bool $expected): void
    {
        $this->assertSame($expected, DateParser::isValidPeriod($period, $yearFrom, $yearTo, $length));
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
            'any length year' => [2024, 2000, 2100, null, true],
            'any length month' => [202401, 2000, 2100, null, true],
            'five digits' => [20241, 2000, 2100, null, false],
            'seven digits' => [2024011, 2000, 2100, null, false],
        ];
    }

    #[Test]
    public function shouldValidateYearsAndMonthsWithTheDefaultRange(): void
    {
        $this->assertTrue(DateParser::isValidYearPeriod(2024));
        $this->assertFalse(DateParser::isValidYearPeriod(1999));
        $this->assertFalse(DateParser::isValidYearPeriod(2101));
        $this->assertFalse(DateParser::isValidYearPeriod(202401));
        $this->assertTrue(DateParser::isValidYearPeriod(1999, 1900, 2000));

        $this->assertTrue(DateParser::isValidMonthPeriod(202401));
        $this->assertFalse(DateParser::isValidMonthPeriod(202413));
        $this->assertFalse(DateParser::isValidMonthPeriod(199912));
        $this->assertFalse(DateParser::isValidMonthPeriod(210101));
        $this->assertFalse(DateParser::isValidMonthPeriod(2024));
        $this->assertTrue(DateParser::isValidMonthPeriod(199912, 1990, 2000));
    }
}
