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
use Derafu\Date\Contract\NotationParserInterface;
use Derafu\Date\Exception\DateException;
use Derafu\Date\Exception\InvalidDateException;
use Derafu\Date\Service\DateContext;

/**
 * Several notations, one after the other: a text is written in the chain if it
 * is written in any of them.
 *
 * It is for a field that can be written in more than one way (ISO 8601 and the
 * form that the databases give, for example). Which notations are in the chain,
 * and in what order, is what whoever builds it decides: the chain does not add
 * any text to the ones that its notations have.
 */
final class ChainNotation extends AbstractNotation implements NotationParserInterface, NotationFormatterInterface
{
    /**
     * The notations, in the order that they are tried.
     *
     * @var non-empty-list<NotationParserInterface&NotationFormatterInterface>
     */
    private readonly array $notations;

    /**
     * @param NotationParserInterface&NotationFormatterInterface ...$notations The
     * notations, in the order that they are tried. At least one.
     * @throws DateException If there is no notation.
     */
    public function __construct(NotationParserInterface&NotationFormatterInterface ...$notations)
    {
        if ($notations === []) {
            throw new DateException('A chain of notations needs at least one notation.');
        }

        $this->notations = array_values($notations);
    }

    /**
     * Reads the text with the first notation that it is written in.
     *
     * If the zone skips the date that the first notation reads, the date is
     * skipped: the other notations are not tried, because the text is already
     * a date and it is the zone that does not have it.
     *
     * {@inheritDoc}
     */
    public function parse(string $text, DateContext $context): DateTimeImmutable
    {
        foreach ($this->notations as $notation) {
            if ($notation->isValid($text)) {
                return $notation->parse($text, $context);
            }
        }

        throw new InvalidDateException([
            'The date {date} is not written in any of the notations.',
            'date' => $text,
        ]);
    }

    /**
     * Writes the date with the first notation: it is the one that the chain
     * prefers.
     *
     * {@inheritDoc}
     */
    public function format(DateTimeInterface $date): string
    {
        return $this->notations[0]->format($date);
    }

    /**
     * {@inheritDoc}
     */
    protected function isWellFormed(string $text): bool
    {
        foreach ($this->notations as $notation) {
            if ($notation->isValid($text)) {
                return true;
            }
        }

        return false;
    }
}
