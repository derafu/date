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

use DateTimeInterface;
use Derafu\Date\Exception\InvalidDateException;

/**
 * A notation that says a moment, and that writes it as a text.
 */
interface NotationFormatterInterface extends NotationInterface
{
    /**
     * Writes a date in the notation.
     *
     * The text is valid in the notation (`isValid()` accepts it), and it says
     * the date exactly: a date that the notation cannot write exactly is not
     * written with fewer digits or in another zone, it is refused.
     *
     * @throws InvalidDateException If the notation cannot write the date.
     */
    public function format(DateTimeInterface $date): string;
}
