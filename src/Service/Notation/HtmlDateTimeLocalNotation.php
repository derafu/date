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
 * The value of `<input type="datetime-local">`: a date, a `T` or a space, and
 * a time (see `HtmlDateNotation` and `HtmlTimeNotation`), without a zone.
 */
final class HtmlDateTimeLocalNotation extends AbstractMomentNotation implements NotationFormatterInterface
{
    use HtmlGrammar;

    /**
     * Reads a date and a time in the zone of the context.
     *
     * A year that PHP cannot represent (one that does not fit in its integers)
     * is refused, though the standard accepts it.
     *
     * {@inheritDoc}
     */
    public function parse(string $text, DateContext $context): DateTimeImmutable
    {
        $parts = $this->read($text) ?? throw $this->invalid($text);

        $year = $this->readableYear($parts[1]);
        $readable = sprintf(
            '%s-%s-%s %s:%s:%s.%s',
            $year,
            $parts[2],
            $parts[3],
            $parts[4],
            $parts[5],
            $parts[6] ?? '00',
            $parts[7] ?? '0'
        );

        $date = DateTimeImmutable::createFromFormat('!X-m-d H:i:s.u', $readable, $context->getZone());

        // A year that does not fit in a PHP integer is read as another year.
        if ($date === false || $date->format('Y') !== $year) {
            throw $this->invalid($text);
        }

        $written = date_parse_from_format('X-m-d H:i:s.u', $readable);

        return $this->settle($text, $date, $written);
    }

    /**
     * Writes a date as the standard normalizes it, in its own zone: the date
     * with a `T` and the time as `HH:MM`, with `:SS` only if the second is not
     * zero and `.f` only if it has a fraction (up to three digits, without the
     * zeros at the end). The year must be 1 or later, and the date cannot have
     * more than milliseconds.
     *
     * {@inheritDoc}
     */
    public function format(DateTimeInterface $date): string
    {
        $this->requireYear($date, 1, PHP_INT_MAX);
        $this->requireFractionDigits($date, 3);

        $fraction = $this->fraction($date);
        $seconds = $date->format('s') !== '00' || $fraction !== ''
            ? $date->format(':s') . $fraction
            : '';

        return $date->format('Y-m-d\TH:i') . $seconds;
    }

    /**
     * {@inheritDoc}
     */
    protected function isWellFormed(string $text): bool
    {
        return $this->read($text) !== null;
    }

    /**
     * Gives the parts of a text that is a date and a time, or `null` if it is
     * not one.
     *
     * @return array{0: string, 1: string, 2: string, 3: string, 4: string, 5: string, 6?: string, 7?: string}|null
     * The text, the year, the month, the day, the hour, the minute and, when
     * the text has them, the second and the fraction.
     */
    private function read(string $text): ?array
    {
        if (preg_match('/^(\d{4,})-(\d{2})-(\d{2})[T ]((?:[01]\d|2[0-3])):([0-5]\d)(?::([0-5]\d)(?:\.(\d{1,3}))?)?$/D', $text, $parts) !== 1) {
            return null;
        }

        return $this->isDay($parts[1], (int) $parts[2], (int) $parts[3]) ? $parts : null;
    }

    /**
     * {@inheritDoc}
     */
    protected function name(): string
    {
        return 'HTML datetime-local';
    }
}
