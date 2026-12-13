<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;

class PreventDuplicateCustomerBooking
{
    public function handle(Request $request, Closure $next): Response
    {
        $key = $request->header('Idempotency-Key');
        if ($key === null) {
            return $next($request);
        }
        abort_unless(preg_match('/^[a-f0-9]{32}$/D', $key), 422, 'Invalid booking request key.');

        $keyHash = hash('sha256', $key);
        $requestHash = hash_hmac('sha256', $request->path()."\n".$request->getContent(), config('app.key'));
        $attempts = DB::table('customer_booking_attempts');
        $claimed = $attempts->insertOrIgnore([
            'key_hash' => $keyHash,
            'request_hash' => $requestHash,
            'created_at' => now(),
        ]);

        $attempt = DB::table('customer_booking_attempts')->where('key_hash', $keyHash);
        if ($claimed === 0) {
            $existing = $attempt->first();
            abort_unless($existing && hash_equals($existing->request_hash, $requestHash), 409, 'This booking request already has different details.');
            abort_unless($existing->response !== null, 409, 'This booking request is still processing. Check your trips before trying again.');

            return response(Crypt::decryptString($existing->response), 201, ['Content-Type' => 'application/json']);
        }

        try {
            $response = $next($request);
        } catch (ValidationException $exception) {
            $attempt->delete();

            throw $exception;
        }

        if ($response->getStatusCode() === 201) {
            $attempt->update(['response' => Crypt::encryptString($response->getContent())]);
        } elseif ($response->getStatusCode() === 422) {
            $attempt->delete();
        }

        return $response;
    }
}
