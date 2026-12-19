<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Isian form yang gagal disimpan sementara di sesi (old input). Password di dalamnya,
 * termasuk yang bersarang seperti pics[0][password], dibuang agar tidak tersimpan sebagai teks asli.
 */
class ForgetFlashedPasswords
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        if ($request->hasSession() && is_array($old = $request->session()->get('_old_input'))) {
            $request->session()->put('_old_input', $this->withoutPasswords($old));
        }

        return $response;
    }

    private function withoutPasswords(array $input): array
    {
        $clean = [];
        foreach ($input as $key => $value) {
            if (!str_contains(strtolower((string) $key), 'password')) {
                $clean[$key] = is_array($value) ? $this->withoutPasswords($value) : $value;
            }
        }

        return $clean;
    }
}
