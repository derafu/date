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
use Derafu\Date\Exception\DateException;
use Derafu\Date\Exception\InvalidDateException;
use Derafu\Date\Exception\SkippedDateException;
use Derafu\Date\Service\DateContext;
use Derafu\Date\Service\Notation\AbstractMomentNotation;
use Derafu\Date\Service\Notation\AbstractNotation;
use Derafu\Date\Service\Notation\ChainNotation;
use Derafu\Date\Service\Notation\FormatNotation;
use Derafu\Date\Service\Notation\Iso8601Notation;
use Derafu\Date\Service\Notation\SqlNotation;
use Derafu\Date\Support\WallTime;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(ChainNotation::class)]
#[CoversClass(AbstractNotation::class)]
#[UsesClass(AbstractMomentNotation::class)]
#[UsesClass(Iso8601Notation::class)]
#[UsesClass(SqlNotation::class)]
#[UsesClass(FormatNotation::class)]
#[UsesClass(DateContext::class)]
#[UsesClass(SkippedDateException::class)]
#[UsesClass(WallTime::class)]
class ChainNotationTest extends TestCase
{
    private static function chain(): ChainNotation
    {
        return new ChainNotation(
            new Iso8601Notation(),
            new SqlNotation(),
            new FormatNotation('Y-m-d\TH:i:sO'),
            new FormatNotation('Y-m-d\TH:iO'),
        );
    }

    /**
     * Each text is written in one of the notations of the chain.
     *
     * @return array<string, array{string, string}>
     */
    public static function provideTexts(): array
    {
        return [
            'ISO 8601' => ['2024-05-01T10:30:15+03:00', '2024-05-01T10:30:15+03:00'],
            'a date alone' => ['2024-05-01', '2024-05-01T00:00:00+00:00'],
            'the form of the databases' => ['2024-05-01 10:30:15', '2024-05-01T10:30:15+00:00'],
            'the form of the databases with a fraction and an offset' => ['2024-05-01 10:30:15.5-03', '2024-05-01T10:30:15-03:00'],
            'an offset without the colon' => ['2024-05-01T10:30:15-0300', '2024-05-01T10:30:15-03:00'],
            'an offset without the colon and without seconds' => ['2024-05-01T10:30-0300', '2024-05-01T10:30:00-03:00'],
        ];
    }

    #[Test]
    #[DataProvider('provideTexts')]
    public function shouldReadWhatAnyOfItsNotationsReads(string $text, string $expected): void
    {
        $context = new DateContext(new DateTimeZone('UTC'));

        $this->assertTrue(self::chain()->isValid($text));
        $this->assertTrue(self::chain()->isValid($text, $context));
        $this->assertSame($expected, self::chain()->parse($text, $context)->format('c'));
    }

    #[Test]
    public function shouldReadTheTextInTheZoneOfTheContext(): void
    {
        $this->assertSame(
            '2024-05-01T10:30:15-04:00',
            self::chain()->parse('2024-05-01 10:30:15', new DateContext(new DateTimeZone('America/Santiago')))->format('c')
        );
    }

    #[Test]
    #[DataProvider('provideTextsOfNoNotation')]
    public function shouldRefuseWhatNoneOfItsNotationsReads(string $text): void
    {
        $context = new DateContext(new DateTimeZone('UTC'));

        $this->assertFalse(self::chain()->isValid($text));
        $this->assertFalse(self::chain()->isValid($text, $context));
        try {
            self::chain()->parse($text, $context);
            $this->fail('A text that is in none of the notations must be refused.');
        } catch (InvalidDateException $e) {
            $this->assertSame(sprintf('The date %s is not written in any of the notations.', $text), $e->getMessage());
            $this->assertNotInstanceOf(SkippedDateException::class, $e);
        }
    }

    /**
     * @return array<string, array{string}>
     */
    public static function provideTextsOfNoNotation(): array
    {
        return [
            'a relative text' => ['tomorrow'],
            'another format' => ['01/05/2024'],
            'without the seconds and with a space' => ['2024-05-01 10:30'],
            'a day that does not exist' => ['2024-02-30 10:30:00'],
            'empty' => [''],
        ];
    }

    #[Test]
    public function shouldNotTryTheOtherNotationsWhenTheZoneSkipsTheDate(): void
    {
        $context = new DateContext(new DateTimeZone('America/Santiago'));

        // A valid text in the form of the databases: it is the zone that does not have it.
        $this->assertTrue(self::chain()->isValid('2026-09-06 00:30:00'));
        $this->assertFalse(self::chain()->isValid('2026-09-06 00:30:00', $context));
        try {
            self::chain()->parse('2026-09-06 00:30:00', $context);
            $this->fail('A time that the zone skips must be refused.');
        } catch (SkippedDateException $e) {
            $this->assertSame('America/Santiago', $e->getZone());
        }
    }

    #[Test]
    public function shouldTryTheNotationsInTheOrderThatItWasGiven(): void
    {
        // A text that two notations read differently is read by the first one.
        $context = new DateContext(new DateTimeZone('UTC'));
        $dayFirst = new ChainNotation(new FormatNotation('d-m-y'), new FormatNotation('y-m-d'));
        $yearFirst = new ChainNotation(new FormatNotation('y-m-d'), new FormatNotation('d-m-y'));

        $this->assertSame('2003-02-01', $dayFirst->parse('01-02-03', $context)->format('Y-m-d'));
        $this->assertSame('2001-02-03', $yearFirst->parse('01-02-03', $context)->format('Y-m-d'));
    }

    #[Test]
    public function shouldWriteWithTheFirstNotation(): void
    {
        $date = new DateTimeImmutable('2024-05-01 10:30:15.5+03:00');

        $this->assertSame('2024-05-01T10:30:15.5+03:00', self::chain()->format($date));
        $this->assertSame(
            '2024-05-01 10:30:15.5',
            (new ChainNotation(new SqlNotation(), new Iso8601Notation()))->format($date)
        );
        $this->assertTrue(self::chain()->isValid(self::chain()->format($date)));
    }

    #[Test]
    public function shouldNotBeEmpty(): void
    {
        $this->expectException(DateException::class);
        $this->expectExceptionMessage('A chain of notations needs at least one notation.');

        new ChainNotation();
    }

    #[Test]
    public function shouldKeepTheOrderOfNotationsGivenWithNames(): void
    {
        $chain = new ChainNotation(sql: new SqlNotation(), iso: new Iso8601Notation());

        $this->assertSame(
            '2024-05-01 10:30:15',
            $chain->format(new DateTimeImmutable('2024-05-01 10:30:15+00:00'))
        );
    }
}
