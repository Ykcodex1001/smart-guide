<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Picks ar, fr or en from Accept-Language (Arabic by default). */
class SetLocale
{
    public const SUPPORTED = ['ar', 'fr', 'en'];

    public function handle(Request $request, Closure $next): Response
    {
        app()->setLocale($request->getPreferredLanguage(self::SUPPORTED) ?? 'ar');

        return $next($request);
    }
}
