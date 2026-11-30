<?php

declare(strict_types=1);

/**
 * Derafu: Date - Months, periods, working days, date parsing and translatable date messages.
 *
 * Copyright (c) 2026 Esteban De La Fuente Rubio / Derafu <https://www.derafu.dev>
 * Licensed under the MIT License.
 * See LICENSE file for more details.
 */

namespace Derafu\TestsDate\Exception;

use Derafu\Date\Exception\DateException;
use Derafu\Date\Exception\InvalidDateException;
use Derafu\Date\Exception\SkippedDateException;
use Derafu\Date\Translation\DateTranslationResourceProvider;
use Derafu\Translation\TranslatorFactory;
use Exception;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(SkippedDateException::class)]
#[CoversClass(DateTranslationResourceProvider::class)]
class SkippedDateExceptionTest extends TestCase
{
    #[Test]
    public function shouldBeAnInvalidDateAndSayWhichZoneSkipsIt(): void
    {
        $exception = new SkippedDateException('2026-09-06 00:30', 'America/Santiago');

        $this->assertInstanceOf(InvalidDateException::class, $exception);
        $this->assertInstanceOf(DateException::class, $exception);
        $this->assertSame('America/Santiago', $exception->getZone());
        $this->assertSame(
            'The date 2026-09-06 00:30 does not exist in the time zone America/Santiago.',
            $exception->getMessage()
        );
    }

    #[Test]
    public function shouldBeTranslated(): void
    {
        $translator = TranslatorFactory::create('es', [], [new DateTranslationResourceProvider()]);
        $exception = new SkippedDateException('2026-09-06 00:30', 'America/Santiago');

        $this->assertSame(
            'La fecha 2026-09-06 00:30 no existe en la zona horaria America/Santiago.',
            $exception->trans($translator, 'es')
        );
    }

    #[Test]
    public function shouldKeepTheZoneWhenItIsSerialized(): void
    {
        $exception = new SkippedDateException('2011-12-30', 'Pacific/Apia');

        $restored = unserialize(serialize($exception));

        $this->assertInstanceOf(SkippedDateException::class, $restored);
        $this->assertSame('Pacific/Apia', $restored->getZone());
        $this->assertSame($exception->getMessage(), $restored->getMessage());
    }

    #[Test]
    public function shouldKeepThePreviousException(): void
    {
        $previous = new Exception('cause');

        $this->assertSame($previous, (new SkippedDateException('2011-12-30', 'Pacific/Apia', $previous))->getPrevious());
    }
}
