<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class UseAppAuthorizationHeader
{
    public function handle(Request $request, Closure $next): Response
    {
        $appAuthorization = $request->header('X-App-Authorization');
        $authorization = $request->header('Authorization', '');

        if (
            is_string($appAuthorization)
            && str_starts_with($appAuthorization, 'Bearer ')
            && ! str_starts_with($authorization, 'Bearer ')
        ) {
            $request->headers->set('Authorization', $appAuthorization);
        }

        return $next($request);
    }
}