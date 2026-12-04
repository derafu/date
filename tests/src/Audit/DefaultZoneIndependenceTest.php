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

use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;
use Derafu\Date\Enum\DateUnit;
use Derafu\Date\Service\DateCalculator;
use Derafu\Date\Service\DateContext;
use Derafu\Date\Service\DateFormatter;
use Derafu\Date\Service\DateParser;
use Derafu\Date\Service\FixedClock;
use Derafu\Date\Service\Notation\FormatNotation;
use Derafu\Date\Service\Notation\HtmlDateNotation;
use Derafu\Date\Service\Notation\HtmlDateTimeLocalNotation;
use Derafu\Date\Service\Notation\Iso8601Notation;
use Derafu\Date\Service\Notation\SqlNotation;
use Derafu\Date\ValueObject\Day;
use Derafu\Date\ValueObject\Month;
use Derafu\Date\ValueObject\Period;
use Derafu\Date\ValueObject\WorkCalendar;
use Derafu\TestsDate\Fixture\DefaultZone;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Throwable;

/**
 * A service that is given a zone gives the same answers whatever the default
 * zone of PHP is: every operation that depends on the zone is run over a set of
 * texts, dates and months, in several default zones, and the answers are compared.
 *
 * It exercises the whole package: its coverage is given by the tests of each class.
 */
#[CoversNothing]
final class DefaultZoneIndependenceTest extends TestCase
{
    /**
     * The answers with UTC as the default zone of PHP, which the others are compared with.
     *
     * @var array<string, string>|null
     */
    private static ?array $baseline = null;

    /**
     * @return array<string, array{string}>
     */
    public static function provideDefaultZones(): array
    {
        return [
            'Santiago' => ['America/Santiago'],
            'Tokyo' => ['Asia/Tokyo'],
            'Samoa' => ['Pacific/Apia'],
            'Lord Howe' => ['Australia/Lord_Howe'],
        ];
    }

    #[Test]
    #[DataProvider('provideDefaultZones')]
    public function shouldGiveTheSameAnswersWhateverTheDefaultZoneOfPhpIs(string $zone): void
    {
        $expected = self::$baseline ??= DefaultZone::run('UTC', fn (): array => $this->answers());
        $actual = DefaultZone::run($zone, fn (): array => $this->answers());

        $this->assertGreaterThan(5000, count($expected));
        $different = array_keys(array_diff_assoc($actual, $expected));
        $this->assertSame([], array_slice($different, 0, 10));
        $this->assertSame(array_keys($expected), array_keys($actual));
    }

    /**
     * The answers of every operation, by name.
     *
     * @return array<string, string>
     */
    private function answers(): array
    {
        $answers = [];
        $zones = ['UTC', 'America/Santiago', 'Asia/Tokyo', 'Pacific/Apia', 'Asia/Tehran'];
        $nows = ['2026-11-28T23:30:00-03:00', '2026-09-05T23:45:00-04:00'];
        $texts = [
            '2026-11-28', '2026-09-06', '2026-09-06 00:30', '2026-09-06T00:30', '2026-11-28T10:30:00+09:00',
            '2026-11-28T10:30:00Z', 'tomorrow', 'today', 'next monday', 'June 5', '+1 week', '10:00', '2011-12-30',
            '2020-09-20', '2014-08-01', '2009-06-01', '2026-02-30', '2026-04-04 23:30', 'last day of february',
            // The edges of the years that are supported and the middle of the last century.
            '1900-01-01', '1900-01-02T00:30', '1918-01-02 00:30', '1947-03-31', '1965-03-14T10:30:00', '2000-02-29',
            '2100-06-15T23:59:59', '2100-12-31', '2100-12-31 23:59:59',
        ];
        $objects = [
            'tokyo' => new DateTimeImmutable('2026-11-30T01:00:00+09:00'),
            'santiago' => new DateTimeImmutable('2026-09-05 23:30', new DateTimeZone('America/Santiago')),
            'samoa' => new DateTimeImmutable('2011-12-31 10:00', new DateTimeZone('Pacific/Apia')),
            'old' => new DateTimeImmutable('1900-01-02 00:30', new DateTimeZone('Asia/Tehran')),
            'far' => new DateTimeImmutable('2100-12-31 23:30', new DateTimeZone('America/Santiago')),
        ];
        $months = [Month::of(2026, 9), Month::of(2026, 11), Month::of(2014, 8), Month::of(2011, 12), Month::of(1994, 12), Month::of(1900, 1), Month::of(2100, 12)];

        foreach ($zones as $zone) {
            foreach ($nows as $now) {
                $context = new DateContext(new DateTimeZone($zone), new FixedClock($now));
                $parser = new DateParser($context);
                $calculator = new DateCalculator($context);
                $formatter = new DateFormatter($context);
                $notations = [
                    'Iso8601Notation' => new Iso8601Notation(),
                    'SqlNotation' => new SqlNotation(),
                    'HtmlDateNotation' => new HtmlDateNotation(),
                    'HtmlDateTimeLocalNotation' => new HtmlDateTimeLocalNotation(),
                    'FormatNotation Y-m-d' => new FormatNotation('Y-m-d'),
                    'FormatNotation Y-m-d H:i' => new FormatNotation('Y-m-d H:i'),
                    'FormatNotation Y-m-d\TH:i' => new FormatNotation('Y-m-d\TH:i'),
                ];
                $calendar = new WorkCalendar(['2026-01-01', '2026-09-18'], context: $context);
                $everyDay = new WorkCalendar([], [], $context);
                $key = "$zone|$now|";

                $answers[$key . 'now'] = $this->describe(static fn () => $context->now());
                $answers[$key . 'zone'] = $this->describe(static fn () => $context->getZone()->getName());
                $answers[$key . 'currentMonth'] = $this->describe(static fn () => $calculator->currentMonth());
                $answers[$key . 'years'] = $this->describe(static fn () => $calculator->years(3));
                $answers[$key . 'startOfWeek'] = $this->describe(static fn () => $calculator->startOfWeek());
                $answers[$key . 'endOfWeek'] = $this->describe(static fn () => $calculator->endOfWeek());

                foreach ($texts as $text) {
                    $key = "$zone|$now|$text|";
                    $answers[$key . 'parse'] = $this->describe(static fn () => $parser->parse($text));
                    $answers[$key . 'ensure'] = $this->describe(static fn () => $parser->ensure($text));
                    foreach ($notations as $name => $notation) {
                        $answers[$key . "$name isValid"] = $this->describe(static fn () => $notation->isValid($text));
                        $answers[$key . "$name isValid in the zone"] = $this->describe(static fn () => $notation->isValid($text, $context));
                        $answers[$key . "$name parse"] = $this->describe(static fn () => $notation->parse($text, $context));
                    }
                    $answers[$key . 'age'] = $this->describe(static fn () => $calculator->age($text));
                    $answers[$key . 'startOfDay'] = $this->describe(static fn () => $calculator->startOfDay($text));
                    $answers[$key . 'endOfDay'] = $this->describe(static fn () => $calculator->endOfDay($text));
                    $answers[$key . 'startOfWeek'] = $this->describe(static fn () => $calculator->startOfWeek($text));
                    $answers[$key . 'endOfWeek'] = $this->describe(static fn () => $calculator->endOfWeek($text));
                    $answers[$key . 'daysBetween'] = $this->describe(static fn () => $calculator->daysBetween($text));
                    $answers[$key . 'daysBetween from'] = $this->describe(static fn () => $calculator->daysBetween('2026-01-01', $text));
                    $answers[$key . 'monthsBetween'] = $this->describe(static fn () => $calculator->monthsBetween($text));
                    $answers[$key . 'countMatchingDays'] = $this->describe(static fn () => $calculator->countMatchingDays($text, '2026-12-31', ['2026-11-30', '2026-12-25']));
                    $answers[$key . 'formatDate'] = $this->describe(static fn () => $formatter->formatDate($text)->getParameters());
                    $answers[$key . 'formatElapsed'] = $this->describe(static fn () => $formatter->formatElapsed($text)->getParameters());
                    $answers[$key . 'isHoliday'] = $this->describe(static fn () => $calendar->isHoliday($text));
                    $answers[$key . 'isWorkingDay'] = $this->describe(static fn () => $calendar->isWorkingDay($text));
                    $answers[$key . 'getWorkingDayNumber'] = $this->describe(static fn () => $calendar->getWorkingDayNumber($text));
                    $answers[$key . 'isLastWorkingDay'] = $this->describe(static fn () => $calendar->isLastWorkingDay($text));
                    $answers[$key . 'addWorkingDays'] = $this->describe(static fn () => $calendar->addWorkingDays($text, 3));
                    $answers[$key . 'subtractWorkingDays'] = $this->describe(static fn () => $everyDay->subtractWorkingDays($text, 2));
                    $answers[$key . 'countWorkingDays'] = $this->describe(static fn () => $calendar->countWorkingDays($text, '2026-12-31'));
                    $answers[$key . 'Period::between'] = $this->describe(static fn () => Period::between($text, '2027-01-01'));
                    $answers[$key . 'Period::starting'] = $this->describe(static fn () => Period::starting($text, DateUnit::MONTH));
                }

                foreach ($objects as $name => $object) {
                    $key = "$zone|$now|object $name|";
                    foreach (['age', 'startOfDay', 'endOfDay', 'startOfWeek', 'endOfWeek', 'daysBetween'] as $index => $method) {
                        $answers[$key . $method] = $this->describe(static fn () => match ($index) {
                            0 => $calculator->age($object),
                            1 => $calculator->startOfDay($object),
                            2 => $calculator->endOfDay($object),
                            3 => $calculator->startOfWeek($object),
                            4 => $calculator->endOfWeek($object),
                            default => $calculator->daysBetween($object),
                        });
                    }
                    $answers[$key . 'daysBetween from'] = $this->describe(static fn () => $calculator->daysBetween('2011-01-01', $object));
                    $answers[$key . 'formatDate'] = $this->describe(static fn () => $formatter->formatDate($object)->getParameters());
                    $answers[$key . 'formatElapsed'] = $this->describe(static fn () => $formatter->formatElapsed($object)->getParameters());
                    $answers[$key . 'addWorkingDays'] = $this->describe(static fn () => $everyDay->addWorkingDays($object, 2));
                    $answers[$key . 'isWorkingDay'] = $this->describe(static fn () => $calendar->isWorkingDay($object));
                    foreach (DateUnit::cases() as $unit) {
                        $answers[$key . "unit {$unit->name}"] = $this->describe(static fn () => $unit->add($object, 2));
                    }
                }

                foreach ($months as $month) {
                    $key = "$zone|$now|month {$month->toString()}|";
                    $answers[$key . 'startOfMonth'] = $this->describe(static fn () => $calculator->startOfMonth($month));
                    $answers[$key . 'startOfLastDay'] = $this->describe(static fn () => $calculator->startOfDay($month->getLastDay()));
                    $answers[$key . 'endOfMonth'] = $this->describe(static fn () => $calculator->endOfMonth($month));
                    $answers[$key . 'getNthWorkingDay'] = $this->describe(static fn () => $calendar->getNthWorkingDay($month, 1));
                    $answers[$key . 'startOfPeriod'] = $this->describe(static fn () => $calculator->startOfPeriod($month->toPeriod()));
                    $answers[$key . 'startOfEndDay'] = $this->describe(static fn () => $calculator->startOfDay($month->toPeriod()->getEndDay()));
                    $answers[$key . 'endOfPeriod'] = $this->describe(static fn () => $calculator->endOfPeriod($month->toPeriod()));
                }

                foreach ([46271, 46354, 25569, 60, 1] as $serial) {
                    $answers["$zone|$now|serial $serial"] = $this->describe(static fn () => $parser->fromSpreadsheetSerial($serial));
                }
            }
        }

        return $answers;
    }

    /**
     * The answer of an operation as a text: its value, or the error that it gives.
     *
     * @param callable(): mixed $operation
     */
    private function describe(callable $operation): string
    {
        try {
            $result = $operation();
        } catch (Throwable $exception) {
            return $exception::class . ': ' . $exception->getMessage();
        }

        return match (true) {
            $result instanceof DateTimeInterface => $result->format('Y-m-d\TH:i:s.uP'),
            $result instanceof Day, $result instanceof Month, $result instanceof Period => $result->toString(),
            is_scalar($result) || is_array($result) => json_encode($result, JSON_THROW_ON_ERROR),
            default => get_debug_type($result),
        };
    }
}
