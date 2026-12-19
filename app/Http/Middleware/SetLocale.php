<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Bahasa tanggal dan pesan validasi mengikuti pilihan pengalih bahasa (cookie `itpi_lang`). */
class SetLocale
{
    public const COOKIE = 'itpi_lang';

    public function handle(Request $request, Closure $next): Response
    {
        app()->setLocale($request->cookie(self::COOKIE) === 'en' ? 'en' : 'id');

        return $next($request);
    }
}
