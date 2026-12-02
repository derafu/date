<?php

declare(strict_types=1);

/**
 * Derafu: Date - Months, periods, working days, date parsing and translatable date messages.
 *
 * Copyright (c) 2026 Esteban De La Fuente Rubio / Derafu <https://www.derafu.dev>
 * Licensed under the MIT License.
 * See LICENSE file for more details.
 */

namespace Derafu\Date\Contract;

use Derafu\Date\Service\DateContext;

/**
 * A way of writing a date or a time as text: the one of a standard (ISO 8601,
 * the HTML of the fields of a form), the one that the databases give or the one
 * of a format of PHP.
 *
 * Every notation tells whether a text is written in it. The ones that say a
 * moment can also read it (`NotationParserInterface`) and write it
 * (`NotationFormatterInterface`).
 */
interface NotationInterface
{
    /**
     * Tells if a text is written in the notation.
     *
     * Without a context it only reads the characters and the numbers, and the
     * date and the time must exist in the calendar: it does not depend on a
     * time zone or on the current moment. With a context, the notations that
     * read give the answer of `parse()` in that zone: the text is valid if
     * `parse()` does not throw an `InvalidDateException`, so a time that the
     * zone skips is not. A notation that does not read has no zone, and it gives
     * the same answer with or without a context.
     */
    public function isValid(string $text, ?DateContext $context = null): bool;
}
