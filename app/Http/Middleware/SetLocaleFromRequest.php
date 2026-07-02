<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\App;
use Symfony\Component\HttpFoundation\Response;

class SetLocaleFromRequest
{
    public function handle(Request $request, Closure $next): Response
    {
        $locale = strtolower(substr((string) $request->header('Accept-Language', 'en'), 0, 2));

        App::setLocale(in_array($locale, ['ar', 'en'], true) ? $locale : 'en');

        return $next($request);
    }
}
