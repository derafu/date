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
use Derafu\Date\Contract\NotationParserInterface;
use Derafu\Date\Exception\InvalidDateException;
use Derafu\Date\Exception\SkippedDateException;
use Derafu\Date\Support\WallTime;

/**
 * What the notations that say a moment share: the errors of a text that is not
 * written in the notation and of a date that cannot be written in it, and the
 * check of the date that was read against the zone.
 */
abstract class AbstractMomentNotation extends AbstractNotation implements NotationParserInterface
{
    /**
     * Gives the date that was read, if the zone has it.
     *
     * @param array{
     *     day: int|false,
     *     hour: int|false,
     *     minute: int|false,
     *     second: int|false,
     * } $written Fields that the text wrote, as PHP reads them.
     * @throws SkippedDateException If the zone skips the date.
     */
    protected function settle(string $text, DateTimeImmutable $date, array $written): DateTimeImmutable
    {
        if (!WallTime::keepsWhatWasWritten($date, $written)) {
            throw new SkippedDateException($text, $date->getTimezone()->getName());
        }

        return WallTime::firstOccurrence($date);
    }

    /**
     * Name of the notation, for the messages.
     */
    abstract protected function name(): string;

    /**
     * Gives the error of a text that is not written in the notation.
     */
    protected function invalid(string $text): InvalidDateException
    {
        return new InvalidDateException([
            'The date {date} is not written in the notation {notation}.',
            'date' => $text,
            'notation' => $this->name(),
        ]);
    }

    /**
     * Refuses a date whose year the notation cannot write.
     *
     * @throws InvalidDateException If the year is not from `$from` to `$to`.
     */
    protected function requireYear(DateTimeInterface $date, int $from, int $to): void
    {
        $year = (int) $date->format('Y');
        if ($year < $from || $year > $to) {
            throw new InvalidDateException([
                'The year of the date {date} cannot be written in the notation {notation}.',
                'date' => $date->format('Y-m-d\TH:i:s.uP'),
                'notation' => $this->name(),
            ]);
        }
    }

    /**
     * Refuses a date whose offset has seconds, which the notation cannot write.
     *
     * @throws InvalidDateException If the offset is not of whole minutes.
     */
    protected function requireWholeMinutes(DateTimeInterface $date): void
    {
        if ($date->getOffset() % 60 !== 0) {
            throw new InvalidDateException([
                'The offset of the date {date} has seconds, and the notation {notation} cannot write them.',
                'date' => $date->format('Y-m-d\TH:i:s.uP'),
                'notation' => $this->name(),
            ]);
        }
    }

    /**
     * Refuses a date with more decimals of the second than the notation writes.
     *
     * @param int $digits Digits of the fraction that the notation writes.
     * @throws InvalidDateException If the date has a smaller part of the second.
     */
    protected function requireFractionDigits(DateTimeInterface $date, int $digits): void
    {
        if ((int) $date->format('u') % (10 ** (6 - $digits)) !== 0) {
            throw new InvalidDateException([
                'The date {date} has a smaller part of the second than the notation {notation} writes.',
                'date' => $date->format('Y-m-d\TH:i:s.uP'),
                'notation' => $this->name(),
            ]);
        }
    }

    /**
     * Gives the fraction of the second of a date, without the zeros at the end:
     * `.5` or `.123456`, and nothing when it is a whole second.
     */
    protected function fraction(DateTimeInterface $date): string
    {
        $digits = rtrim($date->format('u'), '0');

        return $digits === '' ? '' : '.' . $digits;
    }
}
