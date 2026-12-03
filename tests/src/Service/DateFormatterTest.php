<?php

declare(strict_types=1);

/**
 * Derafu: Date - Months, periods, working days, date parsing and translatable date messages.
 *
 * Copyright (c) 2026 Esteban De La Fuente Rubio / Derafu <https://www.derafu.dev>
 * Licensed under the MIT License.
 * See LICENSE file for more details.
 */

namespace Derafu\TestsDate\Service;

use DateTimeImmutable;
use DateTimeZone;
use Derafu\Date\Exception\InvalidMonthException;
use Derafu\Date\Service\DateContext;
use Derafu\Date\Service\DateFormatter;
use Derafu\Date\Service\DateParser;
use Derafu\Date\Service\FixedClock;
use Derafu\Date\Service\SystemClock;
use Derafu\Date\Support\WallTime;
use Derafu\Date\Translation\DateTranslationResourceProvider;
use Derafu\Date\ValueObject\Day;
use Derafu\Date\ValueObject\Month;
use Derafu\TestsDate\Fixture\DefaultZone;
use Derafu\Translation\Contract\TranslatableMessageInterface;
use Derafu\Translation\TranslatorFactory;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Symfony\Contracts\Translation\TranslatorInterface;

#[CoversClass(DateFormatter::class)]
#[CoversClass(DateTranslationResourceProvider::class)]
#[UsesClass(DateParser::class)]
#[UsesClass(DateContext::class)]
#[UsesClass(Month::class)]
#[UsesClass(FixedClock::class)]
#[UsesClass(SystemClock::class)]
#[UsesClass(WallTime::class)]
#[UsesClass(Day::class)]
class DateFormatterTest extends TestCase
{
    private DateFormatter $formatter;

    private TranslatorInterface $spanish;

    protected function setUp(): void
    {
        $this->formatter = $this->formatter('UTC', '2024-01-15T12:00:00+00:00');
        $this->spanish = TranslatorFactory::create('es', [], [new DateTranslationResourceProvider()]);
    }

    private function formatter(string $zone, string $now): DateFormatter
    {
        return new DateFormatter(new DateContext(new DateTimeZone($zone), new FixedClock($now)));
    }

    private function inSpanish(TranslatableMessageInterface $message): string
    {
        return $message->trans($this->spanish, 'es');
    }

    #[Test]
    #[DataProvider('provideDateData')]
    public function shouldDescribeDates(string $date, bool $includeWeekday, string $spanish, string $english): void
    {
        $message = $this->formatter->formatDate($date, $includeWeekday);

        $this->assertSame($spanish, $this->inSpanish($message));
        // Without a translator the message is written in English.
        $this->assertSame($english, (string) $message);
    }

    /**
     * @return array<string, array{string, bool, string, string}>
     */
    public static function provideDateData(): array
    {
        return [
            'with the day of the week' => ['2024-01-15', true, 'Lunes, 15 de Enero del 2024', 'Monday, January 15, 2024'],
            'without the day of the week' => ['2024-01-15', false, '15 de Enero del 2024', 'January 15, 2024'],
            'february' => ['2024-02-15', true, 'Jueves, 15 de Febrero del 2024', 'Thursday, February 15, 2024'],
            'a Sunday of december' => ['2023-12-31', true, 'Domingo, 31 de Diciembre del 2023', 'Sunday, December 31, 2023'],
            'a year of more than three digits is not grouped' => ['2024-05-05', false, '5 de Mayo del 2024', 'May 5, 2024'],
        ];
    }

    #[Test]
    public function shouldNameEveryMonthAndEveryDayOfTheWeek(): void
    {
        $months = ['Enero', 'Febrero', 'Marzo', 'Abril', 'Mayo', 'Junio', 'Julio', 'Agosto', 'Septiembre', 'Octubre', 'Noviembre', 'Diciembre'];
        foreach ($months as $index => $name) {
            $message = $this->formatter->formatMonth(Month::of(2024, $index + 1));
            $this->assertSame($name . ' de 2024', $this->inSpanish($message));
        }

        // January 15, 2024 is a Monday.
        $days = ['Lunes', 'Martes', 'Miércoles', 'Jueves', 'Viernes', 'Sábado', 'Domingo'];
        foreach ($days as $index => $name) {
            $message = $this->formatter->formatDate(sprintf('2024-01-%02d', 15 + $index));
            $this->assertStringStartsWith($name . ', ', $this->inSpanish($message));
        }
    }

    #[Test]
    public function shouldDescribeADateGivenAsDateTime(): void
    {
        $message = $this->formatter->formatDate(new DateTimeImmutable('2024-01-15 10:00'));

        $this->assertSame('Lunes, 15 de Enero del 2024', $this->inSpanish($message));
    }

    #[Test]
    #[DataProvider('provideMonthData')]
    public function shouldDescribeMonths(Month|int $month, string $spanish, string $english): void
    {
        $message = $this->formatter->formatMonth($month);

        $this->assertSame($spanish, $this->inSpanish($message));
        $this->assertSame($english, (string) $message);
    }

    /**
     * @return array<string, array{Month|int, string, string}>
     */
    public static function provideMonthData(): array
    {
        return [
            'january' => [202401, 'Enero de 2024', 'January 2024'],
            'december' => [202412, 'Diciembre de 2024', 'December 2024'],
            'a month' => [Month::of(2025, 7), 'Julio de 2025', 'July 2025'],
        ];
    }

    #[Test]
    public function shouldRejectAMonthThatDoesNotExist(): void
    {
        $this->expectException(InvalidMonthException::class);

        $this->formatter->formatMonth(202413);
    }

    #[Test]
    #[DataProvider('provideElapsedData')]
    public function shouldDescribeTheTimeThatHasPassed(string $datetime, bool $full, string $spanish, string $english): void
    {
        $message = $this->formatter->formatElapsed($datetime, $full);

        $this->assertSame($spanish, $this->inSpanish($message));
        $this->assertSame($english, (string) $message);
    }

    /**
     * The current moment is 2024-01-15 12:00:00.
     *
     * @return array<string, array{string, bool, string, string}>
     */
    public static function provideElapsedData(): array
    {
        return [
            'just now' => ['2024-01-15 12:00:00', false, 'recién', 'just now'],
            'minutes ago' => ['2024-01-15 11:45:00', false, 'hace 15 minutos', '15 minutes ago'],
            'hours and minutes' => ['2024-01-15 10:45:00', true, 'hace 1 hora, 15 minutos', '1 hour, 15 minutes ago'],
            'one day' => ['2024-01-14 12:00:00', false, 'hace 1 día', '1 day ago'],
            'days and hours' => ['2024-01-13 10:00:00', true, 'hace 2 días, 2 horas', '2 days, 2 hours ago'],
            'one week' => ['2024-01-08 12:00:00', false, 'hace 1 semana', '1 week ago'],
            'a week and days' => ['2024-01-05 12:00:00', false, 'hace 1 semana, 3 días', '1 week, 3 days ago'],
            'one month' => ['2023-12-15 12:00:00', false, 'hace 1 mes', '1 month ago'],
            'multiple months' => ['2023-11-15 12:00:00', false, 'hace 2 meses', '2 months ago'],
            'one year' => ['2023-01-15 12:00:00', false, 'hace 1 año', '1 year ago'],
            'years are not abbreviated' => ['2020-01-15 12:00:00', false, 'hace 4 años', '4 years ago'],
            'seconds' => ['2024-01-15 11:59:30', false, 'hace 30 segundos', '30 seconds ago'],
            'only the two largest units' => ['2023-01-10 10:30:00', false, 'hace 1 año, 5 días', '1 year, 5 days ago'],
            'full details' => ['2023-01-10 10:30:00', true, 'hace 1 año, 5 días, 1 hora, 30 minutos', '1 year, 5 days, 1 hour, 30 minutes ago'],
        ];
    }

    /**
     * The current moment is 2024-01-15 12:00:00.
     *
     * @return array<string, array{string, bool, string, string}>
     */
    public static function provideLeftData(): array
    {
        return [
            'minutes left' => ['2024-01-15 12:15:00', false, 'en 15 minutos', 'in 15 minutes'],
            'hours and minutes left' => ['2024-01-15 13:15:00', true, 'en 1 hora, 15 minutos', 'in 1 hour, 15 minutes'],
            'one day left' => ['2024-01-16 12:00:00', false, 'en 1 día', 'in 1 day'],
            'a week and days left' => ['2024-01-25 12:00:00', false, 'en 1 semana, 3 días', 'in 1 week, 3 days'],
            'one month left' => ['2024-02-15 12:00:00', false, 'en 1 mes', 'in 1 month'],
            'years left' => ['2026-01-15 12:00:00', false, 'en 2 años', 'in 2 years'],
            'seconds left' => ['2024-01-15 12:00:30', false, 'en 30 segundos', 'in 30 seconds'],
            'full details left' => ['2025-01-20 13:30:00', true, 'en 1 año, 5 días, 1 hora, 30 minutos', 'in 1 year, 5 days, 1 hour, 30 minutes'],
        ];
    }

    #[Test]
    #[DataProvider('provideLeftData')]
    public function shouldDescribeTheTimeThatIsLeftUntilADateInTheFuture(string $datetime, bool $full, string $spanish, string $english): void
    {
        $message = $this->formatter->formatElapsed($datetime, $full);

        $this->assertSame($spanish, $this->inSpanish($message));
        $this->assertSame($english, (string) $message);
    }

    #[Test]
    public function shouldDescribeTheTimeBetweenTheDateAndTheMomentOfTheZoneOfTheFormatter(): void
    {
        // January 1, 2026 at 00:30 in Tokyo. The text '2026-01-01' is the start
        // of that day in the zone of the formatter.
        $now = '2026-01-01T00:30:00+09:00';

        $this->assertSame(
            'hace 30 minutos',
            $this->inSpanish($this->formatter('Asia/Tokyo', $now)->formatElapsed('2026-01-01'))
        );
        $this->assertSame(
            'en 8 horas, 30 minutos',
            $this->inSpanish($this->formatter('UTC', $now)->formatElapsed('2026-01-01'))
        );
        $this->assertSame(
            'en 11 horas, 30 minutos',
            $this->inSpanish($this->formatter('America/Santiago', $now)->formatElapsed('2026-01-01'))
        );
    }

    #[Test]
    public function shouldDescribeTheSameMomentInTheSameWayWhateverTheZoneItIsGivenIn(): void
    {
        // September 5 at 12:00 in Santiago, two days before the clock: the zone of the
        // formatter has a day of 23 hours between them.
        $formatter = $this->formatter('America/Santiago', '2026-09-07T12:00:00-03:00');
        $santiago = new DateTimeImmutable('2026-09-05 12:00', new DateTimeZone('America/Santiago'));

        foreach (['Santiago' => $santiago, 'UTC' => $santiago->setTimezone(new DateTimeZone('UTC')), 'Tokyo' => $santiago->setTimezone(new DateTimeZone('Asia/Tokyo'))] as $zone => $date) {
            $this->assertSame('hace 2 días', $this->inSpanish($formatter->formatElapsed($date)), $zone);
            $this->assertSame('2 days ago', (string) $formatter->formatElapsed($date), $zone);
        }
    }

    #[Test]
    public function shouldDescribeTheDayThatADateShowsInItsOwnZone(): void
    {
        $formatter = $this->formatter('America/Santiago', '2026-11-30T12:00:00-03:00');
        // Monday at 01:00 in Tokyo is still Sunday in Santiago.
        $tokyo = new DateTimeImmutable('2026-11-30T01:00:00+09:00');

        foreach (DefaultZone::ALL as $zone) {
            DefaultZone::run($zone, function () use ($formatter, $tokyo): void {
                $this->assertSame('Lunes, 30 de Noviembre del 2026', $this->inSpanish($formatter->formatDate($tokyo)));
                $this->assertSame('Lunes, 30 de Noviembre del 2026', $this->inSpanish($formatter->formatDate('2026-11-30')));
            });
        }
    }

    #[Test]
    public function shouldUseTheClockOfTheSystemByDefault(): void
    {
        $message = (new DateFormatter())->formatElapsed(new DateTimeImmutable('-3 days -1 hour'));

        $this->assertSame('hace 3 días, 1 hora', $this->inSpanish($message));
    }

    #[Test]
    public function shouldGiveMessagesThatCanBeSerialized(): void
    {
        $message = $this->formatter->formatMonth(202401);

        $this->assertSame('date', $message->getDomain());
        $this->assertSame('{month} {year}', $message->getMessage());
        $this->assertIsString(json_encode($message));
    }

    #[Test]
    public function shouldGiveOnlyTheTwoLargestUnitsWhenNotAskedForTheFullTime(): void
    {
        // 1 year, 5 days, 1 hour and 30 minutes: without the second argument, two units.
        $date = '2023-01-10 10:30:00';

        $this->assertSame('hace 1 año, 5 días', $this->inSpanish($this->formatter->formatElapsed($date)));
        $this->assertSame('1 year, 5 days ago', (string) $this->formatter->formatElapsed($date));
        $this->assertSame(
            'hace 1 año, 5 días, 1 hora, 30 minutos',
            $this->inSpanish($this->formatter->formatElapsed($date, true))
        );
    }

    #[Test]
    public function shouldCountSixDaysAsDaysAndSevenAsAWeek(): void
    {
        // The current moment is 2024-01-15 12:00:00.
        $this->assertSame('hace 6 días', $this->inSpanish($this->formatter->formatElapsed('2024-01-09 12:00:00')));
        $this->assertSame('hace 1 semana', $this->inSpanish($this->formatter->formatElapsed('2024-01-08 12:00:00')));
        $this->assertSame('hace 1 semana, 1 día', $this->inSpanish($this->formatter->formatElapsed('2024-01-07 12:00:00')));
    }

    #[Test]
    public function shouldDescribeADayWhateverTheZones(): void
    {
        $formatter = $this->formatter('Pacific/Honolulu', '2026-12-03T02:16:00Z');

        foreach (DefaultZone::ALL as $zone) {
            DefaultZone::run($zone, function () use ($formatter, $zone): void {
                $this->assertSame('Miércoles, 2 de Diciembre del 2026', $this->inSpanish($formatter->formatDate(Day::of(2026, 12, 2))), $zone);
                $this->assertSame('December 2, 2026', (string) $formatter->formatDate(Day::of(2026, 12, 2), false), $zone);
            });
        }
    }
}
