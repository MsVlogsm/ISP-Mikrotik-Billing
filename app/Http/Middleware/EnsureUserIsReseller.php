<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class EnsureUserIsReseller
{
    /**
     * Handle an incoming request.
     *
     * @param  \Closure(\Illuminate\Http\Request): (\Symfony\Component\HttpFoundation\Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        if (!Auth::check()) {
            return redirect()->route('login');
        }

        $user = Auth::user();
        
        // Check if user has the reseller relation and status is active
        abort_unless(
            $user->reseller && $user->reseller->isActive(),
            403,
            'Your reseller account is suspended or not initialized.'
        );

        abort_if($user->reseller->isMacPanel(), 403, 'Use the MAC Reseller panel for this account.');

        return $next($request);
    }
}
