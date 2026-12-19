<?php

namespace App\Http\Controllers;

use App\Models\Client;
use App\Models\ClientPic;
use App\Models\Invoice;
use App\Models\Project;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\DB;

class ClientController extends Controller
{
    public function index(Request $request)
    {
        $query = Client::with(['pics.user', 'projects'])->withCount('changeRequests');

        if ($search = $this->searchTerm($request)) {
            $query->where(function ($q) use ($search) {
                $q->whereLike('company', "%{$search}%")
                  ->orWhereLike('nickname', "%{$search}%")
                  ->orWhereLike('address', "%{$search}%")
                  ->orWhereHas('pics', function ($picQuery) use ($search) {
                      $picQuery->whereLike('name', "%{$search}%")
                               ->orWhereLike('email', "%{$search}%");
                  });
            });
        }

        $clients = $query->latest()->latest('id')->paginate($this->perPage($request))->withQueryString();

        return view('admin.clients.index', compact('clients'));
    }

    public function create()
    {
        return view('admin.clients.create');
    }

    public function store(Request $request)
    {
        // Normalisasi email PIC (huruf kecil, tanpa spasi) agar langsung bisa dipakai login.
        if (is_array($request->input('pics'))) {
            $request->merge(['pics' => collect($request->input('pics'))->map(function ($pic) {
                if (is_array($pic) && isset($pic['email']) && is_string($pic['email'])) {
                    $pic['email'] = User::normalizeEmail($pic['email']);
                }
                return $pic;
            })->all()]);
        }

        if (is_string($request->input('kode_proyek'))) {
            $request->merge(['kode_proyek' => strtoupper(trim($request->input('kode_proyek')))]);
        }

        $request->validate([
            'company' => 'required|string|max:50',
            'nickname' => 'nullable|string|max:10',
            'address' => 'nullable|string|max:255',

            // Validasi data PIC (Minimal 1 PIC, bisa sampai 3 PIC)
            'pics' => 'required|array|min:1',
            'pics.*.name' => 'required|string|max:50',
            'pics.*.email' => ['bail', 'required', 'string', 'email:filter', 'distinct', function (string $attribute, mixed $value, \Closure $fail) {
                if (User::emailTaken($value)) {
                    $fail('Email ini sudah terdaftar di sistem. Gunakan email lain.');
                }
            }],
            'pics.*.role_type' => 'required|in:marketing,procurement,it',
            'pics.*.phone' => 'required|string|max:25',
            'pics.*.password' => 'nullable|string|min:8|max:255',

            // Data Proyek Awal (Opsional)
            'kode_proyek' => 'nullable|string|max:50|unique:projects,kode_proyek',
            'nama_proyek' => 'nullable|string|max:150',
            'deskripsi_proyek' => 'nullable|string|max:250',
        ], [
            'company.required' => 'Nama perusahaan wajib diisi.',
            'company.max' => 'Nama perusahaan maksimal 50 karakter.',
            'nickname.max' => 'Nama singkatan maksimal 10 karakter.',
            'address.max' => 'Alamat kantor operasional maksimal 255 karakter.',
            'pics.*.name.required' => 'Nama PIC wajib diisi.',
            'pics.*.name.max' => 'Nama PIC maksimal 50 karakter.',
            'pics.*.email.required' => 'Email PIC wajib diisi.',
            'pics.*.email.email' => 'Format email PIC tidak valid (wajib menyertakan @ dan domain resmi, contoh: pic@perusahaan.com).',
            'pics.*.email.unique' => 'Email ini sudah terdaftar di sistem. Gunakan email lain.',
            'pics.*.email.distinct' => 'Email PIC tidak boleh sama dengan PIC lain.',
            'pics.*.phone.required' => 'Nomor WhatsApp / HP wajib diisi.',
            'pics.*.password.min' => 'Password PIC minimal 8 karakter.',
            'pics.*.phone.max' => 'Nomor WhatsApp / HP maksimal 25 karakter.',
            'nama_proyek.max' => 'Nama proyek maksimal 150 karakter.',
            'deskripsi_proyek.max' => 'Deskripsi lingkup proyek maksimal 250 karakter.',
        ]);

        $generatedPasswords = [];
        DB::beginTransaction();
        try {
            // 1. Buat data perusahaan klien
            $client = Client::create([
                'company' => $request->company,
                'nickname' => $request->nickname,
                'address' => $request->address,
            ]);

            // 2. Buat akun login & data untuk masing-masing PIC
            foreach ($request->pics as $picData) {
                if (empty($picData['name']) || empty($picData['email'])) {
                    continue;
                }

                $rawPassword = $picData['password'] ?? null;
                if (empty($rawPassword)) {
                    $rawPassword = User::DEFAULT_PIC_PASSWORD;
                    $generatedPasswords[] = $picData['email'] . ': ' . $rawPassword;
                }

                $user = User::create([
                    'name' => $picData['name'],
                    'email' => $picData['email'],
                    'password' => Hash::make($rawPassword),
                    'role' => 'client',
                    'phone' => $picData['phone'] ?? null,
                ]);

                ClientPic::create([
                    'client_id' => $client->id,
                    'user_id' => $user->id,
                    'role_type' => $picData['role_type'],
                    'name' => $picData['name'],
                    'email' => $picData['email'],
                    'phone' => $picData['phone'] ?? null,
                ]);
            }

            // 3. Jika proyek awal diisi, buatkan langsung agar klien bisa mengajukan CR
            if ($request->filled('nama_proyek')) {
                $kodeProyek = strtoupper(trim($request->input('kode_proyek', '')));
                if (empty($kodeProyek)) {
                    $tag = strtoupper(substr(preg_replace('/[^A-Za-z0-9]/', '', $request->nickname ?: $request->company ?: 'PROJ'), 0, 4));
                    if (!$tag) $tag = 'PROJ';
                    $kodeProyek = 'PRJ-' . $tag . '-' . rand(100, 999);
                }

                while (Project::where('kode_proyek', $kodeProyek)->exists()) {
                    $tag = strtoupper(substr(preg_replace('/[^A-Za-z0-9]/', '', $request->nickname ?: $request->company ?: 'PROJ'), 0, 4));
                    if (!$tag) $tag = 'PROJ';
                    $kodeProyek = 'PRJ-' . $tag . '-' . rand(100, 999);
                }

                Project::create([
                    'client_id' => $client->id,
                    'kode_proyek' => $kodeProyek,
                    'nama_proyek' => $request->nama_proyek,
                    'deskripsi' => $request->deskripsi_proyek,
                ]);
            }

            DB::commit();

            return redirect()->route('admin.clients.index')
                             ->with('success', 'Klien ' . $client->company . ' berhasil didaftarkan beserta akun PIC dan proyek awal.'
                                 . ($generatedPasswords
                                     ? ' Password awal PIC (default, sebaiknya segera diganti): ' . implode('; ', $generatedPasswords)
                                     : ''));
        } catch (\Throwable $e) {
            DB::rollBack();
            report($e);
            return back()->withInput()->with('error', 'Gagal mendaftarkan klien. Silakan coba lagi atau hubungi pengelola sistem.');
        }
    }

    public function show(Client $client)
    {
        $client->load([
            'pics.user',
            'projects' => fn ($q) => $q->withCount('changeRequests'),
            'changeRequests' => fn ($q) => $q->with('project')->latest(),
        ]);

        return view('admin.clients.show', compact('client'));
    }

    public function edit(Client $client)
    {
        $client->load('pics.user');
        return view('admin.clients.edit', compact('client'));
    }

    public function update(Request $request, Client $client)
    {
        $request->validate([
            'company' => 'required|string|max:50',
            'nickname' => 'nullable|string|max:10',
            'address' => 'nullable|string|max:255',
            'pics' => 'nullable|array',
            'pics.*.id' => 'nullable|integer',
            'pics.*.name' => 'required|string|max:50',
            'pics.*.phone' => 'required|string|max:25',
            'pics.*.password' => 'nullable|string|min:8|max:255',
        ], [
            'company.required' => 'Nama perusahaan wajib diisi.',
            'company.max' => 'Nama perusahaan maksimal 50 karakter.',
            'nickname.max' => 'Nama singkatan maksimal 10 karakter.',
            'address.max' => 'Alamat kantor operasional maksimal 255 karakter.',
            'pics.*.name.required' => 'Nama PIC wajib diisi.',
            'pics.*.name.max' => 'Nama PIC maksimal 50 karakter.',
            'pics.*.phone.required' => 'Nomor WhatsApp / HP wajib diisi.',
            'pics.*.password.min' => 'Password PIC minimal 8 karakter.',
            'pics.*.phone.max' => 'Nomor WhatsApp / HP maksimal 25 karakter.',
        ]);

        DB::beginTransaction();
        try {
            $client->update([
                'company' => $request->company,
                'nickname' => $request->nickname,
                'address' => $request->address,
            ]);

            // Update data PIC jika ada
            if ($request->has('pics')) {
                foreach ($request->pics as $picData) {
                    if (isset($picData['id'])) {
                        $pic = ClientPic::find($picData['id']);
                        if ($pic && $pic->client_id == $client->id) {
                            $pic->update([
                                'name' => $picData['name'],
                                'phone' => $picData['phone'] ?? null,
                            ]);

                            if ($pic->user) {
                                $updateUser = ['name' => $picData['name'], 'phone' => $picData['phone'] ?? null];
                                if (!empty($picData['password'])) {
                                    $updateUser['password'] = Hash::make($picData['password']);
                                }
                                $pic->user->update($updateUser);
                            }
                        }
                    }
                }
            }

            DB::commit();
            return redirect()->route('admin.clients.show', $client)
                             ->with('success', 'Data klien dan akun PIC berhasil diperbarui.');
        } catch (\Throwable $e) {
            DB::rollBack();
            report($e);
            return back()->withInput()->with('error', 'Gagal memperbarui klien. Silakan coba lagi atau hubungi pengelola sistem.');
        }
    }

    public function destroy(Client $client)
    {
        // Termasuk CR yang dibuat akun PIC, karena akun itu ikut dihapus.
        $hasInvoices = Invoice::whereHas('changeRequest', fn ($q) => $q
            ->where('client_id', $client->id)
            ->orWhereIn('user_id', $client->pics()->whereNotNull('user_id')->select('user_id')))->exists();

        if ($hasInvoices) {
            return back()->with('error', 'Klien ' . $client->company . ' tidak dapat dihapus karena Change Request-nya sudah memiliki invoice.');
        }

        DB::beginTransaction();
        try {
            // Hapus user PIC terkait
            foreach ($client->pics as $pic) {
                if ($pic->user) {
                    $pic->user->delete();
                }
            }
            $client->delete();

            DB::commit();
            return redirect()->route('admin.clients.index')
                             ->with('success', 'Data klien beserta akun dan proyek berhasil dihapus.');
        } catch (\Throwable $e) {
            DB::rollBack();
            report($e);
            return back()->with('error', 'Gagal menghapus klien. Silakan coba lagi atau hubungi pengelola sistem.');
        }
    }
}
