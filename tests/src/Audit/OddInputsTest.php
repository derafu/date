<?php

declare(strict_types=1);

/**
 * Derafu: Date - Months, periods, working days, date parsing and translatable date messages.
 *
 * Copyright (c) 2026 Esteban De La Fuente Rubio / Derafu <https://www.derafu.dev>
 * Licensed under the MIT License.
 * See LICENSE file for more details.
 */

namespace Derafu\TestsDate\Audit;

use DateTime;
use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;
use Derafu\Date\Contract\NotationFormatterInterface;
use Derafu\Date\Contract\NotationParserInterface;
use Derafu\Date\Enum\DateUnit;
use Derafu\Date\Enum\Weekday;
use Derafu\Date\Exception\DateException;
use Derafu\Date\Service\DateCalculator;
use Derafu\Date\Service\DateContext;
use Derafu\Date\Service\DateFormatter;
use Derafu\Date\Service\DateParser;
use Derafu\Date\Service\FixedClock;
use Derafu\Date\Service\Notation\FormatNotation;
use Derafu\Date\Service\Notation\HtmlDateNotation;
use Derafu\Date\Service\Notation\HtmlDateTimeLocalNotation;
use Derafu\Date\Service\Notation\HtmlMonthNotation;
use Derafu\Date\Service\Notation\HtmlTimeNotation;
use Derafu\Date\Service\Notation\HtmlWeekNotation;
use Derafu\Date\Service\Notation\Iso8601Notation;
use Derafu\Date\Service\Notation\SqlNotation;
use Derafu\Date\ValueObject\Month;
use Derafu\Date\ValueObject\Period;
use Derafu\Date\ValueObject\WorkCalendar;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Throwable;

/**
 * Everything that takes a text, a number or a date is given odd and extreme
 * values: what is not valid is an error of the package, never an error, a
 * warning or an exception of PHP, and nothing runs forever.
 *
 * It exercises the whole package: its coverage is given by the tests of each class.
 */
#[CoversNothing]
final class OddInputsTest extends TestCase
{
    /**
     * @return iterable<string, callable(): mixed>
     */
    private function calls(): iterable
    {
        $context = new DateContext(new DateTimeZone('America/Santiago'), new FixedClock('2026-11-28T12:00:00-03:00'));
        $parser = new DateParser($context);
        $calculator = new DateCalculator($context);
        $formatter = new DateFormatter($context);
        $calendar = new WorkCalendar(['2026-01-01'], context: $context);
        $everyDay = new WorkCalendar([], [], $context);
        $utc = new DateTimeZone('UTC');

        $texts = [
            '', ' ', "\0", "2026-11-28\0", '2026-11-28 ', "2026-11-28\n", '２０２６-１１-２８', '99999-01-01',
            '-0001-01-01', '+2026-11-28', '0000-00-00', '9999-12-31', '0001-01-01', '9999-12-31T23:59:59',
            str_repeat('9', 5000), 'tomorrow', '@99999999999999999999', '2026-11-28T10:30:00+99:00', '1e3',
            '0x10', '2026-11-28 25:00', 'next year', "\xff\xfe",
        ];
        $formats = ['', '!', '|', 'Y-m-d', 'Y-m-d H:i', 'X', '\\', 'Y-m-d\\', str_repeat('Y', 300), 'U', 'e', 'Y-m-d e'];
        $notations = [
            'Iso8601Notation' => new Iso8601Notation(),
            'SqlNotation' => new SqlNotation(),
            'HtmlDateNotation' => new HtmlDateNotation(),
            'HtmlDateTimeLocalNotation' => new HtmlDateTimeLocalNotation(),
            'HtmlMonthNotation' => new HtmlMonthNotation(),
            'HtmlWeekNotation' => new HtmlWeekNotation(),
            'HtmlTimeNotation' => new HtmlTimeNotation(),
        ];
        foreach ($formats as $format) {
            $notations["FormatNotation $format"] = new FormatNotation($format);
        }
        $integers = [
            0, 1, -1, 59, 60, 61, 9999, 10000, 202613, 200000, 999999, 1000000, 99999999, 10 ** 12,
            PHP_INT_MAX, PHP_INT_MIN,
        ];
        $dates = [
            'year 1' => new DateTimeImmutable('0001-01-01', $utc),
            'year 9999' => new DateTimeImmutable('9999-12-31 23:59:59', $utc),
            'mutable' => new DateTime('2026-11-28'),
            'Samoa' => new DateTimeImmutable('2026-11-28', new DateTimeZone('Pacific/Apia')),
        ];
        $months = ['first' => Month::of(1, 1), 'last' => Month::of(9999, 12), 'february' => Month::of(2026, 2)];
        $periods = [
            'first day' => Period::between('0001-01-01', '0001-01-01'),
            'last day' => Period::between('9999-12-31', '9999-12-31'),
            'last year' => Period::year(9999),
            'first year' => Period::year(1),
            'february' => Period::month(2026, 2),
        ];

        foreach ($texts as $index => $text) {
            $key = "text#$index";
            yield "$key parse" => static fn () => $parser->parse($text);
            yield "$key ensure" => static fn () => $parser->ensure($text);
            foreach ($notations as $name => $notation) {
                yield "$key $name isValid" => static fn () => $notation->isValid($text);
                yield "$key $name isValid in a zone" => static fn () => $notation->isValid($text, $context);
                if ($notation instanceof NotationParserInterface) {
                    yield "$key $name parse" => static fn () => $notation->parse($text, $context);
                }
            }
            yield "$key age" => static fn () => $calculator->age($text);
            yield "$key startOfDay" => static fn () => $calculator->startOfDay($text);
            yield "$key endOfDay" => static fn () => $calculator->endOfDay($text);
            yield "$key startOfWeek" => static fn () => $calculator->startOfWeek($text);
            yield "$key endOfWeek" => static fn () => $calculator->endOfWeek($text);
            yield "$key daysBetween" => static fn () => $calculator->daysBetween($text);
            yield "$key daysBetween to" => static fn () => $calculator->daysBetween('2026-01-01', $text);
            yield "$key monthsBetween" => static fn () => $calculator->monthsBetween($text);
            yield "$key countMatchingDays" => static fn () => $calculator->countMatchingDays($text, $text, ['2026-11-30']);
            yield "$key formatDate" => static fn () => $formatter->formatDate($text);
            yield "$key formatElapsed" => static fn () => $formatter->formatElapsed($text);
            yield "$key isHoliday" => static fn () => $calendar->isHoliday($text);
            yield "$key isWorkingDay" => static fn () => $calendar->isWorkingDay($text);
            yield "$key addWorkingDays" => static fn () => $calendar->addWorkingDays($text, 1);
            yield "$key countWorkingDays" => static fn () => $calendar->countWorkingDays($text, $text);
            yield "$key getWorkingDayNumber" => static fn () => $calendar->getWorkingDayNumber($text);
            yield "$key isLastWorkingDay" => static fn () => $calendar->isLastWorkingDay($text);
            yield "$key WorkCalendar holidays" => static fn () => new WorkCalendar([$text]);
            yield "$key Period::between" => static fn () => Period::between($text, '9999-12-31');
            yield "$key Period::starting" => static fn () => Period::starting($text, DateUnit::MONTH);
            yield "$key Month::fromString" => static fn () => Month::fromString($text);
            yield "$key FixedClock" => static fn () => new FixedClock($text);
            yield "$key DateUnit::fromCode" => static fn () => DateUnit::fromCode($text);
        }

        foreach ($integers as $number) {
            $key = "integer $number";
            // A million working days are a valid move that takes a million turns: the
            // numbers that are not too large are kept small, and the extremes are given as they are.
            $days = abs($number) > 3_660_000 ? $number : $number % 5000;
            yield "$key fromSpreadsheetSerial" => static fn () => $parser->fromSpreadsheetSerial($number);
            yield "$key years of that many" => static fn () => $calculator->years($number);
            yield "$key years from" => static fn () => $calculator->years(3, $number);
            yield "$key monthsBetween" => static fn () => $calculator->monthsBetween($number);
            yield "$key Month::of year" => static fn () => Month::of($number, 1);
            yield "$key Month::of month" => static fn () => Month::of(2026, $number);
            yield "$key Month::fromInt" => static fn () => Month::fromInt($number);
            yield "$key Month::tryFromInt" => static fn () => Month::tryFromInt($number);
            yield "$key Month::next" => static fn () => Month::of(2026, 11)->next($number);
            yield "$key Month::previous" => static fn () => Month::of(2026, 11)->previous($number);
            yield "$key formatMonth" => static fn () => $formatter->formatMonth($number);
            yield "$key Period::month" => static fn () => Period::month($number, 1);
            yield "$key Period::quarter" => static fn () => Period::quarter(2026, $number);
            yield "$key Period::semester" => static fn () => Period::semester(2026, $number);
            yield "$key Period::year" => static fn () => Period::year($number);
            yield "$key Period::starting days" => static fn () => Period::starting('2026-01-01', DateUnit::DAY, $number);
            yield "$key Period::starting months" => static fn () => Period::starting('2026-01-01', DateUnit::MONTH, $number);
            yield "$key Period::next" => static fn () => Period::month(2026, 2)->next($number);
            yield "$key Period::previous" => static fn () => Period::month(2026, 2)->previous($number);
            yield "$key Period::next of days" => static fn () => Period::between('2026-01-01', '2026-01-10')->next($number);
            yield "$key Period::split" => static fn () => Period::month(2026, 2)->split(DateUnit::DAY, $number);
            yield "$key addWorkingDays" => static fn () => $everyDay->addWorkingDays('2026-01-01', $days);
            yield "$key subtractWorkingDays" => static fn () => $everyDay->subtractWorkingDays('2026-01-01', $days);
            yield "$key getNthWorkingDay" => static fn () => $calendar->getNthWorkingDay(Month::of(2026, 11), $number);
            yield "$key Period::isValidNumber" => static fn () => Period::isValidNumber($number);
            foreach (DateUnit::cases() as $unit) {
                yield "$key {$unit->name} add" => static fn () => $unit->add(new DateTimeImmutable('2026-11-28'), $number);
                yield "$key {$unit->name} subtract" => static fn () => $unit->subtract(new DateTimeImmutable('2026-11-28'), $number);
            }
        }

        foreach ($dates as $name => $date) {
            $key = "date $name";
            yield "$key age" => static fn () => $calculator->age($date);
            yield "$key startOfDay" => static fn () => $calculator->startOfDay($date);
            yield "$key endOfDay" => static fn () => $calculator->endOfDay($date);
            yield "$key startOfWeek" => static fn () => $calculator->startOfWeek($date);
            yield "$key endOfWeek" => static fn () => $calculator->endOfWeek($date);
            yield "$key daysBetween" => static fn () => $calculator->daysBetween($date);
            yield "$key formatDate" => static fn () => $formatter->formatDate($date);
            yield "$key formatElapsed" => static fn () => $formatter->formatElapsed($date);
            yield "$key addWorkingDays" => static fn () => $calendar->addWorkingDays($date, 1);
            yield "$key subtractWorkingDays" => static fn () => $calendar->subtractWorkingDays($date, 1);
            yield "$key isLastWorkingDay" => static fn () => $calendar->isLastWorkingDay($date);
            yield "$key Period::between" => static fn () => Period::between($date, $date);
            yield "$key Month::fromDate" => static fn () => Month::fromDate($date);
            yield "$key Weekday::fromDate" => static fn () => Weekday::fromDate($date);
            foreach ($notations as $name => $notation) {
                if ($notation instanceof NotationFormatterInterface) {
                    yield "$key $name format" => static fn () => $notation->format($date);
                }
            }
            foreach (DateUnit::cases() as $unit) {
                yield "$key {$unit->name} add" => static fn () => $unit->add($date);
                yield "$key {$unit->name} subtract" => static fn () => $unit->subtract($date);
            }
        }

        foreach ($months as $name => $month) {
            $key = "month $name";
            yield "$key startOfMonth" => static fn () => $calculator->startOfMonth($month);
            yield "$key startOfLastDay" => static fn () => $calculator->startOfDay($month->getLastDay());
            yield "$key endOfMonth" => static fn () => $calculator->endOfMonth($month);
            yield "$key next" => static fn () => $month->next();
            yield "$key previous" => static fn () => $month->previous();
            yield "$key toPeriod" => static fn () => $month->toPeriod();
            yield "$key toInt" => static fn () => $month->toInt();
            yield "$key formatMonth" => static fn () => $formatter->formatMonth($month);
            yield "$key getNthWorkingDay" => static fn () => $calendar->getNthWorkingDay($month, 1);
            yield "$key Period::months" => static fn () => Period::months($month, $month->next());
        }

        foreach ($periods as $name => $period) {
            $key = "period $name";
            yield "$key startOfPeriod" => static fn () => $calculator->startOfPeriod($period);
            yield "$key startOfEndDay" => static fn () => $calculator->startOfDay($period->getEndDay());
            yield "$key endOfPeriod" => static fn () => $calculator->endOfPeriod($period);
            yield "$key next" => static fn () => $period->next();
            yield "$key next(2)" => static fn () => $period->next(2);
            yield "$key previous" => static fn () => $period->previous();
            yield "$key previous(2)" => static fn () => $period->previous(2);
            yield "$key getDays" => static fn () => $period->getDays();
            yield "$key getMonths" => static fn () => $period->getMonths();
            yield "$key contains" => static fn () => $period->contains(new DateTimeImmutable('2026-11-28'));
            yield "$key toString" => static fn () => $period->toString();
            foreach (DateUnit::cases() as $unit) {
                yield "$key split {$unit->name}" => static fn () => $period->split($unit);
                yield "$key isAlignedTo {$unit->name}" => static fn () => $period->isAlignedTo($unit);
                yield "$key starting {$unit->name}" => static fn () => Period::starting($period->toArray()['start'], $unit);
            }
        }
    }

    #[Test]
    public function shouldFailOnlyWithErrorsOfThePackageAndWithoutWarningsOfPhp(): void
    {
        $leaks = [];
        $count = 0;
        $started = microtime(true);

        foreach ($this->calls() as $label => $call) {
            $count++;
            $warning = null;
            set_error_handler(static function (int $number, string $message) use (&$warning): bool {
                $warning = $message;

                return true;
            });

            try {
                $call();
            } catch (DateException) {
                // The package refuses what it does not accept: that is the answer.
            } catch (Throwable $exception) {
                $leaks[] = sprintf('%s: %s %s', $label, $exception::class, $exception->getMessage());
            } finally {
                restore_error_handler();
            }

            if ($warning !== null) {
                $leaks[] = sprintf('%s: warning of PHP, %s', $label, $warning);
            }
        }

        $this->assertGreaterThan(1900, $count);
        $this->assertSame([], array_slice($leaks, 0, 20));
        // Nothing runs through centuries: all of it takes a few seconds, and a loop that does
        // not end in the last year takes minutes.
        $this->assertLessThan(40, microtime(true) - $started);
    }

    #[Test]
    public function shouldGiveADateOrAnErrorOfThePackageForTheDatesOfTheLimits(): void
    {
        // The calls above only check that nothing leaks: here the answers are values.
        $context = new DateContext(new DateTimeZone('UTC'));
        $calculator = new DateCalculator($context);

        $this->assertInstanceOf(DateTimeInterface::class, $calculator->endOfDay('9999-12-31'));
        $this->assertSame('9999-12-31', $calculator->endOfDay('9999-12-31')->format('Y-m-d'));
        $this->assertSame('0001-01-01', $calculator->startOfDay('0001-01-01')->format('Y-m-d'));
    }
}
