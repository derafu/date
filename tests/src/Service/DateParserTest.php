<?php

declare(strict_types=1);

/**
 * Derafu: Date - Months, periods, working days, date parsing and translatable date messages.
 *
 * Copyright (c) 2026 Esteban De La Fuente Rubio / Derafu <https://www.derafu.dev>
 * Licensed under the MIT License.
 * See LICENSE file for more details.
 */

namespace Derafu\TestsDate\Service;

use DateTime;
use DateTimeImmutable;
use DateTimeZone;
use Derafu\Date\Contract\DateParserInterface;
use Derafu\Date\Exception\InvalidDateException;
use Derafu\Date\Exception\SkippedDateException;
use Derafu\Date\Service\DateContext;
use Derafu\Date\Service\DateParser;
use Derafu\Date\Service\FixedClock;
use Derafu\Date\Service\SystemClock;
use Derafu\Date\Support\DateNotation;
use Derafu\TestsDate\Fixture\DefaultZone;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(DateParser::class)]
#[UsesClass(DateContext::class)]
#[UsesClass(SystemClock::class)]
#[UsesClass(FixedClock::class)]
#[UsesClass(SkippedDateException::class)]
#[UsesClass(DateNotation::class)]
class DateParserTest extends TestCase
{
    private function parser(string $zone = 'UTC'): DateParserInterface
    {
        return new DateParser(new DateContext(new DateTimeZone($zone)));
    }

    /**
     * November 28, 2026 at the start of the day, in each zone.
     *
     * @return array<string, array{string, int, string}>
     */
    public static function provideZones(): array
    {
        return [
            'origin' => ['UTC', 1795824000, '+00:00'],
            'behind, with daylight saving time' => ['America/Santiago', 1795834800, '-03:00'],
            'ahead' => ['Asia/Tokyo', 1795791600, '+09:00'],
        ];
    }

    #[Test]
    #[DataProvider('provideZones')]
    public function shouldReadATextWithoutAZoneInTheZoneOfTheParser(string $zone, int $timestamp, string $offset): void
    {
        foreach (DefaultZone::ALL as $default) {
            $date = DefaultZone::run($default, fn (): DateTimeImmutable => $this->parser($zone)->parse('2026-11-28'));

            $this->assertSame($timestamp, $date->getTimestamp());
            $this->assertSame($zone, $date->getTimezone()->getName());
            $this->assertSame($offset, $date->format('P'));
        }
    }

    #[Test]
    public function shouldReadATextWithoutAZoneInTheDefaultZoneOfPhpWithoutAContext(): void
    {
        foreach (DefaultZone::ALL as $zone) {
            $date = DefaultZone::run($zone, static fn (): DateTimeImmutable => (new DateParser())->parse('2026-11-28'));

            $this->assertSame($zone, $date->getTimezone()->getName());
        }
    }

    #[Test]
    public function shouldKeepTheZoneOfATextThatHasOne(): void
    {
        $parser = $this->parser('America/Santiago');

        $this->assertSame('2026-11-28T10:00:00+00:00', $parser->parse('2026-11-28T10:00:00Z')->format('c'));
        $this->assertSame('2026-11-28T10:00:00+09:00', $parser->parse('2026-11-28T10:00:00+09:00')->format('c'));
    }

    #[Test]
    public function shouldParseDatesLikePhpDoes(): void
    {
        $parser = $this->parser();

        $this->assertSame('2024-01-15', $parser->parse('2024-01-15')->format('Y-m-d'));
        $this->assertSame('2024-01-15 10:30:00', $parser->parse('2024-01-15 10:30')->format('Y-m-d H:i:s'));
        // A day that the month does not have is moved to the next month.
        $this->assertSame('2025-03-03', $parser->parse('2025-02-31')->format('Y-m-d'));
    }

    #[Test]
    public function shouldReadARelativeTextInTheZoneOfTheParser(): void
    {
        foreach (['Pacific/Kiritimati', 'Pacific/Pago_Pago'] as $zone) {
            $this->assertSame(
                (new DateTimeImmutable('today', new DateTimeZone($zone)))->format('Y-m-d H:i:s e'),
                $this->parser($zone)->parse('today')->format('Y-m-d H:i:s e')
            );
        }
    }

    private function parserAt(string $zone, string $now): DateParser
    {
        return new DateParser(new DateContext(new DateTimeZone($zone), new FixedClock($now)));
    }

    /**
     * Texts that do not say the whole day, read against a clock.
     *
     * @return array<string, array{string, string, string, string}>
     */
    public static function provideTextsReadAgainstTheClock(): array
    {
        $noon = '2024-01-15T12:00:00+00:00';
        $late = '2026-11-28T23:30:00-03:00';

        return [
            'tomorrow' => ['UTC', $noon, 'tomorrow', '2024-01-16T00:00:00+00:00'],
            'now' => ['UTC', $noon, 'now', '2024-01-15T12:00:00+00:00'],
            'a change that keeps the time' => ['UTC', $noon, '+1 week 2 days', '2024-01-24T12:00:00+00:00'],
            'a day of the week' => ['UTC', $noon, 'next monday', '2024-01-22T00:00:00+00:00'],
            'the day of the week of today' => ['UTC', $noon, 'monday 10:00', '2024-01-15T10:00:00+00:00'],
            'a time' => ['UTC', $noon, '10:00', '2024-01-15T10:00:00+00:00'],
            'the first day of the next month' => ['UTC', $noon, 'first day of next month', '2024-02-01T12:00:00+00:00'],
            'a day and a month, in the year of the clock' => ['UTC', '2031-03-01T10:00:00+00:00', 'June 5', '2031-06-05T00:00:00+00:00'],
            'a day, a month and a time' => ['UTC', '2031-03-01T10:00:00+00:00', 'June 5 10:30', '2031-06-05T10:30:00+00:00'],
            'a year alone keeps the day and the time of the clock, as PHP reads it' => ['UTC', '2031-03-01T10:15:20+00:00', '1999', '1999-03-01T10:15:20+00:00'],
            'a month, in the year of the clock' => ['UTC', '2031-03-01T10:00:00+00:00', 'last day of february', '2031-02-28T00:00:00+00:00'],
            'the last day of february of a leap year' => ['UTC', '2028-02-10T08:00:00+00:00', 'last day of february', '2028-02-29T00:00:00+00:00'],
            'tomorrow, in a zone that is ahead of the clock' => ['Asia/Tokyo', $late, 'tomorrow', '2026-11-30T00:00:00+09:00'],
            'tomorrow, in the zone of the clock' => ['America/Santiago', $late, 'tomorrow', '2026-11-29T00:00:00-03:00'],
            'tomorrow, in the zone that the clock is already in the next day' => ['UTC', $late, 'tomorrow', '2026-11-30T00:00:00+00:00'],
            'today' => ['America/Santiago', $late, 'today', '2026-11-28T00:00:00-03:00'],
            'tomorrow, on a day that has no midnight' => ['America/Santiago', '2026-09-05T23:30:00-04:00', 'tomorrow', '2026-09-06T01:00:00-03:00'],
            'a change that crosses a change of time' => ['America/Santiago', '2026-09-05T23:30:00-04:00', '+1 day', '2026-09-06T23:30:00-03:00'],
        ];
    }

    #[Test]
    #[DataProvider('provideTextsReadAgainstTheClock')]
    public function shouldReadATextThatDoesNotSayTheWholeDayAgainstTheClock(string $zone, string $now, string $text, string $expected): void
    {
        $parser = $this->parserAt($zone, $now);

        foreach (DefaultZone::ALL as $default) {
            $result = DefaultZone::run($default, static fn (): DateTimeImmutable => $parser->parse($text));

            $this->assertSame($expected, $result->format('c'));
        }
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function provideTextsThatSayTheDay(): array
    {
        return [
            'a date' => ['2026-11-28', '2026-11-28T00:00:00+00:00'],
            'a date and a change' => ['2026-01-01 +1 week', '2026-01-08T00:00:00+00:00'],
            'a month and a year' => ['jun 2027', '2027-06-01T00:00:00+00:00'],
            'the last day of a month of a year' => ['last day of february 2027', '2027-02-28T00:00:00+00:00'],
            'a timestamp' => ['@1700000000', '2023-11-14T22:13:20+00:00'],
            'a date and its offset' => ['2026-11-28T10:00:00+09:00', '2026-11-28T10:00:00+09:00'],
            'a day that the month does not have' => ['2025-02-31', '2025-03-03T00:00:00+00:00'],
        ];
    }

    #[Test]
    #[DataProvider('provideTextsThatSayTheDay')]
    public function shouldReadATextThatSaysTheDayWhateverTheClockIs(string $text, string $expected): void
    {
        $parser = $this->parserAt('UTC', '2031-03-01T10:00:00+00:00');

        $this->assertSame($expected, $parser->parse($text)->format('c'));
    }

    #[Test]
    #[DataProvider('provideTextsWithAZoneAndWithoutTheDay')]
    public function shouldRefuseATextThatDoesNotSayTheWholeDayAndSaysAZone(string $text): void
    {
        $this->expectException(InvalidDateException::class);
        $this->expectExceptionMessage(sprintf(
            'The date %s does not say the whole day and it says a time zone, so it cannot be read against the clock.',
            $text
        ));

        $this->parserAt('UTC', '2031-03-01T10:00:00+00:00')->parse($text);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function provideTextsWithAZoneAndWithoutTheDay(): array
    {
        return [
            'tomorrow in a zone' => ['tomorrow UTC'],
            'a time with an offset' => ['10:00 +09:00'],
            'a day and a month in a named zone' => ['June 5 Asia/Tokyo'],
        ];
    }

    #[Test]
    #[DataProvider('provideEmptyTexts')]
    public function shouldRefuseAnEmptyText(string $text): void
    {
        $this->expectException(InvalidDateException::class);
        $this->expectExceptionMessage(sprintf('Invalid date string: %s. The text is empty.', $text));

        $this->parser()->parse($text);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function provideEmptyTexts(): array
    {
        return [
            'nothing' => [''],
            'spaces' => ['   '],
        ];
    }

    #[Test]
    public function shouldRefuseATextThatPhpDoesNotRead(): void
    {
        $this->expectException(InvalidDateException::class);
        $this->expectExceptionMessage('Invalid date string: dec 31 noon.');

        $this->parser()->parse('dec 31 noon');
    }

    #[Test]
    public function shouldRejectATextThatIsNotADate(): void
    {
        $this->expectException(InvalidDateException::class);
        $this->expectExceptionMessage('Invalid date string: invalid-date.');

        $this->parser()->parse('invalid-date');
    }

    #[Test]
    #[DataProvider('provideZones')]
    public function shouldParseStrictAtTheStartOfTheDay(string $zone, int $timestamp, string $offset): void
    {
        $parser = $this->parser($zone);

        foreach (DefaultZone::ALL as $default) {
            $date = DefaultZone::run($default, static fn (): DateTimeImmutable => $parser->parseStrict('2026-11-28'));

            $this->assertSame($timestamp, $date->getTimestamp());
            $this->assertSame('2026-11-28 00:00:00', $date->format('Y-m-d H:i:s'));
            $this->assertSame($offset, $date->format('P'));
        }
        $this->assertSame(
            '2024-01-15 00:00:00',
            $parser->parseStrict('15/01/2024', 'd/m/Y')->format('Y-m-d H:i:s')
        );
    }

    #[Test]
    public function shouldReadTheFieldsWithFewerDigitsThanTheFormat(): void
    {
        $parser = $this->parser();

        // Reading is as tolerant as PHP is; format() gives the canonical form.
        $this->assertSame('2024-01-05', $parser->parseStrict('2024-1-5')->format('Y-m-d'));
        $this->assertTrue($parser->isValid('2024-1-5'));
        $this->assertSame('0024-01-05', $parser->parseStrict('24-01-05')->format('Y-m-d'));
    }

    #[Test]
    #[DataProvider('provideInvalidStrictDates')]
    public function shouldRejectWhatIsNotExactlyADateInTheFormat(string $date, string $format): void
    {
        try {
            $this->parser()->parseStrict($date, $format);
            $this->fail('A text that is not a date in the format must be refused.');
        } catch (InvalidDateException $e) {
            $this->assertSame(sprintf('The date %s is not valid in the format %s.', $date, $format), $e->getMessage());
            // It is a text that is wrong, not a date that the zone skips.
            $this->assertNotInstanceOf(SkippedDateException::class, $e);
        }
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

    /**
     * Times that a zone skips when the clocks go forward, and days that it
     * skips: PHP moves them forward without saying it.
     *
     * @return array<string, array{string, string, string}>
     */
    public static function provideDatesThatTheZoneDoesNotHave(): array
    {
        return [
            'hour skipped' => ['America/Santiago', '2026-09-06 00:30', 'Y-m-d H:i'],
            'hour skipped, with the hours alone' => ['America/Santiago', '2026-09-06 00', 'Y-m-d H'],
            'hour skipped, in 12 hours' => ['America/Santiago', '2026-09-06 12:30 AM', 'Y-m-d g:i A'],
            'hour skipped, with seconds' => ['America/Santiago', '2026-09-06 00:30:15.123456', 'Y-m-d H:i:s.u'],
            'half an hour skipped' => ['Australia/Lord_Howe', '2026-10-04 02:10', 'Y-m-d H:i'],
            'day skipped' => ['Pacific/Apia', '2011-12-30', 'Y-m-d'],
            'day skipped, at the turn of the year' => ['Pacific/Kiritimati', '1994-12-31', 'Y-m-d'],
            'hour of a day skipped' => ['Pacific/Kiritimati', '1994-12-31 12:00', 'Y-m-d H:i'],
        ];
    }

    #[Test]
    #[DataProvider('provideDatesThatTheZoneDoesNotHave')]
    public function shouldRejectADateThatTheZoneDoesNotHave(string $zone, string $date, string $format): void
    {
        $parser = $this->parser($zone);

        $this->assertFalse($parser->isValid($date, $format));
        try {
            $parser->parseStrict($date, $format);
            $this->fail('A date that the zone skips must be refused.');
        } catch (SkippedDateException $e) {
            $this->assertSame(sprintf('The date %s does not exist in the time zone %s.', $date, $zone), $e->getMessage());
            $this->assertSame($zone, $e->getZone());
        }
    }

    #[Test]
    public function shouldRejectATimeThatTheZoneOfTheTextDoesNotHave(): void
    {
        // The zone of the text is the one that skips the time, not the parser's.
        $parser = $this->parser();

        $this->assertFalse($parser->isValid('2026-09-06 00:30 America/Santiago', 'Y-m-d H:i e'));
        try {
            $parser->parseStrict('2026-09-06 00:30 America/Santiago', 'Y-m-d H:i e');
            $this->fail('A time that the zone of the text skips must be refused.');
        } catch (SkippedDateException $e) {
            $this->assertSame(
                'The date 2026-09-06 00:30 America/Santiago does not exist in the time zone America/Santiago.',
                $e->getMessage()
            );
            $this->assertSame('America/Santiago', $e->getZone());
        }
    }

    /**
     * The same dates exist where the zone does not skip them.
     *
     * @return array<string, array{string, string, string, string}>
     */
    public static function provideDatesThatTheZoneHas(): array
    {
        return [
            'same text in a zone without the change' => ['UTC', '2026-09-06 00:30', 'Y-m-d H:i', '2026-09-06T00:30:00+00:00'],
            'same text in other zone' => ['Asia/Tokyo', '2026-09-06 00:30', 'Y-m-d H:i', '2026-09-06T00:30:00+09:00'],
            'hour after the one skipped' => ['America/Santiago', '2026-09-06 01:30', 'Y-m-d H:i', '2026-09-06T01:30:00-03:00'],
            'with seconds' => ['America/Santiago', '2026-09-05 00:30:15.123456', 'Y-m-d H:i:s.u', '2026-09-05T00:30:15-04:00'],
            'day that has no midnight starts at its first hour' => ['America/Santiago', '2026-09-06', 'Y-m-d', '2026-09-06T01:00:00-03:00'],
            'month that has no midnight on its first day' => ['Africa/Cairo', '2014-08-01', 'Y-m-d', '2014-08-01T01:00:00+03:00'],
            'time that happens twice is the first one' => ['America/Santiago', '2026-04-04 23:30', 'Y-m-d H:i', '2026-04-04T23:30:00-03:00'],
            'time alone' => ['UTC', '00:30', 'H:i', '1970-01-01T00:30:00+00:00'],
            'timestamp' => ['America/Santiago', '1788669000', 'U', '2026-09-06T04:30:00+00:00'],
            'text with an offset' => ['UTC', '2026-09-06T00:30:00-03:00', 'Y-m-d\TH:i:sP', '2026-09-06T00:30:00-03:00'],
            'text with a zone that has the time' => ['America/Santiago', '2026-09-06 00:30 UTC', 'Y-m-d H:i e', '2026-09-06T00:30:00+00:00'],
        ];
    }

    #[Test]
    #[DataProvider('provideDatesThatTheZoneHas')]
    public function shouldAcceptADateThatTheZoneHas(string $zone, string $date, string $format, string $expected): void
    {
        $parser = $this->parser($zone);

        $this->assertTrue($parser->isValid($date, $format));
        $this->assertSame($expected, $parser->parseStrict($date, $format)->format('Y-m-d\TH:i:sP'));
    }

    #[Test]
    public function shouldRefuseATextWithANullByteInsteadOfFailingWithAnErrorOfPhp(): void
    {
        $parser = $this->parser();

        foreach (["2026-11-28\0", "\0", "2026-\0-28"] as $text) {
            $this->assertFalse($parser->isValid($text));
            try {
                $parser->parseStrict($text);
                $this->fail('A text with a null byte must be refused.');
            } catch (InvalidDateException $e) {
                $this->assertNotInstanceOf(SkippedDateException::class, $e);
            }
        }
        $this->assertFalse($parser->isValid('2026-11-28', "Y-m-d\0"));
    }

    /**
     * Days that start with an hour that happens twice, when the clocks go back at
     * the start of the day. PHP gives the second occurrence for some of them
     * (Tunis, Casey, Amman, Vostok) and the first for others (Havana): the start
     * of the day is the first one.
     *
     * @return array<string, array{string, string, string}>
     */
    public static function provideDaysThatStartWithARepeatedHour(): array
    {
        return [
            'Tunis, the clocks go back an hour' => ['Africa/Tunis', '1977-09-24', '1977-09-24T00:00:00+02:00'],
            'Casey, the clocks go back three hours' => ['Antarctica/Casey', '2019-03-17', '2019-03-17T00:00:00+11:00'],
            'Amman' => ['Asia/Amman', '2015-10-30', '2015-10-30T00:00:00+03:00'],
            'Vostok, the clocks go back two hours' => ['Antarctica/Vostok', '2023-12-18', '2023-12-18T00:00:00+07:00'],
            'Havana, that PHP reads right' => ['America/Havana', '2026-11-01', '2026-11-01T00:00:00-04:00'],
        ];
    }

    #[Test]
    #[DataProvider('provideDaysThatStartWithARepeatedHour')]
    public function shouldReadAHourThatHappensTwiceAsItsFirstOccurrence(string $zone, string $day, string $first): void
    {
        $parser = $this->parser($zone);

        $this->assertSame($first, $parser->parseStrict($day)->format('c'));
        $this->assertSame($first, $parser->parse($day)->format('c'));
        $this->assertSame($first, $parser->parseIso8601($day)->format('c'));
        $this->assertSame($first, $parser->ensure($day)->format('c'));
        $this->assertSame($first, $parser->parseStrict($day . ' 00:00', 'Y-m-d H:i')->format('c'));
    }

    #[Test]
    public function shouldKeepTheMicrosecondsWhenItMovesAnHourToItsFirstOccurrence(): void
    {
        $date = $this->parser('Africa/Tunis')->parseStrict('1977-09-24 00:30:15.123456', 'Y-m-d H:i:s.u');

        $this->assertSame('1977-09-24T00:30:15.123456+02:00', $date->format('Y-m-d\TH:i:s.uP'));
    }

    #[Test]
    public function shouldNotMoveAnHourThatHappensOnce(): void
    {
        $parser = $this->parser('Africa/Tunis');

        // The hour after the repeated one, and the day before.
        $this->assertSame('1977-09-24T01:00:00+01:00', $parser->parseStrict('1977-09-24 01:00', 'Y-m-d H:i')->format('c'));
        $this->assertSame('1977-09-23T23:30:00+02:00', $parser->parseStrict('1977-09-23 23:30', 'Y-m-d H:i')->format('c'));
        // A date with an offset has no changes of time.
        $this->assertSame('1977-09-24T00:30:00+01:00', $parser->parseIso8601('1977-09-24T00:30:00+01:00')->format('c'));
    }

    #[Test]
    public function shouldNotMoveTheLastSecondBeforeTheClocksGoBack(): void
    {
        // The clocks go back in Havana on November 1, 2026 at 01:00: the second before
        // is the last one of the first occurrence of the hour, and PHP reads it so.
        $parser = $this->parser('America/Havana');

        $this->assertSame('2026-11-01T00:59:59-04:00', $parser->parseStrict('2026-11-01 00:59:59', 'Y-m-d H:i:s')->format('c'));
        $this->assertSame('2026-11-01T00:59:59-04:00', $parser->parse('2026-11-01 00:59:59')->format('c'));
        $this->assertSame('2026-11-01T01:00:00-05:00', $parser->parseStrict('2026-11-01 01:00:00', 'Y-m-d H:i:s')->format('c'));
    }

    #[Test]
    public function shouldReadARelativeTextThatGivesAHourThatHappensTwiceAsItsFirstOccurrence(): void
    {
        // Tomorrow starts with an hour that happens twice: its start is the first of
        // them. PHP gives the second one when it moves a date to the start of a day in
        // Casey and Vostok, and the first one in Tunis and Amman.
        foreach ([
            ['Africa/Tunis', '1977-09-23T12:00:00+02:00', '1977-09-24T00:00:00+02:00'],
            ['Antarctica/Casey', '2019-03-16T12:00:00+11:00', '2019-03-17T00:00:00+11:00'],
            ['Antarctica/Vostok', '2023-12-17T12:00:00+07:00', '2023-12-18T00:00:00+07:00'],
        ] as [$zone, $now, $expected]) {
            $parser = $this->parserAt($zone, $now);

            $this->assertSame($expected, $parser->parse('tomorrow')->format('c'), $zone);
            $this->assertSame($expected, $parser->parse('midnight tomorrow')->format('c'), $zone);
        }
    }

    /**
     * @return array<string, array{string, string, string}>
     */
    public static function provideIso8601Texts(): array
    {
        return [
            'a date' => ['America/Santiago', '2026-11-28', '2026-11-28T00:00:00-03:00'],
            'a date and a time' => ['America/Santiago', '2026-11-28T10:30', '2026-11-28T10:30:00-03:00'],
            'with seconds and a space' => ['America/Santiago', '2026-11-28 10:30:15', '2026-11-28T10:30:15-03:00'],
            'with a fraction' => ['America/Santiago', '2026-11-28T10:30:15.123456', '2026-11-28T10:30:15-03:00'],
            'in UTC' => ['America/Santiago', '2026-11-28T10:30:00Z', '2026-11-28T10:30:00+00:00'],
            'with an offset' => ['UTC', '2026-11-28T10:30:00+09:00', '2026-11-28T10:30:00+09:00'],
            'in another zone' => ['Asia/Tokyo', '2026-11-28', '2026-11-28T00:00:00+09:00'],
            'a day that has no midnight' => ['America/Santiago', '2026-09-06', '2026-09-06T01:00:00-03:00'],
            'a time that happens twice' => ['America/Santiago', '2026-04-04T23:30', '2026-04-04T23:30:00-03:00'],
        ];
    }

    #[Test]
    #[DataProvider('provideIso8601Texts')]
    public function shouldReadAnAbsoluteDateInIso8601(string $zone, string $text, string $expected): void
    {
        $this->assertSame($expected, $this->parser($zone)->parseIso8601($text)->format('c'));
    }

    #[Test]
    #[DataProvider('provideTextsThatAreNotIso8601')]
    public function shouldRefuseWhatIsNotAnAbsoluteDateInIso8601(string $text): void
    {
        try {
            $this->parser()->parseIso8601($text);
            $this->fail('A text that is not an absolute date in ISO 8601 must be refused.');
        } catch (InvalidDateException $e) {
            $this->assertSame(sprintf('The date %s is not an absolute date in ISO 8601.', $text), $e->getMessage());
            $this->assertNotInstanceOf(SkippedDateException::class, $e);
        }
    }

    /**
     * @return array<string, array{string}>
     */
    public static function provideTextsThatAreNotIso8601(): array
    {
        return [
            'relative text' => ['tomorrow'],
            'a day that the month does not have' => ['2026-02-30'],
            'other format' => ['28/11/2026'],
            'a line break at the end' => ["2026-11-28\n"],
            'an offset of 25 hours' => ['2026-11-28T10:00:00+25:00'],
            'a null byte' => ["2026-11-28\0"],
            'empty' => [''],
        ];
    }

    #[Test]
    public function shouldRefuseAnAbsoluteDateThatTheZoneSkips(): void
    {
        $parser = $this->parser('America/Santiago');

        $this->assertSame('2026-09-06T00:30:00-03:00', $parser->parseIso8601('2026-09-06T00:30:00-03:00')->format('c'));
        try {
            $parser->parseIso8601('2026-09-06T00:30');
            $this->fail('A time that the zone skips must be refused.');
        } catch (SkippedDateException $e) {
            $this->assertSame('America/Santiago', $e->getZone());
            $this->assertSame('The date 2026-09-06T00:30 does not exist in the time zone America/Santiago.', $e->getMessage());
        }
    }

    #[Test]
    public function shouldReadTheSameTextInTheDefaultZonesOfPhpAsInTheZoneOfTheParser(): void
    {
        foreach (DefaultZone::ALL as $default) {
            $result = DefaultZone::run(
                $default,
                fn (): string => $this->parser('America/Santiago')->parseStrict('2026-09-05 00:30', 'Y-m-d H:i')->format('c')
            );

            $this->assertSame('2026-09-05T00:30:00-04:00', $result);
        }
    }

    #[Test]
    public function shouldGiveADateFromADateOrAText(): void
    {
        $parser = $this->parser();
        $date = new DateTimeImmutable('2024-01-15 10:30:00');

        $this->assertSame('2024-01-15 10:30:00', $parser->ensure($date)->format('Y-m-d H:i:s'));
        $this->assertSame('2024-01-15 10:30:00', $parser->ensure('2024-01-15 10:30')->format('Y-m-d H:i:s'));
        $this->assertSame('2024-01-15', $parser->ensure(new DateTime('2024-01-15'))->format('Y-m-d'));
    }

    #[Test]
    public function shouldKeepTheZoneOfADateAndReadATextInTheZoneOfTheParser(): void
    {
        $parser = $this->parser('America/Santiago');
        $tokyo = new DateTimeImmutable('2026-11-28 10:00:00', new DateTimeZone('Asia/Tokyo'));

        $this->assertSame('2026-11-28T10:00:00+09:00', $parser->ensure($tokyo)->format('c'));
        $this->assertSame('Asia/Tokyo', $parser->ensure($tokyo)->getTimezone()->getName());
        $this->assertSame('2026-11-28T00:00:00-03:00', $parser->ensure('2026-11-28')->format('c'));
    }

    #[Test]
    #[DataProvider('provideValidationData')]
    public function shouldValidateDates(string $date, string $format, bool $expected): void
    {
        $this->assertSame($expected, $this->parser('America/Santiago')->isValid($date, $format));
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
    #[DataProvider('provideSerialNumberData')]
    public function shouldConvertFromASpreadsheetSerialNumber(int $serial, string $expected): void
    {
        $result = $this->parser()->fromSpreadsheetSerial($serial);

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
    #[DataProvider('provideZones')]
    public function shouldGiveTheSerialDateAtTheStartOfTheDayInTheZoneOfTheParser(string $zone, int $timestamp, string $offset): void
    {
        foreach (DefaultZone::ALL as $default) {
            $result = DefaultZone::run(
                $default,
                fn (): DateTimeImmutable => $this->parser($zone)->fromSpreadsheetSerial(46354)
            );

            $this->assertSame('2026-11-28', $result->format('Y-m-d'));
            $this->assertSame($timestamp, $result->getTimestamp());
            $this->assertSame($offset, $result->format('P'));
        }
    }

    #[Test]
    public function shouldGiveTheFirstHourOfASerialDateThatHasNoMidnight(): void
    {
        $this->assertSame(
            '2026-09-06T01:00:00-03:00',
            $this->parser('America/Santiago')->fromSpreadsheetSerial(46271)->format('c')
        );
        $this->assertSame(
            '2026-09-06T00:00:00+09:00',
            $this->parser('Asia/Tokyo')->fromSpreadsheetSerial(46271)->format('c')
        );
    }
}
