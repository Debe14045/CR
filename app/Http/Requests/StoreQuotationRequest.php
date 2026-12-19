<?php

namespace App\Http\Requests;

use App\Services\QuotationService;
use Illuminate\Foundation\Http\FormRequest;

/** Quotation dan daftar termin dari Presales. */
class StoreQuotationRequest extends FormRequest
{
    public function authorize(QuotationService $quotations): bool
    {
        if (!$this->user()->can('quote', $this->route('changeRequest'))) {
            return false;
        }

        $quotations->ensureQuotable($this->route('changeRequest'));

        return true;
    }

    protected function prepareForValidation(): void
    {
        if (is_array($this->input('quotation_date'))) {
            $this->merge(['quotation_date' => 'tidak valid']);
        }

        if ($this->filled('termins_json')) {
            $json = $this->input('termins_json');
            $termins = is_string($json) ? json_decode($json, true) : null;
            $this->merge(['termins' => is_array($termins) ? array_values($termins) : 'tidak valid']);
        }
    }

    public function rules(): array
    {
        return [
            'harga_penawaran' => 'required|numeric|decimal:0,2|min:1|max:' . QuotationService::MAX_AMOUNT,
            'quotation_file' => 'nullable|mimes:pdf|max:5120',
            'quotation_date' => 'nullable|date',
            'quotation_valid_until' => 'nullable|date|after_or_equal:quotation_date',
            'quotation_delivery_method' => 'nullable|in:email,whatsapp,portal',
            'quotation_delivery_target' => 'nullable|string|max:255',
            'termins' => 'nullable|array|max:50',
        ];
    }

    public function messages(): array
    {
        return [
            'harga_penawaran.decimal' => 'Harga penawaran maksimal dua angka di belakang koma.',
            'harga_penawaran.min' => 'Harga penawaran harus lebih besar dari Rp 0.',
            'quotation_valid_until.after_or_equal' => 'Tanggal berlaku quotation tidak boleh sebelum tanggal dibuat.',
        ];
    }

    public function attributes(): array
    {
        return ['harga_penawaran' => 'Harga penawaran', 'termins' => 'Daftar termin', 'quotation_file' => 'Dokumen Quotation'];
    }

    public function quotation(): array
    {
        return $this->safe()->only([
            'harga_penawaran', 'quotation_date', 'quotation_valid_until', 'quotation_delivery_method', 'quotation_delivery_target',
        ]);
    }

    /** Null bila form tidak mengirim daftar termin (termin yang tersimpan dipertahankan). */
    public function termins(): ?array
    {
        return $this->input('termins');
    }
}
