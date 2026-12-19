<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class IssueInvoiceRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('manageInvoices', $this->route('invoice')->changeRequest);
    }

    protected function prepareForValidation(): void
    {
        if (is_array($this->input('invoice_date'))) {
            $this->merge(['invoice_date' => 'tidak valid']);
        }
    }

    public function rules(): array
    {
        return [
            'invoice_date' => 'required|date',
            'planned_payment_date' => 'required|date|after_or_equal:invoice_date',
        ];
    }

    public function messages(): array
    {
        return ['planned_payment_date.after_or_equal' => 'Jatuh tempo tidak boleh sebelum tanggal invoice.'];
    }

    public function attributes(): array
    {
        return ['invoice_date' => 'Tanggal invoice', 'planned_payment_date' => 'Jatuh tempo'];
    }
}
