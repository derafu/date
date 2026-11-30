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
use Derafu\Date\Exception\SkippedDateException;
use Derafu\Date\Support\DateNotation;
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
            return $this->firstOccurrence($this->readAgainstTheClock($date, $fields));
        }

        try {
            return $this->firstOccurrence(new DateTimeImmutable($date, $this->context->getZone()));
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
    public function parseStrict(string $date, string $format = 'Y-m-d'): DateTimeImmutable
    {
        // PHP refuses a text with a null byte with an error, and it is not a date.
        $result = str_contains($date, "\0") || str_contains($format, "\0")
            ? false
            : DateTimeImmutable::createFromFormat('!' . $format, $date, $this->context->getZone());
        if ($result === false || DateTimeImmutable::getLastErrors() !== false) {
            throw new InvalidDateException([
                'The date {date} is not valid in the format {format}.',
                'date' => $date,
                'format' => $format,
            ]);
        }

        if (!$this->keepsWhatWasWritten($result, date_parse_from_format($format, $date))) {
            throw new SkippedDateException($date, $result->getTimezone()->getName());
        }

        return $this->firstOccurrence($result);
    }

    /**
     * {@inheritDoc}
     */
    public function parseIso8601(string $date): DateTimeImmutable
    {
        if (!DateNotation::isIso8601($date)) {
            throw new InvalidDateException([
                'The date {date} is not an absolute date in ISO 8601.',
                'date' => $date,
            ]);
        }

        // PHP reads what isIso8601() accepts without moving the day, so what can
        // differ from what was written is a time that the zone skips.
        $result = new DateTimeImmutable($date, $this->context->getZone());

        /** @var array{year: int|false, month: int|false, day: int|false, hour: int|false, minute: int|false, second: int|false} $written */
        $written = date_parse($date);
        if (!$this->keepsWhatWasWritten($result, $written)) {
            throw new SkippedDateException($date, $result->getTimezone()->getName());
        }

        return $this->firstOccurrence($result);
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
    public function isValid(string $date, string $format = 'Y-m-d'): bool
    {
        try {
            $this->parseStrict($date, $format);
        } catch (InvalidDateException) {
            return false;
        }

        return true;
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
            // The day that does not exist, February 29, 1900, is February 28.
            $serial === 60 => new DateTimeImmutable('1900-02-28', $utc),
            // From March 1, 1900 the number includes the day that does not exist.
            default => (new DateTimeImmutable('1899-12-30', $utc))
                ->modify(sprintf('%+d days', $serial)),
        };

        return $this->parseStrict($day->format('Y-m-d'));
    }

    /**
     * Gives a time that happens twice, when the clocks go back, as its first
     * occurrence.
     *
     * PHP does not always choose it: for the start of some days (the 17th of
     * March 2019 in Casey, the 30th of October 2015 in Amman) it chooses the
     * second one, an hour or more later. The wall times of the seconds after the
     * clocks go back already happened before: the first occurrence is the same
     * wall time at the offset that was before.
     */
    private function firstOccurrence(DateTimeImmutable $date): DateTimeImmutable
    {
        $zone = $date->getTimezone();
        $moment = $date->getTimestamp();

        // A zone that is an offset (+03:00, Z) has no changes of time, and PHP says
        // it with `false`.
        /** @var list<array{ts: int, time: string, offset: int, isdst: bool, abbr: string}>|false $transitions */
        $transitions = $zone->getTransitions($moment - 86400, $moment + 1);
        if ($transitions === false) {
            return $date;
        }

        $offset = $transitions[0]['offset'];
        foreach ($transitions as $transition) {
            $change = $transition['offset'] - $offset;
            $offset = $transition['offset'];
            if ($change < 0 && $moment >= $transition['ts'] && $moment - $transition['ts'] < -$change) {
                return $date->setTimezone(new DateTimeZone('UTC'))
                    ->modify(sprintf('%+d seconds', $change))
                    ->setTimezone($zone)
                ;
            }
        }

        return $date;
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

    /**
     * Tells if the date that was read has the fields that the text wrote.
     *
     * PHP moves a time that the zone skips when the clocks go forward to the
     * hour after it, without saying it, and a day that the zone skips to the
     * next one. The fields that the text wrote (`date_parse_from_format()` reads
     * them without applying any zone) are compared with the ones of the date: a
     * format without a time compares only the day, and a text that has a zone of
     * its own is compared in it.
     *
     * @param array{
     *     year: int|false,
     *     month: int|false,
     *     day: int|false,
     *     hour: int|false,
     *     minute: int|false,
     *     second: int|false,
     * } $written Fields that the text wrote.
     */
    private function keepsWhatWasWritten(DateTimeImmutable $date, array $written): bool
    {
        $fields = ['year' => 'Y', 'month' => 'n', 'day' => 'j'];
        foreach ($fields as $field => $character) {
            if ($written[$field] !== false && (int) $date->format($character) !== $written[$field]) {
                return false;
            }
        }

        return $written['hour'] === false
            || $date->format('H:i:s') === sprintf(
                '%02d:%02d:%02d',
                $written['hour'],
                $written['minute'],
                $written['second']
            )
        ;
    }
}
