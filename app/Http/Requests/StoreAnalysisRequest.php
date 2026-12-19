<?php

namespace App\Http\Requests;

use App\Services\ChangeRequestWorkflowService;
use Illuminate\Foundation\Http\FormRequest;

/** Verifikasi PM: estimasi mandays, catatan, dan solution paper. */
class StoreAnalysisRequest extends FormRequest
{
    public function authorize(ChangeRequestWorkflowService $workflow): bool
    {
        if (!$this->user()->can('analyze', $this->route('changeRequest'))) {
            return false;
        }

        $workflow->ensureAnalyzable($this->route('changeRequest'));

        return true;
    }

    protected function prepareForValidation(): void
    {
        $this->mergeIfMissing(['solution_paper_required' => 1]);
    }

    public function rules(): array
    {
        $needsFile = $this->boolean('solution_paper_required') && !$this->route('changeRequest')->solution_paper_file;

        return [
            'mindesk_analisis' => 'required|integer|min:0|max:99999',
            'mindesk_development' => 'required|integer|min:0|max:99999',
            'mindesk_testing' => 'required|integer|min:0|max:99999',
            'catatan_analisis' => 'nullable|string',
            'solution_paper_required' => 'required|in:0,1',
            'solution_paper_file' => ($needsFile ? 'required' : 'nullable') . '|mimes:pdf|max:5120',
        ];
    }

    public function messages(): array
    {
        return [
            'solution_paper_file.required' => 'Dokumen Solution Paper (PDF) wajib diunggah karena Anda memilih opsi "Butuh Solution Paper: Ya".',
            'solution_paper_file.mimes' => 'Format file ditolak! Dokumen Solution Paper wajib berekstensi PDF (.pdf).',
            'solution_paper_file.max' => 'Ukuran file Solution Paper melebihi batas maksimal 5 MB.',
        ];
    }

    public function attributes(): array
    {
        return [
            'mindesk_analisis' => 'Mandays Analisis',
            'mindesk_development' => 'Mandays Development',
            'mindesk_testing' => 'Mandays Testing',
            'solution_paper_required' => 'Kebutuhan Solution Paper',
        ];
    }
}
