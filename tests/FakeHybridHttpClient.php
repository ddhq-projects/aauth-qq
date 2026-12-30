<?php

declare(strict_types=1);

namespace AAuthQq\Tests;

use Hybridauth\HttpClient\HttpClientInterface;

final class FakeHybridHttpClient implements HttpClientInterface
{
    /** @var list<array{uri: string, method: string, parameters: array<mixed>, headers: array<mixed>}> */
    public array $requests = [];

    /** @var list<array{status:int, body:string}|string> */
    private array $responses;

    private string $responseBody = '';

    private int $responseCode = 0;

    private ?string $clientError = null;

    /**
     * @param list<array{status:int, body:string}|string> $responses
     */
    public function __construct(array $responses)
    {
        $this->responses = $responses;
    }

    public function request($uri, $method = 'GET', $parameters = [], $headers = [], $multipart = false)
    {
        $this->requests[] = [
            'uri' => (string) $uri,
            'method' => (string) $method,
            'parameters' => (array) $parameters,
            'headers' => (array) $headers,
        ];

        $response = array_shift($this->responses);

        if ($response === null) {
            throw new \RuntimeException('No fake HybridAuth HTTP response queued.');
        }

        if ($response === 'transport_error') {
            $this->responseBody = '';
            $this->responseCode = 0;
            $this->clientError = 'network down';

            return false;
        }

        $this->responseBody = $response['body'];
        $this->responseCode = $response['status'];
        $this->clientError = null;

        return $this->responseBody;
    }

    public function getResponseBody()
    {
        return $this->responseBody;
    }

    public function getResponseHeader()
    {
        return [];
    }

    public function getResponseHttpCode()
    {
        return $this->responseCode;
    }

    public function getResponseClientError()
    {
        return $this->clientError;
    }
}
