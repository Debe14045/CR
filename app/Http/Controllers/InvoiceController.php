<?php

namespace App\Http\Controllers;

use App\Models\Invoice;
use App\Models\InvoiceGr;
use App\Models\ChangeRequest;
use App\Models\ChangeRequestGr;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Carbon\Carbon;

class InvoiceController extends Controller
{
    public function index()
    {
        $invoices = Invoice::with('changeRequest.client')->latest()->paginate(10);
        return view('invoices.index', compact('invoices'));
    }

    public function create(ChangeRequest $changeRequest)
    {
        return view('invoices.create', compact('changeRequest'));
    }

    public function store(Request $request)
    {
        $request->validate([
            'change_request_id' => 'required|exists:change_requests,id',
            'invoice_number' => 'nullable|string|max:100|unique:invoices,invoice_number',
            'term_name' => 'required|string|max:100',
            'percentage' => 'required|numeric|gt:0|max:100',
            'nominal' => 'required|numeric|gt:0',
            'job_description' => 'nullable|string',
            'planned_payment_date' => 'nullable|date',
            'gr_file' => 'nullable|mimes:pdf,jpg,jpeg,png|max:5120',
        ], [
            'invoice_number.unique' => 'Nomor invoice tersebut sudah terdaftar di sistem.',
            'nominal.required' => 'Nominal invoice wajib diisi.',
            'nominal.gt' => 'Nominal invoice wajib lebih besar dari Rp 0.',
            'percentage.gt' => 'Persentase termin wajib lebih besar dari 0%.',
        ]);

        $invoiceNumber = trim((string) $request->input('invoice_number', ''));
        if ($invoiceNumber === '') {
            $seq = (Invoice::max('id') ?? 0) + 1;
            $invoiceNumber = 'INV-' . date('Y') . '-' . str_pad((string) $seq, 4, '0', STR_PAD_LEFT);
            while (Invoice::where('invoice_number', $invoiceNumber)->exists()) {
                $seq++;
                $invoiceNumber = 'INV-' . date('Y') . '-' . str_pad((string) $seq, 4, '0', STR_PAD_LEFT);
            }
        }

        $data = $request->only([
            'change_request_id',
            'term_name',
            'percentage',
            'nominal',
            'job_description',
        ]);
        $data['invoice_number'] = $invoiceNumber;
        $data['invoice_date'] = Carbon::now();
        $data['planned_payment_date'] = $request->filled('planned_payment_date')
            ? Carbon::parse($request->planned_payment_date)
            : Carbon::now()->addDays(14);
        $data['payment_status'] = 'pending';

        if ($request->hasFile('gr_file')) {
            $data['gr_file'] = $request->file('gr_file')->store('invoices/gr', 'public');
        }

        Invoice::create($data);

        $changeRequest = ChangeRequest::with('invoices')->find($data['change_request_id']);
        if ($changeRequest && strtolower((string) $changeRequest->status) === 'selesai' && !$changeRequest->isAllInvoicesPaid()) {
            $changeRequest->statusLogNotes = 'Termin invoice baru ditambahkan; status CR kembali ke proses Invoicing.';
            $changeRequest->update(['status' => 'invoicing']);
        }

        return redirect()->route('change-requests.show', ['changeRequest' => $data['change_request_id'], 'tab' => 'payment'])
                         ->with('success', 'Data penagihan (Invoice ' . $invoiceNumber . ') berhasil diterbitkan.');
    }

    public function updateStatus(Request $request, Invoice $invoice)
    {
        $request->validate([
            'payment_status' => 'required|in:pending,paid,cancelled',
        ]);

        $invoice->update([
            'payment_status' => $request->payment_status,
            'actual_payment_date' => $request->payment_status === 'paid' ? Carbon::now() : null,
        ]);

        $changeRequest = $invoice->changeRequest()->with('invoices')->first();
        if ($changeRequest) {
            if ($changeRequest->isAllInvoicesPaid() && strtolower((string) $changeRequest->status) !== 'selesai') {
                $changeRequest->statusLogNotes = 'Seluruh bukti pembayaran termin telah diunggah; CR dinyatakan Selesai.';
                $changeRequest->update(['status' => 'selesai']);
            } elseif (!$changeRequest->isAllInvoicesPaid() && strtolower((string) $changeRequest->status) === 'selesai') {
                $changeRequest->statusLogNotes = 'Status termin diperbarui (belum seluruhnya lunas).';
                $changeRequest->update(['status' => 'golive']);
            }
        }

        return redirect()->back()->with('success', 'Status pembayaran invoice berhasil diperbarui.');
    }

    /**
     * Simpan daftar Data GR tingkat Change Request beserta relasi ke satu atau beberapa termin sekaligus.
     */
    public function saveGrDocuments(Request $request, ChangeRequest $changeRequest)
    {
        $validInvoiceIds = $changeRequest->invoices()->pluck('id')->map(fn ($id) => (int) $id)->all();
        $existingGrs = Schema::hasTable('change_request_grs')
            ? $changeRequest->grs()->get()->keyBy('id')
            : collect();

        $validator = Validator::make($request->all(), [
            'active_payment_form' => 'nullable|string',
            'gr_items' => 'nullable|array',
            'gr_items.*.id' => 'nullable|integer',
            'gr_items.*.gr_number' => ['nullable', 'string', 'max:100', 'regex:/^[A-Za-z0-9\/\.\-_ ]+$/'],
            'gr_items.*.gr_file' => 'nullable|file|mimes:pdf,jpg,jpeg,png|max:5120',
            'gr_items.*.keep_existing' => 'nullable|in:0,1',
            'gr_items.*.invoice_ids' => 'nullable|array',
            'gr_items.*.invoice_ids.*' => 'integer',
        ], [
            'gr_items.*.gr_number.max' => 'Nomor GR maksimal 100 karakter.',
            'gr_items.*.gr_number.regex' => 'Nomor GR hanya boleh berisi huruf, angka, spasi, garis miring (/), titik (.), strip (-), atau underscore (_).',
            'gr_items.*.gr_file.mimes' => 'File Data GR wajib berformat PDF, JPG, atau PNG.',
            'gr_items.*.gr_file.max' => 'Ukuran file Data GR maksimal 5 MB.',
        ]);

        $validator->after(function ($v) use ($request, $changeRequest, $validInvoiceIds, $existingGrs) {
            $rows = $request->input('gr_items', []);
            if (!is_array($rows)) {
                return;
            }

            $claimedInPayload = [];

            foreach ($rows as $idx => $row) {
                $grId = isset($row['id']) && $row['id'] !== '' ? (int) $row['id'] : null;
                $grNumber = isset($row['gr_number']) ? trim((string) $row['gr_number']) : '';
                $hasNewFile = $request->hasFile("gr_items.$idx.gr_file");
                $keepExisting = ($row['keep_existing'] ?? '0') === '1';
                $existingModel = $grId ? $existingGrs->get($grId) : null;
                $hasExistingFile = $keepExisting && $existingModel && !empty($existingModel->gr_file);

                $rawIds = isset($row['invoice_ids']) && is_array($row['invoice_ids']) ? $row['invoice_ids'] : [];
                $selectedIds = array_values(array_unique(array_map('intval', $rawIds)));

                foreach ($selectedIds as $sid) {
                    if (!in_array($sid, $validInvoiceIds, true)) {
                        $v->errors()->add("gr_items.$idx.invoice_ids", 'Termin yang dipilih pada GR #' . ($idx + 1) . ' tidak valid untuk CR ini.');
                        break;
                    }
                    if (in_array($sid, $claimedInPayload, true)) {
                        $v->errors()->add("gr_items.$idx.invoice_ids", 'Setiap termin hanya dapat memiliki satu Data GR.');
                        break;
                    }
                    $claimedInPayload[] = $sid;
                }

                // Pastikan termin yang sudah dibayar pada GR ini tidak dilepas
                if ($existingModel) {
                    $paidLinkedIds = $existingModel->invoices()->get()
                        ->filter(fn ($inv) => $inv->hasPaymentProof())
                        ->pluck('id')
                        ->map(fn ($id) => (int) $id)
                        ->all();
                    foreach ($paidLinkedIds as $paidId) {
                        if (!in_array($paidId, $selectedIds, true)) {
                            $v->errors()->add("gr_items.$idx.invoice_ids", 'Termin yang sudah dibayar (Lunas) tidak boleh dilepas dari Data GR-nya.');
                            break;
                        }
                    }
                }

                $hasContent = $grNumber !== '' || $hasNewFile || $hasExistingFile;
                if ($hasContent && !empty($validInvoiceIds) && empty($selectedIds)) {
                    $v->errors()->add("gr_items.$idx.invoice_ids", 'GR #' . ($idx + 1) . ' wajib memilih minimal 1 termin yang dicakup.');
                }
            }

            // Pastikan GR lama yang mencakup termin sudah dibayar tidak dihapus
            $retainedIds = collect($rows)->pluck('id')->filter()->map(fn ($id) => (int) $id)->all();
            foreach ($existingGrs as $existingGr) {
                if (!in_array((int) $existingGr->id, $retainedIds, true)) {
                    $hasPaid = $existingGr->invoices()->get()->contains(fn ($inv) => $inv->hasPaymentProof());
                    if ($hasPaid) {
                        $v->errors()->add('gr_items', 'Data GR tidak dapat dihapus karena mencakup termin yang sudah dibayar.');
                        break;
                    }
                }
            }
        });

        if ($validator->fails()) {
            return redirect()
                ->route('change-requests.show', ['changeRequest' => $changeRequest->id, 'tab' => 'payment'])
                ->withErrors($validator)
                ->withInput(array_merge($request->except(['gr_items.*.gr_file']), ['active_payment_form' => 'cr_gr']));
        }

        $savedGrCount = 0;

        DB::transaction(function () use ($request, $changeRequest, $validInvoiceIds, $existingGrs, &$savedGrCount) {
            if (!Schema::hasTable('change_request_grs') || !Schema::hasTable('change_request_gr_invoice')) {
                return;
            }

            $rows = $request->input('gr_items', []);
            if (!is_array($rows)) {
                $rows = [];
            }

            $retainedIds = [];

            foreach ($rows as $idx => $row) {
                $grId = isset($row['id']) && $row['id'] !== '' ? (int) $row['id'] : null;
                $grNumber = isset($row['gr_number']) ? trim((string) $row['gr_number']) : '';
                $grNumber = $grNumber !== '' ? $grNumber : null;
                $keepExisting = ($row['keep_existing'] ?? '0') === '1';
                $uploadedFile = $request->file("gr_items.$idx.gr_file");
                $existingModel = $grId ? $existingGrs->get($grId) : null;

                $filePath = null;
                if ($uploadedFile) {
                    if ($existingModel && $existingModel->gr_file && Storage::disk('public')->exists($existingModel->gr_file)) {
                        Storage::disk('public')->delete($existingModel->gr_file);
                    }
                    $filePath = $uploadedFile->store('invoices/gr', 'public');
                } elseif ($keepExisting && $existingModel && $existingModel->gr_file) {
                    $filePath = $existingModel->gr_file;
                }

                $rawIds = isset($row['invoice_ids']) && is_array($row['invoice_ids']) ? $row['invoice_ids'] : [];
                $selectedIds = array_values(array_intersect(
                    array_unique(array_map('intval', $rawIds)),
                    $validInvoiceIds
                ));

                // Lewati baris yang benar-benar kosong (tanpa nomor GR maupun file GR)
                if ($grNumber === null && $filePath === null) {
                    continue;
                }

                if ($existingModel) {
                    $existingModel->update([
                        'gr_number' => $grNumber,
                        'gr_file' => $filePath,
                    ]);
                    $grModel = $existingModel;
                } else {
                    $grModel = $changeRequest->grs()->create([
                        'gr_number' => $grNumber,
                        'gr_file' => $filePath,
                    ]);
                }

                $grModel->invoices()->sync($selectedIds);
                $retainedIds[] = $grModel->id;
            }

            // Hapus baris GR yang dihapus pengguna beserta file fisiknya
            $removedGrs = $existingGrs->whereNotIn('id', $retainedIds);
            foreach ($removedGrs as $removed) {
                if ($removed->gr_file && Storage::disk('public')->exists($removed->gr_file)) {
                    Storage::disk('public')->delete($removed->gr_file);
                }
                $removed->delete();
            }

            $savedGrCount = count($retainedIds);
            $this->syncInvoiceGrSummaries($changeRequest);
        });

        return redirect()
            ->route('change-requests.show', ['changeRequest' => $changeRequest->id, 'tab' => 'payment'])
            ->with('success', "Data GR berhasil disimpan ({$savedGrCount} data GR aktif).");
    }

    /**
     * Tambah atau perbarui satu Data GR melalui Modal pada halaman Data Pembayaran & GR.
     */
    public function upsertGrDocument(Request $request, ChangeRequest $changeRequest)
    {
        $validInvoiceIds = $changeRequest->invoices()->pluck('id')->map(fn ($id) => (int) $id)->all();
        $grId = $request->filled('gr_id') ? (int) $request->input('gr_id') : null;
        $existingGr = ($grId && Schema::hasTable('change_request_grs'))
            ? $changeRequest->grs()->where('id', $grId)->first()
            : null;

        if ($grId && !$existingGr) {
            abort(404);
        }

        $validator = Validator::make($request->all(), [
            'active_payment_form' => 'nullable|string',
            'gr_id' => 'nullable|integer',
            'gr_number' => ['nullable', 'string', 'max:100', 'regex:/^[A-Za-z0-9\/\.\-_ ]+$/'],
            'gr_file' => 'nullable|file|mimes:pdf,jpg,jpeg,png|max:5120',
            'invoice_ids' => 'nullable|array',
            'invoice_ids.*' => 'integer',
        ], [
            'gr_number.max' => 'Nomor GR maksimal 100 karakter.',
            'gr_number.regex' => 'Nomor GR hanya boleh berisi huruf, angka, spasi, garis miring (/), titik (.), strip (-), atau underscore (_).',
            'gr_file.mimes' => 'File Data GR wajib berformat PDF, JPG, atau PNG.',
            'gr_file.max' => 'Ukuran file Data GR maksimal 5 MB.',
        ]);

        $validator->after(function ($v) use ($request, $changeRequest, $validInvoiceIds, $existingGr) {
            $grNumber = trim((string) $request->input('gr_number', ''));
            $hasFile = $request->hasFile('gr_file') || ($existingGr && !empty($existingGr->gr_file));
            if ($grNumber === '' && !$hasFile) {
                $v->errors()->add('gr_number', 'Isi minimal Nomor GR atau unggah File GR.');
            }

            $rawIds = is_array($request->input('invoice_ids')) ? $request->input('invoice_ids') : [];
            $selectedIds = array_values(array_unique(array_map('intval', $rawIds)));

            foreach ($selectedIds as $sid) {
                if (!in_array($sid, $validInvoiceIds, true)) {
                    $v->errors()->add('invoice_ids', 'Termin yang dipilih tidak valid untuk Change Request ini.');
                    break;
                }
            }

            if (!empty($validInvoiceIds) && empty($selectedIds)) {
                $v->errors()->add('invoice_ids', 'Pilih minimal 1 termin yang dicakup oleh GR ini.');
            }

            // Cek apakah ada termin terpilih yang sudah dimiliki Data GR lain
            if (!empty($selectedIds) && Schema::hasTable('change_request_gr_invoice')) {
                $claimedQuery = DB::table('change_request_gr_invoice')
                    ->join('change_request_grs', 'change_request_grs.id', '=', 'change_request_gr_invoice.change_request_gr_id')
                    ->where('change_request_grs.change_request_id', $changeRequest->id)
                    ->whereIn('change_request_gr_invoice.invoice_id', $selectedIds);

                if ($existingGr) {
                    $claimedQuery->where('change_request_gr_invoice.change_request_gr_id', '!=', $existingGr->id);
                }

                if ($claimedQuery->exists()) {
                    $v->errors()->add('invoice_ids', 'Termin yang sudah memiliki Data GR lain tidak dapat dipilih ulang.');
                }
            }

            // Pastikan termin yang sudah dibayar pada GR yang sedang diedit tidak boleh dilepas
            if ($existingGr) {
                $paidLinkedIds = $existingGr->invoices()->get()
                    ->filter(fn ($inv) => $inv->hasPaymentProof())
                    ->pluck('id')
                    ->map(fn ($id) => (int) $id)
                    ->all();

                foreach ($paidLinkedIds as $paidId) {
                    if (!in_array($paidId, $selectedIds, true)) {
                        $v->errors()->add('invoice_ids', 'Termin yang sudah dibayar tidak boleh dilepas atau dihapus dari Data GR-nya.');
                        break;
                    }
                }
            }
        });

        if ($validator->fails()) {
            return redirect()
                ->route('change-requests.show', ['changeRequest' => $changeRequest->id, 'tab' => 'payment'])
                ->withErrors($validator)
                ->withInput(array_merge($request->except(['gr_file']), ['active_payment_form' => 'cr_gr_modal']));
        }

        DB::transaction(function () use ($request, $changeRequest, $validInvoiceIds, $existingGr) {
            $grNumber = trim((string) $request->input('gr_number', ''));
            $grNumber = $grNumber !== '' ? $grNumber : null;
            $filePath = $existingGr?->gr_file;

            if ($request->hasFile('gr_file')) {
                if ($filePath && Storage::disk('public')->exists($filePath)) {
                    Storage::disk('public')->delete($filePath);
                }
                $filePath = $request->file('gr_file')->store('invoices/gr', 'public');
            }

            $selectedIds = array_values(array_intersect(
                array_unique(array_map('intval', (array) $request->input('invoice_ids', []))),
                $validInvoiceIds
            ));

            if ($existingGr) {
                $existingGr->update([
                    'gr_number' => $grNumber,
                    'gr_file' => $filePath,
                ]);
                $grModel = $existingGr;
            } else {
                $grModel = $changeRequest->grs()->create([
                    'gr_number' => $grNumber,
                    'gr_file' => $filePath,
                ]);
            }

            $grModel->invoices()->sync($selectedIds);
            $this->syncInvoiceGrSummaries($changeRequest);
        });

        return redirect()
            ->route('change-requests.show', ['changeRequest' => $changeRequest->id, 'tab' => 'payment'])
            ->with('success', $existingGr ? 'Data GR berhasil diperbarui.' : 'Data GR baru berhasil ditambahkan.');
    }

    /**
     * Hapus satu Data GR beserta file fisiknya.
     */
    public function deleteGrDocument(ChangeRequest $changeRequest, ChangeRequestGr $gr)
    {
        if ((int) $gr->change_request_id !== (int) $changeRequest->id) {
            abort(404);
        }

        $hasPaidTermin = $gr->invoices()->get()->contains(fn ($inv) => $inv->hasPaymentProof());
        if ($hasPaidTermin) {
            return redirect()
                ->route('change-requests.show', ['changeRequest' => $changeRequest->id, 'tab' => 'payment'])
                ->with('error', 'Data GR tidak dapat dihapus karena mencakup termin yang sudah dibayar (Lunas / Dibayar).');
        }

        DB::transaction(function () use ($changeRequest, $gr) {
            if ($gr->gr_file && Storage::disk('public')->exists($gr->gr_file)) {
                Storage::disk('public')->delete($gr->gr_file);
            }
            $gr->delete();
            $this->syncInvoiceGrSummaries($changeRequest);
        });

        return redirect()
            ->route('change-requests.show', ['changeRequest' => $changeRequest->id, 'tab' => 'payment'])
            ->with('success', 'Data GR berhasil dihapus.');
    }

    /**
     * Sinkronkan ringkasan GR pertama tiap termin ke kolom legacy invoices.gr_number & invoices.gr_file.
     */
    private function syncInvoiceGrSummaries(ChangeRequest $changeRequest): void
    {
        $invoices = $changeRequest->invoices()->with('changeRequestGrs')->get();
        foreach ($invoices as $inv) {
            $firstGr = $inv->changeRequestGrs->first();
            $inv->update([
                'gr_number' => $firstGr?->gr_number,
                'gr_file' => $firstGr?->gr_file,
            ]);
        }
    }

    /**
     * Tampilkan file Data GR tingkat Change Request.
     */
    public function viewCrGrDocument(ChangeRequest $changeRequest, ChangeRequestGr $gr)
    {
        if ((int) $gr->change_request_id !== (int) $changeRequest->id) {
            abort(404);
        }

        if ($gr->gr_file && Storage::disk('public')->exists($gr->gr_file)) {
            return Storage::disk('public')->response($gr->gr_file);
        }

        return redirect()->back()->with('error', 'Dokumen GR belum diunggah atau file tidak ditemukan.');
    }

    /**
     * Unggah Data GR (multi-GR dinamis), Dokumen Invoice, dan Bukti Pembayaran Termin pada tab Pembayaran & GR.
     * Status pembayaran ditentukan otomatis berdasarkan ketersediaan bukti pembayaran tersimpan.
     */
    public function uploadDocuments(Request $request, Invoice $invoice)
    {
        $orderedInvoices = Invoice::where('change_request_id', $invoice->change_request_id)
            ->orderBy('id')
            ->get()
            ->values();
        $currentIndex = $orderedInvoices->search(fn ($item) => (int) $item->id === (int) $invoice->id);

        if ($currentIndex !== false && $currentIndex > 0) {
            for ($i = 0; $i < $currentIndex; $i++) {
                if (!$orderedInvoices[$i]->hasPaymentProof()) {
                    return redirect()
                        ->route('change-requests.show', ['changeRequest' => $invoice->change_request_id, 'tab' => 'payment'])
                        ->withErrors([
                            'payment_sequence' => 'Termin ' . ($currentIndex + 1) . ' belum dapat disimpan sebelum bukti pembayaran Termin ' . ($i + 1) . ' diunggah dan disimpan (berstatus Lunas / Dibayar).',
                        ])
                        ->withInput(['active_invoice_id' => $invoice->id, 'active_payment_form' => 'invoice_' . $invoice->id]);
                }
            }
        }

        $validator = Validator::make($request->all(), [
            'active_invoice_id' => 'nullable|integer',
            'invoice_number' => [
                'nullable',
                'string',
                'max:100',
                'regex:/^[A-Za-z0-9\/\.\-_ ]+$/',
                Rule::unique('invoices', 'invoice_number')->ignore($invoice->id),
            ],
            'journal_number' => ['nullable', 'string', 'max:100', 'regex:/^[A-Za-z0-9\/\.\-_ ]+$/'],
            'remove_invoice_file' => 'nullable|in:0,1',
            'remove_payment_proof_file' => 'nullable|in:0,1',
            'gr_items' => 'nullable|array',
            'gr_items.*.id' => 'nullable|integer',
            'gr_items.*.gr_number' => ['nullable', 'string', 'max:100', 'regex:/^[A-Za-z0-9\/\.\-_ ]+$/'],
            'gr_items.*.gr_file' => 'nullable|file|mimes:pdf,jpg,jpeg,png|max:5120',
            'gr_items.*.keep_existing' => 'nullable|in:0,1',
            // Backward compatibility jika request lama mengirimkan field tunggal gr_number / gr_file
            'gr_number' => ['nullable', 'string', 'max:100', 'regex:/^[A-Za-z0-9\/\.\-_ ]+$/'],
            'gr_file' => 'nullable|file|mimes:pdf,jpg,jpeg,png|max:5120',
            'invoice_file' => 'nullable|file|mimes:pdf,jpg,jpeg,png|max:5120',
            'payment_proof_file' => 'nullable|file|mimes:pdf,jpg,jpeg,png|max:5120',
        ], [
            'invoice_number.max' => 'Nomor Invoice maksimal 100 karakter.',
            'invoice_number.regex' => 'Nomor Invoice hanya boleh berisi huruf, angka, spasi, (/), (.), (-), atau (_).',
            'invoice_number.unique' => 'Nomor Invoice tersebut sudah digunakan oleh termin lain.',
            'journal_number.max' => 'Nomor Referensi / Bukti Bayar maksimal 100 karakter.',
            'journal_number.regex' => 'Nomor Referensi / Bukti Bayar hanya boleh berisi huruf, angka, spasi, (/), (.), (-), atau (_).',
            'gr_items.*.gr_number.max' => 'Nomor GR maksimal 100 karakter.',
            'gr_items.*.gr_number.regex' => 'Nomor GR hanya boleh berisi huruf, angka, spasi, garis miring (/), titik (.), strip (-), atau underscore (_).',
            'gr_items.*.gr_file.mimes' => 'File Data GR wajib berformat PDF, JPG, atau PNG.',
            'gr_items.*.gr_file.max' => 'Ukuran file Data GR maksimal 5 MB.',
            'gr_number.max' => 'Nomor GR maksimal 100 karakter.',
            'gr_number.regex' => 'Nomor GR hanya boleh berisi huruf, angka, spasi, garis miring (/), titik (.), strip (-), atau underscore (_).',
            'gr_file.mimes' => 'File Data GR wajib berformat PDF, JPG, atau PNG.',
            'gr_file.max' => 'Ukuran file Data GR maksimal 5 MB.',
            'invoice_file.mimes' => 'Dokumen invoice wajib berformat PDF, JPG, atau PNG.',
            'invoice_file.max' => 'Ukuran dokumen invoice maksimal 5 MB.',
            'payment_proof_file.mimes' => 'Bukti pembayaran termin wajib berformat PDF, JPG, atau PNG.',
            'payment_proof_file.max' => 'Ukuran bukti pembayaran termin maksimal 5 MB.',
        ]);

        // Pastikan Invoice & Bukti Bayar bersifat mandatori: tidak boleh tersimpan dalam kondisi kosong
        // (jika menghapus file lama, wajib menyertakan file pengganti baru)
        $validator->after(function ($v) use ($request, $invoice, $orderedInvoices, $currentIndex) {
            $removingInv = $request->input('remove_invoice_file') === '1' && !$request->hasFile('invoice_file') && !empty($invoice->ba_file);
            $removingProof = $request->input('remove_payment_proof_file') === '1' && !$request->hasFile('payment_proof_file') && !empty($invoice->journal_file);

            $willHaveInv = $request->hasFile('invoice_file') || (!empty($invoice->ba_file) && !$removingInv);
            $willHaveProof = $request->hasFile('payment_proof_file') || (!empty($invoice->journal_file) && !$removingProof);

            if (!$willHaveInv) {
                $v->errors()->add('invoice_file', 'File Invoice bersifat mandatori dan wajib diunggah (unggah file pengganti jika menghapus file lama).');
            }
            if (!$willHaveProof) {
                $v->errors()->add('payment_proof_file', 'File Bukti Pembayaran Termin bersifat mandatori dan wajib diunggah (unggah file pengganti jika menghapus file lama).');
            }

            if ($removingProof && $currentIndex !== false) {
                for ($j = $currentIndex + 1; $j < $orderedInvoices->count(); $j++) {
                    $nextInv = $orderedInvoices[$j];
                    if (!empty($nextInv->ba_file) || $nextInv->hasPaymentProof()) {
                        $v->errors()->add('remove_payment_proof_file', 'Bukti pembayaran tidak dapat dihapus karena Termin ' . ($j + 1) . ' sudah memiliki dokumen. Silakan ganti dengan file baru jika perlu memperbarui.');
                        break;
                    }
                }
            }
        });

        if ($validator->fails()) {
            return redirect()
                ->route('change-requests.show', ['changeRequest' => $invoice->change_request_id, 'tab' => 'payment'])
                ->withErrors($validator)
                ->withInput(array_merge(
                    $request->except(['invoice_file', 'payment_proof_file']),
                    ['active_invoice_id' => $invoice->id, 'active_payment_form' => 'invoice_' . $invoice->id]
                ));
        }

        // Pastikan File GR untuk termin ini sudah diunggah sebelum mengunggah/menyimpan dokumen Invoice & Bukti Pembayaran
        $hasGrForTermin = $invoice->hasUploadedGr()
            || ($request->hasFile('gr_file'))
            || collect($request->file('gr_items', []))->contains(fn ($item) => !empty($item['gr_file']));

        if (!$hasGrForTermin) {
            $termLabel = 'Termin ' . ($currentIndex !== false ? ($currentIndex + 1) : '');
            return redirect()
                ->route('change-requests.show', ['changeRequest' => $invoice->change_request_id, 'tab' => 'payment'])
                ->withErrors([
                    'gr_required' => "Upload Invoice / Bukti Pembayaran untuk {$termLabel} belum dapat dilakukan sebelum File GR untuk termin ini diunggah pada Bagian 1 (Data GR).",
                ])
                ->withInput(array_merge(
                    $request->except(['invoice_file', 'payment_proof_file']),
                    ['active_invoice_id' => $invoice->id, 'active_payment_form' => 'invoice_' . $invoice->id]
                ));
        }

        $hasMetadataEdit = ($request->has('invoice_number') && trim((string) $request->input('invoice_number')) !== '' && trim((string) $request->input('invoice_number')) !== (string) $invoice->invoice_number)
            || ($request->has('journal_number') && trim((string) $request->input('journal_number')) !== (string) ($invoice->journal_number ?? ''));

        $hasAnyNewDoc = $request->hasFile('invoice_file')
            || $request->hasFile('payment_proof_file')
            || $request->input('remove_invoice_file') === '1'
            || $request->input('remove_payment_proof_file') === '1'
            || $hasMetadataEdit
            || is_array($request->input('gr_items'))
            || $request->has('gr_number')
            || $request->hasFile('gr_file');

        if (!$hasAnyNewDoc) {
            return redirect()
                ->route('change-requests.show', ['changeRequest' => $invoice->change_request_id, 'tab' => 'payment'])
                ->withErrors(['empty_upload' => 'Tidak ada perubahan atau file baru yang dipilih untuk disimpan.'])
                ->withInput(['active_invoice_id' => $invoice->id, 'active_payment_form' => 'invoice_' . $invoice->id]);
        }

        $savedGrCount = 0;

        DB::transaction(function () use ($request, $invoice, &$savedGrCount) {
            $updateData = [];

            // 1. Sinkronisasi multi-GR (1 Termin = Banyak GR)
            $rawGrItems = $request->input('gr_items');
            $hasGrPayload = is_array($rawGrItems) || $request->has('gr_number') || $request->hasFile('gr_file');

            if ($hasGrPayload) {
                $grRows = is_array($rawGrItems) ? $rawGrItems : [[
                    'id' => null,
                    'gr_number' => $request->input('gr_number'),
                    'keep_existing' => $request->hasFile('gr_file') ? '0' : '1',
                    '_legacy_single' => true,
                ]];

                if (Schema::hasTable('invoice_grs')) {
                    $existingGrs = $invoice->grs()->get()->keyBy('id');
                    $retainedIds = [];

                    foreach ($grRows as $idx => $row) {
                        $grId = isset($row['id']) && $row['id'] !== '' ? (int) $row['id'] : null;
                        $grNumber = isset($row['gr_number']) ? trim((string) $row['gr_number']) : '';
                        $grNumber = $grNumber !== '' ? $grNumber : null;
                        $keepExisting = ($row['keep_existing'] ?? '0') === '1';

                        $uploadedGrFile = !empty($row['_legacy_single'])
                            ? $request->file('gr_file')
                            : $request->file("gr_items.$idx.gr_file");

                        $existingModel = $grId ? $existingGrs->get($grId) : null;
                        $filePath = null;

                        if ($uploadedGrFile) {
                            if ($existingModel && $existingModel->gr_file && Storage::disk('public')->exists($existingModel->gr_file)) {
                                Storage::disk('public')->delete($existingModel->gr_file);
                            }
                            $filePath = $uploadedGrFile->store('invoices/gr', 'public');
                        } elseif ($keepExisting && $existingModel && $existingModel->gr_file) {
                            $filePath = $existingModel->gr_file;
                        } elseif ($keepExisting && !$existingModel && $existingGrs->isEmpty() && $invoice->gr_file) {
                            // Migrasi data legacy kolom tunggal invoices.gr_file saat pertama kali disimpan
                            $filePath = $invoice->gr_file;
                        }

                        // Lewati baris kosong yang tidak punya nomor GR maupun file GR
                        if ($grNumber === null && $filePath === null) {
                            continue;
                        }

                        if ($existingModel) {
                            $existingModel->update([
                                'gr_number' => $grNumber,
                                'gr_file' => $filePath,
                            ]);
                            $retainedIds[] = $existingModel->id;
                        } else {
                            $created = $invoice->grs()->create([
                                'gr_number' => $grNumber,
                                'gr_file' => $filePath,
                            ]);
                            $retainedIds[] = $created->id;
                        }
                    }

                    // Hapus baris GR yang dihapus pengguna beserta file fisiknya
                    $removedGrs = $existingGrs->whereNotIn('id', $retainedIds);
                    foreach ($removedGrs as $removed) {
                        if ($removed->gr_file && Storage::disk('public')->exists($removed->gr_file)) {
                            Storage::disk('public')->delete($removed->gr_file);
                        }
                        $removed->delete();
                    }

                    $currentGrs = $invoice->grs()->orderBy('id')->get();
                    $savedGrCount = $currentGrs->count();
                    $firstGr = $currentGrs->first();
                    $updateData['gr_number'] = $firstGr?->gr_number;
                    $updateData['gr_file'] = $firstGr?->gr_file;
                } else {
                    // Fallback aman jika tabel invoice_grs belum dimigrasi
                    $firstRow = collect($grRows)->first() ?? [];
                    $grNumber = isset($firstRow['gr_number']) ? trim((string) $firstRow['gr_number']) : '';
                    $updateData['gr_number'] = $grNumber !== '' ? $grNumber : null;

                    $uploadedFirst = $request->file('gr_items.0.gr_file') ?? $request->file('gr_file');
                    if ($uploadedFirst) {
                        if ($invoice->gr_file && Storage::disk('public')->exists($invoice->gr_file)) {
                            Storage::disk('public')->delete($invoice->gr_file);
                        }
                        $updateData['gr_file'] = $uploadedFirst->store('invoices/gr', 'public');
                    }
                    $savedGrCount = ($updateData['gr_number'] || ($updateData['gr_file'] ?? $invoice->gr_file)) ? 1 : 0;
                }
            } else {
                $savedGrCount = $invoice->resolvedGrItems()->count();
            }

            // 2. Metadata & Dokumen Invoice (ba_file)
            if ($request->filled('invoice_number')) {
                $updateData['invoice_number'] = trim((string) $request->input('invoice_number'));
            }

            if ($request->hasFile('invoice_file')) {
                if ($invoice->ba_file && Storage::disk('public')->exists($invoice->ba_file)) {
                    Storage::disk('public')->delete($invoice->ba_file);
                }
                $updateData['ba_file'] = $request->file('invoice_file')->store('invoices/dokumen-invoice', 'public');
            } elseif ($request->input('remove_invoice_file') === '1') {
                if ($invoice->ba_file && Storage::disk('public')->exists($invoice->ba_file)) {
                    Storage::disk('public')->delete($invoice->ba_file);
                }
                $updateData['ba_file'] = null;
            }

            // 3. Metadata & Bukti Pembayaran Termin (journal_file)
            if ($request->has('journal_number')) {
                $jn = trim((string) $request->input('journal_number'));
                $updateData['journal_number'] = $jn !== '' ? $jn : null;
            }

            if ($request->hasFile('payment_proof_file')) {
                if ($invoice->journal_file && Storage::disk('public')->exists($invoice->journal_file)) {
                    Storage::disk('public')->delete($invoice->journal_file);
                }
                $updateData['journal_file'] = $request->file('payment_proof_file')->store('invoices/bukti-pembayaran', 'public');
            } elseif ($request->input('remove_payment_proof_file') === '1') {
                if ($invoice->journal_file && Storage::disk('public')->exists($invoice->journal_file)) {
                    Storage::disk('public')->delete($invoice->journal_file);
                }
                $updateData['journal_file'] = null;
            }

            // 4. Otomatisasi Status Pembayaran berdasarkan keberadaan Bukti Pembayaran tersimpan
            $finalProofPath = array_key_exists('journal_file', $updateData)
                ? $updateData['journal_file']
                : $invoice->journal_file;
            if (!empty($finalProofPath)) {
                $updateData['payment_status'] = 'paid';
                if (!$invoice->actual_payment_date) {
                    $updateData['actual_payment_date'] = Carbon::now();
                }
            } else {
                $updateData['payment_status'] = 'pending';
                $updateData['actual_payment_date'] = null;
            }

            $invoice->update($updateData);
        });

        $invoice->refresh();
        $changeRequest = $invoice->changeRequest()->with('invoices')->first();
        if ($changeRequest) {
            if ($changeRequest->isAllInvoicesPaid() && strtolower((string) $changeRequest->status) !== 'selesai') {
                $changeRequest->statusLogNotes = 'Seluruh bukti pembayaran termin telah diunggah; CR dinyatakan Selesai.';
                $changeRequest->update(['status' => 'selesai']);
            } elseif (!$changeRequest->isAllInvoicesPaid() && strtolower((string) $changeRequest->status) === 'selesai') {
                $changeRequest->statusLogNotes = 'Dokumen pembayaran termin diperbarui (belum seluruhnya lunas).';
                $changeRequest->update(['status' => 'golive']);
            }
        }

        $termLabel = $invoice->term_name ?: 'Termin';
        $statusLabel = $invoice->hasPaymentProof() ? 'Lunas / Dibayar' : 'Menunggu Pembayaran';
        $nextTermUnlockedMsg = '';
        if ($invoice->hasPaymentProof() && $currentIndex !== false && isset($orderedInvoices[$currentIndex + 1])) {
            $nextTermUnlockedMsg = ' Termin ' . ($currentIndex + 2) . ' kini sudah terbuka.';
        } elseif ($changeRequest && $changeRequest->isAllInvoicesPaid()) {
            $nextTermUnlockedMsg = ' Seluruh termin telah lunas, status CR otomatis selesai.';
        }

        return redirect()
            ->route('change-requests.show', ['changeRequest' => $invoice->change_request_id, 'tab' => 'payment'])
            ->with('success', "Dokumen {$termLabel} berhasil disimpan. Status otomatis: {$statusLabel}.{$nextTermUnlockedMsg}");
    }

    /**
     * Tampilkan file Data GR (termasuk multi-GR via ?gr_id=), Invoice, atau Bukti Pembayaran Termin.
     */
    public function viewDocument(Request $request, Invoice $invoice, string $type)
    {
        $path = null;

        if ($type === 'gr') {
            $grId = $request->query('gr_id');
            if ($grId && Schema::hasTable('change_request_grs')) {
                $crGr = $invoice->changeRequestGrs()->where('change_request_grs.id', $grId)->first();
                $path = $crGr?->gr_file;
            }
            if (!$path && $grId && Schema::hasTable('invoice_grs')) {
                $grItem = $invoice->grs()->where('id', $grId)->first();
                $path = $grItem?->gr_file;
            } elseif (!$path) {
                $path = $invoice->resolvedGrItems()->firstWhere('gr_file', '!=', null)?->gr_file ?? $invoice->gr_file;
            }
        } else {
            $path = match ($type) {
                'payment_proof' => $invoice->journal_file,
                'invoice' => $invoice->ba_file,
                default => null,
            };
        }

        if ($path && Storage::disk('public')->exists($path)) {
            return Storage::disk('public')->response($path);
        }

        return redirect()->back()->with('error', 'Dokumen belum diunggah atau file tidak ditemukan.');
    }

    /**
     * Halaman Outstanding Payment & Bantuan Penagihan untuk PM Head (berbasis data nyata DB).
     */
    public function outstandingPayment(Request $request)
    {
        $invoices = Invoice::with(['changeRequest.client', 'changeRequest.project', 'assistedByUser'])
            ->latest('id')
            ->get();

        $today = Carbon::today();
        $weekEnd = $today->copy()->addDays(7);
        $monthStart = $today->copy()->startOfMonth();

        $unpaidInvoices = $invoices->filter(fn ($inv) => !$inv->hasPaymentProof() && $inv->payment_status !== 'paid');
        $totalOutstandingAmount = (float) $unpaidInvoices->sum('nominal');
        $dueThisWeek = $unpaidInvoices->filter(fn ($inv) => $inv->planned_payment_date && $inv->planned_payment_date->between($today, $weekEnd))->count();
        $overdueCount = $unpaidInvoices->filter(fn ($inv) => $inv->planned_payment_date && $inv->planned_payment_date->lt($today))->count();
        $paidThisMonth = $invoices->filter(fn ($inv) => ($inv->hasPaymentProof() || $inv->payment_status === 'paid') && ($inv->actual_payment_date ?: $inv->updated_at)?->gte($monthStart))->count();

        $metrics = [
            'total_tagihan' => 'Rp ' . number_format($totalOutstandingAmount, 0, ',', '.'),
            'jatuh_tempo_minggu_ini' => $dueThisWeek,
            'lewat_jatuh_tempo' => $overdueCount,
            'terbayar_bulan_ini' => $paidThisMonth,
        ];

        $rows = $invoices->values()->map(function (Invoice $inv, int $idx) {
            $cr = $inv->changeRequest;
            $company = $cr?->client?->company ?: ($cr?->klien ?: '-');
            $clean = trim(preg_replace('/^(pt\.?|cv\.?)\s+/i', '', $company));
            $words = preg_split('/\s+/', $clean);
            $avatar = count($words) >= 2
                ? strtoupper(substr($words[0], 0, 1) . substr($words[1], 0, 1))
                : strtoupper(substr($clean ?: 'CR', 0, 2));
            $isPaid = $inv->hasPaymentProof() || $inv->payment_status === 'paid';

            return [
                'id' => $inv->id,
                'no' => $idx + 1,
                'avatar' => $avatar,
                'pemohon' => $company,
                'judul_cr' => ($cr?->judul ?: 'Change Request') . ' (' . ($inv->term_name ?: 'Termin') . ')',
                'invoice_number' => $inv->invoice_number,
                'kategori' => $cr?->project?->nama_proyek ?: ($cr?->proyek_terkait ?: '-'),
                'nilai' => (float) $inv->nominal,
                'tgl_golive' => $cr?->berita_acara_date ? $cr->berita_acara_date->format('d M Y') : ($cr?->target_selesai ? $cr->target_selesai->format('d M Y') : '-'),
                'target_invoice' => $inv->planned_payment_date ? $inv->planned_payment_date->format('d M Y') : '-',
                'tgl_invoice' => $inv->invoice_date ? $inv->invoice_date->format('d M Y') : ($inv->created_at?->format('d M Y') ?? '-'),
                'status' => $isPaid ? 'LUNAS' : 'BELUM BAYAR',
                'assisted_by_name' => $inv->assistedByUser?->name,
                'assisted_at' => $inv->assisted_at ? $inv->assisted_at->format('d M Y H:i') : null,
                'collection_notes' => $inv->collection_notes,
                'cr_id' => $cr?->id,
            ];
        });

        if ($request->filled('status')) {
            $st = strtoupper($request->status);
            $rows = $rows->filter(fn ($p) => $p['status'] === $st);
        }

        if ($request->filled('search')) {
            $sr = strtolower(trim($request->search));
            $rows = $rows->filter(fn ($p) => str_contains(strtolower($p['pemohon']), $sr)
                || str_contains(strtolower($p['judul_cr']), $sr)
                || str_contains(strtolower($p['invoice_number']), $sr));
        }

        $payments = $rows->values()->map(function ($item, $i) {
            $item['no'] = $i + 1;
            return $item;
        })->all();
        $totalData = count($payments);

        return view('pmhead.outstanding_payment', compact('metrics', 'payments', 'totalData'));
    }

    /**
     * Ekspor CSV rekap Outstanding Payment dari database nyata.
     */
    public function exportOutstandingPayment()
    {
        $invoices = Invoice::with(['changeRequest.client', 'changeRequest.project', 'assistedByUser'])->latest('id')->get();
        $headers = [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="Rekap_Outstanding_Payment_' . date('Ymd_His') . '.csv"',
        ];

        $callback = function () use ($invoices) {
            $file = fopen('php://output', 'w');
            fprintf($file, chr(0xEF) . chr(0xBB) . chr(0xBF));
            fputcsv($file, ['No', 'No Invoice', 'Pemohon', 'Judul CR / Termin', 'Proyek', 'Nilai (IDR)', 'Target Jatuh Tempo', 'Tgl Invoice', 'Status', 'Dibantu Oleh', 'Catatan Penagihan']);

            foreach ($invoices as $idx => $inv) {
                $cr = $inv->changeRequest;
                $isPaid = $inv->hasPaymentProof() || $inv->payment_status === 'paid';
                fputcsv($file, [
                    $idx + 1,
                    $inv->invoice_number,
                    $cr?->client?->company ?: '-',
                    ($cr?->judul ?: '-') . ' - ' . ($inv->term_name ?: '-'),
                    $cr?->project?->nama_proyek ?: '-',
                    number_format((float) $inv->nominal, 0, ',', '.'),
                    $inv->planned_payment_date ? $inv->planned_payment_date->format('d M Y') : '-',
                    $inv->invoice_date ? $inv->invoice_date->format('d M Y') : '-',
                    $isPaid ? 'LUNAS' : 'BELUM BAYAR',
                    $inv->assistedByUser?->name ?: '-',
                    $inv->collection_notes ?: '-',
                ]);
            }
            fclose($file);
        };

        return response()->stream($callback, 200, $headers);
    }

    /**
     * Catat bantuan penagihan / follow-up oleh PM Head pada invoice terkait.
     */
    public function assistOutstandingPayment(Request $request, Invoice $invoice)
    {
        $request->validate([
            'collection_notes' => 'required|string|max:1000',
        ], [
            'collection_notes.required' => 'Catatan tindak lanjut / bantuan penagihan wajib diisi.',
        ]);

        $notes = trim((string) $request->input('collection_notes'));

        $invoice->update([
            'assisted_by' => auth()->id(),
            'assisted_at' => Carbon::now(),
            'collection_notes' => $notes,
        ]);

        if ($invoice->changeRequest) {
            $presalesUsers = \App\Models\User::where('role', 'presales')->get();
            foreach ($presalesUsers as $psUser) {
                \App\Models\Notification::create([
                    'user_id' => $psUser->id,
                    'change_request_id' => $invoice->change_request_id,
                    'category' => 'Bantuan Penagihan',
                    'target_role' => 'presales',
                    'title' => 'Tindak Lanjut Penagihan PM Head',
                    'message' => 'PM Head mencatat bantuan penagihan untuk ' . $invoice->invoice_number . ': ' . $notes,
                    'type' => 'info',
                    'action_url' => route('change-requests.show', ['changeRequest' => $invoice->change_request_id, 'tab' => 'payment']),
                    'is_read' => false,
                ]);
            }
        }

        return redirect()->route('pmh.outstanding-payment')
                         ->with('success', 'Bantuan penagihan untuk ' . $invoice->invoice_number . ' berhasil dicatat.');
    }
}
