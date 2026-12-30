<?php

declare(strict_types=1);

namespace AAuthQq;

use AAuth\Config\Schema;
use AAuth\Social\CoreApi;
use AAuth\Social\ProviderRegistry;
use AAuth\Social\Providers\HybridOAuthProvider;
use AAuthQq\Providers\QQDriver;
use InvalidArgumentException;

final class Plugin
{
    public const CONTRACT_VERSION = '1';
    public const MIN_CORE_VERSION = '0.3.0';

    /** @var list<string> */
    private static array $notices = [];

    public static function boot(): void
    {
        add_action('admin_notices', [self::class, 'renderNotices']);
        $reason = self::incompatibility();

        if ($reason !== null) {
            self::$notices[] = $reason;

            return;
        }

        CoreApi::registerSchema(self::definitions());

        add_filter('aauth/settings/addons', [self::class, 'registerAddon']);
        add_filter('aauth/settings/providers', [self::class, 'adminProviders']);
        add_filter('aauth/social/provider_icons', [self::class, 'providerIcons']);
        add_action('aauth/social/register_providers', [self::class, 'registerProviders'], 10, 2);

        if (did_action('aauth/social/register_providers')) {
            self::registerProviders(CoreApi::providers(), CoreApi::VERSION);
        }
    }

    /**
     * Returns the reason the addon cannot load, or null when compatible.
     * Checked before any addon runtime class is instantiated.
     */
    public static function incompatibility(): ?string
    {
        if (version_compare(PHP_VERSION, '8.2', '<')) {
            return 'AAuth QQ requires PHP 8.2 or newer.';
        }

        if (! defined('AAUTH_VERSION') || ! class_exists(CoreApi::class)) {
            return 'AAuth QQ requires the AAuth core plugin with Social Login support.';
        }

        if (version_compare((string) AAUTH_VERSION, self::MIN_CORE_VERSION, '<')) {
            // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Admin notice text, escaped by caller.
            return sprintf('AAuth QQ requires AAuth core %s or newer (found %s).', self::MIN_CORE_VERSION, (string) AAUTH_VERSION);
        }

        if (CoreApi::VERSION !== self::CONTRACT_VERSION || ! CoreApi::isCompatible(self::CONTRACT_VERSION)) {
            // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Admin notice text, escaped by caller.
            return sprintf('AAuth QQ requires AAuth social contract v%s (found v%s).', self::CONTRACT_VERSION, CoreApi::VERSION);
        }

        return null;
    }

    /**
     * Addon config schema; same constant -> env -> admin -> default cascade.
     *
     * @return array<string, array<string, mixed>>
     */
    public static function definitions(): array
    {
        return [
            'AAUTH_QQ_ENABLED' => ['default' => false, 'type' => 'bool'],
            'AAUTH_QQ_CLIENT_ID' => ['default' => '', 'type' => 'string'],
            'AAUTH_QQ_CLIENT_SECRET' => ['default' => '', 'type' => 'string', 'secret' => true],
            'AAUTH_QQ_SCOPE' => ['default' => 'get_user_info', 'type' => 'string'],
        ];
    }

    /**
     * @param array<string, mixed> $addons
     * @return array<string, mixed>
     */
    public static function registerAddon(array $addons): array
    {
        $addons['qq'] = array_merge($addons['qq'] ?? [], [
            'id' => 'qq',
            'label' => 'AAuth QQ',
            'description' => __('QQ social login provider addon.', 'aauth-qq'),
            'url' => admin_url('options-general.php?page=aauth&tab=connections#aauth-provider-qq'),
            'link_label' => __('Open provider settings', 'aauth-qq'),
            'active' => true,
            'external' => false,
        ]);

        return $addons;
    }

    /**
     * @return list<string>
     */
    public static function instructions(): array
    {
        return [
            sprintf(
                /* translators: %s: link to QQ Connect console. */
                __('Open %s and create a website application.', 'aauth-qq'),
                '<a href="https://connect.qq.com/" target="_blank" rel="noopener noreferrer">' . esc_html__('QQ Connect', 'aauth-qq') . '</a>'
            ),
            __('Add the callback URI below to the allowed redirect URIs (and the site domain if required).', 'aauth-qq'),
            __('Copy the App ID and App Key into the Client ID and Client secret fields below, keep the get_user_info scope, enable the provider and save. QQ does not return email, so existing links and account linking work, but new-account registration is disabled by core policy.', 'aauth-qq'),
        ];
    }

    /**
     * @param array<string, mixed> $providers
     * @return array<string, mixed>
     */
    public static function adminProviders(array $providers): array
    {
        $providers[] = [
            'id' => 'qq',
            'label' => 'QQ',
            'order' => 90,
            'instructions' => self::instructions(),
            'fields' => [
                'ENABLED' => __('Enable provider', 'aauth-qq'),
                'CLIENT_ID' => __('Client ID (App ID)', 'aauth-qq'),
                'CLIENT_SECRET' => __('Client secret (App Key)', 'aauth-qq'),
                'SCOPE' => __('Scope', 'aauth-qq'),
            ],
        ];

        return $providers;
    }

    /**
     * @param array<string, array<string, mixed>> $icons
     * @return array<string, array<string, mixed>>
     */
    public static function providerIcons(array $icons): array
    {
        $basePath = defined('AAUTH_QQ_PATH') ? (string) AAUTH_QQ_PATH : dirname(__DIR__) . '/';

        $icons['qq'] = [
            'label' => 'QQ',
            'file_path' => $basePath . 'assets/icons/qq.svg',
        ];

        return $icons;
    }

    public static function registerProviders(ProviderRegistry $registry, string $contractVersion): void
    {
        if ($contractVersion !== self::CONTRACT_VERSION) {
            self::$notices[] = sprintf(
                'AAuth QQ skipped provider registration: contract v%s is not supported.',
                $contractVersion
            );

            return;
        }

        try {
            $registry->register(new HybridOAuthProvider('qq', 'QQ', QQDriver::class, CoreApi::config()));
        } catch (InvalidArgumentException $exception) {
            self::$notices[] = $exception->getMessage();
        } catch (\Throwable $exception) {
            self::$notices[] = 'AAuth QQ provider could not be registered.';
        }
    }

    public static function renderNotices(): void
    {
        if (self::$notices === [] || (function_exists('current_user_can') && ! current_user_can('manage_options'))) {
            return;
        }

        foreach (self::$notices as $notice) {
            echo '<div class="notice notice-error"><p>' . esc_html($notice) . '</p></div>';
        }
    }

    /**
     * @return list<string>
     */
    public static function notices(): array
    {
        return self::$notices;
    }
}
