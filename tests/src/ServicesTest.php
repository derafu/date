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

use Derafu\Date\Contract\DateFormatterInterface;
use Derafu\Date\Service\SystemClock;
use Derafu\Date\Translation\DateTranslationResourceProvider;
use PHPUnit\Framework\Attributes\CoversNothing;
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
    private function loadContainer(): ContainerBuilder
    {
        $container = new ContainerBuilder();
        (new YamlFileLoader($container, new FileLocator(dirname(__DIR__) . '/fixtures/services')))
            ->load('services.yaml');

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
        foreach ([ClockInterface::class, DateFormatterInterface::class] as $id) {
            self::assertTrue($container->hasDefinition($id));
            self::assertFalse($container->getDefinition($id)->isPublic());
        }
        self::assertFalse($container->has(SystemClock::class));
        self::assertFalse($container->getDefinition(DateTranslationResourceProvider::class)->isPublic());
        $services = $this->services($container);
        self::assertSame($services->get(DateFormatterInterface::class), $services->get(DateFormatterInterface::class));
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
