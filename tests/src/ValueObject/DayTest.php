<?php

declare(strict_types=1);

/**
 * Derafu: Date - Months, periods, working days, date parsing and translatable date messages.
 *
 * Copyright (c) 2026 Esteban De La Fuente Rubio / Derafu <https://www.derafu.dev>
 * Licensed under the MIT License.
 * See LICENSE file for more details.
 */

namespace Derafu\TestsDate\ValueObject;

use DateTimeImmutable;
use DateTimeZone;
use Derafu\Date\Enum\DateUnit;
use Derafu\Date\Enum\Weekday;
use Derafu\Date\Exception\InvalidDateException;
use Derafu\Date\Service\DateContext;
use Derafu\Date\Service\DateParser;
use Derafu\Date\Service\FixedClock;
use Derafu\Date\Service\SystemClock;
use Derafu\Date\Support\WallTime;
use Derafu\Date\ValueObject\Day;
use Derafu\Date\ValueObject\Month;
use Derafu\TestsDate\Fixture\DefaultZone;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(Day::class)]
#[UsesClass(Month::class)]
#[UsesClass(DateUnit::class)]
#[UsesClass(Weekday::class)]
#[UsesClass(FixedClock::class)]
#[UsesClass(SystemClock::class)]
#[UsesClass(DateParser::class)]
#[UsesClass(DateContext::class)]
#[UsesClass(WallTime::class)]
class DayTest extends TestCase
{
    #[Test]
    public function shouldCreateADayInEveryWay(): void
    {
        $expected = Day::of(2026, 12, 2);

        $this->assertTrue($expected->equals(Day::fromString('2026-12-02')));
        $this->assertTrue($expected->equals(Day::fromDate(new DateTimeImmutable('2026-12-02 23:59:59.999999'))));
        $this->assertTrue($expected->equals(Day::current(new FixedClock('2026-12-02T00:00:00-10:00'))));
        $this->assertSame([2026, 12, 2], [$expected->getYear(), $expected->getMonth(), $expected->getDay()]);
        $this->assertSame('0001-01-01', (string) Day::of(1, 1, 1));
        $this->assertSame('9999-12-31', (string) Day::of(9999, 12, 31));
    }

    #[Test]
    public function shouldBeTheDayThatADateShowsInItsOwnZone(): void
    {
        // The same moment is December 2 in Santiago and December 3 in Tokyo.
        $moment = new DateTimeImmutable('2026-12-03T02:16:00Z');

        $this->assertSame('2026-12-02', (string) Day::fromDate($moment->setTimezone(new DateTimeZone('America/Santiago'))));
        $this->assertSame('2026-12-03', (string) Day::fromDate($moment->setTimezone(new DateTimeZone('Asia/Tokyo'))));
        $this->assertSame('2026-12-02', (string) Day::current(new FixedClock('2026-12-02T16:16:00-10:00')));
        $this->assertSame('2026-12-03', (string) Day::current(new FixedClock('2026-12-03T00:16:00+09:00')));
    }

    #[Test]
    public function shouldUseTheClockOfTheSystemByDefault(): void
    {
        $system = new SystemClock();

        $before = Day::fromDate($system->now());
        $today = Day::current();
        $after = Day::fromDate($system->now());

        $this->assertFalse($today->isBefore($before));
        $this->assertFalse($today->isAfter($after));
    }

    /**
     * @return array<string, array{callable(): Day}>
     */
    public static function provideWhatIsNotADay(): array
    {
        return [
            'the year zero' => [static fn (): Day => Day::of(0, 12, 31)],
            'the year 10000' => [static fn (): Day => Day::of(10000, 1, 1)],
            'month zero' => [static fn (): Day => Day::of(2026, 0, 1)],
            'month 13' => [static fn (): Day => Day::of(2026, 13, 1)],
            'day zero' => [static fn (): Day => Day::of(2026, 12, 0)],
            'April 31' => [static fn (): Day => Day::of(2026, 4, 31)],
            'February 29 of a common year' => [static fn (): Day => Day::of(2027, 2, 29)],
            'a text without zeros' => [static fn (): Day => Day::fromString('2026-2-1')],
            'a text with a time' => [static fn (): Day => Day::fromString('2026-12-02 00:00')],
            'a text with something before' => [static fn (): Day => Day::fromString('x2026-12-02')],
            'a text with something after' => [static fn (): Day => Day::fromString('2026-12-02x')],
            'a text with a line break at the end' => [static fn (): Day => Day::fromString("2026-12-02\n")],
            'a text of February 30' => [static fn (): Day => Day::fromString('2026-02-30')],
            'a relative text' => [static fn (): Day => Day::fromString('tomorrow')],
            'a date of the year 10000' => [static fn (): Day => Day::fromDate((new DateTimeImmutable('2000-01-01'))->setDate(10000, 1, 1))],
            'a date of the year zero' => [static fn (): Day => Day::fromDate((new DateTimeImmutable('2000-01-01'))->setDate(0, 12, 31))],
        ];
    }

    /**
     * @param callable(): Day $create
     */
    #[Test]
    #[DataProvider('provideWhatIsNotADay')]
    public function shouldRejectWhatIsNotADay(callable $create): void
    {
        $this->expectException(InvalidDateException::class);

        $create();
    }

    #[Test]
    public function shouldGiveItsDayOfTheWeekAndItsMonth(): void
    {
        $this->assertSame(Weekday::THURSDAY, Day::of(2026, 12, 3)->getWeekday());
        $this->assertSame(Weekday::SUNDAY, Day::of(2026, 12, 6)->getWeekday());
        $this->assertSame(Weekday::MONDAY, Day::of(1, 1, 1)->getWeekday());
        $this->assertSame(Weekday::FRIDAY, Day::of(9999, 12, 31)->getWeekday());
        $this->assertTrue(Day::of(2026, 12, 3)->toMonth()->equals(Month::of(2026, 12)));
    }

    /**
     * @return array<string, array{string, int, DateUnit, string, string}>
     */
    public static function provideMoves(): array
    {
        return [
            'a day, to the next year' => ['2026-12-31', 1, DateUnit::DAY, '2027-01-01', '2026-12-30'],
            'days back' => ['2026-12-03', -3, DateUnit::DAY, '2026-11-30', '2026-12-06'],
            'the day that Santiago has no midnight' => ['2026-09-05', 2, DateUnit::DAY, '2026-09-07', '2026-09-03'],
            'a week' => ['2026-12-03', 1, DateUnit::WEEK, '2026-12-10', '2026-11-26'],
            'a month from the 31st' => ['2027-01-31', 1, DateUnit::MONTH, '2027-02-28', '2026-12-31'],
            'a month in a leap year' => ['2028-03-31', 1, DateUnit::MONTH, '2028-04-30', '2028-02-29'],
            'a quarter' => ['2026-05-31', 1, DateUnit::QUARTER, '2026-08-31', '2026-02-28'],
            'a semester' => ['2026-08-31', 1, DateUnit::SEMESTER, '2027-02-28', '2026-02-28'],
            'a year from February 29' => ['2028-02-29', 1, DateUnit::YEAR, '2029-02-28', '2027-02-28'],
        ];
    }

    #[Test]
    #[DataProvider('provideMoves')]
    public function shouldMoveByUnitsKeepingTheLastDayOfAShorterMonth(
        string $day,
        int $steps,
        DateUnit $unit,
        string $next,
        string $previous
    ): void {
        $this->assertSame($next, (string) Day::fromString($day)->next($steps, $unit));
        $this->assertSame($previous, (string) Day::fromString($day)->previous($steps, $unit));
    }

    #[Test]
    public function shouldMoveOneDayByDefault(): void
    {
        $this->assertSame('2026-12-04', (string) Day::of(2026, 12, 3)->next());
        $this->assertSame('2026-12-02', (string) Day::of(2026, 12, 3)->previous());
    }

    #[Test]
    public function shouldMoveUpToTheLimitsOfTheYears(): void
    {
        $this->assertSame('9999-12-31', (string) Day::of(9999, 12, 30)->next());
        $this->assertSame('0001-01-01', (string) Day::of(1, 1, 2)->previous());
        $this->assertSame('0001-01-01', (string) Day::of(9999, 12, 31)->previous(3_652_058));
    }

    /**
     * @return array<string, array{callable(): Day}>
     */
    public static function provideMovesOutOfTheYears(): array
    {
        return [
            'after the last day' => [static fn (): Day => Day::of(9999, 12, 31)->next()],
            'before the first day' => [static fn (): Day => Day::of(1, 1, 1)->previous()],
            'a year after the last one' => [static fn (): Day => Day::of(9999, 1, 1)->next(1, DateUnit::YEAR)],
            'the highest number of steps' => [static fn (): Day => Day::of(2026, 12, 3)->next(PHP_INT_MAX)],
            'the lowest number of steps' => [static fn (): Day => Day::of(2026, 12, 3)->previous(PHP_INT_MIN)],
        ];
    }

    /**
     * @param callable(): Day $move
     */
    #[Test]
    #[DataProvider('provideMovesOutOfTheYears')]
    public function shouldRefuseToMoveOutOfTheYears(callable $move): void
    {
        $this->expectException(InvalidDateException::class);

        $move();
    }

    #[Test]
    public function shouldCountTheDaysUntilAnother(): void
    {
        $this->assertSame(3_652_058, Day::of(1, 1, 1)->daysUntil(Day::of(9999, 12, 31)));
        $this->assertSame(-3_652_058, Day::of(9999, 12, 31)->daysUntil(Day::of(1, 1, 1)));
        $this->assertSame(1, Day::of(1969, 12, 31)->daysUntil(Day::of(1970, 1, 1)));
        // Santiago has no midnight on September 6, 2026: the days are counted without zones.
        $this->assertSame(1, Day::of(2026, 9, 5)->daysUntil(Day::of(2026, 9, 6)));
        $this->assertSame(0, Day::of(2026, 9, 6)->daysUntil(Day::of(2026, 9, 6)));
    }

    /**
     * @return array<string, array{Day, int}>
     */
    public static function provideComparisons(): array
    {
        $day = Day::of(2026, 6, 15);

        return [
            'a year after' => [Day::of(2027, 1, 1), -1],
            'a month after' => [Day::of(2026, 7, 1), -1],
            'a day after' => [Day::of(2026, 6, 16), -1],
            'the same day' => [$day, 0],
            'a day before' => [Day::of(2026, 6, 14), 1],
            'a month before' => [Day::of(2026, 5, 31), 1],
            'a year before' => [Day::of(2025, 12, 31), 1],
        ];
    }

    #[Test]
    #[DataProvider('provideComparisons')]
    public function shouldCompareWithAnotherDay(Day $other, int $expected): void
    {
        $day = Day::of(2026, 6, 15);

        $this->assertSame($expected, $day->compareTo($other) <=> 0);
        $this->assertSame($expected < 0, $day->isBefore($other));
        $this->assertSame($expected > 0, $day->isAfter($other));
        $this->assertSame($expected === 0, $day->equals($other));
    }

    #[Test]
    public function shouldBeWrittenAsYearMonthAndDay(): void
    {
        $day = Day::of(1, 2, 3);

        $this->assertSame('0001-02-03', $day->toString());
        $this->assertSame('0001-02-03', (string) $day);
        $this->assertSame('"0001-02-03"', json_encode($day));
        $this->assertTrue($day->equals(Day::fromString($day->toString())));
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function provideFormats(): array
    {
        return [
            'day, month and year' => ['d/m/Y', '06/09/2026'],
            'without zeros' => ['j-n-y', '6-9-26'],
            'names' => ['l, F jS', 'Sunday, September 6th'],
            'short names' => ['D M', 'Sun Sep'],
            'day of the week and of the year' => ['N w z', '7 0 248'],
            'week and its year' => ['o-\WW', '2026-W36'],
            'days of the month and leap year' => ['t L', '30 0'],
            'expanded years' => ['X x', '+2026 2026'],
            'escaped letters' => ['\H\o\y \e\s d', 'Hoy es 06'],
            'an escaped backslash' => ['d\\\\m', '06\\09'],
            'characters that are not letters' => ['Y.m.d (d)', '2026.09.06 (06)'],
        ];
    }

    #[Test]
    #[DataProvider('provideFormats')]
    public function shouldWriteItselfInAFormatOfPhp(string $format, string $expected): void
    {
        // Santiago has no midnight on September 6, 2026: a day has no zone.
        foreach (['UTC', 'America/Santiago', 'Asia/Tokyo'] as $zone) {
            $text = DefaultZone::run($zone, static fn (): string => Day::of(2026, 9, 6)->format($format));

            $this->assertSame($expected, $text, $zone);
        }
    }

    /**
     * @return array<string, array{string}>
     */
    public static function provideFormatsWithATime(): array
    {
        $formats = [];
        foreach (str_split('aABgGhHisuveIOPpTZcrU') as $letter) {
            $formats["the letter $letter"] = ["Y-m-d $letter"];
        }
        $formats['a letter after an escaped backslash'] = ['d\\\\H'];
        // PHP reads the offset -1 of a text as its last character.
        $formats['a time first and a backslash at the end'] = ['H\\'];

        return $formats;
    }

    #[Test]
    #[DataProvider('provideFormatsWithATime')]
    public function shouldRefuseAFormatThatWritesATimeOrAZone(string $format): void
    {
        $this->expectException(InvalidDateException::class);

        Day::of(2026, 9, 6)->format($format);
    }

    #[Test]
    public function shouldCompareWithTheOperatorsOfPhp(): void
    {
        $days = [Day::of(2027, 1, 1), Day::of(2026, 12, 31), Day::of(2026, 2, 28), Day::of(2026, 12, 2)];
        sort($days);

        $this->assertSame(['2026-02-28', '2026-12-02', '2026-12-31', '2027-01-01'], array_map('strval', $days));
        $this->assertTrue(Day::of(2026, 1, 31) < Day::of(2026, 2, 1));
        $this->assertTrue(Day::of(2026, 12, 31) < Day::of(2027, 1, 1));
        $this->assertTrue(Day::of(2026, 12, 2) > Day::of(2026, 12, 1));
        $this->assertTrue(Day::of(2026, 12, 2) == Day::fromString('2026-12-02'));
        $this->assertFalse(Day::of(2026, 12, 2) == Day::of(2026, 12, 3));
    }
}
