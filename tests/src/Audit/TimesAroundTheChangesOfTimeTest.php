<?php

declare(strict_types=1);

/**
 * Derafu: Date - Months, periods, working days, date parsing and translatable date messages.
 *
 * Copyright (c) 2026 Esteban De La Fuente Rubio / Derafu <https://www.derafu.dev>
 * Licensed under the MIT License.
 * See LICENSE file for more details.
 */

namespace Derafu\TestsDate\Audit;

use DateTimeImmutable;
use DateTimeZone;
use Derafu\Date\Exception\InvalidDateException;
use Derafu\Date\Exception\SkippedDateException;
use Derafu\Date\Service\DateContext;
use Derafu\Date\Service\Notation\FormatNotation;
use Derafu\Date\Service\Notation\Iso8601Notation;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * Every time of the clock that is around a change of time of a zone, from 1900
 * to 2100, is read as it must: a time that the zone skips when the clocks go forward
 * is refused, a time that happens twice when they go back is read as its first
 * occurrence, and any other time is read with the offset that the zone has at that
 * moment.
 *
 * The expected answer does not come from the parser: it comes from the offsets
 * before and after each change that PHP gives for the zone, applied to the
 * time of the clock as a number of seconds.
 *
 * It exercises the whole package: its coverage is given by the tests of each class.
 */
#[CoversNothing]
final class TimesAroundTheChangesOfTimeTest extends TestCase
{
    /**
     * The changes of time of each zone that are checked, spread over 1900 to 2100.
     */
    private const CHANGES_PER_ZONE = 40;

    /**
     * Every zone that PHP knows.
     *
     * @return array<string, array{string}>
     */
    public static function provideZones(): array
    {
        $zones = DateTimeZone::listIdentifiers();

        return array_combine($zones, array_map(static fn (string $zone): array => [$zone], $zones));
    }

    #[Test]
    #[DataProvider('provideZones')]
    public function shouldReadEveryTimeAroundEveryChangeOfTimeAsTheZoneHasIt(string $name): void
    {
        $zone = new DateTimeZone($name);
        $context = new DateContext($zone);
        $failures = [];
        $checked = 0;

        foreach ($this->changes($zone) as [$moment, $before, $after]) {
            $low = $moment + min($before, $after);
            $high = $moment + max($before, $after);

            foreach ($this->clockTimes($low, $high) as $clock) {
                $text = gmdate('Y-m-d\TH:i:s', $clock);
                $checked++;

                if ($after > $before && $clock >= $moment + $before && $clock < $moment + $after) {
                    $failures = [...$failures, ...$this->expectSkipped($context, $text, $name)];
                    continue;
                }

                // Before the change: the offset that the zone had. At or after the end of the
                // time that happens twice, or of the gap: the new one. In the time that happens
                // twice: the first occurrence, that has the offset that the zone had.
                $offset = $clock < $moment + $after || ($after < $before && $clock < $moment + $before)
                    ? $before
                    : $after;
                $expected = $clock - $offset;

                foreach ([$text, str_replace('T', ' ', $text)] as $form) {
                    $failures = [...$failures, ...$this->expectMoment($context, $form, $expected, $name)];
                }
            }
        }

        $this->assertGreaterThan(0, $checked);
        $this->assertSame([], array_slice($failures, 0, 10));
    }

    /**
     * The changes of time of a zone, spread over the years: the moment of each
     * one and the offsets before and after it.
     *
     * @return list<array{int, int, int}>
     */
    private function changes(DateTimeZone $zone): array
    {
        /** @var list<array{ts: int, time: string, offset: int, isdst: bool, abbr: string}>|false $transitions */
        $transitions = $zone->getTransitions((int) strtotime('1900-01-02'), (int) strtotime('2100-12-31'));

        $changes = [];
        for ($index = 1, $count = $transitions === false ? 0 : count($transitions); $index < $count; $index++) {
            if ($transitions[$index]['offset'] === $transitions[$index - 1]['offset']) {
                continue;
            }
            $changes[] = [$transitions[$index]['ts'], $transitions[$index - 1]['offset'], $transitions[$index]['offset']];
        }

        $step = max(1, intdiv(count($changes), self::CHANGES_PER_ZONE));

        $changes = array_values(array_filter($changes, static fn (array $change, int $index): bool => $index % $step === 0, ARRAY_FILTER_USE_BOTH));

        // Moments without a change, at the edges of the range and today, also in the zones that never
        // change their time.
        foreach (['1900-01-02 12:00:00', '2026-11-28 12:00:00', '2100-12-30 12:00:00'] as $day) {
            $moment = (int) strtotime($day . ' UTC');
            $offset = $zone->getOffset(new DateTimeImmutable('@' . $moment));
            $changes[] = [$moment, $offset, $offset];
        }

        return $changes;
    }

    /**
     * The times of the clock to check, as seconds: the edges of the window of the
     * change and a few seconds, minutes and hours before and after it.
     *
     * @return list<int>
     */
    private function clockTimes(int $low, int $high): array
    {
        $times = [];
        foreach ([$low, $high] as $edge) {
            foreach ([-3600, -60, -2, -1, 0, 1, 2, 60, 3600] as $shift) {
                $times[$edge + $shift] = true;
            }
        }
        $times[intdiv($low + $high, 2)] = true;

        return array_keys($times);
    }

    /**
     * @return list<string>
     */
    private function expectSkipped(DateContext $context, string $text, string $zone): array
    {
        $failures = [];

        foreach ([$text, str_replace('T', ' ', $text)] as $form) {
            $format = str_contains($form, 'T') ? 'Y-m-d\TH:i:s' : 'Y-m-d H:i:s';
            $format = new FormatNotation($format);
            foreach ([
                'Iso8601Notation' => static fn () => str_contains($form, 'T') ? (new Iso8601Notation())->parse($form, $context) : null,
                'FormatNotation' => static fn () => $format->parse($form, $context),
            ] as $method => $call) {
                if ($method === 'Iso8601Notation' && !str_contains($form, 'T')) {
                    continue;
                }
                try {
                    $call();
                    $failures[] = "$zone $form $method: a time that the zone skips was read";
                } catch (SkippedDateException) {
                    // Expected.
                } catch (InvalidDateException $e) {
                    $failures[] = "$zone $form $method: {$e->getMessage()}";
                }
            }

            if ($format->isValid($form, $context) !== false) {
                $failures[] = "$zone $form isValid: a time that the zone skips is valid";
            }
        }

        return $failures;
    }

    /**
     * @return list<string>
     */
    private function expectMoment(DateContext $context, string $text, int $expected, string $zone): array
    {
        $failures = [];
        $format = str_contains($text, 'T') ? 'Y-m-d\TH:i:s' : 'Y-m-d H:i:s';
        $notation = new FormatNotation($format);

        try {
            $strict = $notation->parse($text, $context);
            $others = str_contains($text, 'T') ? [$strict, (new Iso8601Notation())->parse($text, $context)] : [$strict];
        } catch (InvalidDateException $e) {
            return ["$zone $text: refused, {$e->getMessage()}"];
        }

        foreach ($others as $date) {
            if ($date->getTimestamp() !== $expected) {
                $failures[] = sprintf('%s %s: expected moment %d, got %d (%s)', $zone, $text, $expected, $date->getTimestamp(), $date->format('c'));
            }
            if ($date->format($format) !== $text) {
                $failures[] = sprintf('%s %s: it is shown as %s', $zone, $text, $date->format($format));
            }
        }

        if ($notation->isValid($text, $context) !== true) {
            $failures[] = "$zone $text isValid: an existing time is not valid";
        }

        return $failures;
    }
}
