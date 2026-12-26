<?php

namespace App\Http\Controllers;

use App\Models\ChangeRequest;
use App\Models\Project;
use App\Models\Client;
use App\Models\Notification;
use App\Models\User;
use App\Services\DashboardMetricsService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Carbon\Carbon;

class ChangeRequestController extends Controller
{
    public function index(Request $request, DashboardMetricsService $metricsService)
    {
        $user = auth()->user();
        // Jangan pernah mempercayai query param view_as/role untuk otorisasi
        $activeRole = $user ? $user->effectiveRole() : 'client';

        $routeName = (string) ($request->route()?->getName() ?? '');
        $isClientUser = $user && $user->isClient();
        $isPmhContext = !$isClientUser && (str_starts_with($routeName, 'pmh.') || $activeRole === 'pmh');
        $isPresalesContext = !$isClientUser && (str_starts_with($routeName, 'presales.') || $activeRole === 'presales');

        $viewMode = $request->query('view', 'total');
        if ($viewMode === 'total') {
            if (in_array($routeName, ['pmh.persetujuan', 'presales.persetujuan'], true)) {
                $viewMode = 'persetujuan';
            } elseif (in_array($routeName, ['pmh.development', 'presales.development'], true)) {
                $viewMode = 'development';
            } elseif (in_array($routeName, ['pmh.golive', 'presales.golive'], true)) {
                $viewMode = 'golive';
            }
        }

        $query = ChangeRequest::with(['client', 'project', 'user']);

        if ($isClientUser) {
            $clientId = optional($user->clientPic)->client_id;
            if ($clientId) {
                $query->where('client_id', $clientId);
            } else {
                $query->where('user_id', $user->id);
            }
        } elseif ($user && !$isPmhContext && !$isPresalesContext && $activeRole === 'pm') {
            $query->forPm($user);
        }

        // Filter Draft vs Non-Draft
        if ($viewMode === 'draft' && !$isPmhContext && !$isPresalesContext) {
            $query->where('status', 'draft');
        } else {
            if ($isPresalesContext) {
                $query->visibleForRole('presales');
            } elseif ($isPmhContext) {
                $query->visibleForRole('pmh');
            }

            // "Semua CR" dan tab alur lainnya selalu mengecualikan draft
            $query->where('status', '!=', 'draft');

            if ($request->filled('status')) {
                $statusInput = strtolower((string) $request->status);
                if ($statusInput === 'draft') {
                    $query->whereRaw('1 = 0');
                } elseif (in_array($statusInput, ['analisa', 'analysis', 'dianalisis', 'awaiting_pm'], true)) {
                    $query->whereIn('status', ['analisa', 'analysis', 'dianalisis', 'awaiting_pm']);
                } elseif (in_array($statusInput, ['validated', 'disetujui'], true)) {
                    $query->whereIn('status', ['validated', 'disetujui']);
                } elseif (in_array($statusInput, ['development', 'develop', 'dikerjakan'], true)) {
                    $query->whereIn('status', ['development', 'develop', 'dikerjakan']);
                } elseif (in_array($statusInput, ['uat', 'sit'], true)) {
                    $query->whereIn('status', ['uat', 'sit']);
                } elseif (in_array($statusInput, ['golive', 'go-live', 'go_live', 'selesai'], true)) {
                    $query->whereIn('status', ['golive', 'selesai', 'invoicing']);
                } else {
                    $query->where('status', $statusInput);
                }
            }

            if ($viewMode === 'persetujuan') {
                if ($isPresalesContext) {
                    $query->whereIn('status', ['validated', 'disetujui', 'quotation']);
                } elseif ($isPmhContext) {
                    $query->whereIn('status', ['awaiting_pmh', 'review_pmh']);
                }
            } elseif ($viewMode === 'development') {
                $query->whereIn('status', ['development', 'develop', 'dikerjakan']);
            } elseif ($viewMode === 'uat') {
                $query->whereIn('status', ['uat', 'sit']);
            } elseif ($viewMode === 'golive') {
                $query->whereIn('status', ['golive', 'selesai', 'invoicing']);
            }
        }

        // Pencarian (Search) case-insensitive di PostgreSQL
        if ($request->filled('search')) {
            $search = trim((string) $request->search);
            $likeOp = DB::connection()->getDriverName() === 'pgsql' ? 'ilike' : 'like';
            $query->where(function ($q) use ($search, $likeOp) {
                $q->where('judul', $likeOp, "%{$search}%")
                  ->orWhere('kode_cr', $likeOp, "%{$search}%")
                  ->orWhere('deskripsi', $likeOp, "%{$search}%")
                  ->orWhereHas('project', function ($pq) use ($search, $likeOp) {
                      $pq->where('nama_proyek', $likeOp, "%{$search}%");
                  });
            });
        }

        $perPage = (int) $request->input('per_page', 10);
        if (!in_array($perPage, [5, 10, 15, 20, 25, 50, 100], true)) {
            $perPage = 10;
        }
        $changeRequests = $query->latest()->paginate($perPage)->withQueryString();

        $dashboardMetrics = [];
        if ($viewMode === 'dashboard') {
            $dashboardMetrics = $metricsService->getMetrics($user, $activeRole);
            $dashboardMetrics['dashboardRole'] = $activeRole;
        }

        return view('cr.index', array_merge(
            compact('changeRequests', 'viewMode'),
            $dashboardMetrics
        ));
    }

    // Form pengajuan CR baru (Bisa diakses oleh Klien & PM)
    public function create()
    {
        $user = auth()->user();
        $activeRole = session('active_role', $user->role);

        if ($user->isClient()) {
            // Jika Klien, HANYA ambil proyek perusahaannya sendiri (fail-closed bila belum terhubung)
            $client = $user->clientPic?->client ?: $user->client;
            if (!$client) {
                abort(403, 'Akun Anda belum terhubung dengan perusahaan klien mana pun. Hubungi Administrator.');
            }
            $clients = collect([$client]);
            $projects = Project::where('client_id', $client->id)->where('is_active', true)->where('status', 'active')->orderBy('nama_proyek')->get();
        } elseif ($activeRole === 'pm' || $user->role === 'pm') {
            // Isolasi antar-PM: PM hanya melihat klien & proyek aktif yang ditugaskan kepadanya
            $uid = (int) $user->id;
            $projects = Project::with('client')
                ->where('is_active', true)
                ->where('status', 'active')
                ->where(function ($q) use ($uid) {
                    $q->where('pm_id', $uid)
                      ->orWhereHas('pms', fn ($pq) => $pq->where('users.id', $uid));
                })
                ->orderBy('nama_proyek')
                ->get();
            $pmClientIds = $projects->pluck('client_id')->filter()->unique()->all();
            $clients = empty($pmClientIds)
                ? collect()
                : Client::with([
                    'projects' => fn ($q) => $q->where('is_active', true)->where('status', 'active')->where(function ($pq) use ($uid) {
                        $pq->where('pm_id', $uid)->orWhereHas('pms', fn ($pp) => $pp->where('users.id', $uid));
                    }),
                    'pics',
                ])->whereIn('id', $pmClientIds)->orderBy('company')->get();
            $client = $clients->first();
        } elseif ($user->isAdmin()) {
            // Admin dapat melihat seluruh master klien dan proyek aktif
            $clients = Client::with(['projects' => fn ($q) => $q->where('is_active', true)->where('status', 'active'), 'pics'])->orderBy('company')->get();
            $projects = Project::with('client')->where('is_active', true)->where('status', 'active')->orderBy('nama_proyek')->get();
            $client = $clients->first();
        } else {
            abort(403, 'Unauthorized action.');
        }

        return view('cr.create', compact('projects', 'clients', 'client'));
    }

    // Simpan pengajuan CR baru (Mendukung Klien & PM)
    public function store(Request $request)
    {
        // 1. Normalisasi nama field dari form tampilan Figma ke kolom model
        if (!$request->has('judul') && $request->filled('cr_name')) {
            $request->merge(['judul' => $request->cr_name]);
        }
        if (!$request->has('deskripsi') && $request->filled('detail_cr')) {
            $request->merge(['deskripsi' => $request->detail_cr]);
        }
        if (!$request->has('catatan_pengajuan') && $request->filled('cr_notes')) {
            $request->merge(['catatan_pengajuan' => $request->cr_notes]);
        }
        if (!$request->hasFile('dokumen_cr') && $request->hasFile('dokumen_fsd')) {
            $request->files->set('dokumen_cr', $request->file('dokumen_fsd'));
        }

        // Normalisasi prioritas
        $prioritasInput = strtolower($request->input('prioritas', 'normal'));
        $validPriorities = ['normal', 'urgent'];
        $request->merge([
            'prioritas' => in_array($prioritasInput, $validPriorities) ? $prioritasInput : 'normal'
        ]);

        // 2. Resolusi Project ID secara aman (tanpa membuat Client/Project acak dari request)
        if (!$request->filled('project_id') && $request->filled('nama_project')) {
            $proj = Project::where('nama_proyek', $request->nama_project)
                           ->orWhere('kode_proyek', $request->nama_project)->first();
            if ($proj) {
                $request->merge(['project_id' => $proj->id]);
            }
        }

        $isDraft = $request->input('action') === 'draft';

        $request->validate([
            'project_id' => 'required|exists:projects,id',
            'judul' => 'required|string|max:155',
            'prioritas' => 'required|in:normal,urgent',
            'deskripsi' => $isDraft ? 'nullable|string' : 'required|string',
            'catatan_pengajuan' => 'nullable|string|max:25000',
            'cr_notes' => 'nullable|string|max:25000',
            'cr_owner' => 'nullable|string|max:50',
            'alasan' => 'nullable|string',
            'dokumen_cr' => 'nullable|mimes:pdf|max:5120',
            'dokumen_fsd' => 'nullable|mimes:pdf|max:5120',
            'dokumen_lainnya' => 'nullable|mimes:pdf|max:5120',
        ], [
            'judul.max' => 'Judul CR maksimal 155 karakter.',
            'dokumen_cr.mimes' => 'Format file ditolak! Dokumen CR wajib berformat PDF (.pdf). Dokumen selain PDF tidak diperbolehkan.',
            'dokumen_fsd.mimes' => 'Format file ditolak! Dokumen CR wajib berformat PDF (.pdf). Dokumen selain PDF tidak diperbolehkan.',
            'dokumen_lainnya.mimes' => 'Hanya file berformat PDF (.pdf) yang diperbolehkan.',
            'catatan_pengajuan.max' => 'Catatan pengajuan maksimal 25.000 karakter.',
            'cr_notes.max' => 'Catatan pengajuan maksimal 25.000 karakter.',
            'cr_owner.max' => 'CR Owner maksimal 50 karakter.',
        ]);

        // Validasi maksimal 25.000 karakter untuk Detail CR
        if ($request->filled('deskripsi')) {
            $plainText = html_entity_decode(strip_tags($request->deskripsi));
            $charCount = mb_strlen(trim($plainText));
            if ($charCount > 25000) {
                return back()->withErrors([
                    'deskripsi' => 'Detail CR melebihi batas maksimal 25.000 karakter (terdeteksi ' . number_format($charCount) . ' karakter). Harap ringkas penjelasan Anda.'
                ])->withInput();
            }
        }

        $user = auth()->user();
        
        // Tentukan client_id berdasarkan proyek yang dipilih
        $project = Project::findOrFail($request->project_id);

        if (!$project->isAcceptingCr()) {
            return back()->withErrors([
                'project_id' => 'Proyek yang dipilih sudah selesai atau tidak aktif sehingga tidak dapat diajukan Change Request baru.'
            ])->withInput();
        }

        // Validasi keamanan: Jika user klien, wajib terhubung ke clientPic dan proyek harus milik perusahaannya
        if ($user->isClient()) {
            $myClientId = $user->clientPic?->client_id ?: ($user->client?->id);
            if (!$myClientId) {
                abort(403, 'Akun Anda belum terhubung dengan perusahaan klien mana pun.');
            }
            if ((int) $project->client_id !== (int) $myClientId) {
                return back()->withErrors([
                    'project_id' => 'Proyek yang dipilih tidak terdaftar untuk perusahaan Anda.'
                ])->withInput();
            }
        } elseif (!$user->isAdmin() && ($user->isPm() || session('active_role') === 'pm')) {
            $uid = (int) $user->id;
            $isProjectPm = (int) ($project->pm_id ?? 0) === $uid || $project->pms()->where('users.id', $uid)->exists();
            if (!$isProjectPm) {
                abort(403, 'Anda hanya dapat mengajukan atau mengelola Change Request pada proyek yang ditugaskan kepada Anda.');
            }
        }

        $clientId = $project->client_id;

        // Allowlist eksplisit untuk mencegah mass assignment
        $data = [
            'user_id' => $user->id,
            'client_id' => $clientId,
            'project_id' => $project->id,
            'pm_id' => $project->pm_id,
            'judul' => trim((string) $request->input('judul')),
            'prioritas' => $request->input('prioritas', 'normal'),
            'deskripsi' => ChangeRequest::sanitizeHtml((string) $request->input('deskripsi', '')),
            'alasan' => $request->input('alasan'),
            'catatan_pengajuan' => $request->input('catatan_pengajuan') ?? $request->input('cr_notes'),
            'status' => $isDraft ? 'draft' : 'diajukan',
        ];

        if ($request->filled('date')) {
            try {
                $data['tanggal_pengajuan'] = Carbon::parse($request->date);
            } catch (\Exception $e) {
                $data['tanggal_pengajuan'] = Carbon::now();
            }
        } else {
            $data['tanggal_pengajuan'] = Carbon::now();
        }

        if ($request->filled('request_date')) {
            try {
                $data['target_selesai'] = Carbon::parse($request->request_date);
            } catch (\Exception $e) {}
        }

        $newFiles = [];
        try {
            $uploadedDoc = $request->file('dokumen_cr') ?: $request->file('dokumen_fsd');
            if ($uploadedDoc) {
                $data['dokumen_cr'] = $uploadedDoc->store('change-requests/dokumen-cr', 'public');
                $newFiles[] = $data['dokumen_cr'];
            }

            if ($request->hasFile('dokumen_lainnya')) {
                $data['dokumen_lainnya'] = $request->file('dokumen_lainnya')->store('change-requests/dokumen-lainnya', 'public');
                $newFiles[] = $data['dokumen_lainnya'];
            }

            $cr = DB::transaction(function () use ($data) {
                if (DB::connection()->getDriverName() === 'pgsql') {
                    DB::statement('SELECT pg_advisory_xact_lock(hashtext(?))', ['kode_cr_' . date('Y')]);
                }
                $nextNum = (ChangeRequest::max('id') ?? 0) + 1;
                $kodeCr = 'CR-' . date('Y') . '-' . str_pad((string) $nextNum, 4, '0', STR_PAD_LEFT);
                while (ChangeRequest::where('kode_cr', $kodeCr)->exists()) {
                    $nextNum++;
                    $kodeCr = 'CR-' . date('Y') . '-' . str_pad((string) $nextNum, 4, '0', STR_PAD_LEFT);
                }
                $data['kode_cr'] = $kodeCr;

                return ChangeRequest::create($data);
            });
        } catch (\Throwable $e) {
            foreach ($newFiles as $path) {
                Storage::disk('public')->delete($path);
            }
            throw $e;
        }

        // Buat notifikasi jika bukan draft (dikirim ke 1-2 PM penanggung jawab proyek)
        if (!$isDraft) {
            $targetPms = $this->resolveProjectPms($project, $cr);
            if ($targetPms->isEmpty()) {
                $targetPms = collect([$user]);
            }

            foreach ($targetPms as $pm) {
                Notification::firstOrCreate(
                    [
                        'change_request_id' => $cr->id,
                        'user_id' => $pm->id,
                        'category' => 'Pengajuan',
                    ],
                    [
                        'target_role' => null,
                        'title' => 'Pengajuan CR Baru',
                        'message' => 'Pengajuan CR baru "' . $cr->judul . '" (' . $cr->kode_cr . ') memerlukan review Anda.',
                        'type' => 'info',
                        'action_url' => route('change-requests.show', $cr->id),
                        'is_read' => false,
                    ]
                );
            }
        }

        $msg = $isDraft ? 'Draft Change Request berhasil disimpan.' : 'Change Request berhasil diajukan.';
        $redirectUrl = $isDraft 
            ? route('change-requests.index', ['view' => 'draft']) 
            : route('change-requests.index');

        return redirect($redirectUrl)->with('success', $msg);
    }

    public function update(Request $request, ChangeRequest $changeRequest)
    {
        $this->authorizeClientAccess($changeRequest);
        $this->authorizePmAccess($changeRequest);
        $authUser = auth()->user();
        $curSt = strtolower((string) $changeRequest->status);
        if ($authUser && $authUser->isClient() && !in_array($curSt, ['draft', 'revision_needed'], true)) {
            return redirect()->route('change-requests.show', $changeRequest)
                ->with('error', 'Change Request yang sudah diajukan tidak dapat diedit kecuali sedang berstatus Draft atau Perlu Revisi.');
        }
        if ($authUser && !$authUser->isAdmin() && !$authUser->isClient() && !in_array($curSt, ['draft', 'diajukan', 'awaiting_pm', 'analisa', 'analysis', 'dianalisis', 'revision_needed'], true)) {
            return redirect()->route('change-requests.show', $changeRequest)
                ->with('error', 'Change Request yang sudah diverifikasi atau diproses lebih lanjut tidak dapat diedit.');
        }

        // 1. Normalisasi nama field dari form tampilan Figma ke kolom model
        if (!$request->has('judul') && $request->filled('cr_name')) {
            $request->merge(['judul' => $request->cr_name]);
        }
        if (!$request->has('deskripsi') && $request->filled('detail_cr')) {
            $request->merge(['deskripsi' => $request->detail_cr]);
        }
        if (!$request->has('catatan_pengajuan') && $request->filled('cr_notes')) {
            $request->merge(['catatan_pengajuan' => $request->cr_notes]);
        }
        if (!$request->hasFile('dokumen_cr') && $request->hasFile('dokumen_fsd')) {
            $request->files->set('dokumen_cr', $request->file('dokumen_fsd'));
        }

        // Normalisasi prioritas
        $prioritasInput = strtolower($request->input('prioritas', 'normal'));
        $validPriorities = ['normal', 'urgent'];
        $request->merge([
            'prioritas' => in_array($prioritasInput, $validPriorities) ? $prioritasInput : 'normal'
        ]);

        // 2. Normalisasi Project ID
        if (!$request->filled('project_id') && !empty($changeRequest->project_id)) {
            $request->merge(['project_id' => $changeRequest->project_id]);
        }

        if (!$request->filled('project_id') && $request->filled('nama_project')) {
            $proj = Project::where('nama_proyek', $request->nama_project)
                           ->orWhere('kode_proyek', $request->nama_project)->first();
            if ($proj) {
                $request->merge(['project_id' => $proj->id]);
            }
        }

        $isDraft = $request->input('action') === 'draft';

        $request->validate([
            'project_id' => 'required|exists:projects,id',
            'judul' => 'required|string|max:155',
            'prioritas' => 'required|in:normal,urgent',
            'deskripsi' => $isDraft ? 'nullable|string' : 'required|string',
            'catatan_pengajuan' => 'nullable|string|max:25000',
            'cr_notes' => 'nullable|string|max:25000',
            'cr_owner' => 'nullable|string|max:50',
            'alasan' => 'nullable|string',
            'dokumen_cr' => 'nullable|mimes:pdf|max:5120',
            'dokumen_fsd' => 'nullable|mimes:pdf|max:5120',
            'dokumen_lainnya' => 'nullable|mimes:pdf|max:5120',
        ], [
            'judul.max' => 'Judul CR maksimal 155 karakter.',
            'dokumen_cr.mimes' => 'Format file ditolak! Dokumen CR wajib berformat PDF (.pdf). Dokumen selain PDF tidak diperbolehkan.',
            'dokumen_fsd.mimes' => 'Format file ditolak! Dokumen CR wajib berformat PDF (.pdf). Dokumen selain PDF tidak diperbolehkan.',
            'dokumen_lainnya.mimes' => 'Hanya file berformat PDF (.pdf) yang diperbolehkan.',
            'catatan_pengajuan.max' => 'Catatan pengajuan maksimal 25.000 karakter.',
            'cr_notes.max' => 'Catatan pengajuan maksimal 25.000 karakter.',
            'cr_owner.max' => 'CR Owner maksimal 50 karakter.',
        ]);

        if ($request->filled('deskripsi')) {
            $plainText = html_entity_decode(strip_tags($request->deskripsi));
            $charCount = mb_strlen(trim($plainText));
            if ($charCount > 25000) {
                return back()->withErrors([
                    'deskripsi' => 'Detail CR melebihi batas maksimal 25.000 karakter (terdeteksi ' . number_format($charCount) . ' karakter). Harap ringkas penjelasan Anda.'
                ])->withInput();
            }
        }

        $project = Project::findOrFail($request->project_id);

        if (!$project->isAcceptingCr()) {
            return back()->withErrors([
                'project_id' => 'Proyek yang dipilih sudah selesai atau tidak aktif sehingga tidak dapat diajukan Change Request.'
            ])->withInput();
        }

        $user = auth()->user();
        // Validasi keamanan: Jika user klien, wajib terhubung ke clientPic dan proyek harus milik perusahaannya
        if ($user->isClient()) {
            $myClientId = $user->clientPic?->client_id ?: ($user->client?->id);
            if (!$myClientId) {
                abort(403, 'Akun Anda belum terhubung dengan perusahaan klien mana pun.');
            }
            if ((int) $project->client_id !== (int) $myClientId) {
                return back()->withErrors([
                    'project_id' => 'Proyek yang dipilih tidak terdaftar untuk perusahaan Anda.'
                ])->withInput();
            }
        } elseif (!$user->isAdmin() && ($user->isPm() || session('active_role') === 'pm')) {
            $uid = (int) $user->id;
            $isProjectPm = (int) ($project->pm_id ?? 0) === $uid || $project->pms()->where('users.id', $uid)->exists();
            if (!$isProjectPm) {
                abort(403, 'Anda hanya dapat mengajukan atau mengelola Change Request pada proyek yang ditugaskan kepada Anda.');
            }
        }

        // Allowlist eksplisit untuk mencegah mass assignment (termasuk memblokir injeksi status/pmh_approved_at)
        $data = [
            'project_id' => $project->id,
            'client_id' => $project->client_id,
            'pm_id' => $project->pm_id,
            'judul' => trim((string) $request->input('judul')),
            'prioritas' => $request->input('prioritas', 'normal'),
            'deskripsi' => ChangeRequest::sanitizeHtml((string) $request->input('deskripsi', '')),
            'alasan' => $request->input('alasan', $changeRequest->alasan),
            'catatan_pengajuan' => $request->input('catatan_pengajuan') ?? $request->input('cr_notes') ?? $changeRequest->catatan_pengajuan,
        ];

        $prevStatus = strtolower((string) $changeRequest->status);
        $isSubmittingDraft = !$isDraft && in_array($prevStatus, ['draft', 'revision_needed'], true);
        if ($isDraft && $prevStatus === 'draft') {
            $data['status'] = 'draft';
        } elseif ($isSubmittingDraft) {
            $data['status'] = 'diajukan';
            $changeRequest->statusLogNotes = $prevStatus === 'revision_needed'
                ? 'Change Request telah direvisi dan diajukan ulang untuk verifikasi PM.'
                : 'Draft Change Request diajukan resmi.';
        }

        if ($request->filled('date')) {
            try {
                $data['tanggal_pengajuan'] = Carbon::parse($request->date);
            } catch (\Exception $e) {}
        }

        if ($request->filled('request_date')) {
            try {
                $data['target_selesai'] = Carbon::parse($request->request_date);
            } catch (\Exception $e) {}
        }

        $newFiles = [];
        try {
            $uploadedDoc = $request->file('dokumen_cr') ?: $request->file('dokumen_fsd');
            if ($uploadedDoc) {
                $data['dokumen_cr'] = $uploadedDoc->store('change-requests/dokumen-cr', 'public');
                $newFiles[] = $data['dokumen_cr'];
            }

            if ($request->hasFile('dokumen_lainnya')) {
                $data['dokumen_lainnya'] = $request->file('dokumen_lainnya')->store('change-requests/dokumen-lainnya', 'public');
                $newFiles[] = $data['dokumen_lainnya'];
            }

            $changeRequest->update($data);
        } catch (\Throwable $e) {
            foreach ($newFiles as $path) {
                Storage::disk('public')->delete($path);
            }
            throw $e;
        }

        // Kirim notifikasi ke 1-2 PM proyek saat draft atau revisi diajukan ulang
        if ($isSubmittingDraft) {
            $targetPms = $this->resolveProjectPms($project, $changeRequest);
            if ($targetPms->isEmpty() && $user) {
                $targetPms = collect([$user]);
            }

            foreach ($targetPms as $pm) {
                Notification::create([
                    'change_request_id' => $changeRequest->id,
                    'user_id' => $pm->id,
                    'category' => 'Pengajuan',
                    'target_role' => null,
                    'title' => $prevStatus === 'revision_needed' ? 'Revisi CR Diajukan Ulang' : 'Pengajuan CR Baru',
                    'message' => 'Pengajuan CR "' . $changeRequest->judul . '" (' . $changeRequest->kode_cr . ') telah diajukan dan memerlukan review Anda.',
                    'type' => 'info',
                    'action_url' => route('change-requests.show', $changeRequest->id),
                    'is_read' => false,
                ]);
            }
        }

        $msg = $isDraft ? 'Draft Change Request berhasil diperbarui.' : 'Change Request berhasil diajukan.';
        $redirectUrl = $isDraft 
            ? route('change-requests.index', ['view' => 'draft']) 
            : route('change-requests.index');

        return redirect($redirectUrl)->with('success', $msg);
    }

    public function show(ChangeRequest $changeRequest)
    {
        $this->authorizeClientAccess($changeRequest);
        $user = auth()->user();
        $activeRole = $user ? $user->effectiveRole() : 'client';

        // Terapkan aturan visibilitas PM, PMH, dan Presales pada URL langsung
        if ($activeRole === 'pm' && $user && !$changeRequest->isAssignedToPm($user)) {
            abort(403, 'Anda tidak memiliki izin untuk mengakses Change Request milik PM lain.');
        }
        if ($activeRole === 'pmh' && !ChangeRequest::visibleForRole('pmh')->whereKey($changeRequest->id)->exists()) {
            abort(403, 'Change Request masih dalam tahap verifikasi PM sehingga belum tersedia untuk PM Head.');
        }
        if ($activeRole === 'presales' && !ChangeRequest::visibleForRole('presales')->whereKey($changeRequest->id)->exists()) {
            abort(403, 'Change Request belum disetujui PM Head sehingga belum tersedia untuk Presales.');
        }

        $changeRequest->load(['client.pics', 'project.pm.pegawai', 'project.pms.pegawai', 'pm.pegawai', 'pms.pegawai', 'user', 'verifier', 'pmhApprover', 'statusLogs.user', 'invoices.changeRequestGrs', 'invoices.grs', 'grs.invoices']);

        if ($activeRole === 'pmh') {
            return view('pmhead.review', compact('changeRequest'));
        }

        if ($activeRole === 'presales') {
            return view('presales.review', compact('changeRequest'));
        }

        return view('cr.show', compact('changeRequest'));
    }

    public function edit(ChangeRequest $changeRequest)
    {
        $this->authorizeClientAccess($changeRequest);
        $this->authorizePmAccess($changeRequest);
        $user = auth()->user();
        if ($user && $user->isClient() && !in_array(strtolower((string) $changeRequest->status), ['draft', 'revision_needed'], true)) {
            return redirect()->route('change-requests.show', $changeRequest)
                ->with('error', 'Change Request yang sudah diajukan tidak dapat diedit kecuali sedang berstatus Draft atau Perlu Revisi.');
        }

        if ($user->isClient()) {
            $client = $user->clientPic?->client ?: $user->client;
            if (!$client) {
                abort(403, 'Akun Anda belum terhubung dengan perusahaan klien mana pun.');
            }
            $projects = Project::where('client_id', $client->id)->orderBy('nama_proyek')->get();
            $clients = collect([$client]);
        } elseif (!$user->isAdmin() && ($user->isPm() || session('active_role') === 'pm')) {
            $uid = (int) $user->id;
            $projects = Project::with('client')
                ->where(function ($q) use ($uid) {
                    $q->where('pm_id', $uid)
                      ->orWhereHas('pms', fn ($pq) => $pq->where('users.id', $uid));
                })
                ->orderBy('nama_proyek')->get();
            $pmClientIds = $projects->pluck('client_id')->filter()->unique()->all();
            $clients = empty($pmClientIds) ? collect() : Client::with(['projects', 'pics'])->whereIn('id', $pmClientIds)->orderBy('company')->get();
            $client = $changeRequest->client ?: $clients->first();
        } else {
            $clients = Client::with(['projects', 'pics'])->orderBy('company')->get();
            $projects = Project::with('client')->orderBy('nama_proyek')->get();
            $client = $changeRequest->client ?: ($changeRequest->client_id ? Client::find($changeRequest->client_id) : $clients->first());
        }

        $isEdit = true;
        return view('cr.create', compact('projects', 'clients', 'client', 'changeRequest', 'isEdit'));
    }

    public function destroy(ChangeRequest $changeRequest)
    {
        $this->authorizeClientAccess($changeRequest);
        $this->authorizePmAccess($changeRequest);
        $user = auth()->user();
        $statusKey = strtolower((string) $changeRequest->status);

        if (!$user?->isAdmin() && !in_array($statusKey, ['draft', 'revision_needed'], true)) {
            return back()->with('error', 'Change Request yang sudah diajukan atau sedang diproses tidak dapat dihapus.');
        }
        if ($changeRequest->invoices()->exists()) {
            return back()->with('error', 'Change Request yang sudah memiliki data invoice tidak dapat dihapus.');
        }

        $isDraft = $statusKey === 'draft';
        $changeRequest->delete();

        $redirectUrl = $isDraft
            ? route('change-requests.index', ['view' => 'draft'])
            : route('change-requests.index');

        return redirect($redirectUrl)->with('success', 'Change Request berhasil dihapus.');
    }

    public function devboard()
    {
        $user = auth()->user();
        $query = ChangeRequest::with(['client', 'project', 'user'])
            ->where('status', '!=', 'draft');

        if ($user && $user->isClient()) {
            $cid = optional($user->clientPic)->client_id;
            if ($cid) {
                $query->where('client_id', $cid);
            } else {
                $query->where('user_id', $user->id);
            }
        } elseif ($user && $user->isPm()) {
            $query->forPm($user);
        } elseif ($user && $user->isPmh()) {
            if (strtolower((string) session('active_role', $user->role)) === 'pm') {
                $query->forPm($user);
            } else {
                $query->visibleForRole('pmh');
            }
        } elseif ($user && $user->isPresales()) {
            $query->visibleForRole('presales');
        }

        $changeRequests = $query->latest()->get();
        $stageStats = [
            'analisa' => $changeRequests->filter(fn ($c) => in_array(strtolower((string) $c->status), ['analisa', 'analysis', 'dianalisis', 'awaiting_pm'], true))->count(),
            'development' => $changeRequests->filter(fn ($c) => in_array(strtolower((string) $c->status), ['development', 'develop', 'dikerjakan'], true))->count(),
            'sit' => $changeRequests->filter(fn ($c) => strtolower((string) $c->status) === 'sit')->count(),
            'uat' => $changeRequests->filter(fn ($c) => strtolower((string) $c->status) === 'uat')->count(),
            'training' => $changeRequests->filter(fn ($c) => strtolower((string) $c->status) === 'training')->count(),
            'golive' => $changeRequests->filter(fn ($c) => in_array(strtolower((string) $c->status), ['golive', 'go-live', 'go_live', 'invoicing', 'selesai'], true))->count(),
        ];

        return view('cr.dashboard.devboard', compact('changeRequests', 'stageStats'));
    }

    // Halaman khusus Verifikasi CR oleh PM
    public function verify(ChangeRequest $changeRequest)
    {
        $this->authorizePmAccess($changeRequest);
        $changeRequest->load(['client.pics', 'project.pm.pegawai', 'project.pms.pegawai', 'pm.pegawai', 'pms.pegawai', 'user']);
        $statusKey = strtolower((string) ($changeRequest->status ?? ''));
        $isVerificationLocked = in_array($statusKey, [
            'validated',
            'disetujui',
            'awaiting_pmh',
            'review_pmh',
            'development',
            'develop',
            'dikerjakan',
            'sit',
            'uat',
            'training',
            'deploying',
            'awaiting_golive_validation',
            'golive',
            'go-live',
            'go_live',
            'invoicing',
            'selesai',
        ], true);

        if ($isVerificationLocked) {
            return redirect()->route('change-requests.show', $changeRequest)
                ->with('warning', 'Verifikasi CR telah selesai dan terkunci.');
        }

        return view('cr.verify', compact('changeRequest'));
    }

    // PM mengunggah Solution Paper & Mindesk Analisis atau mengembalikan CR untuk revisi
    public function storeAnalysis(Request $request, ChangeRequest $changeRequest)
    {
        $this->authorizePmAccess($changeRequest);
        $curStatusKey = strtolower((string) ($changeRequest->status ?? ''));
        $allowedForAnalysis = ['diajukan', 'awaiting_pm', 'analisa', 'analysis', 'dianalisis', 'revision_needed', 'ditolak'];
        if (!in_array($curStatusKey, $allowedForAnalysis, true)) {
            return redirect()->route('change-requests.show', $changeRequest)
                ->with('error', 'Verifikasi CR sudah terkunci dan tidak dapat diubah pada status saat ini.');
        }

        $action = strtolower((string) $request->input('action', 'approve'));
        if (in_array($action, ['reject', 'revise', 'revision'], true)) {
            $request->validate([
                'catatan_analisis' => 'nullable|string',
                'catatan_revisi' => 'nullable|string',
            ]);
            $revNotes = trim((string) ($request->input('catatan_revisi') ?: $request->input('catatan_analisis')));
            if ($revNotes === '') {
                return back()->withErrors([
                    'catatan_analisis' => 'Catatan revisi wajib diisi saat mengembalikan CR ke Client untuk diperbaiki.',
                ])->withInput();
            }

            $changeRequest->statusLogNotes = $revNotes;
            $changeRequest->update([
                'status' => 'revision_needed',
                'catatan_revisi' => $revNotes,
                'catatan_analisis' => $revNotes,
                'verified_by' => auth()->id(),
                'verified_at' => Carbon::now(),
            ]);

            if ($changeRequest->user_id) {
                Notification::create([
                    'user_id' => $changeRequest->user_id,
                    'change_request_id' => $changeRequest->id,
                    'category' => 'Revisi CR',
                    'target_role' => null,
                    'title' => 'Change Request Perlu Revisi',
                    'message' => 'CR "' . $changeRequest->judul . '" (' . $changeRequest->kode_cr . ') dikembalikan oleh PM untuk revisi: ' . $revNotes,
                    'type' => 'warning',
                    'action_url' => route('change-requests.show', $changeRequest->id),
                    'is_read' => false,
                ]);
            }

            return redirect()->route('change-requests.show', ['changeRequest' => $changeRequest->id, 'tab' => 'detail'])
                             ->with('warning', 'Change Request berhasil dikembalikan untuk revisi dengan catatan PM.');
        }

        $isSpRequired = (int)$request->input('solution_paper_required', 1) === 1;
        $hasExistingSp = !empty($changeRequest->solution_paper_file);

        $rules = [
            'mindesk_analisis' => 'required|integer|min:0|max:2147483647',
            'mindesk_development' => 'required|integer|min:0|max:2147483647',
            'mindesk_testing' => 'required|integer|min:0|max:2147483647',
            'catatan_analisis' => 'nullable|string',
            'solution_paper_required' => 'nullable|in:0,1',
        ];

        if ($isSpRequired && !$hasExistingSp) {
            $rules['solution_paper_file'] = 'required|mimes:pdf|max:5120';
        } else {
            $rules['solution_paper_file'] = 'nullable|mimes:pdf|max:5120';
        }

        $messages = [
            'solution_paper_file.required' => 'Dokumen Solution Paper (PDF) wajib diunggah karena Anda memilih opsi "Butuh Solution Paper: Ya".',
            'solution_paper_file.mimes' => 'Format file ditolak! Dokumen Solution Paper wajib berekstensi PDF (.pdf).',
            'solution_paper_file.max' => 'Ukuran file Solution Paper melebihi batas maksimal 5 MB.',
        ];

        $request->validate($rules, $messages);

        $data = [
            'mindesk_analisis' => (int) $request->input('mindesk_analisis'),
            'mindesk_development' => (int) $request->input('mindesk_development'),
            'mindesk_testing' => (int) $request->input('mindesk_testing'),
            'catatan_analisis' => $request->input('catatan_analisis'),
            'solution_paper_required' => $isSpRequired ? 1 : 0,
            'status' => 'awaiting_pmh',
            'verified_by' => auth()->id(),
            'verified_at' => Carbon::now(),
            'pmh_approved_at' => null,
            'pmh_approved_by' => null,
            'catatan_approval' => null,
        ];

        if ($request->hasFile('solution_paper_file')) {
            $data['solution_paper_file'] = $request->file('solution_paper_file')->store('change-requests/solution-papers', 'public');
        }

        $changeRequest->statusLogNotes = $request->input('catatan_analisis') ?: 'Verifikasi & estimasi mandays selesai oleh PM.';
        $changeRequest->update($data);

        // Notifikasi ke seluruh PM Head (selalu kirim notifikasi baru agar pengajuan ulang tetap terdeteksi)
        $pmHeadUsers = User::whereIn('role', ['pmh', 'pm_head'])->get();
        foreach ($pmHeadUsers as $pmHeadUser) {
            Notification::create([
                'change_request_id' => $changeRequest->id,
                'category' => 'Approval PM Head',
                'user_id' => $pmHeadUser->id,
                'target_role' => null,
                'title' => 'Verifikasi CR & Estimasi Mandays Selesai',
                'message' => 'CR "' . $changeRequest->judul . '" (' . $changeRequest->kode_cr . ') telah selesai diverifikasi oleh PM dan siap untuk diapprove.',
                'type' => 'info',
                'action_url' => route('change-requests.show', $changeRequest->id),
                'is_read' => false,
            ]);
        }

        return redirect()->route('change-requests.show', ['changeRequest' => $changeRequest->id, 'tab' => 'detail'])
                         ->with('success', 'Verifikasi CR berhasil disimpan dan diajukan ke PM Head.');
    }

    // Presales mengisi aspek komersial & Quotation
    public function storeQuotation(Request $request, ChangeRequest $changeRequest)
    {
        if (!$changeRequest->isPmhApproved()) {
            return redirect()->back()
                ->withErrors(['status' => 'Change Request belum disetujui oleh PM Head sehingga harga penawaran dan Quotation belum dapat ditetapkan.'])
                ->with('error', 'Change Request belum disetujui oleh PM Head sehingga Quotation belum dapat disimpan.');
        }

        if ($changeRequest->isQuotationLocked()) {
            return redirect()
                ->route('change-requests.show', ['changeRequest' => $changeRequest->id, 'tab' => 'detail'])
                ->with('error', 'Quotation untuk Change Request ini sudah disimpan dan terkunci.');
        }

        $deliveryMethod = (string) $request->input('metode_pengiriman', 'email');
        $rules = [
            'harga_penawaran' => 'required|numeric|gt:0|max:9999999999999.99',
            'biaya_pengerjaan' => 'required|numeric|min:0|max:9999999999999.99',
            'quotation_file' => empty($changeRequest->quotation_file)
                ? 'required|mimes:pdf|max:5120'
                : 'nullable|mimes:pdf|max:5120',
            'metode_pengiriman' => 'required|in:email,whatsapp,portal',
            'tujuan_pengiriman' => [
                'required',
                'string',
                'max:255',
                function ($attribute, $value, $fail) use ($deliveryMethod) {
                    $trimmed = trim((string) $value);
                    if ($trimmed === '') {
                        $fail($deliveryMethod === 'whatsapp'
                            ? 'Nomor HP tujuan wajib diisi.'
                            : 'Alamat email tujuan wajib diisi.');
                        return;
                    }
                    if ($deliveryMethod === 'whatsapp') {
                        $digits = preg_replace('/\D+/', '', $trimmed);
                        if (strlen($digits) < 8) {
                            $fail('Nomor HP tujuan minimal 8 digit angka.');
                        }
                    } elseif (!filter_var($trimmed, FILTER_VALIDATE_EMAIL)) {
                        $fail('Format alamat email tujuan tidak valid (contoh: nama@perusahaan.com).');
                    }
                },
            ],
        ];
        $messages = [
            'harga_penawaran.required' => 'Total harga penawaran wajib diisi.',
            'harga_penawaran.numeric' => 'Format total harga penawaran harus berupa angka.',
            'harga_penawaran.gt' => 'Total harga penawaran wajib lebih besar dari Rp 0.',
            'biaya_pengerjaan.numeric' => 'Format biaya pengerjaan harus berupa angka.',
            'quotation_file.required' => 'Dokumen Quotation (PDF) wajib diunggah.',
            'quotation_file.mimes' => 'Dokumen Quotation wajib berformat PDF (.pdf).',
            'quotation_file.max' => 'Ukuran Dokumen Quotation maksimal 5 MB.',
            'metode_pengiriman.required' => 'Metode pengiriman quotation wajib dipilih.',
            'metode_pengiriman.in' => 'Metode pengiriman quotation tidak valid.',
            'tujuan_pengiriman.required' => $deliveryMethod === 'whatsapp'
                ? 'Nomor HP tujuan wajib diisi.'
                : 'Alamat email tujuan wajib diisi.',
        ];

        $request->validate($rules, $messages);

        $hargaPenawaran = (float) $request->input('harga_penawaran');

        // Validasi termin pembayaran jika dikirimkan (non-empty array, nominal > 0, due_date valid, total sesuai harga penawaran)
        $parsedTermins = null;
        if ($request->filled('termins_json')) {
            $parsedTermins = json_decode($request->termins_json, true);
            if (!is_array($parsedTermins) || count($parsedTermins) === 0) {
                return redirect()->back()->withErrors([
                    'termins_json' => 'Format skema termin pembayaran tidak valid atau kosong.',
                ])->withInput();
            }
            $totalTerminNominal = 0.0;
            foreach ($parsedTermins as $idx => $t) {
                $nom = $t['nominal'] ?? null;
                if ($nom === '' || $nom === null || !is_numeric($nom) || (float) $nom <= 0) {
                    return redirect()->back()->withErrors([
                        'termins_json' => 'Nominal Termin ' . ($idx + 1) . ' wajib diisi dan harus lebih besar dari Rp 0.',
                    ])->withInput();
                }
                if (!empty($t['due_date'])) {
                    try {
                        Carbon::parse($t['due_date']);
                    } catch (\Throwable $e) {
                        return redirect()->back()->withErrors([
                            'termins_json' => 'Tanggal jatuh tempo Termin ' . ($idx + 1) . ' tidak valid.',
                        ])->withInput();
                    }
                }
                $totalTerminNominal += (float) $nom;
            }
            if (count($parsedTermins) > 0 && abs($totalTerminNominal - $hargaPenawaran) > 1.0) {
                return redirect()->back()->withErrors([
                    'termins_json' => 'Total nominal seluruh termin (Rp ' . number_format($totalTerminNominal, 0, ',', '.') . ') harus sama dengan Total Harga Penawaran (Rp ' . number_format($hargaPenawaran, 0, ',', '.') . ').',
                ])->withInput();
            }
        }

        $data = [
            'harga_penawaran' => $hargaPenawaran,
            'biaya_pengerjaan' => (float) $request->input('biaya_pengerjaan', 0),
            'status' => 'development',
            'terms_sent_at' => Carbon::now(),
        ];

        $newQuotationPath = null;
        if ($request->hasFile('quotation_file')) {
            $newQuotationPath = $request->file('quotation_file')->store('change-requests/quotations', 'public');
            $data['quotation_file'] = $newQuotationPath;
        }

        try {
            DB::transaction(function () use ($changeRequest, $data, $parsedTermins, $hargaPenawaran) {
                $changeRequest->statusLogNotes = 'Quotation dan syarat pembayaran disimpan oleh Presales.';
                $changeRequest->update($data);

                if (is_array($parsedTermins) && count($parsedTermins) > 0) {
                    $changeRequest->invoices()->where('payment_status', 'pending')->whereNull('journal_file')->delete();
                    foreach ($parsedTermins as $idx => $t) {
                        $invNum = 'INV-' . date('Ymd') . '-' . str_pad((string) $changeRequest->id, 3, '0', STR_PAD_LEFT) . '-' . ($idx + 1);
                        while (\App\Models\Invoice::where('invoice_number', $invNum)->exists()) {
                            $invNum .= '-' . rand(10, 99);
                        }
                        $nom = (float) $t['nominal'];
                        $pct = $hargaPenawaran > 0 ? round(min(100, ($nom / $hargaPenawaran) * 100), 2) : 0;
                        $dueDate = !empty($t['due_date']) ? Carbon::parse($t['due_date']) : Carbon::now()->addDays(14 * ($idx + 1));
                        \App\Models\Invoice::create([
                            'change_request_id' => $changeRequest->id,
                            'invoice_number' => $invNum,
                            'term_name' => 'Termin ' . ($idx + 1),
                            'percentage' => $pct,
                            'nominal' => $nom,
                            'job_description' => $t['deliverable'] ?? null,
                            'invoice_date' => Carbon::now(),
                            'planned_payment_date' => $dueDate,
                            'payment_status' => 'pending',
                        ]);
                    }
                }
            });
        } catch (\Throwable $e) {
            if ($newQuotationPath) {
                Storage::disk('public')->delete($newQuotationPath);
            }
            throw $e;
        }

        // Kirim notifikasi ke 1-2 PM penanggung jawab proyek/CR bahwa quotation selesai dan siap development
        $pmUsers = $this->resolveProjectPms($changeRequest->project, $changeRequest);
        if ($pmUsers->isEmpty() && $changeRequest->user && $changeRequest->user->role === 'pm') {
            $pmUsers = collect([$changeRequest->user]);
        }

        foreach ($pmUsers as $pm) {
            Notification::firstOrCreate(
                [
                    'change_request_id' => $changeRequest->id,
                    'user_id' => $pm->id,
                    'category' => 'Development CR',
                ],
                [
                    'target_role' => null,
                    'title' => 'Quotation Selesai - CR Siap Dimulai Development',
                    'message' => 'Quotation untuk CR "' . $changeRequest->judul . '" (' . $changeRequest->kode_cr . ') telah selesai disimpan oleh Presales. CR sudah bisa mulai di development.',
                    'type' => 'info',
                    'action_url' => route('change-requests.show', ['changeRequest' => $changeRequest->id, 'tab' => 'status']),
                    'is_read' => false,
                ]
            );
        }

        return redirect()->back()->with('success', 'Data penawaran harga (Quotation) berhasil disimpan. CR telah dialihkan ke tahap Development dan notifikasi telah dikirimkan ke PM.');
    }

    // Client menyetujui penawaran harga (Quotation) -> masuk Development
    public function approveClientQuotation(Request $request, ChangeRequest $changeRequest)
    {
        $this->authorizeClientAccess($changeRequest);

        $curKey = strtolower((string) ($changeRequest->status ?? ''));
        if ($curKey !== 'quotation' || !$changeRequest->isPmhApproved() || (float) ($changeRequest->harga_penawaran ?? 0) <= 0) {
            return redirect()->back()
                ->with('error', 'Penawaran harga hanya dapat disetujui ketika CR berstatus Quotation, sudah disetujui PM Head, dan memiliki harga penawaran.');
        }

        $changeRequest->statusLogNotes = 'Penawaran harga (Quotation) disetujui; CR masuk tahap Development.';
        $changeRequest->update(['status' => 'development']);

        return redirect()->back()->with('success', 'Penawaran harga telah disetujui. CR masuk ke tahap pengerjaan (Development).');
    }

    // PM Head memberikan Approval
    public function approvePmh(Request $request, ChangeRequest $changeRequest)
    {
        $user = auth()->user();
        if (!$user || (!$user->isPmh() && !$user->isAdmin())) {
            abort(403, 'Hanya PM Head (dalam mode PM Head) yang dapat memberikan persetujuan.');
        }

        if (!in_array(strtolower((string) $changeRequest->status), ['awaiting_pmh', 'review_pmh'], true)) {
            return redirect()->back()
                ->withErrors(['status' => 'Change Request belum diverifikasi oleh PM sehingga belum dapat divalidasi oleh PM Head.'])
                ->with('error', 'Change Request belum diverifikasi oleh PM.');
        }

        $validated = $request->validate([
            'catatan_approval' => 'nullable|string|max:2000',
        ]);
        $notes = trim((string) ($validated['catatan_approval'] ?? ''));

        DB::transaction(function () use ($changeRequest, $user, $notes) {
            $changeRequest->statusLogNotes = $notes !== '' ? $notes : 'Disetujui oleh PM Head';
            $changeRequest->update([
                'pmh_approved_at' => Carbon::now(),
                'pmh_approved_by' => $user->id,
                'catatan_approval' => $notes !== '' ? $notes : 'Disetujui oleh PM Head',
                'reject_reason' => null,
                'status' => 'validated',
            ]);

            foreach ($this->resolveProjectPms($changeRequest->project, $changeRequest) as $pmUser) {
                Notification::create([
                    'user_id' => $pmUser->id,
                    'change_request_id' => $changeRequest->id,
                    'category' => 'Approval PM Head',
                    'target_role' => null,
                    'title' => 'Change Request Disetujui PM Head',
                    'message' => 'CR "' . $changeRequest->judul . '" (' . $changeRequest->kode_cr . ') telah resmi disetujui oleh PM Head.',
                    'type' => 'success',
                    'action_url' => route('change-requests.show', $changeRequest->id),
                    'is_read' => false,
                ]);
            }

            foreach (User::where('role', 'presales')->get() as $psUser) {
                Notification::create([
                    'user_id' => $psUser->id,
                    'change_request_id' => $changeRequest->id,
                    'category' => 'Quotation CR',
                    'target_role' => null,
                    'title' => 'CR Siap Dibuatkan Quotation',
                    'message' => 'CR "' . $changeRequest->judul . '" (' . $changeRequest->kode_cr . ') telah disetujui PM Head dan siap dilanjutkan ke tahap Quotation.',
                    'type' => 'info',
                    'action_url' => route('presales.review', $changeRequest->id),
                    'is_read' => false,
                ]);
            }
        });

        return redirect()->back()->with('success', 'Change Request telah disetujui oleh PM Head.');
    }

    // Method terpusat untuk mengubah status Change Request
    public function updateStatus(Request $request, ChangeRequest $changeRequest)
    {
        $this->authorizePmAccess($changeRequest);
        $request->validate([
            'status' => 'required|string|in:development,sit,uat,training,golive,ditolak,revision_needed',
            'catatan_revisi' => 'nullable|string',
            'reject_reason' => 'nullable|string',
            'berita_acara_file' => 'required|file|mimes:pdf,doc,docx|max:5120',
        ], [
            'status.in' => 'Transisi status yang dipilih tidak diizinkan untuk tahap pengerjaan.',
            'berita_acara_file.required' => 'Dokumen Berita Acara (PDF/DOC/DOCX) wajib diunggah setiap kali melakukan perubahan status.',
            'berita_acara_file.file' => 'Dokumen Berita Acara tidak valid.',
            'berita_acara_file.mimes' => 'Dokumen Berita Acara wajib berformat PDF, DOC, atau DOCX.',
            'berita_acara_file.max' => 'Ukuran dokumen Berita Acara maksimal 5 MB.',
        ]);

        // Urutan tegas tahap pengembangan (tidak dapat mundur maupun melompati Go-Live/Invoicing/Selesai)
        $subStatusOrder = [
            'development' => 1,
            'dikerjakan' => 1,
            'develop' => 1,
            'sit' => 2,
            'uat' => 3,
            'training' => 4,
            'golive' => 5,
            'go-live' => 5,
            'go_live' => 5,
            'invoicing' => 6,
            'selesai' => 7,
        ];

        $curKey = strtolower((string) ($changeRequest->status ?? ''));
        $newKey = strtolower((string) ($request->status ?? ''));

        if (in_array($newKey, ['ditolak', 'revision_needed'], true)) {
            if (isset($subStatusOrder[$curKey]) && $subStatusOrder[$curKey] >= 5) {
                return redirect()->back()->with('error', 'CR yang sudah mencapai Go-Live / Selesai tidak dapat ditolak atau dikembalikan ke revisi.');
            }
            $reason = trim((string) ($request->input('reject_reason') ?: $request->input('catatan_revisi')));
            if ($reason === '') {
                return redirect()->back()
                    ->withErrors(['catatan_revisi' => 'Alasan atau catatan revisi wajib diisi saat menolak / mengembalikan CR.'])
                    ->with('error', 'Alasan atau catatan revisi wajib diisi.');
            }
        }

        if (isset($subStatusOrder[$newKey])) {
            $eligibleBeforeDev = array_merge(['validated', 'disetujui', 'quotation'], array_keys($subStatusOrder));
            if (!in_array($curKey, $eligibleBeforeDev, true) || !$changeRequest->isPmhApproved()) {
                return redirect()->back()
                    ->withErrors(['status' => 'Status pengembangan hanya dapat diubah setelah Change Request diverifikasi PM dan divalidasi PM Head.'])
                    ->with('error', 'Status pengembangan belum dapat diubah sebelum CR divalidasi.');
            }
            if (isset($subStatusOrder[$curKey]) && $subStatusOrder[$newKey] < $subStatusOrder[$curKey]) {
                return redirect()->back()->with('error', 'Status Change Request tidak dapat dimundurkan ke tahap sebelumnya.');
            }
            if (isset($subStatusOrder[$curKey]) && $subStatusOrder[$curKey] >= 5) {
                return redirect()->back()->with('error', 'Tahap pengembangan teknis telah selesai (Go-Live / Selesai) sehingga status tidak dapat diubah lagi.');
            }
        }

        $updateData = ['status' => $newKey];
        $newBaPath = null;

        if ($request->hasFile('berita_acara_file')) {
            $newBaPath = $request->file('berita_acara_file')->store('change-requests/berita-acara', 'public');
            $updateData['berita_acara_file'] = $newBaPath;
            $updateData['berita_acara_date'] = Carbon::now();
        }

        if (in_array($newKey, ['ditolak', 'revision_needed'], true)) {
            $reason = trim((string) ($request->input('reject_reason') ?: $request->input('catatan_revisi')));
            $updateData['reject_reason'] = $reason;
            $updateData['catatan_revisi'] = $reason;
        } elseif ($request->has('catatan_revisi')) {
            $updateData['catatan_revisi'] = $request->catatan_revisi;
        }

        try {
            $changeRequest->statusLogNotes = $request->input('catatan_revisi') ?: $request->input('reject_reason');
            $changeRequest->update($updateData);
        } catch (\Throwable $e) {
            if ($newBaPath) {
                Storage::disk('public')->delete($newBaPath);
            }
            throw $e;
        }

        if ($newKey === 'golive') {
            $presalesUsers = User::where('role', 'presales')->get();
            foreach ($presalesUsers as $psUser) {
                Notification::firstOrCreate(
                    [
                        'change_request_id' => $changeRequest->id,
                        'user_id' => $psUser->id,
                        'category' => 'Pembayaran & GR',
                    ],
                    [
                        'target_role' => null,
                        'title' => 'CR Go-Live - Data Pembayaran & GR Terbuka',
                        'message' => 'CR "' . $changeRequest->judul . '" (' . $changeRequest->kode_cr . ') telah mencapai tahap Go-Live. Silakan unggah Data GR, Invoice, dan Bukti Pembayaran.',
                        'type' => 'success',
                        'action_url' => route('change-requests.show', ['changeRequest' => $changeRequest->id, 'tab' => 'payment']),
                        'is_read' => false,
                    ]
                );
            }
        }

        return redirect()->back()->with('success', 'Status Change Request berhasil diperbarui menjadi: ' . $changeRequest->statusLabel());
    }

    private function authorizeClientAccess(ChangeRequest $changeRequest): void
    {
        $user = auth()->user();
        if (!$user || !$user->isClient()) {
            return;
        }

        $clientId = optional($user->clientPic)->client_id;
        $ownsByClient = $clientId && (int) $changeRequest->client_id === (int) $clientId;
        $ownsByUser = !$clientId && (int) $changeRequest->user_id === (int) $user->id;

        if (!$ownsByClient && !$ownsByUser) {
            abort(403, 'Anda tidak memiliki izin untuk mengakses Change Request milik perusahaan lain.');
        }
    }

    /**
     * Isolasi penuh antar-PM: PM (atau PMH pada mode PM) hanya dapat mengakses CR yang ditugaskan kepadanya.
     */
    private function authorizePmAccess(ChangeRequest $changeRequest): void
    {
        $user = auth()->user();
        if (!$user || $user->isAdmin()) {
            return;
        }

        $activeRole = strtolower((string) session('active_role', $user->role));
        $isActingAsPm = $user->isPm() || ($user->isPmh() && $activeRole === 'pm');
        if ($isActingAsPm && !$changeRequest->isAssignedToPm($user)) {
            abort(403, 'Anda tidak memiliki izin untuk mengakses atau mengelola Change Request milik PM lain.');
        }
    }

    /**
     * Ambil koleksi (1-2) PM penanggung jawab dari CR/proyek, dengan fallback ke user PM pertama bila belum ditetapkan.
     */
    private function resolveProjectPms(?Project $project, ?ChangeRequest $changeRequest = null)
    {
        $pms = $changeRequest ? $changeRequest->assignedPms() : collect();

        if ($pms->isEmpty() && $project) {
            $pms = $project->assignedPms();
        }

        if ($pms->isNotEmpty()) {
            return $pms;
        }

        // Hindari mengirim notifikasi ke PM lain yang tidak ditugaskan (akan memicu 403 saat dibuka)
        return User::where('role', 'admin')->get();
    }
}