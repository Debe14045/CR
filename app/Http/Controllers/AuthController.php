<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use App\Models\Client;
use App\Models\ChangeRequest;
use App\Models\User;

class AuthController extends Controller
{
    private const MAX_ATTEMPTS_PER_ACCOUNT = 5;
    private const MAX_ATTEMPTS_PER_IP = 30;

    // Tampilkan form login
    public function showLoginForm()
    {
        return view('auth.login');
    }

    // Proses login
    public function login(Request $request)
    {
        $credentials = $request->validate([
            'email' => 'required|string|email|max:255',
            'password' => 'required|string|max:255',
        ]);

        // Email dicocokkan tanpa membedakan huruf besar/kecil & spasi, agar email baru
        // yang dimasukkan admin langsung bisa dipakai login (termasuk data lama ber-huruf kapital).
        $account = User::findByEmail($credentials['email']);
        $credentials['email'] = $account?->email ?? User::normalizeEmail($credentials['email']);

        // Anti brute-force: batasi percobaan gagal per menit, per akun + IP dan per IP.
        $accountKey = 'login:' . sha1($credentials['email'] . '|' . $request->ip());
        $ipKey = 'login-ip:' . $request->ip();
        foreach ([$accountKey => self::MAX_ATTEMPTS_PER_ACCOUNT, $ipKey => self::MAX_ATTEMPTS_PER_IP] as $key => $max) {
            if (RateLimiter::tooManyAttempts($key, $max)) {
                return back()->withErrors([
                    'email' => 'Terlalu banyak percobaan login. Coba lagi dalam ' . RateLimiter::availableIn($key) . ' detik.',
                ])->onlyInput('email');
            }
        }

        if (Auth::attempt($credentials, $request->boolean('remember'))) {
            RateLimiter::clear($accountKey);
            $user = Auth::user();
            if ($user->isDeactivated()) {
                Auth::logout();
                $request->session()->invalidate();
                $request->session()->regenerateToken();

                return back()->withErrors([
                    'email' => 'Akun pegawai Anda sedang dinonaktifkan.',
                ])->onlyInput('email');
            }

            $request->session()->regenerate();
            $request->session()->forget('active_role');

            // Arahkan ke dashboard sesuai role
            return redirect()->intended(route('dashboard'))
                             ->with('success', 'Selamat datang kembali, ' . $user->name . '!');
        }

        RateLimiter::hit($accountKey, 60);
        RateLimiter::hit($ipKey, 60);

        return back()->withErrors([
            'email' => 'Email atau password yang Anda masukkan salah.',
        ])->onlyInput('email');
    }

    // Proses switch role khusus PMH (Project Manager Head) menjadi PM
    public function switchRole(Request $request)
    {
        $user = $request->user();
        abort_unless($user->canSwitchToPm(), 403, 'Anda tidak memiliki hak akses untuk beralih role.');

        $newRole = $user->isPm() ? User::ROLE_PMH : User::ROLE_PM;
        $request->session()->put('active_role', $newRole);

        $roleLabel = $newRole === User::ROLE_PM ? 'Project Manager (PM)' : 'PM Head';

        return redirect()->route('dashboard')->with('success', 'Berhasil beralih mode ke: ' . $roleLabel);
    }

    // Proses logout
    public function logout(Request $request)
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    }

    public function profile()
    {
        $user = auth()->user();
        $clientRecord = optional($user->clientPic)->client;

        $recentCRs = [];
        if ($user->isClient()) {
            $recentCRs = ChangeRequest::visibleTo($user)
                ->orderBy('created_at', 'desc')
                ->take(5)
                ->get();
        } elseif ($user->isPm()) {
            $recentCRs = ChangeRequest::visibleTo($user)->where(function ($q) use ($user) {
                $q->where('pm_id', $user->id)
                  ->orWhereHas('pms', function ($pq) use ($user) {
                      $pq->where('users.id', $user->id);
                  })
                  ->orWhereHas('project', function ($projQ) use ($user) {
                      $projQ->where('pm_id', $user->id)
                            ->orWhereHas('pms', function ($ppq) use ($user) {
                                $ppq->where('users.id', $user->id);
                            });
                  })
                  ->orWhere('user_id', $user->id);
            })
                ->orderBy('created_at', 'desc')
                ->take(5)
                ->get();
        } else {
            $recentCRs = ChangeRequest::visibleTo($user)->orderBy('created_at', 'desc')->take(5)->get();
        }

        return view('client.profile', compact('user', 'clientRecord', 'recentCRs'));
    }

    // Ubah password dari halaman profil (form: old_password & password)
    public function updatePassword(Request $request)
    {
        $request->validate([
            'old_password' => ['required', 'string', 'current_password'],
            'password' => ['required', 'string', 'min:8', 'max:255', 'different:old_password'],
        ], [
            'old_password.required' => 'Password lama wajib diisi.',
            'old_password.current_password' => 'Password lama yang Anda masukkan salah.',
            'password.required' => 'Password baru wajib diisi.',
            'password.min' => 'Password baru minimal 8 karakter.',
            'password.different' => 'Password baru harus berbeda dengan password lama.',
        ]);

        $user = $request->user();
        $user->forceFill([
            'password' => Hash::make($request->input('password')),
        ])->save();

        return redirect()->route('profile')->with('success', 'Password berhasil diperbarui.');
    }
}