<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\RateLimiter;

/**
 * Pemulihan password lewat tautan email. Token acak, disimpan dalam bentuk hash,
 * sekali pakai, dan kedaluwarsa (config auth.passwords.users.expire).
 */
class PasswordResetController extends Controller
{
    public function request()
    {
        return view('auth.forgot-password');
    }

    public function email(Request $request)
    {
        $data = $request->validate(['email' => 'required|email|max:255']);

        if ($error = $this->throttled('password-email:' . $request->ip(), 5)) {
            return $error;
        }

        $user = User::findByEmail($data['email']);
        if ($user && !$user->isDeactivated()) {
            // Dikirim setelah respons agar lama respons tidak membocorkan email mana yang terdaftar.
            $email = $user->email;
            defer(fn () => rescue(fn () => Password::sendResetLink(['email' => $email])));
        }

        // Pesan selalu sama, terdaftar atau tidak.
        return back()->with('status', 'Jika email tersebut terdaftar, tautan untuk mengatur ulang password akan dikirim. Silakan cek kotak masuk Anda.');
    }

    public function reset(Request $request, string $token)
    {
        return response()
            ->view('auth.reset-password', ['token' => $token, 'email' => $request->query('email')])
            ->header('Cache-Control', 'no-store');
    }

    public function update(Request $request)
    {
        $data = $request->validate([
            'token' => 'required|string',
            'email' => 'required|email|max:255',
            'password' => 'required|string|min:8|max:255|confirmed',
        ], [
            'password.min' => 'Password baru minimal 8 karakter.',
            'password.confirmed' => 'Konfirmasi password tidak sama.',
        ]);

        if ($error = $this->throttled('password-update:' . $request->ip(), 10)) {
            return $error;
        }

        $user = User::findByEmail($data['email']);
        $status = $user && !$user->isDeactivated()
            ? Password::reset(
                ['email' => $user->email, 'password' => $data['password'], 'token' => $data['token']],
                // Sesi lama & "ingat saya" diputus otomatis oleh model User.
                fn (User $account, string $password) => $account->forceFill(['password' => $password])->save()
            )
            : Password::INVALID_TOKEN;

        if ($status !== Password::PASSWORD_RESET) {
            return back()->onlyInput('email')
                ->withErrors(['email' => 'Tautan reset password tidak valid atau sudah kedaluwarsa. Silakan minta tautan baru.']);
        }

        return redirect()->route('login')->with('status', 'Password berhasil diatur ulang. Silakan login dengan password baru.');
    }

    private function throttled(string $key, int $maxPerMinute)
    {
        if (RateLimiter::tooManyAttempts($key, $maxPerMinute)) {
            return back()->onlyInput('email')->withErrors([
                'email' => 'Terlalu banyak percobaan. Coba lagi dalam ' . RateLimiter::availableIn($key) . ' detik.',
            ]);
        }
        RateLimiter::hit($key, 60);

        return null;
    }
}
