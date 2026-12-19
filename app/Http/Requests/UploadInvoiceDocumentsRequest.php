<?php

namespace App\Http\Requests;

use App\Services\InvoiceService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\UploadedFile;

class UploadInvoiceDocumentsRequest extends FormRequest
{
    public function authorize(InvoiceService $invoices): bool
    {
        $changeRequest = $this->route('invoice')->changeRequest;
        if (!$this->user()->can('manageInvoices', $changeRequest)) {
            return false;
        }

        $invoices->ensureBillable($changeRequest);

        return true;
    }

    public function rules(): array
    {
        $file = 'nullable|file|mimes:pdf,jpg,jpeg,png|max:5120';

        return [
            'payment_proof_file' => $file,
            'invoice_file' => $file,
            'gr_file' => $file,
            'gr_number' => 'nullable|string|max:100',
            'payment_status' => 'nullable|in:pending,paid,cancelled',
        ];
    }

    public function messages(): array
    {
        return [
            'payment_proof_file.mimes' => 'Bukti pembayaran termin wajib berformat PDF, JPG, atau PNG.',
            'invoice_file.mimes' => 'Dokumen invoice wajib berformat PDF, JPG, atau PNG.',
            'gr_file.mimes' => 'Data GR wajib berformat PDF, JPG, atau PNG.',
        ];
    }

    /** @return array<string, UploadedFile> berkas baru per kolom */
    public function documents(): array
    {
        return array_filter([
            'journal_file' => $this->file('payment_proof_file'),
            'ba_file' => $this->file('invoice_file'),
            'gr_file' => $this->file('gr_file'),
        ]);
    }
}
