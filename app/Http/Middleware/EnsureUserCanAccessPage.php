<?php

namespace App\Http\Middleware;

use App\Support\NavigationAccess;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureUserCanAccessPage
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        $accessKey = NavigationAccess::keyForRoute($request->route()?->getName(), $request);

        if (!$user || !$accessKey || $user->canAccessPage($accessKey)) {
            return $next($request);
        }

        abort(403, 'Akun ini tidak memiliki akses ke halaman tersebut.');
    }
}
