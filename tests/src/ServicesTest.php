<?php

declare(strict_types=1);

/**
 * Derafu: Date - Months, periods, working days, date parsing and translatable date messages.
 *
 * Copyright (c) 2026 Esteban De La Fuente Rubio / Derafu <https://www.derafu.dev>
 * Licensed under the MIT License.
 * See LICENSE file for more details.
 */

namespace Derafu\TestsDate;

use Derafu\Date\Contract\DateCalculatorInterface;
use Derafu\Date\Contract\DateFormatterInterface;
use Derafu\Date\Contract\DateParserInterface;
use Derafu\Date\Service\DateContext;
use Derafu\Date\Service\Notation\HtmlDateNotation;
use Derafu\Date\Service\Notation\HtmlDateTimeLocalNotation;
use Derafu\Date\Service\Notation\HtmlMonthNotation;
use Derafu\Date\Service\Notation\HtmlTimeNotation;
use Derafu\Date\Service\Notation\HtmlWeekNotation;
use Derafu\Date\Service\Notation\Iso8601Notation;
use Derafu\Date\Service\Notation\SqlNotation;
use Derafu\Date\Service\SystemClock;
use Derafu\Date\Translation\DateTranslationResourceProvider;
use Derafu\Date\ValueObject\Month;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Clock\ClockInterface;
use Symfony\Component\Config\FileLocator;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Loader\YamlFileLoader;
use Symfony\Component\DependencyInjection\ServiceLocator;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Loads the package's real configuration through a YAML consumer fixture.
 * Keep application services, translators, overrides and test locators in YAML;
 * only container bootstrapping belongs in this test's PHP infrastructure.
 */
#[CoversNothing]
final class ServicesTest extends TestCase
{
    private function loadContainer(string $file = 'services.yaml'): ContainerBuilder
    {
        $container = new ContainerBuilder();
        (new YamlFileLoader($container, new FileLocator(dirname(__DIR__) . '/fixtures/services')))
            ->load($file);

        return $container;
    }

    /** @return ServiceLocator<object> */
    private function services(ContainerBuilder $container): ServiceLocator
    {
        $container->compile();
        $services = $container->get('test.date_services');
        self::assertInstanceOf(ServiceLocator::class, $services);

        return $services;
    }

    public function testEveryConfiguredServiceCanBeConstructed(): void
    {
        $services = $this->services($this->loadContainer());
        foreach (array_keys($services->getProvidedServices()) as $id) {
            self::assertTrue(class_exists($id) || interface_exists($id));
            self::assertInstanceOf($id, $services->get($id));
        }
    }

    public function testThePackageRegistersItsServicesByInterfaceAndKeepsThemPrivate(): void
    {
        $container = $this->loadContainer();
        $interfaces = [
            DateParserInterface::class,
            DateCalculatorInterface::class,
            DateFormatterInterface::class,
        ];
        foreach ($interfaces as $id) {
            self::assertTrue($container->hasDefinition($id));
            self::assertFalse($container->getDefinition($id)->isPublic());
        }
        self::assertFalse($container->has(SystemClock::class));
        // The PSR-20 clock is the application's: the package does not register it.
        self::assertFalse($container->has(ClockInterface::class));
        self::assertFalse($container->getDefinition(DateContext::class)->isPublic());
        self::assertFalse($container->getDefinition(DateTranslationResourceProvider::class)->isPublic());
        $services = $this->services($container);
        self::assertSame($services->get(DateFormatterInterface::class), $services->get(DateFormatterInterface::class));
    }

    /** @return array<string, array{class-string}> */
    public static function notationProvider(): array
    {
        return [
            'html date' => [HtmlDateNotation::class],
            'html date time local' => [HtmlDateTimeLocalNotation::class],
            'html month' => [HtmlMonthNotation::class],
            'html week' => [HtmlWeekNotation::class],
            'html time' => [HtmlTimeNotation::class],
            'iso 8601' => [Iso8601Notation::class],
            'sql' => [SqlNotation::class],
        ];
    }

    /** @param class-string $class */
    #[DataProvider('notationProvider')]
    public function testTheNotationsWithoutArgumentsAreRegisteredByTheirClassAndPrivate(string $class): void
    {
        $container = $this->loadContainer();
        self::assertTrue($container->hasDefinition($class));
        self::assertFalse($container->getDefinition($class)->isPublic());
        self::assertInstanceOf($class, $this->services($container)->get($class));
    }

    public function testTheNotationReadsInTheZoneOfTheContextOfTheApplication(): void
    {
        $services = $this->services($this->loadContainer());
        $context = $services->get(DateContext::class);
        $notation = $services->get(HtmlDateNotation::class);
        self::assertInstanceOf(DateContext::class, $context);
        self::assertInstanceOf(HtmlDateNotation::class, $notation);

        self::assertSame('2026-11-28T00:00:00-03:00', $notation->parse('2026-11-28', $context)->format('c'));
    }

    public function testTheServicesWorkInTheZoneThatTheApplicationConfigures(): void
    {
        $services = $this->services($this->loadContainer());
        $context = $services->get(DateContext::class);
        $parser = $services->get(DateParserInterface::class);
        $calculator = $services->get(DateCalculatorInterface::class);
        self::assertInstanceOf(DateContext::class, $context);
        self::assertInstanceOf(DateParserInterface::class, $parser);
        self::assertInstanceOf(DateCalculatorInterface::class, $calculator);

        self::assertSame('America/Santiago', $context->getZone()->getName());
        self::assertSame('2026-11-28T00:00:00-03:00', $parser->parse('2026-11-28')->format('c'));
        self::assertSame('2026-09-30T00:00:00-03:00', $calculator->startOfDay(Month::of(2026, 9)->getLastDay())->format('c'));
        self::assertSame('2026-09-01T00:00:00-04:00', $calculator->startOfMonth(Month::of(2026, 9))->format('c'));
    }

    public function testTheServicesUseTheClockOfTheSystemWhenTheApplicationHasNone(): void
    {
        $services = $this->services($this->loadContainer());
        $context = $services->get(DateContext::class);
        self::assertInstanceOf(DateContext::class, $context);

        $before = time();
        $now = $context->now()->getTimestamp();

        self::assertGreaterThanOrEqual($before, $now);
        self::assertLessThanOrEqual(time(), $now);
    }

    public function testTheServicesUseTheClockThatTheApplicationHas(): void
    {
        $services = $this->services($this->loadContainer('services-with-clock.yaml'));
        $context = $services->get(DateContext::class);
        $parser = $services->get(DateParserInterface::class);
        $calculator = $services->get(DateCalculatorInterface::class);
        self::assertInstanceOf(DateContext::class, $context);
        self::assertInstanceOf(DateParserInterface::class, $parser);
        self::assertInstanceOf(DateCalculatorInterface::class, $calculator);

        // The clock of the application, in the zone that the application gives to the context.
        self::assertSame('Asia/Tokyo', $context->getZone()->getName());
        self::assertSame('2026-11-29T11:30:00+09:00', $context->now()->format('c'));
        self::assertSame('2026-11-30T00:00:00+09:00', $parser->parse('tomorrow')->format('c'));
        self::assertSame('2026-11', (string) $calculator->currentMonth());
        self::assertSame(20, $calculator->age('2006-11-29'));
        self::assertSame(19, $calculator->age('2006-11-30'));
    }

    public function testTheFormatterGivesMessagesThatTheConfiguredTranslatorTranslates(): void
    {
        $services = $this->services($this->loadContainer());
        $formatter = $services->get(DateFormatterInterface::class);
        $translator = $services->get(TranslatorInterface::class);
        self::assertInstanceOf(DateFormatterInterface::class, $formatter);
        self::assertInstanceOf(TranslatorInterface::class, $translator);

        self::assertSame(
            'Lunes, 15 de Enero del 2024',
            $formatter->formatDate('2024-01-15')->trans($translator)
        );
    }
}
