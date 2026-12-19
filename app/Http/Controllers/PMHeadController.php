<?php

namespace App\Http\Controllers;

use App\Models\ChangeRequest;
use App\Models\Invoice;
use App\Support\Csv;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

class PMHeadController extends Controller
{
    private const STATUS_UNPAID = 'BELUM BAYAR';
    private const STATUS_PAID = 'LUNAS';

    /**
     * Halaman Outstanding Payment PM Head (data riil dari tabel invoices).
     */
    public function outstandingPayment(Request $request)
    {
        $metrics = $this->paymentMetrics();
        $invoices = $this->paymentQuery($request)->paginate($this->perPage($request))->withQueryString();
        $payments = $this->paymentRows($invoices->getCollection(), $invoices->firstItem() ?? 1)->all();
        $totalData = $invoices->total();

        return view('pmhead.outstanding_payment', compact('metrics', 'invoices', 'payments', 'totalData'));
    }

    /**
     * Ekspor CSV Outstanding Payment (mengikuti filter, pencarian, dan urutan yang aktif).
     */
    public function exportOutstandingPayment(Request $request)
    {
        $rows = $this->paymentRows($this->paymentQuery($request)->get());

        $headers = [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="Rekap_Outstanding_Payment_' . date('Ymd_His') . '.csv"',
        ];

        $callback = function () use ($rows) {
            $file = fopen('php://output', 'w');
            fprintf($file, chr(0xEF) . chr(0xBB) . chr(0xBF)); // BOM UTF-8
            fputcsv($file, ['No', 'Pemohon', 'Judul CR', 'Kategori', 'Nilai (IDR)', 'Tgl Go-Live', 'Target Invoice', 'Tgl Invoice', 'Status', 'Catatan Penagihan', 'Didampingi Oleh']);

            foreach ($rows as $p) {
                fputcsv($file, Csv::safe([
                    $p['no'],
                    $p['pemohon'],
                    $p['judul_cr'],
                    $p['kategori'],
                    number_format((float) $p['nilai'], 0, ',', '.'),
                    $p['tgl_golive'],
                    $p['target_invoice'],
                    $p['tgl_invoice'],
                    $p['status'],
                    $p['catatan_penagihan'] ?? '-',
                    $p['pendamping'] ?? '-',
                ]));
            }
            fclose($file);
        };

        return response()->stream($callback, 200, $headers);
    }

    /**
     * Catat tindak lanjut PM Head atas tagihan yang sulit ditagih.
     */
    public function assistCollection(Request $request, Invoice $invoice)
    {
        if (!$invoice->isIssued() || $invoice->payment_status !== 'pending') {
            return back()->with('error', 'Bantuan penagihan hanya dapat dicatat untuk invoice yang sudah terbit dan belum dibayar.');
        }

        $validated = $request->validate([
            'catatan_penagihan' => 'required|string|max:1000',
        ], [
            'catatan_penagihan.required' => 'Catatan tindak lanjut penagihan wajib diisi.',
            'catatan_penagihan.max' => 'Catatan tindak lanjut penagihan maksimal 1.000 karakter.',
        ]);

        $invoice->update($validated + ['assisted_by' => $request->user()->id, 'assisted_at' => now()]);

        return back()->with('success', 'Catatan bantuan penagihan berhasil disimpan.');
    }

    /**
     * Halaman review CR khusus PM Head.
     */
    public function review(ChangeRequest $changeRequest)
    {
        $this->authorize('view', $changeRequest);

        $changeRequest->load(['client', 'project.pm.pegawai', 'project.pms.pegawai', 'pm.pegawai', 'pms.pegawai', 'user', 'invoices']);

        return view('pmhead.review', compact('changeRequest'));
    }

    // ── Helpers ───────────────────────────────────────────────

    /**
     * Query dasar invoice yang masuk perhitungan outstanding payment (invoice dibatalkan diabaikan).
     */
    private function baseInvoiceQuery(): Builder
    {
        return Invoice::query()
            ->where('invoices.payment_status', '!=', 'cancelled');
    }

    /**
     * Invoice sesuai filter `status`, kata kunci `search`, serta urutan `sort` & `dir` dari URL.
     */
    private function paymentQuery(Request $request): Builder
    {
        $search = $this->searchTerm($request);
        $column = match ($request->query('sort')) {
            'pemohon' => 'clients.company',
            'judul' => 'change_requests.judul',
            'nilai' => 'invoices.nominal',
            'golive' => 'change_requests.berita_acara_date',
            'target' => 'invoices.planned_payment_date',
            'invoice' => 'invoices.invoice_date',
            'status' => 'invoices.payment_status',
            default => null,
        };

        // JOIN hanya bila kolom CR / klien dipakai. Kuncinya wajib diisi, jadi INNER JOIN tidak menghilangkan baris.
        $query = $this->baseInvoiceQuery()
            ->select('invoices.*')
            ->when($search || ($column && !str_starts_with($column, 'invoices.')), fn (Builder $q) => $q
                ->join('change_requests', 'change_requests.id', '=', 'invoices.change_request_id')
                ->join('clients', 'clients.id', '=', 'change_requests.client_id'))
            ->with(['changeRequest.client', 'changeRequest.project', 'assistant']);

        $status = $request->input('status');
        $paymentStatus = match (is_string($status) ? strtoupper(trim($status)) : '') {
            self::STATUS_PAID => 'paid',
            self::STATUS_UNPAID => 'pending',
            default => null,
        };
        if ($paymentStatus) {
            $query->where('invoices.payment_status', $paymentStatus);
        }

        if ($search) {
            $query->where(fn (Builder $q) => $q
                ->whereLike('change_requests.judul', "%{$search}%")
                ->orWhereLike('change_requests.kode_cr', "%{$search}%")
                ->orWhereLike('clients.company', "%{$search}%")
                ->orWhereLike('invoices.invoice_number', "%{$search}%"));
        }

        if ($column) {
            $query->orderBy($column, $request->query('dir') === 'desc' ? 'desc' : 'asc');
        } else {
            // Bawaan: yang belum dibayar dan paling dekat jatuh tempo lebih dulu.
            $query->orderByRaw("CASE WHEN invoices.payment_status = 'pending' THEN 0 ELSE 1 END")
                ->orderByRaw('invoices.planned_payment_date IS NULL')
                ->orderBy('invoices.planned_payment_date');
        }

        return $query->orderBy('invoices.id');
    }

    /**
     * Baris tabel outstanding payment dalam format yang dipakai view & ekspor CSV.
     */
    private function paymentRows(Collection $invoices, int $firstNumber = 1): Collection
    {
        return $invoices->values()->map(function (Invoice $invoice, int $index) use ($firstNumber) {
            $cr = $invoice->changeRequest;
            $company = $cr?->client?->company ?: ($cr?->user?->name ?: '-');

            return [
                'no' => $firstNumber + $index,
                'invoice_id' => $invoice->id,
                'change_request_id' => $cr?->id,
                'avatar' => $this->initials($company),
                'pemohon' => $company,
                'judul_cr' => trim(($cr?->judul ?: '-') . ($invoice->term_name ? ' — ' . $invoice->term_name : '')),
                'kategori' => $cr?->project?->nama_proyek ?: '-',
                'nilai' => (float) $invoice->nominal,
                'tgl_golive' => $this->formatDate($cr?->berita_acara_date),
                'target_invoice' => $this->formatDate($invoice->planned_payment_date),
                'tgl_invoice' => $this->formatDate($invoice->invoice_date),
                'status' => $invoice->payment_status === 'paid' ? self::STATUS_PAID : self::STATUS_UNPAID,
                'bisa_dibantu' => $invoice->isIssued() && $invoice->payment_status === 'pending',
                'catatan_penagihan' => $invoice->catatan_penagihan,
                'pendamping' => $invoice->assistant?->name,
                'tgl_bantuan' => $this->formatDate($invoice->assisted_at),
            ];
        });
    }

    private function paymentMetrics(): array
    {
        $today = Carbon::today();

        // Satu kali baca tabel untuk keempat kartu ringkasan.
        $row = $this->baseInvoiceQuery()->toBase()->selectRaw(
            "COALESCE(SUM(CASE WHEN payment_status = 'pending' THEN nominal ELSE 0 END), 0) AS total_tagihan,
             COUNT(CASE WHEN payment_status = 'pending' AND planned_payment_date BETWEEN ? AND ? THEN 1 END) AS jatuh_tempo,
             COUNT(CASE WHEN payment_status = 'pending' AND planned_payment_date < ? THEN 1 END) AS lewat_tempo,
             COUNT(CASE WHEN payment_status = 'paid' AND actual_payment_date BETWEEN ? AND ? THEN 1 END) AS terbayar",
            [
                $today->toDateString(),
                $today->copy()->endOfWeek()->toDateString(),
                $today->toDateString(),
                $today->copy()->startOfMonth()->toDateString(),
                $today->copy()->endOfMonth()->toDateString(),
            ]
        )->first();

        return [
            'total_tagihan' => 'Rp. ' . number_format((float) $row->total_tagihan, 0, ',', '.'),
            'jatuh_tempo_minggu_ini' => (int) $row->jatuh_tempo,
            'lewat_jatuh_tempo' => (int) $row->lewat_tempo,
            'terbayar_bulan_ini' => (int) $row->terbayar,
        ];
    }

    private function formatDate($date): string
    {
        return $date ? Carbon::parse($date)->translatedFormat('d M Y') : '-';
    }

    private function initials(string $name): string
    {
        $clean = trim(preg_replace('/^(pt\.?|cv\.?)\s+/i', '', $name));
        $words = preg_split('/\s+/', $clean, -1, PREG_SPLIT_NO_EMPTY);

        if (count($words) >= 2) {
            return strtoupper(mb_substr($words[0], 0, 1) . mb_substr($words[1], 0, 1));
        }

        return strtoupper(mb_substr($words[0] ?? '-', 0, 2));
    }
}
