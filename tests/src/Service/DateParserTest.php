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
use Derafu\Date\Service\Notation\AbstractMomentNotation;
use Derafu\Date\Service\Notation\AbstractNotation;
use Derafu\Date\Service\Notation\FormatNotation;
use Derafu\Date\Service\SystemClock;
use Derafu\Date\Support\WallTime;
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
#[UsesClass(FormatNotation::class)]
#[UsesClass(AbstractNotation::class)]
#[UsesClass(AbstractMomentNotation::class)]
#[UsesClass(WallTime::class)]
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

        $this->assertSame($first, $parser->parse($day)->format('c'));
        $this->assertSame($first, $parser->ensure($day)->format('c'));
    }

    #[Test]
    public function shouldNotMoveTheLastSecondBeforeTheClocksGoBack(): void
    {
        // The clocks went back in New York on November 2, 2025 at 02:00 (to 01:00): the
        // second before is the last one of the first occurrence of the hour, and the
        // second after the repeated hour happens once.
        $parser = $this->parser('America/New_York');

        $this->assertSame('2025-11-02T01:59:59-04:00', $parser->parse('2025-11-02 01:59:59')->format('c'));
        $this->assertSame('2025-11-02T02:00:00-05:00', $parser->parse('2025-11-02 02:00:00')->format('c'));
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
