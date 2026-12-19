<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Menjaga filter dan form dari masukan yang tidak mungkin dikirim halaman aplikasi.
 * Tanpa ini, PostgreSQL dan Blade menjawabnya dengan error 500.
 */
class RejectMalformedInput
{
    public function handle(Request $request, Closure $next): Response
    {
        $input = $request->input();
        array_walk_recursive($input, function ($value) {
            abort_if(is_string($value) && !mb_check_encoding($value, 'UTF-8'), 400);
        });

        // Semua filter di URL bernilai tunggal, jadi ?status[]=x dianggap tidak diisi.
        if ($request->isMethodSafe()) {
            foreach ($request->query->all() as $key => $value) {
                if (is_array($value)) {
                    $request->query->remove($key);
                }
            }
        }

        return $next($request);
    }
}
