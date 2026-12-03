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
use Derafu\Date\Service\FixedClock;
use Derafu\Date\Service\Notation\AbstractMomentNotation;
use Derafu\Date\Service\Notation\AbstractNotation;
use Derafu\Date\Service\Notation\FormatNotation;
use Derafu\Date\Service\Notation\HtmlDateNotation;
use Derafu\Date\Service\SystemClock;
use Derafu\Date\Support\WallTime;
use Derafu\TestsDate\Fixture\DefaultZone;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(FormatNotation::class)]
#[CoversClass(AbstractNotation::class)]
#[CoversClass(AbstractMomentNotation::class)]
#[CoversClass(WallTime::class)]
#[UsesClass(DateContext::class)]
#[UsesClass(SystemClock::class)]
#[UsesClass(FixedClock::class)]
#[UsesClass(SkippedDateException::class)]
#[UsesClass(HtmlDateNotation::class)]
class FormatNotationTest extends TestCase
{
    private function parse(string $text, string $format = 'Y-m-d', string $zone = 'UTC'): DateTimeImmutable
    {
        return (new FormatNotation($format))->parse($text, new DateContext(new DateTimeZone($zone)));
    }

    private function isValid(string $text, string $format = 'Y-m-d', ?string $zone = null): bool
    {
        return (new FormatNotation($format))->isValid(
            $text,
            $zone === null ? null : new DateContext(new DateTimeZone($zone))
        );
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
    public function shouldParseAtTheStartOfTheDayInTheZoneOfTheContext(string $zone, int $timestamp, string $offset): void
    {
        foreach (DefaultZone::ALL as $default) {
            $date = DefaultZone::run($default, fn (): DateTimeImmutable => $this->parse('2026-11-28', 'Y-m-d', $zone));

            $this->assertSame($timestamp, $date->getTimestamp());
            $this->assertSame('2026-11-28 00:00:00', $date->format('Y-m-d H:i:s'));
            $this->assertSame($offset, $date->format('P'));
        }
        $this->assertSame('2024-01-15 00:00:00', $this->parse('15/01/2024', 'd/m/Y')->format('Y-m-d H:i:s'));
    }

    #[Test]
    public function shouldReadTheFieldsWithFewerDigitsThanTheFormat(): void
    {
        // Reading is as tolerant as PHP is; format() gives the canonical form.
        $this->assertSame('2024-01-05', $this->parse('2024-1-5')->format('Y-m-d'));
        $this->assertTrue($this->isValid('2024-1-5'));
        $this->assertSame('0024-01-05', $this->parse('24-01-05')->format('Y-m-d'));
    }

    #[Test]
    #[DataProvider('provideInvalidDates')]
    public function shouldRejectWhatIsNotExactlyADateInTheFormat(string $text, string $format): void
    {
        $this->assertFalse($this->isValid($text, $format));
        $this->assertFalse($this->isValid($text, $format, 'UTC'));
        try {
            $this->parse($text, $format);
            $this->fail('A text that is not a date in the format must be refused.');
        } catch (InvalidDateException $e) {
            $this->assertSame(sprintf('The date %s is not written in the notation %s.', $text, $format), $e->getMessage());
            // It is a text that is wrong, not a date that the zone skips.
            $this->assertNotInstanceOf(SkippedDateException::class, $e);
        }
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function provideInvalidDates(): array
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
    public function shouldRejectADateThatTheZoneDoesNotHave(string $zone, string $text, string $format): void
    {
        // Without the zone the text is a date: the zone is what skips it.
        $this->assertTrue($this->isValid($text, $format));
        $this->assertFalse($this->isValid($text, $format, $zone));
        try {
            $this->parse($text, $format, $zone);
            $this->fail('A date that the zone skips must be refused.');
        } catch (SkippedDateException $e) {
            $this->assertSame(sprintf('The date %s does not exist in the time zone %s.', $text, $zone), $e->getMessage());
            $this->assertSame($zone, $e->getZone());
        }
    }

    #[Test]
    public function shouldRejectATimeThatTheZoneOfTheTextDoesNotHave(): void
    {
        // The zone of the text is the one that skips the time, not the one of the context.
        $this->assertFalse($this->isValid('2026-09-06 00:30 America/Santiago', 'Y-m-d H:i e', 'UTC'));
        try {
            $this->parse('2026-09-06 00:30 America/Santiago', 'Y-m-d H:i e');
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
    public function shouldAcceptADateThatTheZoneHas(string $zone, string $text, string $format, string $expected): void
    {
        $this->assertTrue($this->isValid($text, $format, $zone));
        $this->assertSame($expected, $this->parse($text, $format, $zone)->format('Y-m-d\TH:i:sP'));
    }

    #[Test]
    public function shouldRefuseATextWithANullByteInsteadOfFailingWithAnErrorOfPhp(): void
    {
        foreach (["2026-11-28\0", "\0", "2026-\0-28"] as $text) {
            $this->assertFalse($this->isValid($text));
            try {
                $this->parse($text);
                $this->fail('A text with a null byte must be refused.');
            } catch (InvalidDateException $e) {
                $this->assertNotInstanceOf(SkippedDateException::class, $e);
            }
        }
        $this->assertFalse($this->isValid('2026-11-28', "Y-m-d\0"));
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
        $this->assertSame($first, $this->parse($day, 'Y-m-d', $zone)->format('c'));
        $this->assertSame($first, $this->parse($day . ' 00:00', 'Y-m-d H:i', $zone)->format('c'));
    }

    #[Test]
    public function shouldKeepTheMicrosecondsWhenItMovesAnHourToItsFirstOccurrence(): void
    {
        $date = $this->parse('1977-09-24 00:30:15.123456', 'Y-m-d H:i:s.u', 'Africa/Tunis');

        $this->assertSame('1977-09-24T00:30:15.123456+02:00', $date->format('Y-m-d\TH:i:s.uP'));
    }

    #[Test]
    public function shouldNotMoveAnHourThatHappensOnce(): void
    {
        // The hour after the repeated one, and the day before.
        $this->assertSame('1977-09-24T01:00:00+01:00', $this->parse('1977-09-24 01:00', 'Y-m-d H:i', 'Africa/Tunis')->format('c'));
        $this->assertSame('1977-09-23T23:30:00+02:00', $this->parse('1977-09-23 23:30', 'Y-m-d H:i', 'Africa/Tunis')->format('c'));
    }

    #[Test]
    public function shouldNotMoveTheLastSecondBeforeTheClocksGoBack(): void
    {
        // The clocks went back in New York on November 2, 2025 at 02:00 (to 01:00): the
        // second before is the last one of the first occurrence of the hour, and the
        // second after the repeated hour happens once.
        $this->assertSame('2025-11-02T01:59:59-04:00', $this->parse('2025-11-02 01:59:59', 'Y-m-d H:i:s', 'America/New_York')->format('c'));
        $this->assertSame('2025-11-02T02:00:00-05:00', $this->parse('2025-11-02 02:00:00', 'Y-m-d H:i:s', 'America/New_York')->format('c'));
    }

    #[Test]
    public function shouldReadTheSameTextInTheDefaultZonesOfPhpAsInTheZoneOfTheContext(): void
    {
        foreach (DefaultZone::ALL as $default) {
            $result = DefaultZone::run(
                $default,
                fn (): string => $this->parse('2026-09-05 00:30', 'Y-m-d H:i', 'America/Santiago')->format('c')
            );

            $this->assertSame('2026-09-05T00:30:00-04:00', $result);
        }
    }

    #[Test]
    #[DataProvider('provideValidationData')]
    public function shouldValidateDates(string $text, string $format, bool $expected): void
    {
        $this->assertSame($expected, $this->isValid($text, $format, 'America/Santiago'));
        $this->assertSame($expected, $this->isValid($text, $format));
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
    #[DataProvider('provideFormatData')]
    public function shouldWriteADateInTheFormat(string $format, string $expected): void
    {
        $date = new DateTimeImmutable('2024-01-15 10:30:45', new DateTimeZone('Asia/Tokyo'));

        $this->assertSame($expected, (new FormatNotation($format))->format($date));
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function provideFormatData(): array
    {
        return [
            'the default format' => ['Y-m-d', '2024-01-15'],
            'day first' => ['d/m/Y', '15/01/2024'],
            'with dots' => ['Y.m.d', '2024.01.15'],
            'with the time' => ['Y-m-d H:i:s', '2024-01-15 10:30:45'],
        ];
    }

    #[Test]
    public function shouldHaveTheYearMonthDayFormatByDefault(): void
    {
        $this->assertSame('2024-01-15', (new FormatNotation())->format(new DateTimeImmutable('2024-01-15')));
        $this->assertTrue((new FormatNotation())->isValid('2024-01-15'));
    }

    /**
     * A date of the calendar that is written in another format: it is read with
     * the notation of the text that it has and written with the one that is wanted.
     *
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
            'with a null byte' => ["2026-11-28\0", 'd/m/Y', null],
            'another separator' => ['2023/03/12', 'd/m/Y', null],
            'day first' => ['12/03/2023', 'd/m/Y', null],
        ];
    }

    #[Test]
    #[DataProvider('provideReformatData')]
    public function shouldWriteInAnotherFormatTheDateOfAnotherNotation(string $text, string $format, ?string $expected): void
    {
        $html = new HtmlDateNotation();

        $result = $html->isValid($text)
            ? (new FormatNotation($format))->format($html->parse($text, new DateContext(new DateTimeZone('UTC'))))
            : null;

        $this->assertSame($expected, $result);
    }

    #[Test]
    public function shouldNotDependOnTheDefaultZoneOfPhpToWriteADayInAnotherFormat(): void
    {
        // December 30, 2011 did not exist in Samoa and December 31, 1994 did not exist in
        // Kiribati: they are days of the calendar all the same.
        $html = new HtmlDateNotation();
        $format = new FormatNotation('d/m/Y');
        $utc = new DateContext(new DateTimeZone('UTC'));

        foreach (['Pacific/Apia', 'Pacific/Kiritimati', ...DefaultZone::ALL] as $zone) {
            foreach (['2011-12-30' => '30/12/2011', '1994-12-31' => '31/12/1994'] as $text => $expected) {
                $this->assertSame(
                    $expected,
                    DefaultZone::run($zone, static fn (): string => $format->format($html->parse($text, $utc))),
                    $zone
                );
            }
        }
    }

    /**
     * @return array<string, array{string, string, bool}>
     */
    public static function provideOffsets(): array
    {
        return [
            'the largest offset of a day' => ['Y-m-d\TH:iP', '2024-01-15T10:30+23:59', true],
            'the largest offset behind' => ['Y-m-d\TH:iP', '2024-01-15T10:30-23:59', true],
            'the same without the colon' => ['Y-m-d\TH:iO', '2024-01-15T10:30-2359', true],
            'an offset of 24 hours' => ['Y-m-d\TH:iP', '2024-01-15T10:30+24:00', false],
            'an offset of 24 hours behind' => ['Y-m-d\TH:iP', '2024-01-15T10:30-24:00', false],
            'an offset of 25 hours' => ['Y-m-d\TH:iP', '2024-01-15T10:30+25:00', false],
            'an offset of 25 hours without the colon' => ['Y-m-d\TH:iO', '2024-01-15T10:30+2500', false],
            'an offset of 99 hours and 99 minutes' => ['Y-m-d\TH:iP', '2024-01-15T10:30+99:99', false],
            'an offset of 99 hours behind' => ['Y-m-d\TH:iP', '2024-01-15T10:30-99:59', false],
            'an offset as the zone of the text' => ['Y-m-d\TH:ie', '2024-01-15T10:30+25:00', false],
        ];
    }

    #[Test]
    #[DataProvider('provideOffsets')]
    public function shouldRefuseAnOffsetOfADayOrMore(string $format, string $text, bool $expected): void
    {
        $this->assertSame($expected, $this->isValid($text, $format));
        $this->assertSame($expected, $this->isValid($text, $format, 'UTC'));
        try {
            $this->parse($text, $format);
            $this->assertTrue($expected, $text);
        } catch (InvalidDateException $e) {
            $this->assertFalse($expected, $text);
            $this->assertSame(sprintf('The date %s is not written in the notation %s.', $text, $format), $e->getMessage());
        }
    }
}
