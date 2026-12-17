<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Hindi by default; per-user preference; session override for guests. */
class SetLocale
{
    public function handle(Request $request, Closure $next): Response
    {
        $locale = $request->user()?->locale ?? $request->session()->get('locale', config('app.locale', 'hi'));
        app()->setLocale(in_array($locale, ['hi', 'en'], true) ? $locale : 'hi');

        return $next($request);
    }
}
