<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Illuminate\Support\Facades\App;
use App\Models\MainSiteData;

class SetLocaleFromSession
{
    /**
     * Handle an incoming request.
     *
     * @param  \Illuminate\Http\Request  $request
     * @param  \Closure  $next
     * @return \Symfony\Component\HttpFoundation\Response
     */
    public function handle(Request $request, Closure $next): Response
    {
        try {
            $host = $request->getHost();
            $isSystemSubdomain = $host && (str_starts_with($host, 'billing.') || str_starts_with($host, 'portal.'));
            $hasSettingsTable = class_exists(MainSiteData::class)
                && \Illuminate\Support\Facades\Schema::hasTable('main_site_data');

            if ($isSystemSubdomain) {
                // System Language for administrative subdomains
                $locale = $hasSettingsTable
                    ? MainSiteData::getValue('site_locale', 'en')
                    : config('app.locale', 'en');
            } elseif (in_array(session()->get('main_site_locale'), ['en', 'bn'], true)) {
                // Honour the user's language choice even before site settings are installed.
                $locale = session()->get('main_site_locale');
            } else {
                // Main Site Language: session override first, then the saved site setting.
                $locale = $hasSettingsTable
                    ? MainSiteData::getValue('main_site_locale', 'en')
                    : config('app.locale', 'en');
            }

            App::setLocale($locale);
        } catch (\Throwable $e) {
            // Avoid issues during early setup/migrations
        }

        return $next($request);
    }
}
