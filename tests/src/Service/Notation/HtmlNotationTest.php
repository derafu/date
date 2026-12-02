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
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * Every case is a rule of the "valid ... string" of the HTML standard ("Dates
 * and times"), not what the code does.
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
class HtmlNotationTest extends TestCase
{
    /**
     * @return array<string, array{string, bool}>
     */
    public static function provideMonths(): array
    {
        return [
            // Four or more digits for the year, greater than zero; two digits for the month, 1 to 12.
            'a month' => ['2026-11', true],
            'january' => ['2026-01', true],
            'december' => ['2026-12', true],
            'the first year' => ['0001-01', true],
            'a year of five digits' => ['12026-11', true],
            'a year of more digits than an integer has' => ['99999999999999999999999-12', true],
            'a year of three digits' => ['999-11', false],
            'the year 0' => ['0000-11', false],
            'the year 0 with five digits' => ['00000-11', false],
            'the month 0' => ['2026-00', false],
            'the month 13' => ['2026-13', false],
            'one digit for the month' => ['2026-1', false],
            'a day' => ['2026-11-28', false],
            'a line break at the end' => ["2026-11\n", false],
            'a space at the end' => ['2026-11 ', false],
            'a digit that is not ASCII' => ["٢٠٢٦-١١", false],
            'empty' => ['', false],
        ];
    }

    #[Test]
    #[DataProvider('provideMonths')]
    public function shouldValidateAMonth(string $text, bool $expected): void
    {
        $this->assertSame($expected, (new HtmlMonthNotation())->isValid($text));
    }

    /**
     * @return array<string, array{string, bool}>
     */
    public static function provideDates(): array
    {
        return [
            // A valid month, a hyphen and two digits for the day, from 1 to the days of the month of the year.
            'a date' => ['2026-11-28', true],
            'the last day of a month of 31 days' => ['2026-01-31', true],
            'the last day of a month of 30 days' => ['2026-04-30', true],
            'the first day' => ['2026-11-01', true],
            'a leap day' => ['2024-02-29', true],
            'a leap day of a year divisible by 400' => ['2000-02-29', true],
            'a leap day of a year divisible by 100 and not by 400' => ['1900-02-29', false],
            'the day after the last of a month of 30 days' => ['2026-04-31', false],
            'the day 29 of february of a year that is not leap' => ['2026-02-29', false],
            'the day 30 of february' => ['2024-02-30', false],
            'the day 0' => ['2026-11-00', false],
            'the day 32' => ['2026-01-32', false],
            'the month 13' => ['2026-13-01', false],
            'the month 0' => ['2026-00-01', false],
            'the year 0' => ['0000-01-01', false],
            'the first year' => ['0001-01-01', true],
            'a year of five digits' => ['12026-11-28', true],
            'a leap day of a year of five digits' => ['12024-02-29', true],
            'a leap day of the year 10000' => ['10000-02-29', true],
            'a leap day of a year of five digits that is not' => ['12100-02-29', false],
            'a leap day of a year of five digits divisible by 400' => ['12400-02-29', true],
            'a year of three digits' => ['999-11-28', false],
            'one digit for the day' => ['2026-11-8', false],
            'slashes' => ['2026/11/28', false],
            'a time' => ['2026-11-28T10:30', false],
            'a line break at the end' => ["2026-11-28\n", false],
            'empty' => ['', false],
        ];
    }

    #[Test]
    #[DataProvider('provideDates')]
    public function shouldValidateADate(string $text, bool $expected): void
    {
        $this->assertSame($expected, (new HtmlDateNotation())->isValid($text));
    }

    /**
     * @return array<string, array{string, bool}>
     */
    public static function provideWeeks(): array
    {
        return [
            // Four or more digits for the year, "-W", and two digits for the week, from 1 to the weeks of the week-year.
            'the first week' => ['2026-W01', true],
            'the week 52' => ['2025-W52', true],
            'the week 53 of a year that starts on a Thursday' => ['2026-W53', true],
            'the week 53 of a leap year that starts on a Wednesday' => ['2020-W53', true],
            'the week 53 of a year that does not have it' => ['2025-W53', false],
            'the week 53 of another year that does not have it' => ['2024-W53', false],
            'the week 53 of a year of five digits that starts on a Thursday' => ['10004-W53', true],
            'the week 0' => ['2026-W00', false],
            'the week 54' => ['2026-W54', false],
            'the year 0' => ['0000-W01', false],
            'a year of five digits' => ['12026-W01', true],
            'a year of three digits' => ['999-W01', false],
            'one digit for the week' => ['2026-W1', false],
            'without the hyphen' => ['2026W01', false],
            'lower case' => ['2026-w01', false],
            'a line break at the end' => ["2026-W01\n", false],
            'a date' => ['2026-11-28', false],
            'empty' => ['', false],
        ];
    }

    #[Test]
    #[DataProvider('provideWeeks')]
    public function shouldValidateAWeek(string $text, bool $expected): void
    {
        $this->assertSame($expected, (new HtmlWeekNotation())->isValid($text));
    }

    /**
     * @return array<string, array{string, bool}>
     */
    public static function provideTimes(): array
    {
        return [
            // Hour 00-23, minute 00-59, optionally ":SS" (00-59) and, only after the seconds, "." and one to three digits.
            'the hour and the minute' => ['10:30', true],
            'midnight' => ['00:00', true],
            'the last minute' => ['23:59', true],
            'with seconds' => ['10:30:15', true],
            'with zero seconds' => ['10:30:00', true],
            'the last second' => ['23:59:59', true],
            'a fraction of one digit' => ['10:30:15.5', true],
            'a fraction of two digits' => ['10:30:15.12', true],
            'a fraction of three digits' => ['10:30:15.123', true],
            'a fraction of zeros' => ['10:30:15.000', true],
            'a fraction of four digits' => ['10:30:15.1234', false],
            'a fraction without digits' => ['10:30:15.', false],
            'a fraction without seconds' => ['10:30.5', false],
            'a comma for the fraction' => ['10:30:15,5', false],
            'the hour 24' => ['24:00', false],
            'the minute 60' => ['10:60', false],
            'the second 60' => ['10:30:60', false],
            'the second 61' => ['10:30:61', false],
            'one digit for the hour' => ['1:30', false],
            'one digit for the minute' => ['10:3', false],
            'only the hour' => ['10', false],
            'a colon at the end' => ['10:30:', false],
            'a space at the end' => ['10:30 ', false],
            'a line break at the end' => ["10:30\n", false],
            'with a zone' => ['10:30Z', false],
            'with an offset' => ['10:30+03:00', false],
            'empty' => ['', false],
        ];
    }

    #[Test]
    #[DataProvider('provideTimes')]
    public function shouldValidateATime(string $text, bool $expected): void
    {
        $this->assertSame($expected, (new HtmlTimeNotation())->isValid($text));
    }

    /**
     * @return array<string, array{string, bool}>
     */
    public static function provideLocalDateTimes(): array
    {
        return [
            // A valid date, a "T" or a space, and a valid time.
            'a date and a time' => ['2026-11-28T10:30', true],
            'with seconds' => ['2026-11-28T10:30:15', true],
            'with a fraction of one digit' => ['2026-11-28T10:30:15.5', true],
            'with a fraction of three digits' => ['2026-11-28T10:30:15.123', true],
            'a space instead of the T' => ['2026-11-28 10:30', true],
            'a space with seconds and a fraction' => ['2026-11-28 10:30:15.123', true],
            'a leap day' => ['2024-02-29T00:00', true],
            'the first year' => ['0001-01-01T00:00', true],
            'a year of five digits' => ['12026-11-28T10:30', true],
            'a leap day of a year of five digits' => ['12024-02-29T10:30', true],
            'a leap day of a year of five digits that is not' => ['12100-02-29T10:30', false],
            'a year of more digits than an integer has' => ['99999999999999999999999-12-31T23:59:59.999', true],
            'a time that some zone skips' => ['2026-09-06T00:30', true],
            'a time that some zone has twice' => ['2026-04-04T23:30', true],
            'a lower case t' => ['2026-11-28t10:30', false],
            'another separator' => ['2026-11-28_10:30', false],
            'two spaces' => ['2026-11-28  10:30', false],
            'a fraction of four digits' => ['2026-11-28T10:30:15.1234', false],
            'a fraction without seconds' => ['2026-11-28T10:30.5', false],
            'the hour 24' => ['2026-11-28T24:00', false],
            'the second 60' => ['2026-11-28T10:30:60', false],
            'a day that the month does not have' => ['2026-02-30T10:30', false],
            'a leap day of a year that is not' => ['2026-02-29T10:30', false],
            'the month 13' => ['2026-13-01T10:30', false],
            'the year 0' => ['0000-01-01T10:30', false],
            'a year of three digits' => ['999-11-28T10:30', false],
            'with a zone' => ['2026-11-28T10:30Z', false],
            'with an offset' => ['2026-11-28T10:30+03:00', false],
            'without a time' => ['2026-11-28', false],
            'without a date' => ['T10:30', false],
            'a line break at the end' => ["2026-11-28T10:30\n", false],
            'empty' => ['', false],
        ];
    }

    #[Test]
    #[DataProvider('provideLocalDateTimes')]
    public function shouldValidateALocalDateAndTime(string $text, bool $expected): void
    {
        $this->assertSame($expected, (new HtmlDateTimeLocalNotation())->isValid($text));
    }
}
