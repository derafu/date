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

use Derafu\Date\Contract\NotationInterface;
use Derafu\Date\Contract\NotationParserInterface;
use Derafu\Date\Exception\InvalidDateException;
use Derafu\Date\Service\DateContext;

/**
 * What every notation shares: `isValid()` is the answer of `parse()` when the
 * notation reads, and it only checks the text when it does not.
 */
abstract class AbstractNotation implements NotationInterface
{
    /**
     * {@inheritDoc}
     */
    public function isValid(string $text, ?DateContext $context = null): bool
    {
        if (!$this->isWellFormed($text)) {
            return false;
        }

        // A notation that does not read has no zone to check.
        if ($context === null || !$this instanceof NotationParserInterface) {
            return true;
        }

        try {
            $this->parse($text, $context);
        } catch (InvalidDateException) {
            return false;
        }

        return true;
    }

    /**
     * Tells if a text is written in the notation, with a date and a time that
     * exist in the calendar and in no time zone.
     */
    abstract protected function isWellFormed(string $text): bool;
}
