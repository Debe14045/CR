<?php

namespace App\Http\Controllers;

use App\Http\Requests\IssueInvoiceRequest;
use App\Http\Requests\UploadInvoiceDocumentsRequest;
use App\Models\Invoice;
use App\Services\InvoiceService;
use App\Support\Attachments;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\RedirectResponse;

class InvoiceController extends Controller
{
    /** Terbitkan invoice satu termin: isi tanggal invoice & jatuh tempo, lalu beri tahu klien. */
    public function issue(IssueInvoiceRequest $request, Invoice $invoice, InvoiceService $invoices)
    {
        $invoices->issue($invoice, $request->validated());

        return $this->backToPayments($invoice, "Invoice {$invoice->invoice_number} berhasil diterbitkan dan klien sudah diberi tahu.");
    }

    /** Invoice termin dalam bentuk PDF. Klien baru bisa membukanya setelah diterbitkan. */
    public function pdf(Invoice $invoice)
    {
        $this->authorize('view', $invoice->changeRequest);
        abort_if(auth()->user()->isClient() && !$invoice->isIssued(), 404);

        $invoice->load(['changeRequest.client', 'changeRequest.project', 'changeRequest.user']);

        return Pdf::loadView('exports.change-request-invoice', compact('invoice'))
            ->setPaper('a4', 'portrait')
            ->download($invoice->invoice_number . '.pdf');
    }

    /** Unggah bukti pembayaran, dokumen invoice, dan data GR pada tab Pembayaran & GR. */
    public function uploadDocuments(UploadInvoiceDocumentsRequest $request, Invoice $invoice, InvoiceService $invoices)
    {
        $values = array_filter(['payment_status' => $request->input('payment_status')]);
        if ($request->has('gr_number')) {
            $values['gr_number'] = $request->input('gr_number');
        }

        $invoices->recordPayment($invoice, $request->user(), $request->documents(), $values);

        return $this->backToPayments($invoice, "Dokumen pembayaran, invoice, dan GR untuk {$invoice->term_name} berhasil disimpan.");
    }

    /** Tampilkan bukti pembayaran, dokumen invoice, atau data GR yang telah diunggah. */
    public function viewDocument(Invoice $invoice, string $type)
    {
        $this->authorize('view', $invoice->changeRequest);

        $path = match ($type) {
            'payment_proof' => $invoice->journal_file,
            'invoice' => $invoice->ba_file,
            'gr' => $invoice->gr_file,
            default => null,
        };

        return Attachments::response($path) ?? redirect()->back()->with('error', 'Dokumen belum diunggah atau file tidak ditemukan.');
    }

    private function backToPayments(Invoice $invoice, string $message): RedirectResponse
    {
        return redirect()
            ->route('change-requests.show', ['changeRequest' => $invoice->change_request_id, 'tab' => 'payment'])
            ->with('success', $message);
    }
}
