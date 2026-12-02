<?php

declare(strict_types=1);

/**
 * Derafu: Date - Months, periods, working days, date parsing and translatable date messages.
 *
 * Copyright (c) 2026 Esteban De La Fuente Rubio / Derafu <https://www.derafu.dev>
 * Licensed under the MIT License.
 * See LICENSE file for more details.
 */

namespace Derafu\TestsDate\Service\Notation;

use DateTimeImmutable;
use DateTimeZone;
use Derafu\Date\Contract\NotationFormatterInterface;
use Derafu\Date\Contract\NotationInterface;
use Derafu\Date\Contract\NotationParserInterface;
use Derafu\Date\Exception\InvalidDateException;
use Derafu\Date\Exception\SkippedDateException;
use Derafu\Date\Service\DateContext;
use Derafu\Date\Service\Notation\AbstractMomentNotation;
use Derafu\Date\Service\Notation\AbstractNotation;
use Derafu\Date\Service\Notation\ChainNotation;
use Derafu\Date\Service\Notation\FormatNotation;
use Derafu\Date\Service\Notation\HtmlDateNotation;
use Derafu\Date\Service\Notation\HtmlDateTimeLocalNotation;
use Derafu\Date\Service\Notation\HtmlGrammar;
use Derafu\Date\Service\Notation\HtmlMonthNotation;
use Derafu\Date\Service\Notation\HtmlTimeNotation;
use Derafu\Date\Service\Notation\HtmlWeekNotation;
use Derafu\Date\Service\Notation\Iso8601Notation;
use Derafu\Date\Service\Notation\SqlNotation;
use Derafu\Date\Support\WallTime;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\CoversTrait;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

/**
 * What every notation has in common: the contract that the interfaces say, whatever
 * the notation is.
 */
#[CoversClass(AbstractNotation::class)]
#[CoversClass(AbstractMomentNotation::class)]
#[CoversClass(Iso8601Notation::class)]
#[CoversClass(ChainNotation::class)]
#[CoversClass(SqlNotation::class)]
#[CoversClass(FormatNotation::class)]
#[CoversClass(HtmlDateNotation::class)]
#[CoversClass(HtmlDateTimeLocalNotation::class)]
#[CoversClass(HtmlMonthNotation::class)]
#[CoversClass(HtmlWeekNotation::class)]
#[CoversClass(HtmlTimeNotation::class)]
#[CoversTrait(HtmlGrammar::class)]
#[CoversClass(WallTime::class)]
#[UsesClass(DateContext::class)]
#[UsesClass(SkippedDateException::class)]
class NotationsTest extends TestCase
{
    #[Test]
    public function shouldHaveEveryClassOfTheNotationsImplementTheInterfaceOfTheNotations(): void
    {
        // The classes are the ones of the directory of the notations, and nothing named as a
        // notation is somewhere else: a class with the name and without the methods is what
        // this is meant to avoid.
        $src = dirname(__DIR__, 4) . '/src';
        $found = [
            ...glob($src . '/*Notation.php') ?: [],
            ...glob($src . '/*/*Notation.php') ?: [],
            ...glob($src . '/*/*/*Notation.php') ?: [],
        ];
        $inTheDirectory = glob($src . '/Service/Notation/*Notation.php') ?: [];
        $this->assertNotEmpty($inTheDirectory);
        $this->assertSame($inTheDirectory, $found);

        foreach ($inTheDirectory as $file) {
            /** @var class-string $class */
            $class = 'Derafu\\Date\\Service\\Notation\\' . basename($file, '.php');
            $reflection = new ReflectionClass($class);
            if ($reflection->isAbstract()) {
                continue;
            }
            $this->assertTrue($reflection->implementsInterface(NotationInterface::class), $class);
            $this->assertTrue($reflection->isFinal(), $class);
        }
    }

    #[Test]
    public function shouldHaveOnlyTheNotationsThatSayAMomentReadAndWriteIt(): void
    {
        foreach ([
            new Iso8601Notation(),
            new SqlNotation(),
            new FormatNotation(),
            new HtmlDateNotation(),
            new HtmlDateTimeLocalNotation(),
            new ChainNotation(new Iso8601Notation(), new SqlNotation()),
        ] as $notation) {
            $this->assertInstanceOf(NotationParserInterface::class, $notation);
            $this->assertInstanceOf(NotationFormatterInterface::class, $notation);
        }

        // A month, a week and a time of the day are not a moment: there is nothing to give.
        foreach ([new HtmlMonthNotation(), new HtmlWeekNotation(), new HtmlTimeNotation()] as $notation) {
            $this->assertInstanceOf(NotationInterface::class, $notation);
            $this->assertNotContains(NotationParserInterface::class, class_implements($notation));
            $this->assertNotContains(NotationFormatterInterface::class, class_implements($notation));
        }
    }

    /**
     * @return list<NotationParserInterface>
     */
    private static function parsers(): array
    {
        return [
            new Iso8601Notation(),
            new SqlNotation(),
            new FormatNotation('Y-m-d'),
            new FormatNotation('Y-m-d H:i:s'),
            new FormatNotation('Y-m-d\TH:i'),
            new HtmlDateNotation(),
            new HtmlDateTimeLocalNotation(),
            new ChainNotation(new Iso8601Notation(), new SqlNotation()),
            new ChainNotation(new SqlNotation(), new Iso8601Notation(), new FormatNotation('d/m/Y')),
        ];
    }

    /**
     * Texts that are valid in some notations and not in others, and that a zone skips.
     *
     * @return list<string>
     */
    private static function texts(): array
    {
        return [
            '', 'tomorrow', '2026-11-28', '2026-11-28 ', "2026-11-28\n", "2026-11-28\0", '2026-02-30', '2025-1-5',
            '2026-11-28T10:30', '2026-11-28T10:30:15', '2026-11-28T10:30:15.5', '2026-11-28T10:30:15,5',
            '2026-11-28T10:30:15Z', '2026-11-28T10:30:15+03:00', '2026-11-28T10:30:15-00:00', '2026-11-28T24:00',
            '2026-11-28 10:30', '2026-11-28 10:30:15', '2026-11-28 10:30:15.123456', '2026-11-28 10:30:15+03',
            '2026-11-28 10:30:15-03:30', '2026-11-28 10:30:15Z', '0000-01-01', '0000-01-01 00:00:00', '12026-09-06',
            '2026-09-06', '2026-09-06T00:30', '2026-09-06 00:30', '2026-09-06 00:30:00', '2026-09-06T01:30',
            '2026-09-06 00:30:00-03', '2011-12-30', '2011-12-30T10:00', '2011-12-30 10:00:00', '2026-10-04 02:10:00',
            '2026-10-04T02:10', '2026-04-04T23:30', '2026-04-04 23:30:00', '1977-09-24', '1977-09-24 00:30:00',
        ];
    }

    #[Test]
    public function shouldAnswerWithAContextWhatParseDoesWithTheText(): void
    {
        $checked = 0;
        foreach (['UTC', 'America/Santiago', 'Pacific/Apia', 'Australia/Lord_Howe', 'Asia/Tokyo', 'Africa/Tunis'] as $zone) {
            $context = new DateContext(new DateTimeZone($zone));
            foreach (self::parsers() as $notation) {
                foreach (self::texts() as $text) {
                    $checked++;
                    $label = sprintf('%s %s %s', $zone, $notation::class, json_encode($text));
                    try {
                        $notation->parse($text, $context);
                        $this->assertTrue($notation->isValid($text, $context), $label);
                        $this->assertTrue($notation->isValid($text), $label);
                    } catch (SkippedDateException) {
                        // The text is a date and time: only the zone does not have it.
                        $this->assertFalse($notation->isValid($text, $context), $label);
                        $this->assertTrue($notation->isValid($text), $label);
                    } catch (InvalidDateException) {
                        $this->assertFalse($notation->isValid($text, $context), $label);
                        // A text that the zone does not skip but that PHP cannot represent is not
                        // in these texts: not valid with a context is not valid without it.
                        $this->assertFalse($notation->isValid($text), $label);
                    }
                }
            }
        }

        $this->assertGreaterThan(1000, $checked);
    }

    /**
     * @return array<string, array{NotationFormatterInterface&NotationParserInterface, string, bool}>
     */
    public static function provideFormatters(): array
    {
        return [
            'ISO 8601' => [new Iso8601Notation(), 'Y-m-d H:i:s.u', true],
            'SQL' => [new SqlNotation(), 'Y-m-d H:i:s.u', false],
            'a format' => [new FormatNotation('Y-m-d H:i:s.u'), 'Y-m-d H:i:s.u', false],
            'HTML datetime-local' => [new HtmlDateTimeLocalNotation(), 'Y-m-d H:i:s.u', false],
            'a chain that starts with ISO 8601' => [new ChainNotation(new Iso8601Notation(), new SqlNotation()), 'Y-m-d H:i:s.u', true],
            'a chain that starts with the form of the databases' => [new ChainNotation(new SqlNotation(), new Iso8601Notation()), 'Y-m-d H:i:s.u', false],
        ];
    }

    /**
     * @return list<DateTimeImmutable>
     */
    private static function dates(): array
    {
        return [
            new DateTimeImmutable('2026-11-28 10:30:15.123000', new DateTimeZone('Asia/Tokyo')),
            new DateTimeImmutable('2026-11-28 10:30:15', new DateTimeZone('America/Santiago')),
            new DateTimeImmutable('2026-09-06 01:00:00', new DateTimeZone('America/Santiago')),
            new DateTimeImmutable('2026-04-04 22:30:00', new DateTimeZone('America/Santiago')),
            new DateTimeImmutable('2026-11-28 00:00:00.5', new DateTimeZone('UTC')),
            new DateTimeImmutable('2026-11-28 23:59:59.999', new DateTimeZone('Australia/Lord_Howe')),
            new DateTimeImmutable('2011-12-31 10:00:00', new DateTimeZone('Pacific/Apia')),
            new DateTimeImmutable('2026-11-28 10:30:15+05:30'),
            new DateTimeImmutable('2026-11-28 10:30:15-04:00'),
            new DateTimeImmutable('0001-01-01 00:00:00', new DateTimeZone('UTC')),
            new DateTimeImmutable('9999-12-31 23:59:59', new DateTimeZone('UTC')),
        ];
    }

    #[Test]
    #[DataProvider('provideFormatters')]
    public function shouldReadWhatItWritesAsTheSameMoment(NotationFormatterInterface&NotationParserInterface $notation, string $shown, bool $keepsTheOffset): void
    {
        $checked = 0;
        foreach (self::dates() as $date) {
            try {
                $text = $notation->format($date);
            } catch (InvalidDateException) {
                // Only the dates that the notation cannot write exactly.
                $this->assertTrue($notation instanceof HtmlDateTimeLocalNotation && (int) $date->format('u') % 1000 !== 0, $date->format('c'));
                continue;
            }
            $checked++;

            // The notation says that what it wrote is its own.
            $this->assertTrue($notation->isValid($text), $text);

            $read = $notation->parse($text, new DateContext($date->getTimezone()));
            $this->assertSame($date->getTimestamp(), $read->getTimestamp(), $text);
            $this->assertSame($date->format($shown), $read->format($shown), $text);
            if ($keepsTheOffset) {
                $this->assertSame($date->getOffset(), $read->getOffset(), $text);
            }
        }

        $this->assertGreaterThan(5, $checked);
    }
}
