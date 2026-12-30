<?php

declare(strict_types=1);

namespace AAuthQq\Tests;

use AAuth\Social\FlowStorage;
use AAuth\Social\FlowStore;
use AAuth\Social\SocialAuthException;
use AAuth\Tests\Social\FakeSocialWpdb;
use AAuthQq\Providers\QQDriver;
use PHPUnit\Framework\TestCase;

final class QQDriverTest extends TestCase
{
    private FakeSocialWpdb $wpdb;

    protected function setUp(): void
    {
        $this->wpdb = new FakeSocialWpdb();
        $GLOBALS['wpdb'] = $this->wpdb;
    }

    public function testAuthorizationAndJsonpExchangeNormalizeProfileWithoutEmail(): void
    {
        $flows = new FlowStore();
        $flow = $flows->create(['provider' => 'qq', 'intent' => 'login', 'delivery' => 'wp_cookie', 'redirect_to' => '']);
        $storage = new FlowStorage($flows, (string) $flow['flow_id'], $flow['storage']);
        $config = $this->driverConfig($flow['state']);

        $startDriver = new QQDriver($config, new FakeHybridHttpClient([]), $storage, null);
        $authUrl = $startDriver->driverAuthorizationUrl();
        parse_str((string) parse_url($authUrl, PHP_URL_QUERY), $query);

        self::assertStringStartsWith('https://graph.qq.com/oauth2.0/authorize?', $authUrl);
        self::assertSame('code', $query['response_type']);
        self::assertSame('qq-client', $query['client_id']);
        self::assertSame($config['callback'], $query['redirect_uri']);
        self::assertSame($flow['state'], $query['state']);
        self::assertSame('get_user_info', $query['scope']);

        $client = new FakeHybridHttpClient([
            ['status' => 200, 'body' => 'access_token=qq-token&expires_in=7776000&refresh_token=qq-refresh'],
            ['status' => 200, 'body' => 'callback( {"client_id":"qq-client","openid":"OPENID123"} );'],
            ['status' => 200, 'body' => json_encode([
                'ret' => 0,
                'msg' => '',
                'nickname' => 'QQ User',
                'figureurl_qq_2' => 'https://img.example/qq2.png',
                'figureurl_2' => 'https://img.example/fallback.png',
                'figureurl_qq_1' => 'https://img.example/qq1.png',
                'gender' => 'male',
                'province' => 'Beijing',
                'city' => 'Beijing',
            ])],
        ]);
        $profile = (new QQDriver($config, $client, $storage, null))
            ->driverExchangeCode('auth-code', (string) $query['state']);

        self::assertCount(3, $client->requests);
        self::assertSame('https://graph.qq.com/oauth2.0/token', $client->requests[0]['uri']);
        self::assertSame('GET', $client->requests[0]['method']);
        self::assertSame('authorization_code', $client->requests[0]['parameters']['grant_type'] ?? null);
        self::assertSame('qq-client', $client->requests[0]['parameters']['client_id'] ?? null);
        self::assertSame('qq-secret', $client->requests[0]['parameters']['client_secret'] ?? null);
        self::assertSame('auth-code', $client->requests[0]['parameters']['code'] ?? null);
        self::assertSame($config['callback'], $client->requests[0]['parameters']['redirect_uri'] ?? null);

        self::assertSame('https://graph.qq.com/oauth2.0/me', $client->requests[1]['uri']);
        self::assertSame('GET', $client->requests[1]['method']);
        self::assertSame('qq-token', $client->requests[1]['parameters']['access_token'] ?? null);
        self::assertSame('json', $client->requests[1]['parameters']['fmt'] ?? null);

        self::assertSame('https://graph.qq.com/user/get_user_info', $client->requests[2]['uri']);
        self::assertSame('GET', $client->requests[2]['method']);
        self::assertSame('qq-client', $client->requests[2]['parameters']['oauth_consumer_key'] ?? null);
        self::assertSame('OPENID123', $client->requests[2]['parameters']['openid'] ?? null);
        self::assertSame('json', $client->requests[2]['parameters']['format'] ?? null);
        self::assertSame('qq-token', $client->requests[2]['parameters']['access_token'] ?? null);

        self::assertSame('OPENID123', $profile->identifier);
        self::assertSame('QQ User', $profile->displayName);
        self::assertSame('https://img.example/qq2.png', $profile->photoURL);
        self::assertNull($profile->email);
        self::assertFalse($profile->emailVerified);
    }

    public function testProfileAcceptsStringZeroRetAndAvatarFallbacks(): void
    {
        $cases = [
            [['figureurl_qq_2' => 'https://img/qq2.png', 'figureurl_2' => 'https://img/2.png'], 'https://img/qq2.png'],
            [['figureurl_2' => 'https://img/2.png', 'figureurl_qq_1' => 'https://img/qq1.png'], 'https://img/2.png'],
            [['figureurl_qq_1' => 'https://img/qq1.png', 'figureurl_1' => 'https://img/1.png'], 'https://img/qq1.png'],
            [['figureurl_1' => 'https://img/1.png'], 'https://img/1.png'],
            [[], null],
        ];

        foreach ($cases as [$fields, $expectedAvatar]) {
            $profile = $this->profileFor(array_merge([
                'ret' => '0',
                'nickname' => 'Fallback User',
            ], $fields));

            self::assertSame('OPENID123', $profile->identifier);
            self::assertSame('Fallback User', $profile->displayName);
            self::assertSame($expectedAvatar, $profile->photoURL);
            self::assertNull($profile->email);
            self::assertFalse($profile->emailVerified);
        }
    }

    public function testProfileAcceptsJsonpAndMissingOptionalFields(): void
    {
        $profile = $this->profileFor([
            'ret' => 0,
        ], true, '{"ret":0}');
        self::assertSame('OPENID123', $profile->identifier);
        self::assertSame('', $profile->displayName);
        self::assertNull($profile->photoURL);
        self::assertNull($profile->email);
        self::assertFalse($profile->emailVerified);

        $profile = $this->profileFor([
            'ret' => 0,
            'nickname' => 'JSONP User',
        ], true);
        self::assertSame('JSONP User', $profile->displayName);
    }

    public function testNonZeroOrMissingRetIsRejected(): void
    {
        foreach ([
            ['ret' => 1, 'msg' => 'error'],
            ['ret' => -1, 'msg' => 'error'],
            ['ret' => '100030', 'msg' => 'error'],
            ['nickname' => 'No ret'],
        ] as $body) {
            try {
                $this->profileFor($body);
                self::fail('Expected provider error for ret != 0 or missing ret.');
            } catch (SocialAuthException $exception) {
                self::assertSame('aauth_social_provider_error', $exception->errorCode);
            }
        }
    }

    public function testMissingOpenidAndMalformedResponsesAreRejected(): void
    {
        foreach ([
            [
                ['status' => 200, 'body' => 'access_token=qq-token&expires_in=7776000'],
                ['status' => 200, 'body' => '{"client_id":"qq-client"}'],
            ],
            [
                ['status' => 200, 'body' => 'access_token=qq-token&expires_in=7776000'],
                ['status' => 200, 'body' => 'callback( {"error":100016,"error_description":"access token check failed"} );'],
            ],
            [
                ['status' => 200, 'body' => 'access_token=qq-token&expires_in=7776000'],
                ['status' => 200, 'body' => '{"client_id":"qq-client","openid":""}'],
            ],
            [
                ['status' => 200, 'body' => 'access_token=qq-token&expires_in=7776000'],
                ['status' => 200, 'body' => 'not-json'],
            ],
            [
                ['status' => 200, 'body' => 'access_token=qq-token&expires_in=7776000'],
                ['status' => 200, 'body' => '{"client_id":"qq-client","openid":"OPENID123"}'],
                ['status' => 200, 'body' => '{"ret":'], 
            ],
        ] as $responses) {
            try {
                $this->exchangeWith($responses);
                self::fail('Expected provider error for missing openid or malformed response.');
            } catch (SocialAuthException $exception) {
                self::assertSame('aauth_social_provider_error', $exception->errorCode);
            }
        }
    }

    public function testInvalidStateAndFailedHttpRequestsMapToSocialExceptions(): void
    {
        $flows = new FlowStore();
        $flow = $flows->create(['provider' => 'qq', 'intent' => 'login', 'delivery' => 'wp_cookie', 'redirect_to' => '']);
        $storage = new FlowStorage($flows, (string) $flow['flow_id'], $flow['storage']);
        $config = $this->driverConfig($flow['state']);

        $startDriver = new QQDriver($config, new FakeHybridHttpClient([]), $storage, null);
        $authUrl = $startDriver->driverAuthorizationUrl();
        parse_str((string) parse_url($authUrl, PHP_URL_QUERY), $query);

        try {
            (new QQDriver($config, new FakeHybridHttpClient([]), $storage, null))
                ->driverExchangeCode('auth-code', 'wrong-state');
            self::fail('Expected invalid state.');
        } catch (SocialAuthException $exception) {
            self::assertSame('aauth_social_invalid_state', $exception->errorCode);
        }

        foreach ([
            [['status' => 401, 'body' => 'unauthorized']],
            [['status' => 403, 'body' => 'forbidden']],
            [['status' => 429, 'body' => 'rate limited']],
            [['status' => 500, 'body' => 'server error']],
            ['transport_error'],
        ] as $responses) {
            try {
                (new QQDriver($config, new FakeHybridHttpClient($responses), $storage, null))
                    ->driverExchangeCode('auth-code', (string) $query['state']);
                self::fail('Expected failed token exchange.');
            } catch (SocialAuthException $exception) {
                self::assertSame('aauth_social_provider_error', $exception->errorCode);
            }
        }

        foreach ([
            [
                ['status' => 200, 'body' => 'access_token=qq-token&expires_in=7776000'],
                ['status' => 500, 'body' => 'me failed'],
            ],
            [
                ['status' => 200, 'body' => 'access_token=qq-token&expires_in=7776000'],
                ['status' => 200, 'body' => '{"client_id":"qq-client","openid":"OPENID123"}'],
                'transport_error',
            ],
        ] as $responses) {
            try {
                $this->exchangeWith($responses);
                self::fail('Expected failed profile request.');
            } catch (SocialAuthException $exception) {
                self::assertSame('aauth_social_provider_error', $exception->errorCode);
            }
        }
    }

    /**
     * @param array<string, mixed> $profileBody
     */
    private function profileFor(array $profileBody, bool $jsonp = false, ?string $rawProfileBody = null): \Hybridauth\User\Profile
    {
        $body = $rawProfileBody ?? (string) json_encode($profileBody);
        $responses = [
            ['status' => 200, 'body' => 'access_token=qq-token&expires_in=7776000'],
            ['status' => 200, 'body' => '{"client_id":"qq-client","openid":"OPENID123"}'],
            ['status' => 200, 'body' => $jsonp ? 'callback( ' . $body . ' );' : $body],
        ];

        $flows = new FlowStore();
        $flow = $flows->create(['provider' => 'qq', 'intent' => 'login', 'delivery' => 'wp_cookie', 'redirect_to' => '']);
        $storage = new FlowStorage($flows, (string) $flow['flow_id'], $flow['storage']);
        $config = $this->driverConfig($flow['state']);
        $startDriver = new QQDriver($config, new FakeHybridHttpClient([]), $storage, null);
        $authUrl = $startDriver->driverAuthorizationUrl();
        parse_str((string) parse_url($authUrl, PHP_URL_QUERY), $query);

        return (new QQDriver($config, new FakeHybridHttpClient($responses), $storage, null))
            ->driverExchangeCode('auth-code', (string) $query['state']);
    }

    /**
     * @param list<array{status:int, body:string}|string> $responses
     */
    private function exchangeWith(array $responses): \Hybridauth\User\Profile
    {
        $flows = new FlowStore();
        $flow = $flows->create(['provider' => 'qq', 'intent' => 'login', 'delivery' => 'wp_cookie', 'redirect_to' => '']);
        $storage = new FlowStorage($flows, (string) $flow['flow_id'], $flow['storage']);
        $config = $this->driverConfig($flow['state']);
        $startDriver = new QQDriver($config, new FakeHybridHttpClient([]), $storage, null);
        $authUrl = $startDriver->driverAuthorizationUrl();
        parse_str((string) parse_url($authUrl, PHP_URL_QUERY), $query);

        return (new QQDriver($config, new FakeHybridHttpClient($responses), $storage, null))
            ->driverExchangeCode('auth-code', (string) $query['state']);
    }

    /**
     * @return array<string, mixed>
     */
    private function driverConfig(string $state): array
    {
        return [
            'callback' => 'https://example.test/wp-json/aauth/v1/qq/callback',
            'keys' => ['id' => 'qq-client', 'secret' => 'qq-secret'],
            'scope' => 'get_user_info',
            'authorize_url_parameters' => ['state' => $state],
        ];
    }
}
