<?php

namespace App\Http\Controllers;

use App\Models\Invoice;
use App\Models\ChangeRequest;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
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
            'term_name' => 'required|string|max:100',
            'percentage' => 'required|numeric|min:1|max:100',
            'nominal' => 'required|numeric|min:0',
            'job_description' => 'nullable|string',
            'planned_payment_date' => 'nullable|date',
            'gr_file' => 'nullable|mimes:pdf|max:5120',
        ]);

        $invoiceNumber = 'INV-' . date('Y') . '-' . str_pad(Invoice::count() + 1, 4, '0', STR_PAD_LEFT);

        $data = $request->all();
        $data['invoice_number'] = $invoiceNumber;
        $data['invoice_date'] = Carbon::now();
        $data['payment_status'] = 'pending';

        if ($request->hasFile('gr_file')) {
            $data['gr_file'] = $request->file('gr_file')->store('invoices/gr', 'public');
        }

        Invoice::create($data);

        return redirect()->route('invoices.index')
                         ->with('success', 'Data penagihan (Invoice) berhasil dibuat.');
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

        return redirect()->back()->with('success', 'Status pembayaran invoice berhasil diperbarui.');
    }

    /**
     * Unggah Bukti Pembayaran Termin, Dokumen Invoice, dan Data GR pada tab Pembayaran & GR Presales.
     */
    public function uploadDocuments(Request $request, Invoice $invoice)
    {
        $request->validate([
            'payment_proof_file' => 'nullable|file|mimes:pdf,jpg,jpeg,png|max:5120',
            'invoice_file' => 'nullable|file|mimes:pdf,jpg,jpeg,png|max:5120',
            'gr_file' => 'nullable|file|mimes:pdf,jpg,jpeg,png|max:5120',
            'gr_number' => 'nullable|string|max:100',
            'payment_status' => 'nullable|in:pending,paid,cancelled',
        ], [
            'payment_proof_file.mimes' => 'Bukti pembayaran termin wajib berformat PDF, JPG, atau PNG.',
            'invoice_file.mimes' => 'Dokumen invoice wajib berformat PDF, JPG, atau PNG.',
            'gr_file.mimes' => 'Data GR wajib berformat PDF, JPG, atau PNG.',
        ]);

        $updateData = [];

        if ($request->hasFile('payment_proof_file')) {
            if ($invoice->journal_file && Storage::disk('public')->exists($invoice->journal_file)) {
                Storage::disk('public')->delete($invoice->journal_file);
            }
            $updateData['journal_file'] = $request->file('payment_proof_file')->store('invoices/bukti-pembayaran', 'public');
        }

        if ($request->hasFile('invoice_file')) {
            if ($invoice->ba_file && Storage::disk('public')->exists($invoice->ba_file)) {
                Storage::disk('public')->delete($invoice->ba_file);
            }
            $updateData['ba_file'] = $request->file('invoice_file')->store('invoices/dokumen-invoice', 'public');
        }

        if ($request->hasFile('gr_file')) {
            if ($invoice->gr_file && Storage::disk('public')->exists($invoice->gr_file)) {
                Storage::disk('public')->delete($invoice->gr_file);
            }
            $updateData['gr_file'] = $request->file('gr_file')->store('invoices/gr', 'public');
        }

        if ($request->has('gr_number')) {
            $updateData['gr_number'] = $request->filled('gr_number') ? trim((string) $request->gr_number) : null;
        }

        if ($request->filled('payment_status')) {
            $updateData['payment_status'] = $request->payment_status;
            if ($request->payment_status === 'paid' && !$invoice->actual_payment_date) {
                $updateData['actual_payment_date'] = Carbon::now();
            } elseif ($request->payment_status !== 'paid') {
                $updateData['actual_payment_date'] = null;
            }
        } elseif ($request->hasFile('payment_proof_file') && $invoice->payment_status === 'pending') {
            $updateData['payment_status'] = 'paid';
            $updateData['actual_payment_date'] = Carbon::now();
        }

        if (!empty($updateData)) {
            $invoice->update($updateData);
        }

        return redirect()
            ->route('change-requests.show', ['changeRequest' => $invoice->change_request_id, 'tab' => 'payment'])
            ->with('success', 'Dokumen pembayaran, invoice, dan GR untuk ' . $invoice->term_name . ' berhasil disimpan.');
    }

    /**
     * Tampilkan file Bukti Pembayaran Termin, Invoice, atau Data GR yang telah diunggah.
     */
    public function viewDocument(Invoice $invoice, string $type)
    {
        $path = match ($type) {
            'payment_proof' => $invoice->journal_file,
            'invoice' => $invoice->ba_file,
            'gr' => $invoice->gr_file,
            default => null,
        };

        if ($path && Storage::disk('public')->exists($path)) {
            return Storage::disk('public')->response($path);
        }

        return redirect()->back()->with('error', 'Dokumen belum diunggah atau file tidak ditemukan.');
    }
}
