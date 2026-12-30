<?php

declare(strict_types=1);

namespace AAuthQq\Tests;

use AAuth\Config\Config;
use AAuth\Social\FlowStorage;
use AAuth\Social\FlowStore;
use AAuth\Social\ProviderRegistry;
use AAuth\Social\Providers\HybridOAuthProvider;
use AAuth\Tests\Social\FakeSocialWpdb;
use AAuthQq\Providers\QQDriver;
use PHPUnit\Framework\TestCase;

final class HybridProviderTest extends TestCase
{
    private FakeSocialWpdb $wpdb;

    protected function setUp(): void
    {
        $this->wpdb = new FakeSocialWpdb();
        $GLOBALS['wpdb'] = $this->wpdb;
    }

    protected function tearDown(): void
    {
        foreach ([
            'AAUTH_QQ_ENABLED',
            'AAUTH_QQ_CLIENT_ID',
            'AAUTH_QQ_CLIENT_SECRET',
            'AAUTH_QQ_SCOPE',
        ] as $key) {
            putenv($key);
        }
    }

    public function testNotReadyUntilEnabledAndConfigured(): void
    {
        $provider = new HybridOAuthProvider('qq', 'QQ', QQDriver::class, new Config());
        self::assertFalse($provider->isReady());

        putenv('AAUTH_QQ_ENABLED=1');
        putenv('AAUTH_QQ_CLIENT_ID=qq-client');
        putenv('AAUTH_QQ_CLIENT_SECRET=qq-secret');
        $provider = new HybridOAuthProvider('qq', 'QQ', QQDriver::class, new Config());

        self::assertTrue($provider->isReady());
        $registry = new ProviderRegistry();
        $registry->register($provider);
        self::assertStringNotContainsString('qq-secret', (string) wp_json_encode($registry->publicList()));
    }

    public function testAuthorizationUrlUsesQqEndpointsCallbackStateAndDefaultScope(): void
    {
        putenv('AAUTH_QQ_ENABLED=1');
        putenv('AAUTH_QQ_CLIENT_ID=qq-client');
        putenv('AAUTH_QQ_CLIENT_SECRET=qq-secret');

        $provider = new HybridOAuthProvider('qq', 'QQ', QQDriver::class, new Config());
        $flows = new FlowStore();
        $flow = $flows->create(['provider' => 'qq', 'intent' => 'login', 'delivery' => 'wp_cookie', 'redirect_to' => '']);
        $storage = new FlowStorage($flows, (string) $flow['flow_id'], $flow['storage']);
        $callback = 'https://example.test/wp-json/aauth/v1/qq/callback';

        $url = $provider->authorizationUrl($flow, $callback, $storage);
        parse_str((string) parse_url($url, PHP_URL_QUERY), $query);

        self::assertStringStartsWith('https://graph.qq.com/oauth2.0/authorize?', $url);
        self::assertSame('code', $query['response_type']);
        self::assertSame('qq-client', $query['client_id']);
        self::assertSame($flow['state'], $query['state']);
        self::assertSame($callback, $query['redirect_uri']);
        self::assertSame('get_user_info', $query['scope']);
        self::assertStringStartsWith('qq:', $provider->issuer());
        $stored = json_decode((string) $this->wpdb->tables['aauth_social_flows'][0]['storage_json'], true);
        self::assertSame($flow['state'], $stored['QQDriver.authorization_state']);
    }
}
