<?php

declare(strict_types=1);

namespace AAuthQq\Providers;

use AAuth\Social\Providers\Hybrid\HybridDriverTrait;
use Hybridauth\Data;
use Hybridauth\Exception\UnexpectedApiResponseException;
use Hybridauth\User;

/**
 * Thin QQ Connect OAuth2 driver on HybridAuth's vendor adapter. It keeps the
 * vendor protocol and fixes the response checks AAuth needs: JSONP-tolerant
 * API decoding, strict non-empty openid, ret != 0 rejection, avatar fallbacks
 * and no email claim.
 */
final class QQDriver extends \Hybridauth\Provider\QQ
{
    use HybridDriverTrait;

    /**
     * QQ API endpoints may wrap JSON into a JSONP callback. Decode JSON and
     * JSONP here before the vendor collection sees the payload.
     */
    public function apiRequest($url, $method = 'GET', $parameters = [], $headers = [], $multipart = false)
    {
        $this->maintainToken();

        if ($this->hasAccessTokenExpired() === true) {
            $this->refreshAccessToken();
        }

        if (strrpos($url, 'http://') !== 0 && strrpos($url, 'https://') !== 0) {
            $url = rtrim($this->apiBaseUrl, '/') . '/' . ltrim($url, '/');
        }

        $parameters = array_replace($this->apiRequestParameters, (array) $parameters);
        $headers = array_replace($this->apiRequestHeaders, (array) $headers);

        $response = $this->httpClient->request(
            $url,
            $method,
            $parameters,
            $headers,
            $multipart
        );

        $this->validateApiResponse('Signed API request to ' . $url . ' has returned an error');

        $decoded = $this->decodeResponse((string) $response);

        if (! is_object($decoded) && ! is_array($decoded)) {
            throw new UnexpectedApiResponseException('Provider API returned a malformed response.');
        }

        return $decoded;
    }

    /**
     * @inheritdoc
     */
    protected function validateAccessTokenExchange($response)
    {
        $collection = parent::validateAccessTokenExchange($response);
        $openid = $this->scalarString($this->getStoredData('openid'));

        if ($openid === '') {
            throw new UnexpectedApiResponseException('Provider API returned no openid.');
        }

        return $collection;
    }

    /**
     * @inheritdoc
     */
    public function getUserProfile()
    {
        $openid = $this->scalarString($this->getStoredData('openid'));

        if ($openid === '') {
            throw new UnexpectedApiResponseException('Provider API returned no openid.');
        }

        $response = $this->apiRequest($this->accessUserInfo, 'GET', [
            'oauth_consumer_key' => $this->clientId,
            'openid' => $openid,
            'format' => $this->responseDataFormat,
        ]);
        $data = new Data\Collection($response);

        if (! $data->exists('ret') || ! $this->isZeroRet($data->get('ret'))) {
            throw new UnexpectedApiResponseException('Provider API returned an error.');
        }

        $userProfile = new User\Profile();
        $userProfile->identifier = $openid;
        $userProfile->displayName = $this->scalarString($data->get('nickname'));
        $userProfile->photoURL = $this->firstNonEmpty([
            $data->get('figureurl_qq_2'),
            $data->get('figureurl_2'),
            $data->get('figureurl_qq_1'),
            $data->get('figureurl_1'),
        ]);

        $gender = $this->scalarString($data->get('gender'));
        $province = $this->scalarString($data->get('province'));
        $city = $this->scalarString($data->get('city'));
        $userProfile->gender = $gender !== '' ? $gender : null;
        $userProfile->region = $province !== '' ? $province : null;
        $userProfile->city = $city !== '' ? $city : null;

        $userProfile->email = null;
        $userProfile->emailVerified = false;

        return $userProfile;
    }

    private function decodeResponse(string $raw): mixed
    {
        $trimmed = trim($raw);
        $decoded = json_decode($trimmed);

        if (json_last_error() === JSON_ERROR_NONE && $decoded !== null) {
            return $decoded;
        }

        if (preg_match('/^[A-Za-z_$][A-Za-z0-9_$]*\s*\((.*)\)\s*;?\s*$/s', $trimmed, $matches) === 1) {
            $decoded = json_decode(trim($matches[1]));

            if (json_last_error() === JSON_ERROR_NONE && $decoded !== null) {
                return $decoded;
            }
        }

        throw new UnexpectedApiResponseException('Provider API returned a malformed response.');
    }

    private function isZeroRet(mixed $ret): bool
    {
        if (is_int($ret) || is_float($ret)) {
            return $ret == 0;
        }

        return is_string($ret) && trim($ret) === '0';
    }

    private function scalarString(mixed $value): string
    {
        if (is_string($value)) {
            return trim($value);
        }

        if (is_int($value) || is_float($value)) {
            return trim((string) $value);
        }

        return '';
    }

    /**
     * @param list<mixed> $values
     */
    private function firstNonEmpty(array $values): ?string
    {
        foreach ($values as $value) {
            $string = $this->scalarString($value);

            if ($string !== '') {
                return $string;
            }
        }

        return null;
    }
}
