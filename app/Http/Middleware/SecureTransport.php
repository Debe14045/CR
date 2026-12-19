<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Paksa HTTPS (aktif otomatis di production) dan pasang header keamanan dasar. */
class SecureTransport
{
    public function handle(Request $request, Closure $next): Response
    {
        $forceHttps = (bool) config('security.force_https');

        // /up dikecualikan karena health check server biasanya lewat HTTP internal.
        if ($forceHttps && !$request->secure() && !$request->is('up')) {
            return redirect()->secure($request->getRequestUri(), $request->isMethodSafe() ? 301 : 308);
        }

        $response = $next($request);

        $response->headers->set('X-Content-Type-Options', 'nosniff');
        $response->headers->set('X-Frame-Options', 'SAMEORIGIN');
        $response->headers->set('Referrer-Policy', 'strict-origin-when-cross-origin');
        if ($forceHttps) {
            $response->headers->set('Strict-Transport-Security', 'max-age=31536000');
        }

        return $response;
    }
}
