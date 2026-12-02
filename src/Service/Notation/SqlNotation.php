<?php

declare(strict_types=1);

/**
 * Derafu: Date - Months, periods, working days, date parsing and translatable date messages.
 *
 * Copyright (c) 2026 Esteban De La Fuente Rubio / Derafu <https://www.derafu.dev>
 * Licensed under the MIT License.
 * See LICENSE file for more details.
 */

namespace Derafu\Date\Service\Notation;

use DateTimeImmutable;
use DateTimeInterface;
use Derafu\Date\Contract\NotationFormatterInterface;
use Derafu\Date\Service\DateContext;

/**
 * The date and time that the databases give as text: `2025-03-09 10:30:00`,
 * with a space between the date and the time.
 *
 * No standard that can be read for free defines it, so this is the form that
 * the databases give (checked in MySQL 8.4, MariaDB, PostgreSQL 18 and SQLite
 * with their default settings, not in what they accept as input), not the form
 * of a standard: for ISO 8601 see `Iso8601Notation`, which uses the `T`, and for
 * the fields of a form see the `Html*Notation`.
 */
final class SqlNotation extends AbstractMomentNotation implements NotationFormatterInterface
{
    /**
     * The texts that a database gives for a date and time: `YYYY-MM-DD hh:mm:ss`,
     * with a fraction of one to six digits (the microseconds that MySQL,
     * MariaDB and PostgreSQL have) and, only in the types with a zone, an offset
     * with the sign, the hours and optionally the minutes and the seconds (`+00`,
     * `-03`, `+05:30` and `-04:42:45`, the last ones for the dates when a zone
     * did not have whole minutes).
     */
    private const string SQL = '/^(?<year>\d{4})-(?<month>\d{2})-(?<day>\d{2}) (?<hour>\d{2}):(?<minute>\d{2}):(?<second>\d{2})(?:\.\d{1,6})?'
        . '(?:[+-](?<offsetHour>\d{2})(?::(?<offsetMinute>\d{2})(?::(?<offsetSecond>\d{2}))?)?)?$/D';

    /**
     * Reads the date and time that a database gives, in the zone of the context
     * when the text has no offset, and with its own offset when it has one.
     *
     * {@inheritDoc}
     */
    public function parse(string $text, DateContext $context): DateTimeImmutable
    {
        if (!$this->isWellFormed($text)) {
            throw $this->invalid($text);
        }

        $date = new DateTimeImmutable($text, $context->getZone());

        /** @var array{year: int|false, month: int|false, day: int|false, hour: int|false, minute: int|false, second: int|false} $written */
        $written = date_parse($text);

        return $this->settle($text, $date, $written);
    }

    /**
     * Writes a date as `YYYY-MM-DD hh:mm:ss`, with the fraction of the second
     * when it has one (up to the microsecond, without the zeros at the end).
     *
     * It is the time of the clock of the date, in its own zone, without the
     * zone: the one that MySQL and MariaDB give. It is read again in that same
     * zone. The year must be from 0000 to 9999.
     *
     * {@inheritDoc}
     */
    public function format(DateTimeInterface $date): string
    {
        $this->requireYear($date, 0, 9999);

        return $date->format('Y-m-d H:i:s') . $this->fraction($date);
    }

    /**
     * The date and the time must exist: February 30, the hour 24 and the second
     * 60 are not accepted. The year can be `0000`, which MySQL, MariaDB and
     * SQLite give. A text with `T` instead of the space, with `Z`, without the
     * seconds, with a date only, with the era (`BC`) of PostgreSQL or with a
     * year of five digits is not accepted: the databases do not give them in
     * this form.
     */
    protected function isWellFormed(string $text): bool
    {
        if (preg_match(self::SQL, $text, $parts, PREG_UNMATCHED_AS_NULL) !== 1) {
            return false;
        }

        // The year 0000 is leap, as the year 4: checkdate() does not read it.
        $year = (int) $parts['year'];

        // The parts that the text does not have are `null`, and they are zero.
        return checkdate((int) $parts['month'], (int) $parts['day'], $year === 0 ? 4 : $year)
            && (int) $parts['hour'] < 24
            && (int) $parts['minute'] < 60
            && (int) $parts['second'] < 60
            && (int) $parts['offsetHour'] < 24
            && (int) $parts['offsetMinute'] < 60
            && (int) $parts['offsetSecond'] < 60
        ;
    }

    /**
     * {@inheritDoc}
     */
    protected function name(): string
    {
        return 'SQL';
    }
}
