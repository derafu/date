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
 * The value of `<input type="month">`: `YYYY-MM`.
 *
 * A month is not a moment, so this notation does not read or write: it tells if
 * a text is a month.
 */
final class HtmlMonthNotation extends AbstractNotation
{
    use HtmlGrammar;

    /**
     * {@inheritDoc}
     */
    protected function isWellFormed(string $text): bool
    {
        return preg_match('/^(\d{4,})-(\d{2})$/D', $text, $parts) === 1
            && $this->isYear($parts[1])
            && $this->isMonthNumber((int) $parts[2])
        ;
    }
}
