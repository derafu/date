<?php

declare(strict_types=1);

/**
 * Derafu: Date - Months, periods, working days, date parsing and translatable date messages.
 *
 * Copyright (c) 2026 Esteban De La Fuente Rubio / Derafu <https://www.derafu.dev>
 * Licensed under the MIT License.
 * See LICENSE file for more details.
 */

namespace Derafu\TestsDate\Fixture;

/**
 * Runs code with a default time zone of PHP, and gives the previous one back.
 *
 * The services of the package must give the same result whatever the default
 * zone of PHP is when they work in a zone of their own, so the tests run them
 * in several.
 */
final class DefaultZone
{
    /**
     * Zones that the tests use as the default of PHP: one on the origin, one
     * behind it with daylight saving time and one ahead of it without it.
     *
     * @var list<string>
     */
    public const array ALL = ['UTC', 'America/Santiago', 'Asia/Tokyo'];

    /**
     * @template T
     * @param callable(): T $callback
     * @return T
     */
    public static function run(string $zone, callable $callback): mixed
    {
        $previous = date_default_timezone_get();
        date_default_timezone_set($zone);

        try {
            return $callback();
        } finally {
            date_default_timezone_set($previous);
        }
    }
}
