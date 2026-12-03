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
use Derafu\Date\Enum\Weekday;
use Derafu\Date\Exception\InvalidDateException;
use Derafu\Date\Service\DateContext;
use Derafu\Date\Service\DateParser;
use Derafu\Date\Service\Notation\AbstractMomentNotation;
use Derafu\Date\Service\Notation\AbstractNotation;
use Derafu\Date\Service\Notation\FormatNotation;
use Derafu\Date\Service\SystemClock;
use Derafu\Date\Support\WallTime;
use Derafu\Date\ValueObject\Day;
use Derafu\Date\ValueObject\Month;
use Derafu\Date\ValueObject\WorkCalendar;
use Derafu\TestsDate\Fixture\DefaultZone;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(WorkCalendar::class)]
#[UsesClass(Month::class)]
#[UsesClass(DateParser::class)]
#[UsesClass(DateContext::class)]
#[UsesClass(SystemClock::class)]
#[UsesClass(FormatNotation::class)]
#[UsesClass(AbstractNotation::class)]
#[UsesClass(AbstractMomentNotation::class)]
#[UsesClass(WallTime::class)]
#[UsesClass(Weekday::class)]
#[UsesClass(Day::class)]
class WorkCalendarTest extends TestCase
{
    #[Test]
    public function shouldKeepTheHolidaysSortedAndWithoutRepeating(): void
    {
        $calendar = new WorkCalendar(['2024-05-01', new DateTimeImmutable('2024-01-01 15:00'), '2024-05-01']);

        $this->assertSame(['2024-01-01', '2024-05-01'], $calendar->getHolidays());
        $this->assertSame([Weekday::SATURDAY, Weekday::SUNDAY], $calendar->getWeekend());
        $this->assertTrue($calendar->isHoliday('2024-05-01'));
        $this->assertTrue($calendar->isHoliday(new DateTimeImmutable('2024-01-01 23:00')));
        $this->assertFalse($calendar->isHoliday('2024-05-02'));
    }

    #[Test]
    public function shouldRejectAHolidayThatIsNotADate(): void
    {
        $this->expectException(InvalidDateException::class);

        new WorkCalendar(['2024-02-30']);
    }

    #[Test]
    public function shouldGiveAnotherCalendarWithOtherHolidaysOrWeekend(): void
    {
        $calendar = new WorkCalendar(['2024-05-01']);

        $other = $calendar->withHolidays(['2024-06-01']);
        $this->assertSame(['2024-06-01'], $other->getHolidays());
        $this->assertSame(['2024-05-01'], $calendar->getHolidays());

        $friday = $calendar->withWeekend([Weekday::FRIDAY, Weekday::SATURDAY]);
        $this->assertSame([Weekday::FRIDAY, Weekday::SATURDAY], $friday->getWeekend());
        $this->assertSame(['2024-05-01'], $friday->getHolidays());
        // Friday January 19 is not a working day with that weekend; Sunday January 21 is.
        $this->assertFalse($friday->isWorkingDay('2024-01-19'));
        $this->assertTrue($friday->isWorkingDay('2024-01-21'));
    }

    #[Test]
    public function shouldTellIfADayIsAWorkingDay(): void
    {
        $calendar = new WorkCalendar(['2024-01-16']);

        $this->assertTrue($calendar->isWorkingDay('2024-01-15'));
        $this->assertFalse($calendar->isWorkingDay('2024-01-16'));
        $this->assertFalse($calendar->isWorkingDay('2024-01-20'));
        $this->assertFalse($calendar->isWorkingDay('2024-01-21'));
    }

    /**
     * @param list<string> $holidays
     */
    #[Test]
    #[DataProvider('provideWorkingDayData')]
    public function shouldFindTheWorkingDayOfAMonth(
        int $year,
        int $month,
        int $number,
        array $holidays,
        ?string $expected
    ): void {
        $result = (new WorkCalendar($holidays))->getNthWorkingDay(Month::of($year, $month), $number);

        $this->assertSame($expected, $result?->format('Y-m-d'));
    }

    /**
     * @return array<string, array{int, int, int, list<string>, string|null}>
     */
    public static function provideWorkingDayData(): array
    {
        return [
            'first working day' => [2024, 1, 1, [], '2024-01-01'],
            'with weekend' => [2024, 1, 2, [], '2024-01-02'],
            'with holiday' => [2024, 1, 2, ['2024-01-02'], '2024-01-03'],
            'fifth working day' => [2024, 3, 5, [], '2024-03-07'],
            // March 1, 2025 is a Saturday.
            'first working day of a month that starts on weekend' => [2025, 3, 1, [], '2025-03-03'],
            'too many working days for the month' => [2024, 1, 50, [], null],
            'too many working days, march' => [2024, 3, 40, [], null],
        ];
    }

    #[Test]
    public function shouldRejectANumberOfWorkingDayLessThanOne(): void
    {
        $this->expectException(InvalidDateException::class);

        (new WorkCalendar())->getNthWorkingDay(Month::of(2024, 1), 0);
    }

    /**
     * @param list<string> $holidays
     */
    #[Test]
    #[DataProvider('provideWorkingDaysData')]
    public function shouldAddWorkingDays(string $start, int $days, array $holidays, string $expected): void
    {
        $result = (new WorkCalendar($holidays))->addWorkingDays($start, $days);

        $this->assertSame($expected, $result->format('Y-m-d'));
    }

    /**
     * @return array<string, array{string, int, list<string>, string}>
     */
    public static function provideWorkingDaysData(): array
    {
        return [
            'add one day' => ['2024-01-15', 1, [], '2024-01-16'],
            'skip weekend' => ['2024-01-19', 1, [], '2024-01-22'],
            'skip holiday' => ['2024-01-15', 1, ['2024-01-16'], '2024-01-17'],
            'skip multiple holidays' => ['2024-01-15', 2, ['2024-01-16', '2024-01-17'], '2024-01-19'],
            'skip multiple holidays and weekend' => ['2024-01-16', 2, ['2024-01-17', '2024-01-18'], '2024-01-22'],
            'no days to add' => ['2024-01-15', 0, [], '2024-01-15'],
            'negative days go back' => ['2024-01-15', -1, [], '2024-01-12'],
        ];
    }

    #[Test]
    public function shouldSubtractWorkingDaysSkippingWeekendsAndHolidays(): void
    {
        $calendar = new WorkCalendar();

        // Monday 2024-01-15: the previous working day is Friday 2024-01-12.
        $this->assertSame('2024-01-12', $calendar->subtractWorkingDays('2024-01-15', 1)->format('Y-m-d'));
        $this->assertSame('2024-01-11', $calendar->subtractWorkingDays('2024-01-15', 2)->format('Y-m-d'));
        $this->assertSame('2024-01-11', (new WorkCalendar(['2024-01-10']))->subtractWorkingDays('2024-01-15', 2)->format('Y-m-d'));
        $this->assertSame('2024-01-09', (new WorkCalendar(['2024-01-12']))->subtractWorkingDays('2024-01-15', 3)->format('Y-m-d'));
        $this->assertSame('2024-01-15', $calendar->subtractWorkingDays('2024-01-15', 0)->format('Y-m-d'));
        $this->assertSame('2024-01-16', $calendar->subtractWorkingDays('2024-01-15', -1)->format('Y-m-d'));
    }

    #[Test]
    public function shouldNotChangeTheDateThatIsGiven(): void
    {
        $date = new DateTimeImmutable('2024-01-15 10:30:00');

        $result = (new WorkCalendar())->subtractWorkingDays($date, 3);

        $this->assertSame('2024-01-15 10:30:00', $date->format('Y-m-d H:i:s'));
        $this->assertSame('2024-01-10 10:30:00', $result->format('Y-m-d H:i:s'));
    }

    #[Test]
    public function shouldGiveTheNumberOfAWorkingDayInItsMonth(): void
    {
        $calendar = new WorkCalendar(['2024-01-02']);

        $this->assertSame(1, $calendar->getWorkingDayNumber('2024-01-01'));
        $this->assertNull($calendar->getWorkingDayNumber('2024-01-02'));
        $this->assertSame(2, $calendar->getWorkingDayNumber('2024-01-03'));
        $this->assertNull($calendar->getWorkingDayNumber('2024-01-06'));
        $this->assertSame(5, $calendar->getWorkingDayNumber('2024-01-08'));
    }

    /**
     * @param list<string> $holidays
     */
    #[Test]
    #[DataProvider('provideLastWorkingDayData')]
    public function shouldCheckTheLastWorkingDay(string $date, array $holidays, bool $expected): void
    {
        $this->assertSame($expected, (new WorkCalendar($holidays))->isLastWorkingDay($date));
    }

    /**
     * @return array<string, array{string, list<string>, bool}>
     */
    public static function provideLastWorkingDayData(): array
    {
        return [
            'last day is working' => ['2024-01-31', [], true],
            'february 2024 ends on a Thursday' => ['2024-02-29', [], true],
            'not last working day' => ['2024-01-15', [], false],
            'last working day with holiday' => ['2024-01-30', ['2024-01-31'], true],
            'weekend day' => ['2024-01-27', [], false],
            'last working day before a weekend' => ['2024-03-29', [], true],
            'last working day of the year' => ['2024-12-31', [], true],
        ];
    }

    private function context(string $zone): DateContext
    {
        return new DateContext(new DateTimeZone($zone));
    }

    /**
     * The first working day of November 2026, which starts on a Sunday.
     *
     * @return array<string, array{string, string}>
     */
    public static function provideZones(): array
    {
        return [
            'origin' => ['UTC', '2026-11-02T00:00:00+00:00'],
            'behind, with daylight saving time' => ['America/Santiago', '2026-11-02T00:00:00-03:00'],
            'ahead' => ['Asia/Tokyo', '2026-11-02T00:00:00+09:00'],
        ];
    }

    #[Test]
    #[DataProvider('provideZones')]
    public function shouldGiveTheWorkingDayOfAMonthInTheZoneOfTheCalendar(string $zone, string $expected): void
    {
        $month = Month::of(2026, 11);

        foreach (DefaultZone::ALL as $default) {
            $result = DefaultZone::run(
                $default,
                fn (): ?DateTimeImmutable => (new WorkCalendar([], context: $this->context($zone)))->getNthWorkingDay($month, 1)
            );

            $this->assertSame($expected, $result?->format('c'));
        }
    }

    #[Test]
    public function shouldGiveTheFirstHourOfAWorkingDayThatHasNoMidnight(): void
    {
        $calendar = new WorkCalendar([], [], $this->context('Africa/Cairo'));

        // August 1, 2014 has no midnight in Cairo.
        $this->assertSame(
            '2014-08-01T01:00:00+03:00',
            $calendar->getNthWorkingDay(Month::of(2014, 8), 1)?->format('c')
        );
    }

    #[Test]
    public function shouldKeepTheZoneOfTheCalendarInTheCalendarsThatItGives(): void
    {
        $calendar = new WorkCalendar([], context: $this->context('Asia/Tokyo'));
        $month = Month::of(2026, 11);

        $this->assertSame('2026-11-02T00:00:00+09:00', $calendar->withHolidays(['2026-11-30'])->getNthWorkingDay($month, 1)?->format('c'));
        // Without Sunday in the weekend, November 1 is a working day.
        $this->assertSame('2026-11-01T00:00:00+09:00', $calendar->withWeekend([Weekday::SATURDAY])->getNthWorkingDay($month, 1)?->format('c'));
    }

    #[Test]
    public function shouldReadTheTextsInTheZoneOfTheCalendarAndKeepTheZoneOfTheDates(): void
    {
        $calendar = new WorkCalendar([], context: $this->context('America/Santiago'));
        $tokyo = new DateTimeImmutable('2024-01-15T10:30:00+09:00');

        $this->assertSame('2024-01-16T00:00:00-03:00', $calendar->addWorkingDays('2024-01-15', 1)->format('c'));
        $this->assertSame('2024-01-16T10:30:00+09:00', $calendar->addWorkingDays($tokyo, 1)->format('c'));
        $this->assertSame('2024-01-12T10:30:00+09:00', $calendar->subtractWorkingDays($tokyo, 1)->format('c'));
    }

    #[Test]
    public function shouldTakeTheDayThatADateShowsInItsOwnZone(): void
    {
        $calendar = new WorkCalendar(['2024-01-16'], context: $this->context('America/Santiago'));
        // It is Tuesday, January 16 in Tokyo and still Monday in Santiago.
        $tokyo = new DateTimeImmutable('2024-01-16T01:00:00+09:00');

        foreach (DefaultZone::ALL as $zone) {
            DefaultZone::run($zone, function () use ($calendar, $tokyo): void {
                $this->assertTrue($calendar->isHoliday($tokyo));
                $this->assertFalse($calendar->isWorkingDay($tokyo));
                $this->assertNull($calendar->getWorkingDayNumber($tokyo));
                $this->assertSame(0, $calendar->countWorkingDays($tokyo, $tokyo));
                $this->assertSame(1, $calendar->countWorkingDays('2024-01-15', $tokyo));
            });
        }
        $this->assertTrue((new WorkCalendar([$tokyo]))->isHoliday('2024-01-16'));
        $this->assertSame(['2024-01-16'], (new WorkCalendar([$tokyo]))->getHolidays());
    }

    #[Test]
    public function shouldKeepTheTimeOfTheDateAcrossTheHourThatAZoneSkips(): void
    {
        // Clocks go forward in Santiago on September 6, 2026 at 00:00, to 01:00.
        $calendar = new WorkCalendar([], [], $this->context('America/Santiago'));
        $date = new DateTimeImmutable('2026-09-05 00:30', new DateTimeZone('America/Santiago'));

        // The day that it gives has no 00:30: it is the hour after it.
        $this->assertSame('2026-09-06T01:30:00-03:00', $calendar->addWorkingDays($date, 1)->format('c'));
        // The days that follow keep the time that the date had.
        $this->assertSame('2026-09-07T00:30:00-03:00', $calendar->addWorkingDays($date, 2)->format('c'));
        $this->assertSame('2026-09-08T00:30:00-03:00', $calendar->addWorkingDays($date, 3)->format('c'));
        $this->assertSame(
            '2026-09-04T00:30:00-04:00',
            $calendar->subtractWorkingDays(new DateTimeImmutable('2026-09-07 00:30', new DateTimeZone('America/Santiago')), 3)->format('c')
        );
    }

    #[Test]
    public function shouldCountTheDaysOfTheCalendarWhateverTheDefaultZoneOfPhpIs(): void
    {
        // Samoa had no December 30, 2011: it is a day of the calendar all the same.
        $calendar = new WorkCalendar([], [], $this->context('UTC'));

        $this->assertSame(3, DefaultZone::run(
            'Pacific/Apia',
            static fn (): int => $calendar->countWorkingDays('2011-12-29', '2011-12-31')
        ));
        $this->assertSame(31, DefaultZone::run(
            'Pacific/Apia',
            static fn (): ?int => $calendar->getWorkingDayNumber('2011-12-31')
        ));
    }

    #[Test]
    public function shouldCountTheDaysAcrossTheDayThatAZoneSkipsAnHourOf(): void
    {
        $calendar = new WorkCalendar([], [], $this->context('America/Santiago'));

        $this->assertSame(3, $calendar->countWorkingDays('2026-09-05', '2026-09-07'));
        $this->assertSame(6, $calendar->getWorkingDayNumber('2026-09-06'));
        $this->assertSame('2026-09-06', $calendar->addWorkingDays('2026-09-05', 1)->format('Y-m-d'));
    }

    #[Test]
    public function shouldRefuseAWeekendOfEveryDayOfTheWeek(): void
    {
        $this->expectException(InvalidDateException::class);
        $this->expectExceptionMessage('The weekend cannot be every day of the week.');

        new WorkCalendar([], Weekday::cases());
    }

    #[Test]
    public function shouldAcceptAWeekendOfSixDaysAndOfRepeatedDays(): void
    {
        $sixDays = array_slice(Weekday::cases(), 0, 6);
        $repeated = [...$sixDays, ...$sixDays];

        $this->assertCount(6, (new WorkCalendar([], $sixDays))->getWeekend());
        // Sunday is the only working day.
        $this->assertSame('2026-11-29', (new WorkCalendar([], $sixDays))->addWorkingDays('2026-11-23', 1)->format('Y-m-d'));
        $this->assertSame('2026-11-29', (new WorkCalendar([], $repeated))->addWorkingDays('2026-11-23', 1)->format('Y-m-d'));
        $this->assertSame([], (new WorkCalendar([], []))->getWeekend());
        // Seven days of the list, and six of them different.
        $sevenWithARepeated = [...$sixDays, Weekday::MONDAY];
        $this->assertCount(7, (new WorkCalendar([], $sevenWithARepeated))->getWeekend());
        $this->assertSame('2026-11-29', (new WorkCalendar([], $sevenWithARepeated))->addWorkingDays('2026-11-23', 1)->format('Y-m-d'));
    }

    /**
     * @return array<string, array{int}>
     */
    public static function provideNumbersOfDaysThatAreTooLarge(): array
    {
        return [
            'the highest integer' => [PHP_INT_MAX],
            'the lowest integer' => [PHP_INT_MIN],
            'more than the days of the years' => [3_660_001],
            'less than minus the days of the years' => [-3_660_001],
        ];
    }

    #[Test]
    #[DataProvider('provideNumbersOfDaysThatAreTooLarge')]
    public function shouldRefuseANumberOfWorkingDaysThatLeavesTheYears(int $days): void
    {
        $calendar = new WorkCalendar();

        foreach (['addWorkingDays', 'subtractWorkingDays'] as $method) {
            try {
                $calendar->$method('2026-01-01', $days);
                $this->fail('A number of working days that leaves the years must be refused.');
            } catch (InvalidDateException $e) {
                $this->assertSame(sprintf('The number of steps %d leaves the years 1 to 9999.', $days), $e->getMessage());
            }
        }
    }

    #[Test]
    public function shouldRefuseWorkingDaysThatLeaveTheYearsInsteadOfLookingForeverForThem(): void
    {
        $calendar = new WorkCalendar();

        foreach ([
            ['addWorkingDays', '9999-12-30', 5, '10000-01-01'],
            ['subtractWorkingDays', '0001-01-02', 5, '0000-12-31'],
            ['addWorkingDays', '0001-01-08', -10, '0000-12-31'],
        ] as [$method, $date, $days, $out]) {
            try {
                $calendar->$method($date, $days);
                $this->fail('Working days that leave the years must be refused.');
            } catch (InvalidDateException $e) {
                $this->assertSame(sprintf('The date %s is out of the years 1 to 9999.', $out), $e->getMessage());
            }
        }
        // The days up to the last one of the years are fine.
        $this->assertSame('9999-12-31', $calendar->addWorkingDays('9999-12-30', 1)->format('Y-m-d'));
    }

    #[Test]
    public function shouldTellTheLastWorkingDayOfTheLastMonthOfTheYears(): void
    {
        // December 31, 9999 is a Friday: there are no days after it.
        $calendar = new WorkCalendar();

        $this->assertTrue($calendar->isLastWorkingDay('9999-12-31'));
        $this->assertFalse($calendar->isLastWorkingDay('9999-12-30'));
    }

    #[Test]
    public function shouldCountAndNumberTheWorkingDaysUpToTheLastDayOfTheYears(): void
    {
        // December 31, 9999 is a Friday, and the month starts on a Wednesday.
        $calendar = new WorkCalendar();
        $started = microtime(true);

        $this->assertSame(3, $calendar->countWorkingDays('9999-12-29', '9999-12-31'));
        $this->assertSame(1, $calendar->countWorkingDays('9999-12-31', '9999-12-31'));
        $this->assertSame(0, $calendar->countWorkingDays('9999-12-31', '9999-12-30'));
        $this->assertSame(23, $calendar->getWorkingDayNumber('9999-12-31'));
        $this->assertSame(22, $calendar->getWorkingDayNumber('9999-12-30'));
        $this->assertNull($calendar->getWorkingDayNumber('9999-12-26'));
        // It ends with the last day: the days that follow are not counted one by one.
        $this->assertLessThan(5, microtime(true) - $started);
    }

    #[Test]
    public function shouldCountTheWorkingDaysOfARange(): void
    {
        $calendar = new WorkCalendar(['2024-01-17']);

        $this->assertSame(4, $calendar->countWorkingDays('2024-01-15', '2024-01-21'));
        $this->assertSame(1, $calendar->countWorkingDays('2024-01-15', '2024-01-15'));
        $this->assertSame(0, $calendar->countWorkingDays('2024-01-20', '2024-01-21'));
        $this->assertSame(0, $calendar->countWorkingDays('2024-01-22', '2024-01-15'));
    }

    #[Test]
    public function shouldNotTellADayThatIsNotWorkingAsTheLastWorkingDay(): void
    {
        $calendar = new WorkCalendar();

        // May 31, 2026 is a Sunday, and the next working day is in June.
        $this->assertFalse($calendar->isLastWorkingDay('2026-05-31'));
        $this->assertFalse($calendar->isLastWorkingDay('2026-05-30'));
        $this->assertTrue($calendar->isLastWorkingDay('2026-05-29'));
        // A holiday on a Friday that ends the month.
        $this->assertFalse((new WorkCalendar(['2026-05-29']))->isLastWorkingDay('2026-05-29'));
        $this->assertTrue((new WorkCalendar(['2026-05-29']))->isLastWorkingDay('2026-05-28'));
    }

    #[Test]
    public function shouldRefuseOneDayMoreThanTheLimitAndTellItAsSuch(): void
    {
        $calendar = new WorkCalendar([], []);

        foreach ([3_660_001, -3_660_001] as $days) {
            try {
                $calendar->addWorkingDays('2026-01-01', $days);
                $this->fail('A number of days above the limit must be refused.');
            } catch (InvalidDateException $e) {
                $this->assertSame(sprintf('The number of steps %d leaves the years 1 to 9999.', $days), $e->getMessage());
            }
        }
        foreach ([3_660_000, -3_660_000] as $days) {
            try {
                $calendar->addWorkingDays('2026-01-01', $days);
                $this->fail('A move of the limit leaves the years.');
            } catch (InvalidDateException $e) {
                $this->assertStringContainsString('is out of the years 1 to 9999', $e->getMessage());
            }
        }
    }

    #[Test]
    public function shouldWorkWithDaysWhateverTheZoneOfTheCalendarIs(): void
    {
        // September 18 and 19, 2026 are holidays in Chile: a Friday and a Saturday.
        foreach (['Pacific/Honolulu', 'America/Santiago', 'Asia/Tokyo'] as $zone) {
            $calendar = new WorkCalendar([Day::of(2026, 9, 18), '2026-09-19'], context: $this->context($zone));

            $this->assertSame(['2026-09-18', '2026-09-19'], $calendar->getHolidays(), $zone);
            $this->assertTrue($calendar->isHoliday(Day::of(2026, 9, 18)), $zone);
            $this->assertFalse($calendar->isHoliday(Day::of(2026, 9, 17)), $zone);
            $this->assertFalse($calendar->isWorkingDay(Day::of(2026, 9, 18)), $zone);
            $this->assertTrue($calendar->isWorkingDay(Day::of(2026, 9, 17)), $zone);
            $this->assertSame(13, $calendar->getWorkingDayNumber(Day::of(2026, 9, 17)), $zone);
            $this->assertNull($calendar->getWorkingDayNumber(Day::of(2026, 9, 18)), $zone);
            $this->assertTrue($calendar->isLastWorkingDay(Day::of(2026, 9, 30)), $zone);
            $this->assertFalse($calendar->isLastWorkingDay(Day::of(2026, 9, 29)), $zone);
            $this->assertSame(2, $calendar->countWorkingDays(Day::of(2026, 9, 17), Day::of(2026, 9, 21)), $zone);
        }
    }

    #[Test]
    public function shouldMoveADayByWorkingDaysGivingADay(): void
    {
        $calendar = new WorkCalendar([Day::of(2026, 9, 18), Day::of(2026, 9, 19)], context: $this->context('Asia/Tokyo'));

        $next = $calendar->addWorkingDays(Day::of(2026, 9, 17), 1);
        $this->assertInstanceOf(Day::class, $next);
        $this->assertSame('2026-09-21', (string) $next);
        $previous = $calendar->subtractWorkingDays(Day::of(2026, 9, 21), 1);
        $this->assertInstanceOf(Day::class, $previous);
        $this->assertSame('2026-09-17', (string) $previous);
        $this->assertSame('2026-09-21', (string) $calendar->subtractWorkingDays(Day::of(2026, 9, 17), -1));
        // A date keeps being a date, with its time and its zone.
        $this->assertSame(
            '2026-09-21T10:30:00-03:00',
            $calendar->addWorkingDays(new DateTimeImmutable('2026-09-17T10:30:00-03:00'), 1)->format('c')
        );
    }
}
