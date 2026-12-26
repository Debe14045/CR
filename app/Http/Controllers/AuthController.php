<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use App\Models\ChangeRequest;

class AuthController extends Controller
{
    // Tampilkan form login
    public function showLoginForm()
    {
        return view('auth.login');
    }

    // Proses login
    public function login(Request $request)
    {
        if ($request->has('email')) {
            $request->merge(['email' => strtolower(trim((string) $request->input('email')))]);
        }
        $credentials = $request->validate([
            'email' => 'required|email',
            'password' => 'required',
        ]);

        if (Auth::attempt($credentials, $request->remember)) {
            $user = Auth::user();
            if ($user->pegawai && !$user->pegawai->is_active) {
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

        return back()->withErrors([
            'email' => 'Email atau password yang Anda masukkan salah.',
        ])->onlyInput('email');
    }

    // Proses switch role khusus PMH (Project Manager Head) menjadi PM
    public function switchRole(Request $request)
    {
        $user = auth()->user();

        if ($user && $user->canSwitchToPm()) {
            $currentActiveRole = session('active_role', $user->role ?? 'pmh');
            
            // Toggle active role antara 'pmh' dan 'pm'
            $newRole = $currentActiveRole === 'pmh' ? 'pm' : 'pmh';
            session(['active_role' => $newRole]);

            $roleLabel = $newRole === 'pm' ? 'Project Manager (PM)' : 'PM Head';
            return redirect()->route('dashboard')->with('success', 'Berhasil beralih mode ke: ' . $roleLabel);
        }

        return redirect()->back()->with('error', 'Anda tidak memiliki hak akses untuk beralih role.');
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

        $recentCRs = collect();
        if ($user->isClient()) {
            if ($clientRecord) {
                $recentCRs = ChangeRequest::where('client_id', $clientRecord->id)
                    ->orderBy('created_at', 'desc')
                    ->take(5)
                    ->get();
            } else {
                $recentCRs = ChangeRequest::where('user_id', $user->id)
                    ->orderBy('created_at', 'desc')
                    ->take(5)
                    ->get();
            }
        } elseif ($user->isPm()) {
            $recentCRs = ChangeRequest::forPm($user)
                ->orderBy('created_at', 'desc')
                ->take(5)
                ->get();
        } elseif ($user->isPmh()) {
            $recentCRs = ChangeRequest::where('status', '!=', 'draft')
                ->visibleForRole('pmh')
                ->orderBy('created_at', 'desc')
                ->take(5)
                ->get();
        } elseif ($user->isPresales()) {
            $recentCRs = ChangeRequest::where('status', '!=', 'draft')
                ->visibleForRole('presales')
                ->orderBy('created_at', 'desc')
                ->take(5)
                ->get();
        } else {
            $recentCRs = ChangeRequest::orderBy('created_at', 'desc')->take(5)->get();
        }

        return view('client.profile', compact('user', 'clientRecord', 'recentCRs'));
    }

    public function updatePassword(Request $request)
    {
        $user = auth()->user();
        $oldPasswordField = $request->has('current_password') ? 'current_password' : 'old_password';

        $rules = [
            $oldPasswordField => 'required|string',
            'password' => $request->has('password_confirmation')
                ? 'required|string|min:6|confirmed'
                : 'required|string|min:6',
        ];

        $validated = $request->validate($rules, [
            'old_password.required' => 'Password lama wajib diisi.',
            'current_password.required' => 'Password lama wajib diisi.',
            'password.required' => 'Password baru wajib diisi.',
            'password.min' => 'Password baru minimal 6 karakter.',
            'password.confirmed' => 'Konfirmasi password baru tidak cocok.',
        ]);

        if (!Hash::check($validated[$oldPasswordField], $user->password)) {
            return back()->withErrors([
                $oldPasswordField => 'Password lama yang Anda masukkan tidak sesuai.',
            ])->with('error', 'Password lama yang Anda masukkan tidak sesuai.');
        }

        $user->update([
            'password' => Hash::make($validated['password']),
        ]);

        return back()->with('success', 'Password akun Anda berhasil diperbarui.');
    }
}