<?php

namespace App\Services;

use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use InvalidArgumentException;
use LogicException;

class DokuClient
{
    public function __construct(private DokuSignature $signature, private DokuConfiguration $configuration) {}

    /**
     * @param  array<string, mixed>  $payload
     * @param  array{enabled: mixed, environment: mixed, client_id: mixed, secret_key: mixed}|null  $configuration
     */
    public function post(string $path, array $payload, #[\SensitiveParameter] ?array $configuration = null): Response
    {
        return $this->send('POST', $path, json_encode($payload, JSON_THROW_ON_ERROR), $configuration ?? $this->configuration->active());
    }

    /** @param array{environment: string, client_id: string, secret_key: string} $configuration */
    public function checkStatus(string $invoice, #[\SensitiveParameter] array $configuration): Response
    {
        return $this->send('GET', '/orders/v1/status/'.$invoice, null, [...$configuration, 'enabled' => true]);
    }

    private function send(string $method, string $path, ?string $body, #[\SensitiveParameter] array $configuration): Response
    {

        if ($configuration['enabled'] !== true) {
            throw new LogicException('DOKU module is disabled.');
        }

        $baseUrl = match ($configuration['environment']) {
            'sandbox' => 'https://api-sandbox.doku.com',
            'production' => 'https://api.doku.com',
            default => throw new LogicException('Invalid DOKU environment.'),
        };

        $clientId = $configuration['client_id'];
        $secretKey = $configuration['secret_key'];

        if (! is_string($clientId) || trim($clientId) === '' || ! is_string($secretKey) || trim($secretKey) === '') {
            throw new LogicException('DOKU credentials are not configured.');
        }

        if (! preg_match('~^/[a-zA-Z0-9/_-]+$~D', $path)) {
            throw new InvalidArgumentException('DOKU request target must be an absolute API path without a query string.');
        }

        $timeout = config('services.doku.timeout');
        $connectTimeout = config('services.doku.connect_timeout');

        if (! is_int($timeout) || $timeout < 1 || ! is_int($connectTimeout) || $connectTimeout < 1) {
            throw new LogicException('DOKU timeouts must be positive integers.');
        }

        $requestId = (string) Str::uuid();
        $timestamp = now()->utc()->format('Y-m-d\TH:i:s\Z');

        $request = Http::acceptJson()
            ->withHeaders([
                'Client-Id' => $clientId,
                'Request-Id' => $requestId,
                'Request-Timestamp' => $timestamp,
                'Signature' => $this->signature->generate($clientId, $requestId, $timestamp, $path, $body, $secretKey),
            ])
            ->timeout($timeout)
            ->connectTimeout($connectTimeout)
            ->withoutRedirecting();

        if ($body !== null) {
            $request->withBody($body, 'application/json');
        }

        return $request->send($method, $baseUrl.$path)->throw();
    }
}
