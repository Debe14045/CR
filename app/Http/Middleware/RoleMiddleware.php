<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class RoleMiddleware
{
    public function handle(Request $request, Closure $next, string ...$roles): Response
    {
        $user = $request->user();

        if (! $user) {
            abort(403, 'Akses ditolak.');
        }

        if ($user->pegawai && ! $user->pegawai->is_active) {
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect()->route('login')->withErrors([
                'email' => 'Akun pegawai Anda sedang dinonaktifkan.',
            ]);
        }

        $allowed = false;
        foreach ($roles as $role) {
            if ($user->isRole($role)) {
                $allowed = true;
                break;
            }
        }

        if (! $allowed) {
            abort(403, 'Akses ditolak untuk role Anda.');
        }

        return $next($request);
    }
}
