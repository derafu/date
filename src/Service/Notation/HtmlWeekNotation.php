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
 * The value of `<input type="week">`: `YYYY-Www`. The week 53 only exists in
 * the years that have it.
 *
 * A week is not a moment, so this notation does not read or write: it tells if
 * a text is a week.
 */
final class HtmlWeekNotation extends AbstractNotation
{
    use HtmlGrammar;

    /**
     * {@inheritDoc}
     */
    protected function isWellFormed(string $text): bool
    {
        if (preg_match('/^(\d{4,})-W(\d{2})$/D', $text, $parts) !== 1 || !$this->isYear($parts[1])) {
            return false;
        }

        $week = (int) $parts[2];

        return $week >= 1 && $week <= $this->weeksOf($parts[1]);
    }
}
