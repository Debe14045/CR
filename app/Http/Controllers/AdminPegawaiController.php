<?php

namespace App\Http\Controllers;

use App\Models\Pegawai;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\DB;

class AdminPegawaiController extends Controller
{
    public function index(Request $request)
    {
        $query = Pegawai::with('user');

        if ($search = $this->searchTerm($request)) {
            $query->where(function ($q) use ($search) {
                $q->whereLike('nip', "%{$search}%")
                  ->orWhereLike('name', "%{$search}%")
                  ->orWhereLike('divisi', "%{$search}%")
                  ->orWhereLike('departemen', "%{$search}%")
                  ->orWhereLike('position', "%{$search}%")
                  ->orWhereLike('email', "%{$search}%")
                  ->orWhereLike('role', "%{$search}%");
            });
        }

        if ($request->filled('role')) {
            $query->where('role', $request->role);
        }

        $pegawais = $query->latest()->latest('id')->paginate($this->perPage($request))->withQueryString();

        return view('admin.pegawai.index', compact('pegawais'));
    }

    public function create()
    {
        return view('admin.pegawai.create');
    }

    private function pegawaiValidationRules(bool $hasRole, ?int $pegawaiId = null, ?int $userId = null): array
    {
        $rules = [
            'nip' => 'required|string|max:50|unique:pegawais,nip' . ($pegawaiId ? ',' . $pegawaiId : ''),
            'name' => 'required|string|max:50',
            'divisi' => ['nullable', 'string', 'max:100', 'required_without_all:departemen,position'],
            'departemen' => ['nullable', 'string', 'max:100', 'required_without_all:divisi,position'],
            'position' => ['nullable', 'string', 'max:255', 'required_without_all:divisi,departemen'],
            'phone' => 'required|string|max:25',
            'address' => 'nullable|string|max:255',
            'role' => 'nullable|in:pm,pmh,presales,admin',
            'can_act_as_pm' => 'nullable|boolean',
            'password' => 'nullable|string|min:8|max:255',
        ];

        $rules['email'] = ['bail', 'required', 'string', 'email:filter', 'max:255'];
        if ($hasRole) {
            // Unik tanpa membedakan huruf besar/kecil, agar satu email = satu akun login.
            $rules['email'][] = function (string $attribute, mixed $value, \Closure $fail) use ($userId) {
                if (User::emailTaken($value, $userId)) {
                    $fail('Email ini sudah terdaftar di sistem. Gunakan email lain.');
                }
            };
        }

        return $rules;
    }

    /** Email disimpan dengan huruf kecil dan NIP dengan huruf besar, jadi keunikannya diperiksa dalam bentuk itu. */
    private function normalizeInput(Request $request): void
    {
        if (is_string($request->input('email'))) {
            $request->merge(['email' => User::normalizeEmail($request->input('email'))]);
        }
        if (is_string($request->input('nip'))) {
            $request->merge(['nip' => strtoupper(trim($request->input('nip')))]);
        }
    }

    /** PM yang kehilangan akun atau perannya membuat CR proyeknya tidak bisa diproses siapa pun. */
    private function managesProjects(Pegawai $pegawai): bool
    {
        return $pegawai->user !== null
            && ($pegawai->user->managedProjects()->exists() || $pegawai->user->projectsAsPm()->exists());
    }

    /** Admin yang mengunci akunnya sendiri bisa membuat aplikasi tidak punya admin sama sekali. */
    private function isOwnAccount(Pegawai $pegawai): bool
    {
        return $pegawai->user_id !== null && (int) $pegawai->user_id === (int) auth()->id();
    }

    private function pegawaiValidationMessages(): array
    {
        return [
            'name.required' => 'Nama lengkap pegawai wajib diisi.',
            'name.max' => 'Nama lengkap pegawai maksimal 50 karakter.',
            'address.max' => 'Alamat domisili maksimal 255 karakter.',
            'divisi.required_without_all' => 'Minimal salah satu dari Divisi, Departemen, atau Jabatan harus dipilih.',
            'departemen.required_without_all' => 'Minimal salah satu dari Divisi, Departemen, atau Jabatan harus dipilih.',
            'position.required_without_all' => 'Minimal salah satu dari Divisi, Departemen, atau Jabatan harus dipilih.',
            'email.required' => 'Email pegawai wajib diisi.',
            'email.email' => 'Format email tidak valid (wajib menyertakan @ dan domain resmi, contoh: nama.pegawai@itpi.co.id).',
            'email.unique' => 'Email ini sudah terdaftar di sistem. Gunakan email lain.',
            'phone.required' => 'Nomor WhatsApp / HP wajib diisi.',
            'password.min' => 'Password minimal 8 karakter.',
            'phone.max' => 'Nomor WhatsApp / HP maksimal 25 karakter.',
        ];
    }

    public function store(Request $request)
    {
        $selectedRole = $request->filled('role') ? $request->role : null;
        $hasAccount = !is_null($selectedRole);
        $this->normalizeInput($request);

        $request->validate(
            $this->pegawaiValidationRules($hasAccount),
            $this->pegawaiValidationMessages()
        );

        $generatedPassword = null;
        DB::beginTransaction();
        try {
            $userId = null;
            $pegawaiEmail = $request->filled('email') ? trim($request->email) : null;
            $role = 'non_login';

            if ($hasAccount) {
                $rawPassword = $request->filled('password') ? $request->password : ($generatedPassword = User::generatePassword());

                $user = User::create([
                    'name' => $request->name,
                    'email' => $pegawaiEmail,
                    'password' => Hash::make($rawPassword),
                    'role' => $selectedRole,
                    'phone' => $request->phone,
                    'can_act_as_pm' => $selectedRole === 'pmh' ? $request->boolean('can_act_as_pm') : false,
                ]);

                $userId = $user->id;
                $role = $selectedRole;
            }

            $pegawai = Pegawai::create([
                'user_id' => $userId,
                'nip' => strtoupper(trim($request->nip)),
                'name' => $request->name,
                'email' => $pegawaiEmail,
                'phone' => $request->phone,
                'divisi' => $request->filled('divisi') ? $request->divisi : null,
                'departemen' => $request->filled('departemen') ? $request->departemen : null,
                'position' => $request->filled('position') ? $request->position : null,
                'role' => $role,
                'address' => $request->address,
                'is_active' => true,
            ]);

            DB::commit();

            $msg = $hasAccount
                ? 'Data pegawai ' . $pegawai->name . ' berhasil ditambahkan beserta akun loginnya.'
                : 'Data pegawai ' . $pegawai->name . ' berhasil ditambahkan tanpa akun login web.';
            $msg .= $this->generatedPasswordNotice($pegawaiEmail, $generatedPassword);

            return redirect()->route('admin.pegawai.index')->with('success', $msg);
        } catch (\Throwable $e) {
            DB::rollBack();
            report($e);
            return back()->withInput()->with('error', 'Gagal menambahkan pegawai. Silakan coba lagi atau hubungi pengelola sistem.');
        }
    }

    private function generatedPasswordNotice(?string $email, ?string $password): string
    {
        return $password
            ? ' Password awal untuk ' . $email . ': ' . $password . ' (catat sekarang, hanya ditampilkan sekali).'
            : '';
    }

    public function edit(Pegawai $pegawai)
    {
        $pegawai->load('user');
        return view('admin.pegawai.edit', compact('pegawai'));
    }

    public function update(Request $request, Pegawai $pegawai)
    {
        $selectedRole = $request->filled('role') ? $request->role : null;
        $hasAccount = !is_null($selectedRole);
        $userId = $pegawai->user_id;
        $this->normalizeInput($request);

        $request->validate(
            $this->pegawaiValidationRules($hasAccount, $pegawai->id, $userId),
            $this->pegawaiValidationMessages()
        );

        if ($hasAccount && $selectedRole !== User::ROLE_ADMIN && $this->isOwnAccount($pegawai)) {
            return back()->withInput()->with('error', 'Anda tidak dapat mengubah peran akun sendiri. Minta admin lain melakukannya.');
        }

        $canStillManage = $selectedRole === User::ROLE_PM || ($selectedRole === User::ROLE_PMH && $request->boolean('can_act_as_pm'));
        if ($hasAccount && !$canStillManage && $this->managesProjects($pegawai)) {
            return back()->withInput()->with('error', 'Peran tidak dapat diubah karena pegawai ini masih menjadi PM penanggung jawab proyek. Ganti PM proyeknya lebih dulu.');
        }

        if (!$hasAccount && $pegawai->user) {
            $u = $pegawai->user;
            if (
                auth()->id() === $u->id
                || $u->changeRequests()->exists()
                || $u->managedProjects()->exists()
                || $u->projectsAsPm()->exists()
                || $u->changeRequestsAsPm()->exists()
            ) {
                return back()->withInput()->with(
                    'error',
                    'Akun login pegawai ini tidak dapat dihapus karena masih sedang login atau terhubung ke data proyek / Change Request.'
                );
            }
        }

        $generatedPassword = null;
        DB::beginTransaction();
        try {
            $newUserId = $userId;
            $pegawaiEmail = $request->filled('email') ? trim($request->email) : null;
            $role = 'non_login';

            if ($hasAccount) {
                $userData = [
                    'name' => $request->name,
                    'email' => $pegawaiEmail,
                    'role' => $selectedRole,
                    'phone' => $request->phone,
                    'can_act_as_pm' => $selectedRole === 'pmh' ? $request->boolean('can_act_as_pm') : false,
                ];

                if ($pegawai->user) {
                    if ($request->filled('password')) {
                        $userData['password'] = Hash::make($request->password);
                    }
                    $pegawai->user->update($userData);
                } else {
                    $rawPassword = $request->filled('password') ? $request->password : ($generatedPassword = User::generatePassword());
                    $userData['password'] = Hash::make($rawPassword);
                    $createdUser = User::create($userData);
                    $newUserId = $createdUser->id;
                }

                $role = $selectedRole;
            } elseif ($pegawai->user) {
                $pegawai->user->delete();
                $newUserId = null;
            }

            $pegawai->update([
                'user_id' => $newUserId,
                'nip' => strtoupper(trim($request->nip)),
                'name' => $request->name,
                'email' => $pegawaiEmail,
                'phone' => $request->phone,
                'divisi' => $request->filled('divisi') ? $request->divisi : null,
                'departemen' => $request->filled('departemen') ? $request->departemen : null,
                'position' => $request->filled('position') ? $request->position : null,
                'role' => $role,
                'address' => $request->address,
                'is_active' => $hasAccount ? $pegawai->is_active : true,
            ]);

            DB::commit();

            return redirect()->route('admin.pegawai.index')
                             ->with('success', 'Data pegawai ' . $pegawai->name . ' berhasil diperbarui.' . $this->generatedPasswordNotice($pegawaiEmail, $generatedPassword));
        } catch (\Throwable $e) {
            DB::rollBack();
            report($e);
            return back()->withInput()->with('error', 'Gagal memperbarui pegawai. Silakan coba lagi atau hubungi pengelola sistem.');
        }
    }

    public function destroy(Pegawai $pegawai)
    {
        if ($this->isOwnAccount($pegawai)) {
            return back()->with('error', 'Anda tidak dapat menghapus akun sendiri.');
        }

        if ($this->managesProjects($pegawai)) {
            return back()->with('error', 'Pegawai tidak dapat dihapus karena masih menjadi PM penanggung jawab proyek. Ganti PM proyeknya lebih dulu, atau nonaktifkan akunnya.');
        }

        if ($pegawai->user?->changeRequests()->exists()) {
            return back()->with('error', 'Pegawai tidak dapat dihapus karena akunnya tercatat sebagai pembuat Change Request. Nonaktifkan akunnya sebagai gantinya.');
        }

        DB::beginTransaction();
        try {
            $hadAccount = !is_null($pegawai->user);
            if ($hadAccount) {
                $pegawai->user->delete();
            }
            $pegawai->delete();

            DB::commit();
            $message = $hadAccount
                ? 'Data pegawai beserta akun login berhasil dihapus.'
                : 'Data pegawai berhasil dihapus.';

            return redirect()->route('admin.pegawai.index')->with('success', $message);
        } catch (\Throwable $e) {
            DB::rollBack();
            report($e);
            return back()->with('error', 'Gagal menghapus pegawai. Silakan coba lagi atau hubungi pengelola sistem.');
        }
    }

    public function toggleStatus(Pegawai $pegawai)
    {
        if (!$pegawai->hasWebAccount()) {
            return redirect()->back()->with('error', 'Pegawai tanpa akun login web tidak memiliki status akun aktif/nonaktif.');
        }

        if ($this->isOwnAccount($pegawai)) {
            return redirect()->back()->with('error', 'Anda tidak dapat menonaktifkan akun sendiri.');
        }

        $pegawai->update(['is_active' => !$pegawai->is_active]);
        $statusText = $pegawai->is_active ? 'diaktifkan' : 'dinonaktifkan';

        return redirect()->back()->with('success', 'Status pegawai ' . $pegawai->name . ' berhasil ' . $statusText . '.');
    }
}

