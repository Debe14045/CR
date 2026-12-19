<?php

namespace App\Http\Controllers;

use App\Http\Requests\PMHead\ValidateDecisionRequest;
use App\Http\Requests\SaveChangeRequestRequest;
use App\Http\Requests\StoreAnalysisRequest;
use App\Http\Requests\StoreQuotationRequest;
use App\Http\Requests\UpdateStatusRequest;
use App\Models\ChangeRequest;
use App\Models\Client;
use App\Models\Project;
use App\Services\ChangeRequestWorkflowService;
use App\Services\DashboardMetricsService;
use App\Services\QuotationService;
use App\Services\SubmissionService;
use App\Support\Attachments;
use App\Support\Csv;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;

class ChangeRequestController extends Controller
{
    /** DomPDF memakai sekitar 100 MB untuk 250 baris; tanpa batas, laporan besar kehabisan memori. */
    private const MAX_PDF_ROWS = 250;

    public function index(Request $request, DashboardMetricsService $metricsService)
    {
        $user = auth()->user();
        $viewMode = $request->query('view', 'total');

        $query = ChangeRequest::with(['client', 'project', 'user'])->visibleTo($user);

        // Filter Draft vs Non-Draft
        if ($viewMode === 'draft') {
            $query->where('status', 'draft');
            // Draft milik pegawai internal hanya terlihat oleh pembuatnya (admin dapat melihat semua)
            if ($user && !$user->isClient() && !$user->isAdmin()) {
                $query->where('user_id', $user->id);
            }
        } else {
            // "Semua CR" dan tab alur lainnya hanya untuk CR yang sudah diajukan (bukan draft)
            if (is_string($request->input('status')) && $request->filled('status')) {
                $statusInput = strtolower($request->input('status'));
                if (in_array($statusInput, ['analisa', 'analysis', 'dianalisis', 'awaiting_pm'])) {
                    $query->whereIn('status', ['analisa', 'analysis', 'dianalisis', 'awaiting_pm']);
                } elseif (in_array($statusInput, ['development', 'develop', 'dikerjakan'])) {
                    $query->whereIn('status', ['development', 'develop', 'dikerjakan']);
                } elseif (in_array($statusInput, ['uat', 'sit'])) {
                    $query->whereIn('status', ['uat', 'sit']);
                } elseif (in_array($statusInput, ['golive', 'go-live', 'go_live', 'selesai'])) {
                    $query->whereIn('status', ['golive', 'selesai', 'invoicing']);
                } else {
                    $query->where('status', $statusInput);
                }
            } else {
                $query->where('status', '!=', 'draft');
            }

            if ($viewMode === 'development') {
                $query->whereIn('status', ['development', 'dikerjakan']);
            } elseif ($viewMode === 'uat') {
                $query->whereIn('status', ['uat', 'sit']);
            } elseif ($viewMode === 'golive') {
                $query->whereIn('status', ['golive', 'selesai', 'invoicing']);
            }
        }

        $changeRequests = $query
            ->search($this->searchTerm($request))
            ->sorted($request->query('sort'), $request->query('dir'))
            ->paginate($this->perPage($request))
            ->withQueryString();

        $dashboardMetrics = [];
        if ($viewMode === 'dashboard') {
            $activeRole = $user->isPm() ? 'pm' : $user->role;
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
        $this->authorize('create', ChangeRequest::class);

        $user = auth()->user();

        if ($user->isClient()) {
            // Jika Klien, HANYA ambil proyek perusahaannya sendiri
            // Klien hanya dapat memilih proyek milik perusahaannya sendiri (tanpa fallback ke klien lain)
            $client = $user->clientPic?->client ?: $user->client;
            $clients = $client ? collect([$client]) : collect();
            $clientId = $client?->id;
            $projects = $clientId ? Project::active()->with('client')->where('client_id', $clientId)->orderBy('nama_proyek')->get() : collect();
        } elseif ($user->isPm() || $user->isAdmin()) {
            // Jika PM atau Admin, bisa memilih seluruh master klien dan memfilter proyek per klien
            $clients = Client::with(['projects', 'pics'])->orderBy('company')->get();
            $projects = Project::active()->with('client')->orderBy('nama_proyek')->get();
            $client = $clients->first();
        } else {
            abort(403, 'Unauthorized action.');
        }

        return view('cr.create', compact('projects', 'clients', 'client'));
    }

    // Simpan pengajuan CR baru (klien, PM, dan admin)
    public function store(SaveChangeRequestRequest $request, SubmissionService $submissions)
    {
        return $this->saveSubmission($request, $submissions, 'Draft Change Request berhasil disimpan.');
    }

    public function update(SaveChangeRequestRequest $request, ChangeRequest $changeRequest, SubmissionService $submissions)
    {
        $message = $changeRequest->status === 'draft' ? null : 'Change Request berhasil diperbarui.';

        return $this->saveSubmission($request, $submissions, 'Draft Change Request berhasil diperbarui.', $message);
    }

    private function saveSubmission(SaveChangeRequestRequest $request, SubmissionService $submissions, string $draftMessage, ?string $submitMessage = null)
    {
        $isDraft = $request->isDraft();
        $submissions->save($request);

        return redirect()
            ->route('change-requests.index', $isDraft ? ['view' => 'draft'] : [])
            ->with('success', $isDraft ? $draftMessage : ($submitMessage ?? 'Change Request berhasil diajukan.'));
    }

    public function show(ChangeRequest $changeRequest)
    {
        $this->authorize('view', $changeRequest);

        $changeRequest->load(['client.pics', 'project.pm.pegawai', 'project.pms.pegawai', 'pm.pegawai', 'pms.pegawai', 'user', 'invoices']);
        // Tampilan ditentukan dari role akun, bukan dari parameter URL.
        $user = auth()->user();

        if ($user->isRole('pmh')) {
            return view('pmhead.review', compact('changeRequest'));
        }

        if ($user->isPresales()) {
            return view('presales.review', compact('changeRequest'));
        }

        return view('cr.show', compact('changeRequest'));
    }

    public function edit(ChangeRequest $changeRequest)
    {
        $this->authorize('update', $changeRequest);

        $user = auth()->user();

        if ($user->isClient()) {
            $client = $user->clientPic?->client ?: ($user->client ?: $changeRequest->client);
            $clientId = $client?->id ?? $changeRequest->client_id;
            $projects = $clientId ? Project::active()->with('client')->where('client_id', $clientId)->orderBy('nama_proyek')->get() : collect();
            $clients = $client ? collect([$client]) : collect();
        } else {
            $clients = Client::with(['projects', 'pics'])->orderBy('company')->get();
            $projects = Project::active()->with('client')->orderBy('nama_proyek')->get();
            $client = $changeRequest->client ?: ($changeRequest->client_id ? Client::find($changeRequest->client_id) : $clients->first());
        }

        $isEdit = true;
        return view('cr.create', compact('projects', 'clients', 'client', 'changeRequest', 'isEdit'));
    }

    public function destroy(ChangeRequest $changeRequest)
    {
        $this->authorize('delete', $changeRequest);

        if ($changeRequest->invoices()->exists()) {
            return redirect()->back()->with('error', 'Change Request tidak dapat dihapus karena sudah memiliki invoice.');
        }

        $isDraft = $changeRequest->status === 'draft';
        $changeRequest->delete();

        $redirectUrl = $isDraft 
            ? route('change-requests.index', ['view' => 'draft']) 
            : route('change-requests.index');

        return redirect($redirectUrl)->with('success', 'Change Request berhasil dihapus.');
    }

    public function devboard(Request $request)
    {
        $stageStatuses = [
            'analisa' => ['analisa', 'analysis', 'dianalisis', 'awaiting_pm'],
            'development' => ['development', 'develop', 'dikerjakan'],
            'sit' => ['sit'],
            'uat' => ['uat'],
            'training' => ['training'],
            'golive' => ['golive'],
        ];

        $baseQuery = ChangeRequest::query()->visibleTo($request->user());

        $stageStats = [];
        foreach ($stageStatuses as $key => $statuses) {
            $stageStats[$key] = (clone $baseQuery)->whereIn('status', $statuses)->count();
        }

        $selected = $request->query('status');
        $statuses = isset($stageStatuses[$selected])
            ? $stageStatuses[$selected]
            : array_merge(...array_values($stageStatuses));

        $changeRequests = (clone $baseQuery)
            ->with(['client', 'project'])
            ->whereIn('status', $statuses)
            ->latest('updated_at')
            ->paginate(10)
            ->withQueryString();

        return view('cr.dashboard.devboard', compact('changeRequests', 'stageStats'));
    }

    // PM mengisi estimasi mandays & solution paper lalu meneruskan ke PM Head
    public function storeAnalysis(StoreAnalysisRequest $request, ChangeRequest $changeRequest, ChangeRequestWorkflowService $workflow)
    {
        $workflow->submitAnalysis(
            $changeRequest,
            $request->safe()->except('solution_paper_file'),
            $request->file('solution_paper_file'),
        );

        return redirect()->route('change-requests.show', ['changeRequest' => $changeRequest->id, 'tab' => 'detail'])
            ->with('success', 'Verifikasi CR berhasil disimpan dan diajukan ke PM Head.');
    }

    // Presales mengisi quotation & termin pembayaran
    public function storeQuotation(StoreQuotationRequest $request, ChangeRequest $changeRequest, QuotationService $quotations)
    {
        $quotations->save($changeRequest, $request->quotation(), $request->termins(), $request->file('quotation_file'));

        return redirect()->back()->with('success', 'Data penawaran harga (Quotation) berhasil disimpan. CR telah dialihkan ke tahap Development dan notifikasi telah dikirimkan ke PM.');
    }

    // Keputusan PM Head: setujui, atau tolak / kembalikan untuk revisi
    public function decide(ValidateDecisionRequest $request, ChangeRequest $changeRequest, ChangeRequestWorkflowService $workflow)
    {
        $note = $request->input('catatan_approval');
        $redirect = redirect()->route('change-requests.show', $changeRequest);

        if ($request->input('action') === 'approve') {
            $workflow->approve($changeRequest, $request->user(), $note);

            return $redirect->with('success', 'Change Request "' . $changeRequest->judul . '" berhasil disetujui dan divalidasi oleh PM Head.');
        }

        $workflow->reject($changeRequest, $note);

        return $redirect->with('warning', 'Change Request "' . $changeRequest->judul . '" berhasil ditolak / dikembalikan untuk revisi.');
    }

    // Persetujuan cepat oleh PM Head
    public function approvePmh(Request $request, ChangeRequest $changeRequest, ChangeRequestWorkflowService $workflow)
    {
        $this->authorize('approve', $changeRequest);

        $workflow->approve($changeRequest, $request->user(), $request->validate(['catatan_approval' => 'nullable|string|max:2000'])['catatan_approval'] ?? null);

        return redirect()->back()->with('success', 'Change Request telah disetujui oleh PM Head.');
    }

    // Perbarui status pengerjaan (form Status CR & DevBoard)
    public function updateStatus(UpdateStatusRequest $request, ChangeRequest $changeRequest, ChangeRequestWorkflowService $workflow)
    {
        $workflow->updateStatus(
            $changeRequest,
            $request->input('status'),
            array_filter($request->safe()->only(['berita_acara_no', 'berita_acara_date', 'catatan_revisi', 'reject_reason'])),
            $request->input('catatan_status'),
            $request->file('berita_acara_file'),
        );

        return redirect()->back()->with('success', 'Status Change Request berhasil diperbarui menjadi: ' . $changeRequest->statusLabel());
    }

    // Klien menyetujui penawaran harga (quotation)
    public function acceptQuotation(ChangeRequest $changeRequest, ChangeRequestWorkflowService $workflow)
    {
        $this->authorize('acceptQuotation', $changeRequest);

        $workflow->acceptQuotation($changeRequest);

        return redirect()->back()->with('success', 'Penawaran harga telah disetujui. CR masuk ke tahap pengerjaan (Development).');
    }

    /** Lampiran CR dari disk privat. Nama kolom yang boleh diminta dibatasi di route. */
    public function file(ChangeRequest $changeRequest, string $type = 'dokumen_cr')
    {
        $this->authorize('view', $changeRequest);

        return Attachments::response($changeRequest->getAttribute($type))
            ?? back()->with('error', 'Dokumen CR belum diunggah atau tidak ditemukan.');
    }

    // Ekspor daftar CR ke CSV (Excel) — klien hanya mendapatkan CR milik perusahaannya
    public function exportExcel(Request $request)
    {
        $crs = ChangeRequest::with('client')
            ->visibleTo($request->user())
            ->latest()
            ->get();

        return response()->streamDownload(function () use ($crs) {
            $handle = fopen('php://output', 'w');
            fputcsv($handle, ['Kode CR', 'Judul', 'Klien', 'Status', 'Tanggal Pengajuan']);
            foreach ($crs as $cr) {
                fputcsv($handle, Csv::safe([
                    $cr->kode_cr,
                    $cr->judul,
                    $cr->client?->company ?? '-',
                    $cr->statusLabel(),
                    $cr->created_at?->format('Y-m-d') ?? '-',
                ]));
            }
            fclose($handle);
        }, 'laporan-cr-' . date('Ymd-His') . '.csv', [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    /**
     * Ekspor PDF Change Request.
     * - Dengan parameter `id`: cetak detail satu CR (hak akses mengikuti hak melihat CR).
     * - Tanpa parameter: laporan daftar CR (khusus role internal).
     */
    public function exportPdf(Request $request)
    {
        $user = $request->user();

        if ($request->filled('id')) {
            $changeRequest = ChangeRequest::with(['client', 'project', 'user', 'pm', 'pms', 'pmhApprover', 'invoices'])
                ->findOrFail($request->integer('id'));
            $this->authorize('view', $changeRequest);

            $pdf = Pdf::loadView('exports.change-request-detail-pdf', compact('changeRequest'))
                ->setPaper('a4', 'portrait');

            return $pdf->download('CR-' . preg_replace('/[^A-Za-z0-9\-]/', '_', (string) $changeRequest->kode_cr) . '.pdf');
        }

        $this->authorize('exportReport', ChangeRequest::class);

        $query = ChangeRequest::with(['client', 'project'])
            ->visibleTo($user)
            ->where('status', '!=', 'draft');

        if ($request->filled('status')) {
            $query->where('status', strtolower((string) $request->status));
        }

        $total = $query->count();
        $changeRequests = $query->latest()->limit(self::MAX_PDF_ROWS)->get();

        $pdf = Pdf::loadView('exports.change-requests-pdf', compact('changeRequests', 'total'))
            ->setPaper('a4', 'landscape');

        return $pdf->download('laporan-cr-' . date('Ymd-His') . '.pdf');
    }
}
