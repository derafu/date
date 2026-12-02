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
use Derafu\Date\Service\Notation\HtmlDateNotation;
use Derafu\Date\Service\Notation\HtmlDateTimeLocalNotation;
use Derafu\Date\Service\Notation\HtmlGrammar;
use Derafu\Date\Service\Notation\HtmlMonthNotation;
use Derafu\Date\Service\Notation\HtmlTimeNotation;
use Derafu\Date\Service\Notation\HtmlWeekNotation;
use Derafu\Date\Support\WallTime;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\CoversTrait;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * Reading and writing the fields `date` and `datetime-local`: the standard says
 * which texts are valid and how they are normalized when they are written, and the
 * time zone is where the text is read.
 */
#[CoversClass(HtmlDateNotation::class)]
#[CoversClass(HtmlDateTimeLocalNotation::class)]
#[CoversTrait(HtmlGrammar::class)]
#[CoversClass(AbstractNotation::class)]
#[CoversClass(AbstractMomentNotation::class)]
#[CoversClass(WallTime::class)]
#[UsesClass(DateContext::class)]
#[UsesClass(HtmlMonthNotation::class)]
#[UsesClass(HtmlWeekNotation::class)]
#[UsesClass(HtmlTimeNotation::class)]
#[UsesClass(SkippedDateException::class)]
class HtmlNotationParseAndFormatTest extends TestCase
{
    private static function context(string $zone): DateContext
    {
        return new DateContext(new DateTimeZone($zone));
    }

    /**
     * @return array<string, array{string, string, string}>
     */
    public static function provideDates(): array
    {
        return [
            'a date' => ['America/Santiago', '2026-11-28', '2026-11-28T00:00:00-03:00'],
            'in another zone' => ['Asia/Tokyo', '2026-11-28', '2026-11-28T00:00:00+09:00'],
            'in UTC' => ['UTC', '2026-11-28', '2026-11-28T00:00:00+00:00'],
            'a day that has no midnight starts at its first hour' => ['America/Santiago', '2026-09-06', '2026-09-06T01:00:00-03:00'],
            'a day that starts with an hour that happens twice' => ['Africa/Tunis', '1977-09-24', '1977-09-24T00:00:00+02:00'],
            'the first year' => ['UTC', '0001-01-01', '0001-01-01T00:00:00+00:00'],
            'a year of five digits' => ['UTC', '12026-09-06', '12026-09-06T00:00:00+00:00'],
            'a year with zeros before it' => ['UTC', '00012026-09-06', '12026-09-06T00:00:00+00:00'],
            'a leap day' => ['UTC', '2024-02-29', '2024-02-29T00:00:00+00:00'],
        ];
    }

    #[Test]
    #[DataProvider('provideDates')]
    public function shouldReadADateAtTheStartOfItsDayInTheZoneOfTheContext(string $zone, string $text, string $expected): void
    {
        $notation = new HtmlDateNotation();

        $this->assertSame($expected, $notation->parse($text, self::context($zone))->format('c'));
        $this->assertTrue($notation->isValid($text, self::context($zone)));
    }

    #[Test]
    public function shouldRefuseADayThatTheZoneSkips(): void
    {
        $notation = new HtmlDateNotation();
        $context = self::context('Pacific/Apia');

        $this->assertTrue($notation->isValid('2011-12-30'));
        $this->assertFalse($notation->isValid('2011-12-30', $context));
        try {
            $notation->parse('2011-12-30', $context);
            $this->fail('A day that the zone skips must be refused.');
        } catch (SkippedDateException $e) {
            $this->assertSame('Pacific/Apia', $e->getZone());
        }
    }

    /**
     * @return array<string, array{string}>
     */
    public static function provideTextsThatAreNotDates(): array
    {
        return [
            'a day that the month does not have' => ['2026-02-30'],
            'a day of a year that is not leap' => ['2023-02-29'],
            'the year 0' => ['0000-01-01'],
            'a year of three digits' => ['999-01-01'],
            'a time' => ['2026-11-28T10:30'],
            'a month' => ['2026-11'],
            'a space at the end' => ['2026-11-28 '],
            'empty' => [''],
            'a text' => ['tomorrow'],
        ];
    }

    #[Test]
    #[DataProvider('provideTextsThatAreNotDates')]
    public function shouldNotReadWhatIsNotADate(string $text): void
    {
        $notation = new HtmlDateNotation();

        $this->assertFalse($notation->isValid($text));
        $this->assertFalse($notation->isValid($text, self::context('UTC')));
        try {
            $notation->parse($text, self::context('UTC'));
            $this->fail('A text that is not a date must be refused.');
        } catch (InvalidDateException $e) {
            $this->assertSame(sprintf('The date %s is not written in the notation HTML date.', $text), $e->getMessage());
            $this->assertNotInstanceOf(SkippedDateException::class, $e);
        }
    }

    #[Test]
    public function shouldRefuseAYearThatPhpCannotRepresentThoughTheStandardAcceptsIt(): void
    {
        $context = self::context('UTC');

        // A year of more digits than an integer has, the largest integer (that PHP reads as
        // another year) and the first year that its timestamps cannot hold.
        foreach (['99999999999999999999999', '9223372036854775807', '292277026597'] as $year) {
            foreach ([new HtmlDateNotation(), new HtmlDateTimeLocalNotation()] as $notation) {
                $text = $notation instanceof HtmlDateNotation ? "$year-12-31" : "$year-12-31T10:30";

                $this->assertTrue($notation->isValid($text), $text);
                $this->assertFalse($notation->isValid($text, $context), $text);
                try {
                    $notation->parse($text, $context);
                    $this->fail('A year that PHP cannot represent must be refused: ' . $text);
                } catch (InvalidDateException $e) {
                    $this->assertNotInstanceOf(SkippedDateException::class, $e);
                }
            }
        }
    }

    /**
     * @return array<string, array{string, string, string}>
     */
    public static function provideDatesAndTimes(): array
    {
        return [
            'with the T' => ['America/Santiago', '2026-11-28T10:30', '2026-11-28T10:30:00.000000-03:00'],
            'with a space' => ['America/Santiago', '2026-11-28 10:30', '2026-11-28T10:30:00.000000-03:00'],
            'with seconds' => ['UTC', '2026-11-28T10:30:15', '2026-11-28T10:30:15.000000+00:00'],
            'with one digit of fraction' => ['UTC', '2026-11-28T10:30:15.5', '2026-11-28T10:30:15.500000+00:00'],
            'with two digits of fraction' => ['UTC', '2026-11-28T10:30:15.12', '2026-11-28T10:30:15.120000+00:00'],
            'with three digits of fraction' => ['UTC', '2026-11-28T10:30:15.123', '2026-11-28T10:30:15.123000+00:00'],
            'midnight' => ['Asia/Tokyo', '2026-11-28T00:00', '2026-11-28T00:00:00.000000+09:00'],
            'the last minute of the day' => ['UTC', '2026-11-28T23:59:59.999', '2026-11-28T23:59:59.999000+00:00'],
            'a time that happens twice is the first one' => ['America/Santiago', '2026-04-04T23:30', '2026-04-04T23:30:00.000000-03:00'],
            'a year of five digits' => ['UTC', '12026-09-06T10:30', '12026-09-06T10:30:00.000000+00:00'],
            'a year with zeros before it' => ['UTC', '00012026-09-06T10:30', '12026-09-06T10:30:00.000000+00:00'],
        ];
    }

    #[Test]
    #[DataProvider('provideDatesAndTimes')]
    public function shouldReadADateAndATimeInTheZoneOfTheContext(string $zone, string $text, string $expected): void
    {
        $notation = new HtmlDateTimeLocalNotation();

        $this->assertSame($expected, $notation->parse($text, self::context($zone))->format('Y-m-d\TH:i:s.uP'));
        $this->assertTrue($notation->isValid($text, self::context($zone)));
    }

    #[Test]
    public function shouldRefuseATimeThatTheZoneSkips(): void
    {
        $notation = new HtmlDateTimeLocalNotation();
        $context = self::context('America/Santiago');

        $this->assertTrue($notation->isValid('2026-09-06T00:30'));
        $this->assertFalse($notation->isValid('2026-09-06T00:30', $context));
        try {
            $notation->parse('2026-09-06T00:30', $context);
            $this->fail('A time that the zone skips must be refused.');
        } catch (SkippedDateException $e) {
            $this->assertSame('America/Santiago', $e->getZone());
            $this->assertSame('The date 2026-09-06T00:30 does not exist in the time zone America/Santiago.', $e->getMessage());
        }
    }

    /**
     * @return array<string, array{string}>
     */
    public static function provideTextsThatAreNotDatesAndTimes(): array
    {
        return [
            'the hour 24' => ['2026-11-28T24:00'],
            'the minute 60' => ['2026-11-28T10:60'],
            'the second 60' => ['2026-11-28T10:30:60'],
            'four digits of fraction' => ['2026-11-28T10:30:15.1234'],
            'a fraction without seconds' => ['2026-11-28T10:30.5'],
            'only the hour' => ['2026-11-28T10'],
            'a zone' => ['2026-11-28T10:30Z'],
            'a day that does not exist' => ['2026-02-30T10:30'],
            'a date' => ['2026-11-28'],
            'a line break at the end' => ["2026-11-28T10:30\n"],
        ];
    }

    #[Test]
    #[DataProvider('provideTextsThatAreNotDatesAndTimes')]
    public function shouldNotReadWhatIsNotADateAndATime(string $text): void
    {
        $notation = new HtmlDateTimeLocalNotation();

        $this->assertFalse($notation->isValid($text));
        $this->assertFalse($notation->isValid($text, self::context('UTC')));
        try {
            $notation->parse($text, self::context('UTC'));
            $this->fail('A text that is not a date and a time must be refused.');
        } catch (InvalidDateException $e) {
            $this->assertSame(sprintf('The date %s is not written in the notation HTML datetime-local.', $text), $e->getMessage());
        }
    }

    /**
     * @return array<string, array{string, string, string}>
     */
    public static function provideDatesToWrite(): array
    {
        return [
            'the day of the clock of the date, not the one in UTC' => ['2026-11-28 01:00:00+09:00', '2026-11-28', '2026-11-28T01:00'],
            'a date without seconds' => ['2026-11-28 10:30:00+00:00', '2026-11-28', '2026-11-28T10:30'],
            'the seconds, when they are not zero' => ['2026-11-28 10:30:15+00:00', '2026-11-28', '2026-11-28T10:30:15'],
            'a fraction of one digit has the seconds' => ['2026-11-28 10:30:00.5+00:00', '2026-11-28', '2026-11-28T10:30:00.5'],
            'a fraction of three digits' => ['2026-11-28 10:30:15.123+00:00', '2026-11-28', '2026-11-28T10:30:15.123'],
            'a fraction without the zeros at the end' => ['2026-11-28 10:30:15.120+00:00', '2026-11-28', '2026-11-28T10:30:15.12'],
            'the first year' => ['0001-01-01 00:00:00+00:00', '0001-01-01', '0001-01-01T00:00'],
        ];
    }

    #[Test]
    #[DataProvider('provideDatesToWrite')]
    public function shouldWriteADateAsTheStandardNormalizesIt(string $date, string $day, string $dateAndTime): void
    {
        $date = new DateTimeImmutable($date);

        $this->assertSame($day, (new HtmlDateNotation())->format($date));
        $this->assertSame($dateAndTime, (new HtmlDateTimeLocalNotation())->format($date));
        $this->assertTrue((new HtmlDateNotation())->isValid($day));
        $this->assertTrue((new HtmlDateTimeLocalNotation())->isValid($dateAndTime));
    }

    #[Test]
    #[DataProvider('provideDatesToWrite')]
    public function shouldReadAgainTheClockOfTheDateThatItWrote(string $date, string $day, string $dateAndTime): void
    {
        $date = new DateTimeImmutable($date);
        $context = new DateContext($date->getTimezone());

        $read = (new HtmlDateTimeLocalNotation())->parse((new HtmlDateTimeLocalNotation())->format($date), $context);

        $this->assertSame($date->format('Y-m-d H:i:s.u'), $read->format('Y-m-d H:i:s.u'));
        $this->assertSame($date->getTimestamp(), $read->getTimestamp());
        $this->assertSame($day, (new HtmlDateNotation())->parse($day, $context)->format('Y-m-d'));
    }

    /**
     * @return array<string, array{DateTimeImmutable, string}>
     */
    public static function provideDatesThatCannotBeWritten(): array
    {
        $utc = new DateTimeZone('UTC');
        $base = new DateTimeImmutable('2026-01-01', $utc);

        return [
            'the year 0' => [$base->setDate(0, 1, 1), 'The year of the date'],
            'a year before 0' => [$base->setDate(-5, 1, 1), 'The year of the date'],
        ];
    }

    #[Test]
    #[DataProvider('provideDatesThatCannotBeWritten')]
    public function shouldRefuseADateWhoseYearTheStandardCannotWrite(DateTimeImmutable $date, string $reason): void
    {
        foreach ([new HtmlDateNotation(), new HtmlDateTimeLocalNotation()] as $notation) {
            try {
                $notation->format($date);
                $this->fail('A year before 1 must be refused.');
            } catch (InvalidDateException $e) {
                $this->assertStringContainsString($reason, $e->getMessage());
            }
        }
    }

    #[Test]
    public function shouldRefuseADateWithMoreThanMillisecondsInsteadOfWritingItWithFewerDigits(): void
    {
        // Every smaller part of the second, down to the first digit after the millisecond.
        foreach (['.123456', '.123400', '.123450', '.000100', '.000010', '.000001'] as $fraction) {
            $date = new DateTimeImmutable('2026-11-28 10:30:15' . $fraction, new DateTimeZone('UTC'));

            try {
                (new HtmlDateTimeLocalNotation())->format($date);
                $this->fail('A date with a smaller part of the second than the millisecond must be refused: ' . $fraction);
            } catch (InvalidDateException $e) {
                $this->assertStringContainsString('a smaller part of the second', $e->getMessage(), $fraction);
                $this->assertStringContainsString('HTML datetime-local', $e->getMessage(), $fraction);
            }
            // The day does not have the fraction.
            $this->assertSame('2026-11-28', (new HtmlDateNotation())->format($date));
        }
    }

    #[Test]
    public function shouldGiveTheSameAnswerWithAContextThatWithoutItWhenTheNotationDoesNotRead(): void
    {
        $context = self::context('America/Santiago');

        foreach ([
            [new HtmlMonthNotation(), '2026-09', '2026-13'],
            [new HtmlWeekNotation(), '2026-W36', '2026-W54'],
            [new HtmlTimeNotation(), '00:30', '24:00'],
        ] as [$notation, $valid, $invalid]) {
            $this->assertTrue($notation->isValid($valid));
            $this->assertTrue($notation->isValid($valid, $context));
            $this->assertFalse($notation->isValid($invalid));
            $this->assertFalse($notation->isValid($invalid, $context));
        }
    }

    #[Test]
    public function shouldWriteAYearOfFiveDigitsAndReadItAgain(): void
    {
        $utc = new DateTimeZone('UTC');
        $date = (new DateTimeImmutable('2026-09-06 10:30:00', $utc))->setDate(12026, 9, 6);

        $this->assertSame('12026-09-06', (new HtmlDateNotation())->format($date));
        $this->assertSame('12026-09-06T10:30', (new HtmlDateTimeLocalNotation())->format($date));
        $this->assertSame(
            $date->getTimestamp(),
            (new HtmlDateTimeLocalNotation())->parse('12026-09-06T10:30', new DateContext($utc))->getTimestamp()
        );
    }
}
