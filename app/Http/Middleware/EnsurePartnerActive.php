<?php

namespace App\Http\Middleware;

use App\Models\Partner;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsurePartnerActive
{
    public function handle(Request $request, Closure $next): Response
    {
        abort_unless($request->user('partner')?->application()->where('status', Partner::STATUS_ACTIVE)->exists(), 403, 'Pengajuan agen belum disetujui.');

        return $next($request);
    }
}
