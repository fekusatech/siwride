<?php

namespace App\Services;

class DokuSignature
{
    public function generate(string $clientId, string $requestId, string $timestamp, string $path, ?string $body, #[\SensitiveParameter] string $secretKey): string
    {
        $components = [
            'Client-Id:'.$clientId,
            'Request-Id:'.$requestId,
            'Request-Timestamp:'.$timestamp,
            'Request-Target:'.$path,
        ];

        if ($body !== null) {
            $components[] = 'Digest:'.base64_encode(hash('sha256', $body, true));
        }

        return 'HMACSHA256='.base64_encode(hash_hmac('sha256', implode("\n", $components), $secretKey, true));
    }
}
