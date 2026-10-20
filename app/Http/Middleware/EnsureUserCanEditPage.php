<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureUserCanEditPage
{
    public function handle(Request $request, Closure $next, string $pageKey): Response
    {
        abort_unless(
            $request->user()?->canEditPage($pageKey),
            403,
            'Akun ini tidak memiliki izin edit transaksi.'
        );

        return $next($request);
    }
}
