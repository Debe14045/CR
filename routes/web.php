<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\AdminController;
use App\Http\Controllers\ClientController;
use App\Http\Controllers\AdminPegawaiController;
use App\Http\Controllers\ProjectController;
use App\Http\Controllers\ChangeRequestController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\MasterStatusController;
use App\Services\DashboardMetricsService;

/*
|--------------------------------------------------------------------------
| Web Routes
|--------------------------------------------------------------------------
*/

// 1. Landing Page Utama
Route::get('/', function () {
    return view('welcome');
})->name('welcome');

// 2. Rute Autentikasi (Login & Logout)
Route::get('/login', [AuthController::class, 'showLoginForm'])->name('login');
Route::post('/login', [AuthController::class, 'login']);
Route::match(['get', 'post'], '/logout', [AuthController::class, 'logout'])->name('logout');

// 3. Rute Terproteksi Middleware Auth
Route::middleware(['auth'])->group(function () {
    
    // Rute Redirect Universal (Dicari oleh AuthController setelah berhasil login)
    Route::get('/dashboard', function () {
        $user = auth()->user();
        
        // Cek active role jika ada session khusus (misal switcher PMH <-> PM), jika tidak ambil dari property user->role
        $role = session('active_role', $user->role ?? 'client');

        if ($role === 'admin') {
            return redirect()->route('admin.dashboard');
        } elseif ($role === 'client') {
            return redirect()->route('client.dashboard');
        } elseif ($role === 'pm') {
            return redirect()->route('pm.dashboard');
        } elseif ($role === 'pmh') {
            return redirect()->route('pmh.dashboard');
        } elseif ($role === 'presales') {
            return redirect()->route('presales.dashboard');
        }

        // Fallback default jika role tidak dikenali
        return redirect()->route('client.dashboard');
    })->name('dashboard');

    // ── 4. RUTE DASHBOARD BERDASARKAN ROLE ──

    // A. Role Admin -> Dashboard, Kelola Klien/PIC, Pegawai, dan Proyek
    Route::prefix('admin')->name('admin.')->middleware('role:admin')->group(function () {
        Route::get('/dashboard', [AdminController::class, 'dashboard'])->name('dashboard');
        Route::resource('clients', ClientController::class);
        Route::resource('pegawai', AdminPegawaiController::class);
        Route::post('pegawai/{pegawai}/toggle-status', [AdminPegawaiController::class, 'toggleStatus'])->name('pegawai.toggle-status');
        Route::resource('projects', ProjectController::class);
    });

    // B. Role Client -> resources/views/dashboard/client.blade.php
    Route::prefix('client')->name('client.')->middleware('role:client')->group(function () {
        Route::get('/dashboard', function (\Illuminate\Http\Request $request, DashboardMetricsService $metricsService) {
            $projectId = $request->filled('project_id') ? (int) $request->query('project_id') : null;
            $year = $request->query('year');

            return view('dashboard.client', $metricsService->getClientDashboardData(auth()->user(), $projectId, $year));
        })->name('dashboard');
    });

    // C. Role PM (Project Manager) -> resources/views/dashboard/pm.blade.php
    Route::prefix('pm')->name('pm.')->middleware('role:pm')->group(function () {
        Route::get('/dashboard', function (DashboardMetricsService $metricsService) {
            return view('dashboard.pm', $metricsService->getMetrics(auth()->user(), 'pm'));
        })->name('dashboard');
    });

    // D. Role PMH (Project Manager Head) -> resources/views/dashboard/pmhead.blade.php
    Route::prefix('pmh')->name('pmh.')->middleware('role:pmh')->group(function () {
        Route::get('/dashboard', function (DashboardMetricsService $metricsService) {
            $metrics = $metricsService->getMetrics(auth()->user(), 'pmh');

            $latestReviews = \App\Models\ChangeRequest::with(['client', 'project', 'user'])
                ->visibleForRole('pmh')
                ->whereIn(\Illuminate\Support\Facades\DB::raw("LOWER(COALESCE(status, ''))"), ['awaiting_pmh', 'review_pmh', 'awaiting_golive_validation'])
                ->latest()
                ->take(6)
                ->get();

            return view('dashboard.pmhead', array_merge($metrics, compact('latestReviews')));
        })->name('dashboard');
        Route::get('/change-requests', [ChangeRequestController::class, 'index'])->name('change-requests');
        Route::get('/persetujuan', [ChangeRequestController::class, 'index'])->name('persetujuan');
        Route::get('/development', [ChangeRequestController::class, 'index'])->name('development');
        Route::get('/golive', [ChangeRequestController::class, 'index'])->name('golive');
        Route::get('/outstanding-payment', [\App\Http\Controllers\InvoiceController::class, 'outstandingPayment'])->name('outstanding-payment');
        Route::post('/outstanding-payment/{invoice}/assist', [\App\Http\Controllers\InvoiceController::class, 'assistOutstandingPayment'])->name('outstanding-payment.assist');
        Route::get('/outstanding-payment/export', [\App\Http\Controllers\InvoiceController::class, 'exportOutstandingPayment'])->name('outstanding-payment.export');

        Route::get('/notifications', function () {
            return redirect()->route('notifications.index');
        })->name('notifications');

        Route::get('/review/{changeRequest}', function (\App\Models\ChangeRequest $changeRequest) {
            $changeRequest->load(['client', 'project.pm.pegawai', 'project.pms.pegawai', 'pm.pegawai', 'pms.pegawai', 'user', 'invoices.changeRequestGrs', 'invoices.grs', 'grs.invoices']);
            return view('pmhead.review', compact('changeRequest'));
        })->name('review');

        Route::post('/review/{changeRequest}/decision', function (\Illuminate\Http\Request $request, \App\Models\ChangeRequest $changeRequest) {
            if (!in_array(strtolower((string) $changeRequest->status), ['awaiting_pmh', 'review_pmh'], true)) {
                return redirect()->route('change-requests.show', $changeRequest)
                    ->withErrors(['status' => 'Change Request belum diverifikasi oleh PM sehingga belum dapat divalidasi oleh PM Head.'])
                    ->with('error', 'Change Request belum diverifikasi oleh PM sehingga belum dapat divalidasi oleh PM Head.');
            }

            $user = auth()->user();
            $action = $request->input('action', 'approve');
            $notes = $request->input('catatan_approval');

            if ($action === 'approve') {
                $changeRequest->statusLogNotes = $notes ?: 'Disetujui oleh PM Head';
                $changeRequest->update([
                    'status' => 'validated',
                    'catatan_approval' => $notes ?: 'Disetujui oleh PM Head',
                    'pmh_approved_by' => $user->id,
                    'pmh_approved_at' => now(),
                    'reject_reason' => null,
                ]);

                // Kirim notifikasi ke seluruh PM (1-2 PM) penanggung jawab proyek/CR
                $pmUsers = $changeRequest->assignedPms();
                if ($pmUsers->isEmpty()) {
                    $fallbackPm = \App\Models\User::where('role', 'pm')->first();
                    $pmUsers = $fallbackPm ? collect([$fallbackPm]) : collect();
                }

                foreach ($pmUsers as $pmUser) {
                    \App\Models\Notification::create([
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

                // Kirim notifikasi ke Presales bahwa CR sudah disetujui PM Head dan siap Quotation
                $presalesUsers = \App\Models\User::where('role', 'presales')->get();
                foreach ($presalesUsers as $psUser) {
                    \App\Models\Notification::firstOrCreate(
                        [
                            'user_id' => $psUser->id,
                            'change_request_id' => $changeRequest->id,
                            'category' => 'Quotation CR',
                        ],
                        [
                            'target_role' => 'presales',
                            'title' => 'CR Siap Dibuatkan Quotation',
                            'message' => 'CR "' . $changeRequest->judul . '" (' . $changeRequest->kode_cr . ') telah disetujui PM Head dan siap dilanjutkan ke tahap Quotation.',
                            'type' => 'info',
                            'action_url' => route('presales.review', $changeRequest->id),
                            'is_read' => false,
                        ]
                    );
                }

                return redirect()->route('change-requests.show', $changeRequest)
                    ->with('success', 'Change Request "' . $changeRequest->judul . '" berhasil disetujui dan divalidasi oleh PM Head.');
            }

            // Validasi alasan jika ditolak/dibatalkan (mandatory)
            $trimmedNotes = trim($notes ?? '');
            if (empty($trimmedNotes)) {
                return redirect()->route('change-requests.show', $changeRequest)
                    ->withInput()
                    ->with('error', 'Alasan penolakan / pembatalan wajib diisi pada catatan CR Notes!');
            }

            $changeRequest->statusLogNotes = $trimmedNotes;
            $changeRequest->update([
                'status' => 'ditolak',
                'reject_reason' => $trimmedNotes,
                'catatan_revisi' => $trimmedNotes,
                'catatan_approval' => null,
                'pmh_approved_at' => null,
                'pmh_approved_by' => null,
            ]);

            // Kirim notifikasi penolakan / revisi ke seluruh PM (1-2 PM) penanggung jawab proyek/CR
            $pmUsers = $changeRequest->assignedPms();
            if ($pmUsers->isEmpty()) {
                $fallbackPm = \App\Models\User::where('role', 'pm')->first();
                $pmUsers = $fallbackPm ? collect([$fallbackPm]) : collect();
            }

            foreach ($pmUsers as $pmUser) {
                \App\Models\Notification::create([
                    'user_id' => $pmUser->id,
                    'change_request_id' => $changeRequest->id,
                    'category' => 'Revisi PM Head',
                    'target_role' => null,
                    'title' => 'Change Request Dikembalikan untuk Revisi',
                    'message' => 'CR "' . $changeRequest->judul . '" (' . $changeRequest->kode_cr . ') dikembalikan oleh PM Head untuk revisi. Alasan: ' . $trimmedNotes,
                    'type' => 'warning',
                    'action_url' => route('change-requests.show', $changeRequest->id),
                    'is_read' => false,
                ]);
            }

            return redirect()->route('change-requests.show', $changeRequest)
                ->with('warning', 'Change Request "' . $changeRequest->judul . '" berhasil ditolak / dikembalikan untuk revisi.');
        })->name('decision');
    });

    // E. Role Presales -> resources/views/dashboard/presales.blade.php
    Route::prefix('presales')->name('presales.')->middleware('role:presales')->group(function () {
        Route::get('/dashboard', function (\Illuminate\Http\Request $request, DashboardMetricsService $metricsService) {
            $clientId = $request->filled('client_id') ? (int) $request->query('client_id') : null;
            $projectId = $request->filled('project_id') ? (int) $request->query('project_id') : null;
            $year = $request->query('year');

            return view('dashboard.presales', $metricsService->getPresalesDashboardData(auth()->user(), $clientId, $projectId, $year));
        })->name('dashboard');
        Route::get('/change-requests', [ChangeRequestController::class, 'index'])->name('change-requests');
        Route::get('/persetujuan', [ChangeRequestController::class, 'index'])->name('persetujuan');
        Route::get('/development', [ChangeRequestController::class, 'index'])->name('development');
        Route::get('/golive', [ChangeRequestController::class, 'index'])->name('golive');
        Route::get('/notifications', function () {
            return redirect()->route('notifications.index');
        })->name('notifications');
        Route::get('/review/{changeRequest}', function (\App\Models\ChangeRequest $changeRequest) {
            $changeRequest->load(['client.pics', 'project.pm.pegawai', 'project.pms.pegawai', 'pm.pegawai', 'pms.pegawai', 'user', 'invoices.changeRequestGrs', 'invoices.grs', 'grs.invoices']);
            return view('presales.review', compact('changeRequest'));
        })->name('review');
    });

    // Invoice / Pembayaran Termin & GR Documents
    Route::post('/invoices', [\App\Http\Controllers\InvoiceController::class, 'store'])->middleware('role:presales')->name('invoices.store');
    Route::post('/change-requests/{changeRequest}/grs', [\App\Http\Controllers\InvoiceController::class, 'saveGrDocuments'])->middleware('role:presales')->name('change-requests.grs.save');
    Route::post('/change-requests/{changeRequest}/grs/item', [\App\Http\Controllers\InvoiceController::class, 'upsertGrDocument'])->middleware('role:presales')->name('change-requests.grs.upsert');
    Route::delete('/change-requests/{changeRequest}/grs/{gr}', [\App\Http\Controllers\InvoiceController::class, 'deleteGrDocument'])->middleware('role:presales')->name('change-requests.grs.destroy');
    Route::get('/change-requests/{changeRequest}/grs/{gr}/view', [\App\Http\Controllers\InvoiceController::class, 'viewCrGrDocument'])->name('change-requests.grs.view');
    Route::post('/invoices/{invoice}/documents', [\App\Http\Controllers\InvoiceController::class, 'uploadDocuments'])->middleware('role:presales')->name('invoices.documents.upload');
    Route::get('/invoices/{invoice}/documents/{type}', [\App\Http\Controllers\InvoiceController::class, 'viewDocument'])->name('invoices.documents.view');

    // ── 5. CHANGE REQUESTS (Index, Create, Store, Show, Edit, Update, Destroy, DevBoard) ──
    Route::get('/change-requests', [ChangeRequestController::class, 'index'])->name('change-requests.index');
    Route::get('/change-requests/create', [ChangeRequestController::class, 'create'])->middleware('role:client,pm,admin')->name('change-requests.create');
    Route::post('/change-requests', [ChangeRequestController::class, 'store'])->middleware('role:client,pm,admin')->name('change-requests.store');
    Route::get('/change-requests/{changeRequest}', [ChangeRequestController::class, 'show'])->name('change-requests.show');
    Route::get('/change-requests/{changeRequest}/edit', [ChangeRequestController::class, 'edit'])->middleware('role:client,pm,admin')->name('change-requests.edit');
    Route::put('/change-requests/{changeRequest}', [ChangeRequestController::class, 'update'])->middleware('role:client,pm,admin')->name('change-requests.update');
    Route::delete('/change-requests/{changeRequest}', [ChangeRequestController::class, 'destroy'])->middleware('role:client,pm,admin')->name('change-requests.destroy');
    Route::get('/dev-board', [ChangeRequestController::class, 'devboard'])->name('change-requests.devboard');
    Route::post('/change-requests/{changeRequest}/analysis', [ChangeRequestController::class, 'storeAnalysis'])->middleware('role:pm')->name('change-requests.analysis');
    Route::post('/change-requests/{changeRequest}/quotation', [ChangeRequestController::class, 'storeQuotation'])->middleware('role:presales')->name('change-requests.quotation');
    Route::post('/change-requests/{changeRequest}/approve-pmh', [ChangeRequestController::class, 'approvePmh'])->middleware('role:pmh')->name('change-requests.approve-pmh');
    Route::post('/change-requests/{changeRequest}/status', [ChangeRequestController::class, 'updateStatus'])->middleware('role:pm')->name('change-requests.update-status');
    Route::post('/change-requests/{changeRequest}/sequential-status', [ChangeRequestController::class, 'updateStatus'])->middleware('role:pm')->name('change-requests.sequential-status');
    Route::post('/change-requests/{changeRequest}/quotation/save', [ChangeRequestController::class, 'storeQuotation'])->middleware('role:presales')->name('change-requests.quotation.save');
    Route::post('/change-requests/{changeRequest}/quotation/client', function (\Illuminate\Http\Request $request, \App\Models\ChangeRequest $changeRequest) {
        $changeRequest->update(['status' => 'development']);
        return redirect()->back()->with('success', 'Penawaran harga telah disetujui. CR masuk ke tahap pengerjaan (Development).');
    })->middleware('role:client,presales')->name('change-requests.quotation.client');
    Route::get('/change-requests/{changeRequest}/initial-file', function (\App\Models\ChangeRequest $changeRequest) {
        $user = auth()->user();
        if ($user && $user->isClient()) {
            $cid = optional($user->clientPic)->client_id;
            if (($cid && (int) $changeRequest->client_id !== (int) $cid) || (!$cid && (int) $changeRequest->user_id !== (int) $user->id)) {
                abort(403, 'Anda tidak memiliki akses ke dokumen Change Request perusahaan lain.');
            }
        }
        if ($changeRequest->dokumen_cr && \Illuminate\Support\Facades\Storage::disk('public')->exists($changeRequest->dokumen_cr)) {
            return \Illuminate\Support\Facades\Storage::disk('public')->response($changeRequest->dokumen_cr);
        }
        return back()->with('error', 'Dokumen CR belum diunggah atau tidak ditemukan.');
    })->name('change-requests.initial-file');
    Route::get('/change-requests/export/excel', function (\Illuminate\Http\Request $request) {
        $crs = \App\Models\ChangeRequest::all();
        return response()->streamDownload(function () use ($crs) {
            $handle = fopen('php://output', 'w');
            fputcsv($handle, ['Kode CR', 'Judul', 'Klien', 'Status', 'Tanggal Pengajuan']);
            foreach ($crs as $cr) {
                fputcsv($handle, [
                    $cr->kode_cr,
                    $cr->judul,
                    $cr->client?->company ?? $cr->klien ?? '-',
                    $cr->statusLabel(),
                    $cr->created_at?->format('Y-m-d') ?? '-',
                ]);
            }
            fclose($handle);
        }, 'laporan-cr-' . date('Ymd-His') . '.csv');
    })->name('change-requests.export.excel');
    Route::get('/change-requests/export/pdf', function () {
        return redirect()->back()->with('info', 'Laporan PDF sedang disiapkan.');
    })->name('change-requests.export.pdf');

    // Switch Role (PMH <-> PM)
    Route::match(['get', 'post'], '/switch-role', [AuthController::class, 'switchRole'])->name('switch.role');

    // Profile & Pengaturan
    Route::get('/profile', [AuthController::class, 'profile'])->name('profile');
    Route::get('/profile/view', [AuthController::class, 'profile'])->name('profile.index');
    Route::post('/profile/password', [AuthController::class, 'profile'])->name('profile.password');

    // Notifikasi
    Route::get('/notifications', [NotificationController::class, 'index'])->name('notifications.index');
    Route::get('/notifications/{id}/go', [NotificationController::class, 'go'])->name('notifications.go');
    Route::post('/notifications/mark-all-read', [NotificationController::class, 'markAllRead'])->name('notifications.markAllRead');
    Route::post('/notifications/clear-read', [NotificationController::class, 'clearRead'])->name('notifications.clearRead');
    Route::post('/notifications/{id}/read', [NotificationController::class, 'markAsRead'])->name('notifications.markAsRead');
    Route::delete('/notifications/{id}', [NotificationController::class, 'destroy'])->name('notifications.destroy');

    // Master Data Aliases (Kompatibilitas Tautan Lama)
    Route::prefix('master')->name('master.')->group(function () {
        Route::resource('clients', ClientController::class);
        Route::resource('pegawai', AdminPegawaiController::class);
        Route::resource('projects', ProjectController::class);
        Route::get('status', [MasterStatusController::class, 'index'])->name('status.index');
        Route::post('status', [MasterStatusController::class, 'store'])->name('status.store');
        Route::put('status/{status}', [MasterStatusController::class, 'update'])->name('status.update');
    });

});
