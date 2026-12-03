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
use Derafu\Date\ValueObject\Day;
use Derafu\Date\ValueObject\Month;
use Derafu\Translation\Contract\TranslatableMessageInterface;

/**
 * Describes dates, months and the time that has passed in words.
 *
 * Every method gives a translatable message and not a text: the language is
 * decided by whoever translates it (`$message->trans($translator, $locale)`).
 * Without a translator the message is written in English.
 */
interface DateFormatterInterface
{
    /**
     * Describes a day, or the day that a date shows in its own zone, as
     * `Monday, January 15, 2024`.
     *
     * @param Day|DateTimeInterface|string $date The day or the date.
     * @param bool $includeWeekday Whether the day of the week is included.
     */
    public function formatDate(
        Day|DateTimeInterface|string $date,
        bool $includeWeekday = true
    ): TranslatableMessageInterface;

    /**
     * Describes a month, as `January 2024`.
     *
     * @param Month|int $month The month, or a period written as `AAAAMM`.
     */
    public function formatMonth(Month|int $month): TranslatableMessageInterface;

    /**
     * Describes the time between a date and the current moment: the time that
     * has passed since a date in the past (`3 days ago`) or the time that is
     * left until a date in the future (`in 3 days`).
     *
     * @param DateTimeInterface|string $date The date.
     * @param bool $full Whether every unit of time is described (`1 year, 5
     * days, 1 hour`) or only the two largest ones.
     */
    public function formatElapsed(
        DateTimeInterface|string $date,
        bool $full = false
    ): TranslatableMessageInterface;
}
