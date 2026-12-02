<?php

declare(strict_types=1);

/**
 * Derafu: Date - Months, periods, working days, date parsing and translatable date messages.
 *
 * Copyright (c) 2026 Esteban De La Fuente Rubio / Derafu <https://www.derafu.dev>
 * Licensed under the MIT License.
 * See LICENSE file for more details.
 */

namespace Derafu\Date\Service;

use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;
use Derafu\Date\Contract\DateParserInterface;
use Derafu\Date\Exception\InvalidDateException;
use Derafu\Date\Service\Notation\FormatNotation;
use Derafu\Date\Support\WallTime;
use Exception;

/**
 * Reads dates from texts, in the time zone of its context.
 */
final class DateParser implements DateParserInterface
{
    /**
     * Time zone and clock of the parser.
     */
    private readonly DateContext $context;

    /**
     * @param DateContext|null $context Time zone to read the texts in. Without
     * it, the default zone of PHP.
     */
    public function __construct(?DateContext $context = null)
    {
        $this->context = $context ?? new DateContext();
    }

    /**
     * {@inheritDoc}
     */
    public function parse(string $date): DateTimeImmutable
    {
        if (trim($date) === '') {
            throw new InvalidDateException([
                'Invalid date string: {date}. {detail}',
                'date' => $date,
                'detail' => 'The text is empty.',
            ]);
        }

        // PHP completes what a text does not say (the day, the month, the year)
        // with the current moment of the system. Here it is the one of the clock.
        /** @var array{error_count: int, year: int|false, month: int|false, day: int|false, hour: int|false, is_localtime: bool} $fields */
        $fields = date_parse($date);
        if (
            $fields['error_count'] === 0
            && ($fields['year'] === false || $fields['month'] === false || $fields['day'] === false)
        ) {
            return WallTime::firstOccurrence($this->readAgainstTheClock($date, $fields));
        }

        try {
            return WallTime::firstOccurrence(new DateTimeImmutable($date, $this->context->getZone()));
        } catch (Exception $e) {
            throw new InvalidDateException([
                'Invalid date string: {date}. {detail}',
                'date' => $date,
                'detail' => $e->getMessage(),
            ]);
        }
    }

    /**
     * {@inheritDoc}
     */
    public function ensure(DateTimeInterface|string $date): DateTimeImmutable
    {
        return $date instanceof DateTimeInterface
            ? DateTimeImmutable::createFromInterface($date)
            : $this->parse($date)
        ;
    }

    /**
     * {@inheritDoc}
     */
    public function fromSpreadsheetSerial(int $serial): DateTimeImmutable
    {
        $utc = new DateTimeZone('UTC');

        $day = match (true) {
            // The days before the day that does not exist: 1 is January 1, 1900.
            $serial < 60 => (new DateTimeImmutable('1899-12-31', $utc))
                ->modify(sprintf('%+d days', $serial)),
            // From the number 60 the count includes the day that does not exist,
            // February 29, 1900: the number 60 is February 28 and 61 is March 1.
            default => (new DateTimeImmutable('1899-12-30', $utc))
                ->modify(sprintf('%+d days', $serial)),
        };

        return (new FormatNotation())->parse($day->format('Y-m-d'), $this->context);
    }

    /**
     * Reads a text that does not say the whole day (`tomorrow`, `next monday`,
     * `+1 week`, `June 5`) as a change of the current moment of the clock.
     *
     * PHP gives the same result when it reads the text with that moment as the
     * current one, and a text that names a time zone cannot be read this way:
     * the change of a date does not take the zone of a text.
     *
     * @param array{
     *     year: int|false,
     *     month: int|false,
     *     day: int|false,
     *     hour: int|false,
     *     is_localtime: bool,
     * } $fields Fields that the text says.
     * @throws InvalidDateException If the text names a time zone.
     */
    private function readAgainstTheClock(string $date, array $fields): DateTimeImmutable
    {
        if ($fields['is_localtime']) {
            throw new InvalidDateException([
                'The date {date} does not say the whole day and it says a time zone, so it cannot be read against the clock.',
                'date' => $date,
            ]);
        }

        $result = $this->context->now()->modify($date);

        // A text that says a month or a day and not a time is read at the start
        // of that day, as PHP reads it.
        $saysADay = $fields['month'] !== false || $fields['day'] !== false;

        return $saysADay && $fields['hour'] === false ? $result->setTime(0, 0) : $result;
    }
}
