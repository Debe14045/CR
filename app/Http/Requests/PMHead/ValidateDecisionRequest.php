<?php

namespace App\Http\Requests\PMHead;

use App\Exceptions\WorkflowException;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;

/** Keputusan PM Head. Penolakan tanpa catatan tidak diterima. */
class ValidateDecisionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('approve', $this->route('changeRequest'));
    }

    public function rules(): array
    {
        return [
            'action' => 'required|in:approve,reject',
            'catatan_approval' => 'nullable|required_if:action,reject|string|max:2000',
        ];
    }

    public function messages(): array
    {
        return [
            'action.*' => 'Pilih Setujui atau Tolak.',
            'catatan_approval.required_if' => 'Alasan penolakan / pembatalan wajib diisi pada catatan CR Notes!',
            'catatan_approval.max' => 'Catatan maksimal 2.000 karakter.',
        ];
    }

    protected function failedValidation(Validator $validator): void
    {
        throw new WorkflowException($validator->errors()->first());
    }
}
