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
use Derafu\Date\Exception\InvalidDateException;
use Derafu\Date\Exception\InvalidPeriodException;
use Derafu\Date\Service\DateContext;
use Derafu\Date\Service\Notation\AbstractMomentNotation;
use Derafu\Date\Service\Notation\AbstractNotation;
use Derafu\Date\Service\Notation\FormatNotation;
use Derafu\Date\Support\WallTime;
use Derafu\Date\ValueObject\Day;
use Derafu\Date\ValueObject\Month;
use Derafu\Date\ValueObject\Period;
use Derafu\TestsDate\Fixture\DefaultZone;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(Period::class)]
#[UsesClass(Month::class)]
#[UsesClass(DateUnit::class)]
#[UsesClass(FormatNotation::class)]
#[UsesClass(AbstractNotation::class)]
#[UsesClass(AbstractMomentNotation::class)]
#[UsesClass(DateContext::class)]
#[UsesClass(WallTime::class)]
#[UsesClass(Day::class)]
class PeriodTest extends TestCase
{
    #[Test]
    #[DataProvider('provideCreatedPeriods')]
    public function shouldCreatePeriods(Period $period, string $expected): void
    {
        $this->assertSame($expected, $period->toString());
    }

    /**
     * @return array<string, array{Period, string}>
     */
    public static function provideCreatedPeriods(): array
    {
        return [
            'between dates' => [Period::between('2024-03-15', new DateTimeImmutable('2024-04-14 18:00')), '2024-03-15/2024-04-14'],
            'one day' => [Period::between('2024-03-15', '2024-03-15'), '2024-03-15/2024-03-15'],
            'month' => [Period::month(2024, 2), '2024-02-01/2024-02-29'],
            'from a month' => [Period::fromMonth(Month::of(2025, 11)), '2025-11-01/2025-11-30'],
            'months' => [Period::months(Month::of(2025, 1), Month::of(2025, 6)), '2025-01-01/2025-06-30'],
            'quarter 1' => [Period::quarter(2025, 1), '2025-01-01/2025-03-31'],
            'quarter 4' => [Period::quarter(2025, 4), '2025-10-01/2025-12-31'],
            'semester 1' => [Period::semester(2025, 1), '2025-01-01/2025-06-30'],
            'semester 2' => [Period::semester(2025, 2), '2025-07-01/2025-12-31'],
            'year' => [Period::year(2024), '2024-01-01/2024-12-31'],
            'a month that starts on the 15th' => [Period::starting('2025-11-15', DateUnit::MONTH), '2025-11-15/2025-12-14'],
            'a month that starts on the 31st' => [Period::starting('2025-01-31', DateUnit::MONTH), '2025-01-31/2025-02-27'],
            'three months' => [Period::starting('2025-01-01', DateUnit::MONTH, 3), '2025-01-01/2025-03-31'],
            'a quarter from the 10th' => [Period::starting('2025-02-10', DateUnit::QUARTER), '2025-02-10/2025-05-09'],
            'a week' => [Period::starting('2025-11-03', DateUnit::WEEK), '2025-11-03/2025-11-09'],
            'ten days' => [Period::starting('2025-11-03', DateUnit::DAY, 10), '2025-11-03/2025-11-12'],
            'a year from the 1st of July' => [Period::starting('2025-07-01', DateUnit::YEAR), '2025-07-01/2026-06-30'],
        ];
    }

    #[Test]
    public function shouldCreateAPeriodThatStartsOnADate(): void
    {
        $this->assertSame('2025-11-15/2025-12-14', Period::starting('2025-11-15', DateUnit::MONTH)->toString());
        $this->assertSame('2025-01-01/2025-06-30', Period::starting(new DateTimeImmutable('2025-01-01 10:00'), DateUnit::SEMESTER)->toString());
        $this->assertSame('2025-01-01/2025-03-31', Period::starting('2025-01-01', DateUnit::MONTH, 3)->toString());
    }

    #[Test]
    #[DataProvider('provideInvalidPeriods')]
    public function shouldRejectInvalidPeriods(callable $create): void
    {
        $this->expectException(InvalidPeriodException::class);

        $create();
    }

    /**
     * @return array<string, array{callable}>
     */
    public static function provideInvalidPeriods(): array
    {
        return [
            'end before start' => [fn () => Period::between('2024-03-15', '2024-03-14')],
            'months in the wrong order' => [fn () => Period::months(Month::of(2025, 6), Month::of(2025, 1))],
            'quarter 0' => [fn () => Period::quarter(2025, 0)],
            'quarter 5' => [fn () => Period::quarter(2025, 5)],
            'semester 0' => [fn () => Period::semester(2025, 0)],
            'semester 3' => [fn () => Period::semester(2025, 3)],
            'no units' => [fn () => Period::starting('2025-01-01', DateUnit::MONTH, 0)],
            'split without units' => [fn () => Period::year(2025)->split(DateUnit::MONTH, 0)],
        ];
    }

    #[Test]
    public function shouldGiveTheMonthsOfTheStartAndTheEnd(): void
    {
        $period = Period::between('2024-03-15', '2024-04-14');

        $this->assertSame('2024-03', $period->getStartMonth()->toString());
        $this->assertSame('2024-04', $period->getEndMonth()->toString());
    }

    #[Test]
    public function shouldTakeTheDayThatADateShowsInItsOwnZone(): void
    {
        // At 01:00 of November 2 in Tokyo it is still November 1 in UTC, and at
        // 22:00 of November 30 in Santiago it is already December 1 in UTC: the
        // date shows the day that it has where it is.
        $tokyo = new DateTimeImmutable('2026-11-02T01:00:00+09:00');
        $santiago = new DateTimeImmutable('2026-11-30T22:00:00-03:00');

        $this->assertSame('2026-11-02/2026-11-30', Period::between($tokyo, $santiago)->toString());
        $this->assertSame('2026-11-02/2026-11-30', Period::starting($tokyo, DateUnit::DAY, 29)->toString());
    }

    /**
     * Periods that are asked to leave the years 1 to 9999.
     *
     * @return array<string, array{callable(): mixed}>
     */
    public static function provideWhatLeavesTheYears(): array
    {
        return [
            'the period of the last year, next' => [static fn () => Period::year(9999)->next()],
            'the period of the first year, previous' => [static fn () => Period::year(1)->previous()],
            'the last day, next' => [static fn () => Period::between('9999-12-31', '9999-12-31')->next()],
            'the first day, previous' => [static fn () => Period::between('0001-01-01', '0001-01-01')->previous()],
            'a month from the last day' => [static fn () => Period::starting('9999-12-31', DateUnit::MONTH)],
            'two days from the last day' => [static fn () => Period::starting('9999-12-31', DateUnit::DAY, 2)],
            'a week from the last days' => [static fn () => Period::starting('9999-12-30', DateUnit::WEEK)],
            'more units than the years have' => [static fn () => Period::starting('2026-01-01', DateUnit::DAY, 3_660_001)],
            'a year from the last year' => [static fn () => Period::starting('9999-06-01', DateUnit::YEAR)],
            'the highest number of units' => [static fn () => Period::starting('2026-01-01', DateUnit::DAY, PHP_INT_MAX)],
            'the highest number of steps' => [static fn () => Period::month(2026, 2)->next(PHP_INT_MAX)],
            'the lowest number of steps, forward' => [static fn () => Period::month(2026, 2)->next(PHP_INT_MIN)],
            'the lowest number of steps of a quarter' => [static fn () => Period::quarter(2026, 1)->next(PHP_INT_MIN)],
            'the highest number of steps of a quarter' => [static fn () => Period::quarter(2026, 1)->next(PHP_INT_MAX)],
            'the lowest number of steps of ten days' => [static fn () => Period::between('2026-01-01', '2026-01-10')->next(PHP_INT_MIN)],
            'the highest number of steps of ten days' => [static fn () => Period::between('2026-01-01', '2026-01-10')->next(PHP_INT_MAX)],
            'the lowest number of steps of a quarter, backward' => [static fn () => Period::quarter(2026, 1)->previous(PHP_INT_MIN)],
            'the highest number of steps of ten days, backward' => [static fn () => Period::between('2026-01-01', '2026-01-10')->previous(PHP_INT_MAX)],
            'minus more steps than the days of the years' => [static fn () => Period::month(2026, 2)->next(-3_660_001)],
            'the highest number of months' => [static fn () => Period::starting('2026-01-01', DateUnit::MONTH, PHP_INT_MAX)],
            'the highest number of years' => [static fn () => Period::starting('2026-01-01', DateUnit::YEAR, PHP_INT_MAX)],
            'the highest number of weeks' => [static fn () => Period::starting('2026-01-01', DateUnit::WEEK, PHP_INT_MAX)],
            'the lowest number of steps' => [static fn () => Period::month(2026, 2)->previous(PHP_INT_MIN)],
            'more steps than the days of the years' => [static fn () => Period::month(2026, 2)->next(3_660_001)],
            'a days period, many steps' => [static fn () => Period::between('2026-01-01', '2026-01-10')->next(1_000_000)],
        ];
    }

    #[Test]
    #[DataProvider('provideWhatLeavesTheYears')]
    public function shouldRefuseAPeriodThatLeavesTheYears1To9999(callable $create): void
    {
        $this->expectException(InvalidPeriodException::class);
        $this->expectExceptionMessage('The period is out of the years 1 to 9999.');

        $create();
    }

    #[Test]
    public function shouldWorkWithTheLastAndTheFirstDaysOfTheYears(): void
    {
        $last = Period::between('9999-12-31', '9999-12-31');
        $first = Period::between('0001-01-01', '0001-01-01');

        $this->assertSame(['9999-12-31/9999-12-31'], array_map(strval(...), $last->split(DateUnit::DAY)));
        $this->assertSame(['0001-01-01/0001-01-01'], array_map(strval(...), $first->split(DateUnit::MONTH)));
        $this->assertCount(12, Period::year(9999)->split(DateUnit::MONTH));
        $this->assertCount(12, Period::year(9999)->getMonths());
        $this->assertSame(12, Period::year(9999)->countMonths());
        $this->assertSame('9999-12-31/9999-12-31', $last->next(0)->toString());
        $this->assertSame('9999-12-30/9999-12-30', $last->previous()->toString());
        $this->assertSame('0001-01-02/0001-01-02', $first->next()->toString());
        $this->assertSame('9999-01-01/9999-12-31', Period::year(9999)->next(0)->toString());
        $this->assertSame('9998-01-01/9998-12-31', Period::year(9999)->previous()->toString());
    }

    #[Test]
    public function shouldMoveToAndFromTheLastMonthsOfTheYearsWithoutPassingThroughTheYear10000(): void
    {
        // The day after the end of these periods is the first day of the year 10000.
        $this->assertSame('9999-01-01/9999-12-31', Period::starting('9999-01-01', DateUnit::YEAR)->toString());
        $this->assertSame('9999-07-01/9999-12-31', Period::starting('9999-07-01', DateUnit::SEMESTER)->toString());
        $this->assertSame('9999-10-01/9999-12-31', Period::starting('9999-10-01', DateUnit::QUARTER)->toString());
        $this->assertSame('9999-12-01/9999-12-31', Period::starting('9999-12-01', DateUnit::MONTH)->toString());
        $this->assertSame('9999-12-25/9999-12-31', Period::starting('9999-12-25', DateUnit::WEEK)->toString());
        $this->assertSame('9999-12-01/9999-12-31', Period::month(9999, 11)->next()->toString());
        $this->assertSame('9999-10-01/9999-12-31', Period::quarter(9999, 3)->next()->toString());
        $this->assertSame('9999-12-01/9999-12-31', Period::month(9999, 12)->next(0)->toString());
        $this->assertSame('9999-11-01/9999-11-30', Period::month(9999, 12)->previous()->toString());
        $this->assertSame('9998-01-01/9998-12-31', Period::year(9999)->previous()->toString());
        $this->assertSame('9999-12-18/9999-12-24', Period::between('9999-12-25', '9999-12-31')->previous()->toString());
        $this->assertSame('9999-12-25/9999-12-31', Period::between('9999-12-18', '9999-12-24')->next()->toString());
    }

    #[Test]
    public function shouldSplitWhenTheNextUnitsLeaveTheYears(): void
    {
        $periods = Period::between('9999-11-01', '9999-12-31')->split(DateUnit::YEAR);

        $this->assertSame(['9999-11-01/9999-12-31'], array_map(strval(...), $periods));
        // A number of units that no period can have: the period is one.
        $this->assertSame(
            ['2026-01-01/2026-12-31'],
            array_map(strval(...), Period::year(2026)->split(DateUnit::MONTH, PHP_INT_MAX))
        );
    }

    /**
     * @return array<string, array{DateTimeImmutable|string, string}>
     */
    public static function provideDaysOutOfTheYears(): array
    {
        $utc = new DateTimeZone('UTC');

        return [
            'a date of the year 10000' => [(new DateTimeImmutable('2026-01-01', $utc))->setDate(10000, 1, 1), '10000-01-01'],
            'a date of the year 0' => [(new DateTimeImmutable('2026-01-01', $utc))->setDate(0, 6, 1), '0000-06-01'],
            'a text of the year 0' => ['0000-01-01', '0000-01-01'],
        ];
    }

    #[Test]
    #[DataProvider('provideDaysOutOfTheYears')]
    public function shouldRefuseADayOutOfTheYears1To9999(DateTimeImmutable|string $day, string $text): void
    {
        $this->expectException(InvalidDateException::class);
        $this->expectExceptionMessage(sprintf('The date %s is out of the years 1 to 9999.', $text));

        Period::between($day, '9999-12-31');
    }

    #[Test]
    public function shouldNotContainADateOfTheYear10000InAPeriodThatReachesTheLastYear(): void
    {
        $utc = new DateTimeZone('UTC');
        // The text of the day 10000-06-01 is between the texts of these two days.
        $period = Period::between('1000-01-01', '9999-12-31');
        $this->assertFalse($period->contains((new DateTimeImmutable('2026-06-01', $utc))->setDate(10000, 6, 1)));
        $this->assertTrue($period->contains(new DateTimeImmutable('5000-06-01', $utc)));
        $this->assertFalse($period->contains((new DateTimeImmutable('2026-06-01', $utc))->setDate(999, 6, 1)));
    }

    #[Test]
    public function shouldNotContainADateOutOfTheYears1To9999(): void
    {
        $utc = new DateTimeZone('UTC');
        $period = Period::between('2026-01-01', '2026-12-31');

        // The texts of these days compare as if they were before the period.
        $this->assertFalse($period->contains((new DateTimeImmutable('2026-06-01', $utc))->setDate(10000, 6, 1)));
        $this->assertFalse($period->contains((new DateTimeImmutable('2026-06-01', $utc))->setDate(0, 6, 1)));
        $this->assertTrue($period->contains(new DateTimeImmutable('2026-06-01', $utc)));
    }

    #[Test]
    #[DataProvider('provideTextsThatAreNotDays')]
    public function shouldRejectATextThatIsNotADayWrittenAsYearMonthDay(string $text): void
    {
        $this->expectException(InvalidDateException::class);
        $this->expectExceptionMessage(sprintf('The date %s is not valid in the format Y-m-d.', $text));

        Period::between($text, '2024-12-31');
    }

    /**
     * @return array<string, array{string}>
     */
    public static function provideTextsThatAreNotDays(): array
    {
        return [
            'with a time' => ['2024-03-15 10:30'],
            'relative text' => ['tomorrow'],
            'without the zeros' => ['2024-3-15'],
            'day that the month does not have' => ['2024-02-31'],
            'other format' => ['15/03/2024'],
        ];
    }

    #[Test]
    public function shouldRejectATextThatIsNotADayWhenItStartsAtThatDay(): void
    {
        $this->expectException(InvalidDateException::class);

        Period::starting('2024-03-15 10:30', DateUnit::MONTH);
    }

    #[Test]
    public function shouldWorkWithDaysOfTheCalendarWhateverTheDefaultZoneOfPhpIs(): void
    {
        // Samoa had no December 30, 2011 and Kiribati had no December 31, 1994:
        // they are days of the calendar all the same.
        $this->assertSame(
            [3, '2011-12-29/2011-12-31'],
            DefaultZone::run('Pacific/Apia', static function (): array {
                $period = Period::between('2011-12-29', '2011-12-31');

                return [$period->getDays(), $period->toString()];
            })
        );
        $this->assertSame(
            [3, '1994-12-30/1995-01-01'],
            DefaultZone::run('Pacific/Kiritimati', static function (): array {
                $period = Period::between('1994-12-30', '1995-01-01');

                return [$period->getDays(), $period->toString()];
            })
        );
        $this->assertSame(
            '1994-12-01/1994-12-31',
            DefaultZone::run('Pacific/Kiritimati', static fn (): string => Period::month(1994, 12)->toString())
        );
        $this->assertSame(
            '1995-01-01/1995-01-02',
            DefaultZone::run('Pacific/Kiritimati', static fn (): string => Period::between('1994-12-30', '1994-12-31')->next()->toString())
        );
        $this->assertSame(
            ['2011-12-29/2011-12-29', '2011-12-30/2011-12-30', '2011-12-31/2011-12-31'],
            DefaultZone::run('Pacific/Apia', static fn (): array => array_map(
                static fn (Period $day): string => $day->toString(),
                Period::between('2011-12-29', '2011-12-31')->split(DateUnit::DAY)
            ))
        );
    }

    #[Test]
    public function shouldCountTheDays(): void
    {
        $this->assertSame(1, Period::between('2024-03-15', '2024-03-15')->getDays());
        $this->assertSame(30, Period::between('2024-03-15', '2024-04-13')->getDays());
        $this->assertSame(366, Period::year(2024)->getDays());
        $this->assertSame(365, Period::year(2025)->getDays());
        // The days are counted by the calendar, the changes of hour do not matter.
        $this->assertSame(31, Period::month(2025, 3)->getDays());
    }

    #[Test]
    public function shouldTellIfADateOrAPeriodIsInsideIt(): void
    {
        $period = Period::between('2024-03-15', '2024-04-14');

        $this->assertTrue($period->contains(new DateTimeImmutable('2024-03-15 00:00:00')));
        $this->assertTrue($period->contains(new DateTimeImmutable('2024-04-14 23:59:59')));
        $this->assertFalse($period->contains(new DateTimeImmutable('2024-03-14 23:59:59')));
        $this->assertFalse($period->contains(new DateTimeImmutable('2024-04-15')));
        $this->assertTrue($period->contains(Period::between('2024-03-20', '2024-04-01')));
        $this->assertTrue($period->contains($period));
        $this->assertFalse($period->contains(Period::between('2024-03-10', '2024-04-01')));
        $this->assertFalse($period->contains(Period::between('2024-03-20', '2024-04-20')));
    }

    #[Test]
    public function shouldTellIfItOverlapsAnotherPeriod(): void
    {
        $period = Period::between('2024-03-15', '2024-04-14');

        $this->assertTrue($period->overlaps(Period::between('2024-04-14', '2024-05-01')));
        $this->assertTrue($period->overlaps(Period::between('2024-01-01', '2024-03-15')));
        $this->assertTrue($period->overlaps(Period::year(2024)));
        $this->assertFalse($period->overlaps(Period::between('2024-04-15', '2024-05-01')));
        $this->assertFalse($period->overlaps(Period::between('2024-01-01', '2024-03-14')));
    }

    #[Test]
    public function shouldCompareWithAnotherPeriod(): void
    {
        $this->assertTrue(Period::month(2024, 2)->equals(Period::between('2024-02-01', '2024-02-29')));
        $this->assertFalse(Period::month(2024, 2)->equals(Period::between('2024-02-01', '2024-02-28')));
        $this->assertFalse(Period::month(2024, 2)->equals(Period::month(2023, 2)));
    }

    #[Test]
    public function shouldGiveTheMonthsThatItTouches(): void
    {
        $months = Period::between('2024-11-15', '2025-02-14')->getMonths();

        $this->assertSame(
            ['2024-11', '2024-12', '2025-01', '2025-02'],
            array_map(static fn (Month $month): string => $month->toString(), $months)
        );
        $this->assertSame(4, Period::between('2024-11-15', '2025-02-14')->countMonths());
        $this->assertSame(1, Period::between('2024-03-15', '2024-03-15')->countMonths());
        $this->assertSame(12, Period::year(2024)->countMonths());
    }

    #[Test]
    #[DataProvider('provideAlignmentData')]
    public function shouldTellIfItIsAlignedToAUnit(Period $period, DateUnit $unit, bool $expected): void
    {
        $this->assertSame($expected, $period->isAlignedTo($unit));
    }

    /**
     * @return array<string, array{Period, DateUnit, bool}>
     */
    public static function provideAlignmentData(): array
    {
        return [
            'any period is aligned to days' => [Period::between('2024-03-15', '2024-04-14'), DateUnit::DAY, true],
            'a month is aligned to months' => [Period::month(2024, 2), DateUnit::MONTH, true],
            'from the 15th is not aligned to months' => [Period::between('2024-03-15', '2024-04-14'), DateUnit::MONTH, false],
            'ends before the end of the month' => [Period::between('2024-03-01', '2024-03-30'), DateUnit::MONTH, false],
            'several months are aligned to months' => [Period::months(Month::of(2024, 1), Month::of(2024, 5)), DateUnit::MONTH, true],
            'a quarter is aligned to quarters' => [Period::quarter(2024, 2), DateUnit::QUARTER, true],
            'a quarter from February is not aligned to quarters' => [Period::months(Month::of(2024, 2), Month::of(2024, 4)), DateUnit::QUARTER, false],
            'a semester is aligned to quarters' => [Period::semester(2024, 1), DateUnit::QUARTER, true],
            'a semester is aligned to semesters' => [Period::semester(2024, 2), DateUnit::SEMESTER, true],
            'a quarter is not aligned to semesters' => [Period::quarter(2024, 2), DateUnit::SEMESTER, false],
            'a year is aligned to years' => [Period::year(2024), DateUnit::YEAR, true],
            'a semester is not aligned to years' => [Period::semester(2024, 1), DateUnit::YEAR, false],
            'a week from Monday to Sunday' => [Period::between('2024-01-15', '2024-01-21'), DateUnit::WEEK, true],
            'a week from Tuesday' => [Period::between('2024-01-16', '2024-01-22'), DateUnit::WEEK, false],
        ];
    }

    #[Test]
    #[DataProvider('provideMovedPeriods')]
    public function shouldMoveToTheNextAndThePreviousPeriod(Period $period, int $steps, string $next, string $previous): void
    {
        $this->assertSame($next, $period->next($steps)->toString());
        $this->assertSame($previous, $period->previous($steps)->toString());
    }

    /**
     * @return array<string, array{Period, int, string, string}>
     */
    public static function provideMovedPeriods(): array
    {
        return [
            'a month' => [Period::month(2024, 1), 1, '2024-02-01/2024-02-29', '2023-12-01/2023-12-31'],
            'a month, several steps' => [Period::month(2024, 1), 3, '2024-04-01/2024-04-30', '2023-10-01/2023-10-31'],
            'a quarter' => [Period::quarter(2024, 4), 1, '2025-01-01/2025-03-31', '2024-07-01/2024-09-30'],
            'a semester' => [Period::semester(2024, 1), 1, '2024-07-01/2024-12-31', '2023-07-01/2023-12-31'],
            'a year' => [Period::year(2024), 1, '2025-01-01/2025-12-31', '2023-01-01/2023-12-31'],
            'from the 15th, a month' => [Period::between('2024-03-15', '2024-04-14'), 1, '2024-04-15/2024-05-14', '2024-02-15/2024-03-14'],
            'from the 15th, two months' => [Period::starting('2024-03-15', DateUnit::MONTH, 2), 1, '2024-05-15/2024-07-14', '2024-01-15/2024-03-14'],
            'from the 15th, several steps' => [Period::between('2024-03-15', '2024-04-14'), 3, '2024-06-15/2024-07-14', '2023-12-15/2024-01-14'],
            'a month that does not end where the next one starts' => [Period::between('2024-03-01', '2024-03-30'), 1, '2024-03-31/2024-04-29', '2024-01-31/2024-02-29'],
            'ten days' => [Period::between('2024-01-01', '2024-01-10'), 2, '2024-01-21/2024-01-30', '2023-12-12/2023-12-21'],
            'no movement' => [Period::month(2024, 1), 0, '2024-01-01/2024-01-31', '2024-01-01/2024-01-31'],
        ];
    }

    #[Test]
    public function shouldSplitInConsecutivePeriods(): void
    {
        $months = Period::semester(2024, 2)->split(DateUnit::QUARTER);
        $this->assertSame(['2024-07-01/2024-09-30', '2024-10-01/2024-12-31'], $this->strings($months));

        $months = Period::quarter(2024, 1)->split(DateUnit::MONTH);
        $this->assertSame(
            ['2024-01-01/2024-01-31', '2024-02-01/2024-02-29', '2024-03-01/2024-03-31'],
            $this->strings($months)
        );

        // The last one ends where the period ends.
        $weeks = Period::between('2024-01-01', '2024-01-17')->split(DateUnit::WEEK);
        $this->assertSame(
            ['2024-01-01/2024-01-07', '2024-01-08/2024-01-14', '2024-01-15/2024-01-17'],
            $this->strings($weeks)
        );

        // From the 15th, the units are counted from the first day.
        $cycles = Period::between('2024-01-15', '2024-04-14')->split(DateUnit::MONTH);
        $this->assertSame(
            ['2024-01-15/2024-02-14', '2024-02-15/2024-03-14', '2024-03-15/2024-04-14'],
            $this->strings($cycles)
        );

        // Of several units.
        $this->assertSame(
            ['2024-01-01/2024-02-29', '2024-03-01/2024-04-30'],
            $this->strings(Period::months(Month::of(2024, 1), Month::of(2024, 4))->split(DateUnit::MONTH, 2))
        );
    }

    /**
     * @param list<Period> $periods
     * @return list<string>
     */
    private function strings(array $periods): array
    {
        return array_map(static fn (Period $period): string => $period->toString(), $periods);
    }

    #[Test]
    public function shouldRequireASingleYear(): void
    {
        $this->assertTrue(Period::year(2024)->isSingleYear());
        $this->assertSame(2024, Period::year(2024)->getYear());
        $month = Period::month(2024, 5);
        $this->assertSame($month, $month->requireSingleYear());

        $period = Period::between('2024-11-15', '2025-02-14');
        $this->assertFalse($period->isSingleYear());

        $this->expectException(InvalidPeriodException::class);
        $this->expectExceptionMessage('The period from 2024-11-15 to 2025-02-14 must be in a single year.');

        $period->getYear();
    }

    #[Test]
    public function shouldTellIfItStartsOnTheStartOfTheYear(): void
    {
        $this->assertTrue(Period::year(2024)->startsOnYearStart());
        $this->assertTrue(Period::quarter(2024, 1)->startsOnYearStart());
        $this->assertFalse(Period::semester(2024, 2)->startsOnYearStart());
        $this->assertFalse(Period::between('2024-01-02', '2024-03-01')->startsOnYearStart());
    }

    #[Test]
    public function shouldTellIfADateIsBeforeTheStartInTheSameYear(): void
    {
        $period = Period::semester(2024, 2);

        $this->assertTrue($period->isBeforeStartInSameYear(new DateTimeImmutable('2024-06-30 23:59:59')));
        $this->assertTrue($period->isBeforeStartInSameYear(new DateTimeImmutable('2024-01-01')));
        $this->assertFalse($period->isBeforeStartInSameYear(new DateTimeImmutable('2024-07-01')));
        $this->assertFalse($period->isBeforeStartInSameYear(new DateTimeImmutable('2024-12-31')));
        $this->assertFalse($period->isBeforeStartInSameYear(new DateTimeImmutable('2023-12-31')));
    }

    #[Test]
    public function shouldBeWrittenAsDataAndText(): void
    {
        $period = Period::between('2024-03-15', '2024-04-14');

        $this->assertSame(['start' => '2024-03-15', 'end' => '2024-04-14'], $period->toArray());
        $this->assertSame('{"start":"2024-03-15","end":"2024-04-14"}', json_encode($period));
        $this->assertSame('2024-03-15/2024-04-14', (string) $period);
    }

    #[Test]
    #[DataProvider('provideNumbers')]
    public function shouldValidateTheNumbersOfAYearAndOfAMonth(int $number, int $yearFrom, int $yearTo, ?int $length, bool $expected): void
    {
        $this->assertSame($expected, Period::isValidNumber($number, $yearFrom, $yearTo, $length));
    }

    /**
     * @return array<string, array{int, int, int, int|null, bool}>
     */
    public static function provideNumbers(): array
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
        $this->assertTrue(Period::isValidYearNumber(2024));
        $this->assertFalse(Period::isValidYearNumber(1999));
        $this->assertFalse(Period::isValidYearNumber(2101));
        $this->assertFalse(Period::isValidYearNumber(202401));
        $this->assertTrue(Period::isValidYearNumber(1999, 1900, 2000));

        $this->assertTrue(Period::isValidMonthNumber(202401));
        $this->assertFalse(Period::isValidMonthNumber(202413));
        $this->assertFalse(Period::isValidMonthNumber(199912));
        $this->assertFalse(Period::isValidMonthNumber(210101));
        $this->assertFalse(Period::isValidMonthNumber(2024));
        $this->assertTrue(Period::isValidMonthNumber(199912, 1990, 2000));
    }

    /**
     * Each unit is a whole number of them that starts and ends where the unit does:
     * a period that has only one of the two ends, or ends in another month, is not.
     *
     * @return array<string, array{string, string, DateUnit, bool}>
     */
    public static function provideAlignments(): array
    {
        return [
            'a week from Monday to Sunday' => ['2026-11-23', '2026-11-29', DateUnit::WEEK, true],
            'a week that ends on Saturday' => ['2026-11-23', '2026-11-28', DateUnit::WEEK, false],
            'a week that starts on Tuesday' => ['2026-11-24', '2026-11-29', DateUnit::WEEK, false],
            'a month that ends before its last day' => ['2026-11-01', '2026-11-29', DateUnit::MONTH, false],
            'a month that starts after its first day' => ['2026-11-02', '2026-11-30', DateUnit::MONTH, false],
            'a quarter' => ['2026-01-01', '2026-03-31', DateUnit::QUARTER, true],
            'the third quarter' => ['2026-07-01', '2026-09-30', DateUnit::QUARTER, true],
            'a quarter that ends before the last day' => ['2026-01-01', '2026-03-30', DateUnit::QUARTER, false],
            'a quarter that starts after the first day' => ['2026-01-02', '2026-03-31', DateUnit::QUARTER, false],
            'a quarter that starts in the second month' => ['2026-02-01', '2026-03-31', DateUnit::QUARTER, false],
            'a quarter that ends in the second month' => ['2026-01-01', '2026-02-28', DateUnit::QUARTER, false],
            'a semester' => ['2026-01-01', '2026-06-30', DateUnit::SEMESTER, true],
            'the second semester' => ['2026-07-01', '2026-12-31', DateUnit::SEMESTER, true],
            'a semester that ends before the last day' => ['2026-01-01', '2026-06-29', DateUnit::SEMESTER, false],
            'a semester that starts after the first day' => ['2026-01-02', '2026-06-30', DateUnit::SEMESTER, false],
            'a semester that starts in the second month' => ['2026-02-01', '2026-06-30', DateUnit::SEMESTER, false],
            'a semester that ends in the fifth month' => ['2026-01-01', '2026-05-31', DateUnit::SEMESTER, false],
            'a year' => ['2026-01-01', '2026-12-31', DateUnit::YEAR, true],
            'a year that ends before the last day' => ['2026-01-01', '2026-12-30', DateUnit::YEAR, false],
            'a year that starts after the first day' => ['2026-01-02', '2026-12-31', DateUnit::YEAR, false],
            'a year that starts in February' => ['2026-02-01', '2026-12-31', DateUnit::YEAR, false],
            'a year that ends in November' => ['2026-01-01', '2026-11-30', DateUnit::YEAR, false],
            'any days are days' => ['2026-11-03', '2026-11-05', DateUnit::DAY, true],
        ];
    }

    #[Test]
    #[DataProvider('provideAlignments')]
    public function shouldTellWhichUnitsItIsAlignedTo(string $start, string $end, DateUnit $unit, bool $expected): void
    {
        $this->assertSame($expected, Period::between($start, $end)->isAlignedTo($unit));
    }

    #[Test]
    public function shouldSayWhyANumberOfUnitsIsRefused(): void
    {
        foreach ([0, -1] as $count) {
            try {
                Period::starting('2026-01-01', DateUnit::MONTH, $count);
                $this->fail('A number of units less than 1 must be refused.');
            } catch (InvalidPeriodException $e) {
                $this->assertSame(sprintf('The number of units of the period must be 1 or greater, %d was given.', $count), $e->getMessage());
            }
            try {
                Period::month(2026, 1)->split(DateUnit::DAY, $count);
                $this->fail('A number of units less than 1 must be refused.');
            } catch (InvalidPeriodException $e) {
                $this->assertSame(sprintf('The number of units of the period must be 1 or greater, %d was given.', $count), $e->getMessage());
            }
        }
    }

    #[Test]
    public function shouldRefuseADateOfAYearWithMoreThanFourDigits(): void
    {
        $date = (new DateTimeImmutable('2026-01-01', new DateTimeZone('UTC')))->setDate(12026, 1, 1);

        $this->expectException(InvalidDateException::class);
        $this->expectExceptionMessage('The date 12026-01-01 is out of the years 1 to 9999.');

        Period::between($date, $date);
    }

    #[Test]
    public function shouldCountTheDaysOfAllTheYears(): void
    {
        // Every day from January 1 of the year 1 to December 31 of the year 9999.
        $this->assertSame(3_652_059, Period::between('0001-01-01', '9999-12-31')->getDays());
        $this->assertSame(366, Period::year(9996)->getDays());
        $this->assertSame(365, Period::year(1)->getDays());
    }

    #[Test]
    public function shouldCreateAPeriodBetweenDays(): void
    {
        $this->assertSame('2026-12-15/2027-01-14', (string) Period::between(Day::of(2026, 12, 15), Day::of(2027, 1, 14)));
        $this->assertSame('2026-12-15/2027-01-14', (string) Period::between(Day::of(2026, 12, 15), '2027-01-14'));
        $this->assertSame('0001-01-01/9999-12-31', (string) Period::between(Day::of(1, 1, 1), Day::of(9999, 12, 31)));
    }

    #[Test]
    public function shouldRefuseAPeriodWhoseLastDayIsBeforeItsFirstDay(): void
    {
        $this->expectException(InvalidPeriodException::class);

        Period::between(Day::of(2027, 1, 14), Day::of(2026, 12, 15));
    }

    #[Test]
    public function shouldGiveItsFirstAndItsLastDay(): void
    {
        $period = Period::quarter(2028, 1);

        $this->assertSame('2028-01-01', (string) $period->getStartDay());
        $this->assertSame('2028-03-31', (string) $period->getEndDay());
        $this->assertSame('9999-12-31', (string) Period::year(9999)->getEndDay());
    }

    #[Test]
    public function shouldTellIfADayIsInThePeriod(): void
    {
        $period = Period::between('2026-12-15', '2027-01-14');

        $this->assertFalse($period->contains(Day::of(2026, 12, 14)));
        $this->assertTrue($period->contains(Day::of(2026, 12, 15)));
        $this->assertTrue($period->contains(Day::of(2027, 1, 14)));
        $this->assertFalse($period->contains(Day::of(2027, 1, 15)));
    }
}
