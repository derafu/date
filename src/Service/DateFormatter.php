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
use Derafu\Date\Contract\DateFormatterInterface;
use Derafu\Date\Contract\DateParserInterface;
use Derafu\Date\ValueObject\Day;
use Derafu\Date\ValueObject\Month;
use Derafu\Translation\Contract\TranslatableMessageInterface;
use Derafu\Translation\TranslatableList;
use Derafu\Translation\TranslatableMessage;

/**
 * Describes dates, months and the time that has passed in words, in the time
 * zone and with the clock of its context.
 *
 * The names and the phrases are in the translation catalogues of the domain
 * `date`: the English text of each message is its id, and the catalogue of a
 * language translates it, so a language is added with a catalogue and without
 * code.
 */
final class DateFormatter implements DateFormatterInterface
{
    /**
     * Time zone and clock of the formatter.
     */
    private readonly DateContext $context;

    /**
     * Reads the texts that the methods receive.
     */
    private readonly DateParserInterface $parser;

    /**
     * @param DateContext|null $context Time zone and clock. Without it, the
     * default zone of PHP and the clock of the system.
     */
    public function __construct(?DateContext $context = null)
    {
        $this->context = $context ?? new DateContext();
        $this->parser = new DateParser($this->context);
    }

    /**
     * {@inheritDoc}
     */
    public function formatDate(
        Day|DateTimeInterface|string $date,
        bool $includeWeekday = true
    ): TranslatableMessageInterface {
        $date = $date instanceof Day
            ? new DateTimeImmutable($date->toString(), new DateTimeZone('UTC'))
            : $this->parser->ensure($date);
        $parameters = [
            'month' => $this->month((int) $date->format('n')),
            'day' => (int) $date->format('j'),
            'year' => $date->format('Y'),
        ];

        if (!$includeWeekday) {
            return new TranslatableMessage('{month} {day}, {year}', $parameters, 'date');
        }

        return new TranslatableMessage(
            '{weekday}, {month} {day}, {year}',
            ['weekday' => $this->weekday((int) $date->format('N'))] + $parameters,
            'date'
        );
    }

    /**
     * {@inheritDoc}
     */
    public function formatMonth(Month|int $month): TranslatableMessageInterface
    {
        $month = $month instanceof Month ? $month : Month::fromInt($month);

        return new TranslatableMessage(
            '{month} {year}',
            [
                'month' => $this->month($month->getMonth()),
                'year' => (string) $month->getYear(),
            ],
            'date'
        );
    }

    /**
     * {@inheritDoc}
     */
    public function formatElapsed(
        DateTimeInterface|string $date,
        bool $full = false
    ): TranslatableMessageInterface {
        // Both moments on the clock of the zone of the context: PHP compares dates of
        // different zones as instants and dates of the same zone as clocks, so the same
        // moment would give a different text depending on the zone that it is in.
        $zone = $this->context->getZone();
        $diff = $this->context->now()->diff($this->parser->ensure($date)->setTimezone($zone));

        $weeks = intdiv($diff->d, 7);
        $units = [
            'year' => $diff->y,
            'month' => $diff->m,
            'week' => $weeks,
            'day' => $diff->d % 7,
            'hour' => $diff->h,
            'minute' => $diff->i,
            'second' => $diff->s,
        ];

        $parts = [];
        foreach ($units as $unit => $count) {
            if ($count > 0) {
                $parts[] = $this->elapsedUnit($unit, $count);
            }
        }

        if ($parts === []) {
            return new TranslatableMessage('just now', [], 'date');
        }

        if (!$full) {
            $parts = array_slice($parts, 0, 2);
        }

        $parameters = ['parts' => TranslatableList::separated($parts, ', ')];

        // The difference is negative when the date is before the current moment.
        return $diff->invert === 1
            ? new TranslatableMessage('{parts} ago', $parameters, 'date')
            : new TranslatableMessage('in {parts}', $parameters, 'date');
    }

    /**
     * Gives the message of an amount of a unit of time.
     */
    private function elapsedUnit(string $unit, int $count): TranslatableMessageInterface
    {
        $parameters = ['count' => $count];

        return match ($unit) {
            'year' => new TranslatableMessage('{count, plural, one {# year} other {# years}}', $parameters, 'date'),
            'month' => new TranslatableMessage('{count, plural, one {# month} other {# months}}', $parameters, 'date'),
            'week' => new TranslatableMessage('{count, plural, one {# week} other {# weeks}}', $parameters, 'date'),
            'day' => new TranslatableMessage('{count, plural, one {# day} other {# days}}', $parameters, 'date'),
            'hour' => new TranslatableMessage('{count, plural, one {# hour} other {# hours}}', $parameters, 'date'),
            'minute' => new TranslatableMessage('{count, plural, one {# minute} other {# minutes}}', $parameters, 'date'),
            default => new TranslatableMessage('{count, plural, one {# second} other {# seconds}}', $parameters, 'date'),
        };
    }

    /**
     * Gives the name of a day of the week (1 is Monday).
     */
    private function weekday(int $number): TranslatableMessageInterface
    {
        return match ($number) {
            1 => new TranslatableMessage('Monday', [], 'date'),
            2 => new TranslatableMessage('Tuesday', [], 'date'),
            3 => new TranslatableMessage('Wednesday', [], 'date'),
            4 => new TranslatableMessage('Thursday', [], 'date'),
            5 => new TranslatableMessage('Friday', [], 'date'),
            6 => new TranslatableMessage('Saturday', [], 'date'),
            default => new TranslatableMessage('Sunday', [], 'date'),
        };
    }

    /**
     * Gives the name of a month (1 is January).
     */
    private function month(int $number): TranslatableMessageInterface
    {
        return match ($number) {
            1 => new TranslatableMessage('January', [], 'date'),
            2 => new TranslatableMessage('February', [], 'date'),
            3 => new TranslatableMessage('March', [], 'date'),
            4 => new TranslatableMessage('April', [], 'date'),
            5 => new TranslatableMessage('May', [], 'date'),
            6 => new TranslatableMessage('June', [], 'date'),
            7 => new TranslatableMessage('July', [], 'date'),
            8 => new TranslatableMessage('August', [], 'date'),
            9 => new TranslatableMessage('September', [], 'date'),
            10 => new TranslatableMessage('October', [], 'date'),
            11 => new TranslatableMessage('November', [], 'date'),
            default => new TranslatableMessage('December', [], 'date'),
        };
    }
}
