<?php

namespace App\Http\Middleware;

use App\Models\ApiLog;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;

class LogApiRequest
{
    public function handle(Request $request, Closure $next): Response
    {
        $startTime = microtime(true);

        $response = $next($request);

        try {
            $user = $request->user();
            $isCustomerRequest = $request->is('api/v1/customer/*');

            ApiLog::create([
                'method' => $request->method(),
                'path' => $request->path(),
                'request_headers' => json_encode(Arr::except($request->headers->all(), ['authorization', 'cookie', 'idempotency-key', 'x-chat-visitor'])),
                'request_body' => $isCustomerRequest ? '{}' : json_encode($request->except(['password', 'password_confirmation', 'token', 'current_password', 'new_password'])),
                'response_body' => $isCustomerRequest ? '{}' : $response->getContent(),
                'status_code' => $response->getStatusCode(),
                'user_id' => $user?->id,
                'user_email' => $user?->email,
                'user_role' => $user?->role,
                'ip_address' => $request->ip(),
                'user_agent' => $request->userAgent(),
                'duration_ms' => round((microtime(true) - $startTime) * 1000, 2),
            ]);
        } catch (\Throwable $e) {
            Log::warning('Failed to log API request: '.$e->getMessage());
        }

        return $response;
    }
}
