<?php

declare(strict_types=1);

namespace AAuthQq\Tests;

use AAuth\Config\Schema;
use AAuth\Social\ProviderRegistry;
use AAuthQq\Plugin;
use PHPUnit\Framework\TestCase;

final class PluginTest extends TestCase
{
    public function testSchemaDefinitionsAreRegisteredAndUnique(): void
    {
        self::assertNotSame([], Schema::definition('AAUTH_QQ_CLIENT_ID'));
        self::assertSame('get_user_info', Schema::definition('AAUTH_QQ_SCOPE')['default'] ?? null);
        self::assertSame([], Schema::definition('AAUTH_QQ_REDIRECT_URI'));

        $this->expectException(\InvalidArgumentException::class);
        Schema::register(Plugin::definitions());
    }

    public function testAdminProvidersListsQqFieldsAtOrder90(): void
    {
        $providers = Plugin::adminProviders([]);

        self::assertSame(['qq'], array_column($providers, 'id'));
        self::assertSame('QQ', $providers[0]['label']);
        self::assertSame(90, $providers[0]['order']);
        self::assertArrayHasKey('CLIENT_ID', $providers[0]['fields']);
        self::assertArrayHasKey('CLIENT_SECRET', $providers[0]['fields']);
        self::assertArrayHasKey('SCOPE', $providers[0]['fields']);
        self::assertStringContainsString('QQ Connect', implode(' ', $providers[0]['instructions']));
    }

    public function testProviderIconsPointToAddonAssets(): void
    {
        $icons = Plugin::providerIcons([]);

        self::assertSame(['qq'], array_keys($icons));
        self::assertFileExists((string) $icons['qq']['file_path']);
        self::assertStringContainsString('aauth-qq/assets/icons/qq.svg', (string) $icons['qq']['file_path']);
    }

    public function testRegistersActiveAddonEntryForCoreAddonsSection(): void
    {
        $addons = Plugin::registerAddon([]);

        self::assertTrue($addons['qq']['active']);
        self::assertFalse($addons['qq']['external']);
        self::assertSame('AAuth QQ', $addons['qq']['label']);
        self::assertStringContainsString('#aauth-provider-qq', $addons['qq']['url']);
    }

    public function testIncompatibilityIsNullWhenCoreContractIsAvailable(): void
    {
        self::assertNull(Plugin::incompatibility());
    }

    public function testRegisterProvidersRejectsWrongContractVersionWithoutTouchingRegistry(): void
    {
        $registry = new ProviderRegistry();
        Plugin::registerProviders($registry, '999');

        self::assertSame([], $registry->all());
        self::assertNotSame([], Plugin::notices());
    }
}
