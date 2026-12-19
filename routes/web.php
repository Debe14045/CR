<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\AdminController;
use App\Http\Controllers\ClientController;
use App\Http\Controllers\AdminPegawaiController;
use App\Http\Controllers\ProjectController;
use App\Http\Controllers\ChangeRequestController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\InvoiceController;
use App\Http\Controllers\PMHeadController;
use App\Http\Controllers\PasswordResetController;
use App\Services\DashboardMetricsService;

/*
|--------------------------------------------------------------------------
| Web Routes
|--------------------------------------------------------------------------
*/

// Parameter ID harus angka: PostgreSQL menolak teks pada kolom bigint (500), jadi cukup dijawab 404.
foreach (['changeRequest', 'invoice', 'client', 'project', 'pegawai', 'id'] as $parameter) {
    Route::pattern($parameter, '[0-9]{1,18}');
}

// 1. Landing Page Utama
Route::get('/', function () {
    return view('welcome');
})->name('welcome');

// 2. Rute Autentikasi (Login & Logout)
Route::get('/login', [AuthController::class, 'showLoginForm'])->name('login');
Route::post('/login', [AuthController::class, 'login']);
Route::post('/logout', [AuthController::class, 'logout'])->name('logout');

// Pemulihan password lewat email
Route::middleware('guest')->group(function () {
    Route::get('/forgot-password', [PasswordResetController::class, 'request'])->name('password.request');
    Route::post('/forgot-password', [PasswordResetController::class, 'email'])->name('password.email');
    Route::get('/reset-password/{token}', [PasswordResetController::class, 'reset'])->name('password.reset');
    Route::post('/reset-password', [PasswordResetController::class, 'update'])->name('password.update');
});

// 3. Rute Terproteksi Middleware Auth
// Peran di luar daftar ditolak; route tertentu mempersempitnya lagi lewat middleware `role:` atau policy.
Route::middleware(['auth', 'active', 'role:admin,client,pm,pmh,presales'])->group(function () {
    
    // Rute Redirect Universal (Dicari oleh AuthController setelah berhasil login)
    Route::get('/dashboard', function () {
        $user = auth()->user();
        
        $role = $user->activeRole();

        // Pesan sukses (mis. ganti peran) harus bertahan melewati redirect ini.
        session()->reflash();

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
        Route::resource('pegawai', AdminPegawaiController::class)->except('show');
        Route::post('pegawai/{pegawai}/toggle-status', [AdminPegawaiController::class, 'toggleStatus'])->name('pegawai.toggle-status');
        Route::resource('projects', ProjectController::class)->except('show');
    });

    // B. Role Client -> resources/views/dashboard/client.blade.php
    Route::prefix('client')->name('client.')->middleware('role:client')->group(function () {
        Route::get('/dashboard', function (DashboardMetricsService $metricsService) {
            return view('dashboard.client', $metricsService->getMetrics(auth()->user(), 'client'));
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

            $latestReviews = \App\Models\ChangeRequest::with(['client', 'project.pm'])
                ->whereIn('status', ['awaiting_pmh', 'review_pmh'])
                ->latest()
                ->take(6)
                ->get();

            return view('dashboard.pmhead', array_merge($metrics, compact('latestReviews')));
        })->name('dashboard');
        Route::get('/change-requests', [ChangeRequestController::class, 'index'])->name('change-requests');
        Route::get('/persetujuan', [ChangeRequestController::class, 'index'])->name('persetujuan');
        Route::get('/development', [ChangeRequestController::class, 'index'])->name('development');
        Route::get('/golive', [ChangeRequestController::class, 'index'])->name('golive');
        Route::get('/outstanding-payment', [PMHeadController::class, 'outstandingPayment'])->name('outstanding-payment');
        Route::get('/outstanding-payment/export', [PMHeadController::class, 'exportOutstandingPayment'])->name('outstanding-payment.export');
        Route::post('/outstanding-payment/{invoice}/assist', [PMHeadController::class, 'assistCollection'])->name('outstanding-payment.assist');

        Route::get('/notifications', function () {
            return redirect()->route('notifications.index');
        })->name('notifications');

        Route::get('/review/{changeRequest}', [PMHeadController::class, 'review'])->name('review');
        Route::post('/review/{changeRequest}/decision', [ChangeRequestController::class, 'decide'])->name('decision');
    });

    // E. Role Presales -> resources/views/dashboard/presales.blade.php
    Route::prefix('presales')->name('presales.')->middleware('role:presales')->group(function () {
        Route::get('/dashboard', function (DashboardMetricsService $metricsService) {
            return view('dashboard.presales', $metricsService->getMetrics(auth()->user(), 'presales'));
        })->name('dashboard');
        Route::get('/change-requests', [ChangeRequestController::class, 'index'])->name('change-requests');
        Route::get('/persetujuan', [ChangeRequestController::class, 'index'])->name('persetujuan');
        Route::get('/development', [ChangeRequestController::class, 'index'])->name('development');
        Route::get('/golive', [ChangeRequestController::class, 'index'])->name('golive');
        Route::get('/notifications', function () {
            return redirect()->route('notifications.index');
        })->name('notifications');
        Route::get('/review/{changeRequest}', function (\App\Models\ChangeRequest $changeRequest) {
            \Illuminate\Support\Facades\Gate::authorize('view', $changeRequest);
            $changeRequest->load(['client.pics', 'project.pm.pegawai', 'project.pms.pegawai', 'pm.pegawai', 'pms.pegawai', 'user', 'invoices']);
            return view('presales.review', compact('changeRequest'));
        })->name('review');
    });

    // Invoice / Pembayaran Termin & GR Documents
    Route::post('/invoices/{invoice}/issue', [InvoiceController::class, 'issue'])->middleware('role:presales,admin')->name('invoices.issue');
    Route::get('/invoices/{invoice}/pdf', [InvoiceController::class, 'pdf'])->name('invoices.pdf');
    Route::post('/invoices/{invoice}/documents', [InvoiceController::class, 'uploadDocuments'])->name('invoices.documents.upload');
    Route::get('/invoices/{invoice}/documents/{type}', [InvoiceController::class, 'viewDocument'])->name('invoices.documents.view');

    // ── 5. CHANGE REQUESTS (Index, Create, Store, Show, Edit, Update, Destroy, DevBoard) ──
    // Ekspor (didefinisikan sebelum rute {changeRequest} agar tidak tertangkap sebagai ID)
    Route::get('/change-requests/export/excel', [ChangeRequestController::class, 'exportExcel'])->name('change-requests.export.excel');
    Route::get('/change-requests/export/pdf', [ChangeRequestController::class, 'exportPdf'])->name('change-requests.export.pdf');

    Route::get('/change-requests', [ChangeRequestController::class, 'index'])->name('change-requests.index');
    Route::middleware('role:client,pm,admin')->group(function () {
        Route::get('/change-requests/create', [ChangeRequestController::class, 'create'])->name('change-requests.create');
        Route::post('/change-requests', [ChangeRequestController::class, 'store'])->name('change-requests.store');
    });
    Route::get('/change-requests/{changeRequest}', [ChangeRequestController::class, 'show'])->name('change-requests.show');
    Route::get('/change-requests/{changeRequest}/edit', [ChangeRequestController::class, 'edit'])->name('change-requests.edit');
    Route::put('/change-requests/{changeRequest}', [ChangeRequestController::class, 'update'])->name('change-requests.update');
    Route::delete('/change-requests/{changeRequest}', [ChangeRequestController::class, 'destroy'])->name('change-requests.destroy');
    Route::get('/dev-board', [ChangeRequestController::class, 'devboard'])->middleware('role:pm,pmh,admin')->name('change-requests.devboard');
    Route::post('/change-requests/{changeRequest}/analysis', [ChangeRequestController::class, 'storeAnalysis'])->middleware('role:pm,admin')->name('change-requests.analysis');
    Route::post('/change-requests/{changeRequest}/quotation', [ChangeRequestController::class, 'storeQuotation'])->middleware('role:presales,admin')->name('change-requests.quotation');
    Route::post('/change-requests/{changeRequest}/quotation/save', [ChangeRequestController::class, 'storeQuotation'])->middleware('role:presales,admin')->name('change-requests.quotation.save');
    Route::post('/change-requests/{changeRequest}/quotation/client', [ChangeRequestController::class, 'acceptQuotation'])->middleware('role:client,admin')->name('change-requests.quotation.client');
    Route::post('/change-requests/{changeRequest}/approve-pmh', [ChangeRequestController::class, 'approvePmh'])->middleware('role:pmh')->name('change-requests.approve-pmh');
    Route::post('/change-requests/{changeRequest}/status', [ChangeRequestController::class, 'updateStatus'])->middleware('role:pm,pmh,admin')->name('change-requests.update-status');
    Route::post('/change-requests/{changeRequest}/sequential-status', [ChangeRequestController::class, 'updateStatus'])->middleware('role:pm,pmh,admin')->name('change-requests.sequential-status');
    Route::get('/change-requests/{changeRequest}/initial-file', [ChangeRequestController::class, 'file'])->name('change-requests.initial-file');
    Route::get('/change-requests/{changeRequest}/files/{type}', [ChangeRequestController::class, 'file'])
        ->whereIn('type', ['dokumen_cr', 'dokumen_lainnya', 'solution_paper_file', 'quotation_file', 'berita_acara_file'])
        ->name('change-requests.file');

    // Switch Role (PMH <-> PM)
    Route::post('/switch-role', [AuthController::class, 'switchRole'])->middleware('role:pmh,pm')->name('switch.role');

    // Profile & Pengaturan
    Route::get('/profile', [AuthController::class, 'profile'])->name('profile');
    Route::get('/profile/view', [AuthController::class, 'profile'])->name('profile.index');
    Route::post('/profile/password', [AuthController::class, 'updatePassword'])->middleware('throttle:10,1')->name('profile.password');

    // Notifikasi
    Route::get('/notifications', [NotificationController::class, 'index'])->name('notifications.index');
    Route::get('/notifications/{id}/go', [NotificationController::class, 'go'])->name('notifications.go');
    Route::post('/notifications/mark-all-read', [NotificationController::class, 'markAllRead'])->name('notifications.markAllRead');
    Route::post('/notifications/clear-read', [NotificationController::class, 'clearRead'])->name('notifications.clearRead');
    Route::post('/notifications/{id}/read', [NotificationController::class, 'markAsRead'])->name('notifications.markAsRead');
    Route::delete('/notifications/{id}', [NotificationController::class, 'destroy'])->name('notifications.destroy');

    // Master Data Aliases (Kompatibilitas Tautan Lama)
    Route::prefix('master')->name('master.')->middleware('role:admin')->group(function () {
        Route::resource('clients', ClientController::class);
        Route::resource('pegawai', AdminPegawaiController::class)->except('show');
        Route::resource('projects', ProjectController::class)->except('show');
    });

});
