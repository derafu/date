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

/**
 * The value of `<input type="time">`: `HH:MM`, `HH:MM:SS` or `HH:MM:SS.f` with
 * one to three digits after the point. The hour goes from 00 to 23, and the
 * minute and the second from 00 to 59.
 *
 * A time of the day is not a moment (it has no date), so this notation does not
 * read or write: it tells if a text is a time.
 */
final class HtmlTimeNotation extends AbstractNotation
{
    /**
     * The time of the day: the hour and the minute, and optionally `:SS` and,
     * only after the seconds, `.f` with one to three digits.
     */
    private const string TIME = '(?:[01]\d|2[0-3]):[0-5]\d(?::[0-5]\d(?:\.\d{1,3})?)?';

    /**
     * {@inheritDoc}
     */
    protected function isWellFormed(string $text): bool
    {
        return preg_match('/^' . self::TIME . '$/D', $text) === 1;
    }
}
