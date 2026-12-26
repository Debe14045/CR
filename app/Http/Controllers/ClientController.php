<?php

namespace App\Http\Controllers;

use App\Models\Client;
use App\Models\ClientPic;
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

        if ($request->filled('search')) {
            $search = trim((string) $request->search);
            $likeOp = DB::connection()->getDriverName() === 'pgsql' ? 'ilike' : 'like';
            $query->where(function ($q) use ($search, $likeOp) {
                $q->where('company', $likeOp, "%{$search}%")
                  ->orWhere('nickname', $likeOp, "%{$search}%")
                  ->orWhere('address', $likeOp, "%{$search}%")
                  ->orWhereHas('pics', function ($picQuery) use ($search, $likeOp) {
                      $picQuery->where('name', $likeOp, "%{$search}%")
                               ->orWhere('email', $likeOp, "%{$search}%");
                  });
            });
        }

        $perPage = (int) $request->input('per_page', 10);
        if (!in_array($perPage, [5, 10, 15, 20, 25, 50, 100], true)) {
            $perPage = 10;
        }
        $clients = $query->latest()->paginate($perPage)->withQueryString();

        return view('admin.clients.index', compact('clients'));
    }

    public function create()
    {
        return view('admin.clients.create');
    }

    public function store(Request $request)
    {
        if (is_array($request->input('pics'))) {
            $normalizedPics = $request->input('pics');
            foreach ($normalizedPics as $idx => $pic) {
                if (isset($pic['email'])) {
                    $normalizedPics[$idx]['email'] = strtolower(trim((string) $pic['email']));
                }
            }
            $request->merge(['pics' => $normalizedPics]);
        }

        $request->validate([
            'company' => 'required|string|max:50',
            'nickname' => 'nullable|string|max:10',
            'address' => 'nullable|string|max:255',

            // Validasi data PIC (Minimal 1 PIC, bisa sampai 3 PIC)
            'pics' => 'required|array|min:1',
            'pics.*.name' => 'required|string|max:50',
            'pics.*.email' => 'required|email:filter|distinct:ignore_case|unique:users,email',
            'pics.*.role_type' => 'required|in:marketing,procurement,it',
            'pics.*.phone' => 'required|string|max:25',
            'pics.*.password' => 'nullable|string|min:6',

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
            'pics.*.email.distinct' => 'Email antar PIC dalam satu form tidak boleh sama.',
            'pics.*.phone.required' => 'Nomor WhatsApp / HP wajib diisi.',
            'pics.*.phone.max' => 'Nomor WhatsApp / HP maksimal 25 karakter.',
            'nama_proyek.max' => 'Nama proyek maksimal 150 karakter.',
            'deskripsi_proyek.max' => 'Deskripsi lingkup proyek maksimal 250 karakter.',
        ]);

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

                $rawPassword = !empty($picData['password']) ? $picData['password'] : User::DEFAULT_PASSWORD;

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
                             ->with('success', 'Klien ' . $client->company . ' berhasil didaftarkan beserta akun PIC dan proyek awal.');
        } catch (\Throwable $e) {
            DB::rollBack();
            report($e);
            return back()->withInput()->with('error', 'Gagal mendaftarkan klien. Periksa kembali data dan coba lagi.');
        }
    }

    public function show(Client $client)
    {
        $client->load([
            'pics.user',
            'projects.changeRequests',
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
            'pics.*.password' => 'nullable|string|min:6',
        ], [
            'company.required' => 'Nama perusahaan wajib diisi.',
            'company.max' => 'Nama perusahaan maksimal 50 karakter.',
            'nickname.max' => 'Nama singkatan maksimal 10 karakter.',
            'address.max' => 'Alamat kantor operasional maksimal 255 karakter.',
            'pics.*.name.required' => 'Nama PIC wajib diisi.',
            'pics.*.name.max' => 'Nama PIC maksimal 50 karakter.',
            'pics.*.phone.required' => 'Nomor WhatsApp / HP wajib diisi.',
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
            return back()->withInput()->with('error', 'Gagal memperbarui klien. Periksa kembali data dan coba lagi.');
        }
    }

    public function destroy(Client $client)
    {
        if ($client->changeRequests()->exists()) {
            return back()->with('error', 'Klien tidak dapat dihapus karena masih memiliki riwayat Change Request. Hapus atau arsipkan CR terkait terlebih dahulu.');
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
            return back()->with('error', 'Gagal menghapus klien. Pastikan tidak ada data terkait yang terkunci.');
        }
    }
}
