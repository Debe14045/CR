<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/** Pembaruan status pengerjaan. Urutan tahapnya diperiksa oleh ChangeRequestWorkflowService. */
class UpdateStatusRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('updateStatus', $this->route('changeRequest'));
    }

    public function rules(): array
    {
        return [
            'status' => 'required|string|in:draft,diajukan,awaiting_pm,analisa,awaiting_pmh,validated,quotation,development,sit,uat,training,golive,invoicing,selesai,ditolak',
            'reject_reason' => 'nullable|required_if:status,ditolak|string|max:2000',
            'catatan_revisi' => 'nullable|string',
            'catatan_status' => 'nullable|string|max:5000',
            'berita_acara_file' => 'nullable|mimes:pdf,doc,docx|max:5120',
            'berita_acara_no' => 'nullable|string|max:255',
            'berita_acara_date' => 'nullable|date',
        ];
    }

    public function messages(): array
    {
        return [
            'reject_reason.required_if' => 'Alasan penolakan wajib diisi.',
            'berita_acara_file.mimes' => 'Berita Acara wajib berformat PDF, DOC, atau DOCX.',
        ];
    }
}
