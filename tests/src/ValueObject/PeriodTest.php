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
use Derafu\Date\Enum\DateUnit;
use Derafu\Date\Exception\InvalidDateException;
use Derafu\Date\Exception\InvalidPeriodException;
use Derafu\Date\Support\DateNotation;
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
#[UsesClass(DateNotation::class)]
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
}
