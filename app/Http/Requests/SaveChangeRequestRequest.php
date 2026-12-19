<?php

namespace App\Http\Requests;

use App\Models\ChangeRequest;
use App\Models\Project;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Validator;

/**
 * Pengajuan CR baru dan perubahannya.
 * Simpan Draft hanya mewajibkan proyek dan judul; Submit mewajibkan seluruh isian bertanda bintang.
 */
class SaveChangeRequestRequest extends FormRequest
{
    private const MAX_TEXT = 25000;

    /** Nama isian pada form => nama kolom. */
    private const ALIASES = ['cr_name' => 'judul', 'detail_cr' => 'deskripsi', 'cr_notes' => 'catatan_pengajuan'];

    /** Singkatan bulan bahasa Indonesia yang tidak dikenali PHP. */
    private const MONTHS = ['/\bMei\b/i' => 'May', '/\bAgu(stus)?\b/i' => 'Aug', '/\bOkt(ober)?\b/i' => 'Oct', '/\bDes(ember)?\b/i' => 'Dec'];

    public function authorize(): bool
    {
        $changeRequest = $this->changeRequest();

        return $changeRequest
            ? $this->user()->can('update', $changeRequest)
            : $this->user()->can('create', ChangeRequest::class);
    }

    public function changeRequest(): ?ChangeRequest
    {
        return $this->route('changeRequest');
    }

    /** CR yang sudah diajukan tidak bisa kembali menjadi draft. */
    public function isDraft(): bool
    {
        return $this->input('action') === 'draft' && in_array($this->changeRequest()?->status, [null, 'draft'], true);
    }

    protected function prepareForValidation(): void
    {
        $values = [];
        foreach (self::ALIASES as $alias => $column) {
            if (!$this->has($column) && $this->filled($alias)) {
                $values[$column] = $this->input($alias);
            }
        }

        $priority = $this->input('prioritas');
        $priority = is_string($priority) ? strtolower($priority) : 'normal';
        $values['prioritas'] = in_array($priority, ['normal', 'urgent'], true) ? $priority : 'normal';

        foreach (['date', 'request_date'] as $field) {
            if (is_string($this->input($field))) {
                $values[$field] = preg_replace(array_keys(self::MONTHS), array_values(self::MONTHS), $this->input($field));
            }
        }
        // Nilai bukan teks dibuang lebih dulu agar perbandingan tanggal tidak error.
        if (is_array($this->input('date'))) {
            $values['date'] = 'tidak valid';
        } elseif (!$this->filled('date')) {
            $values['date'] = ($this->changeRequest()?->tanggal_pengajuan ?? Carbon::today())->toDateString();
        }

        if (!$this->filled('project_id')) {
            $values['project_id'] = $this->projectIdFromName() ?? $this->changeRequest()?->project_id;
        }

        $this->merge($values);
    }

    private function projectIdFromName(): ?int
    {
        $name = $this->input('nama_project');
        if (!is_string($name) || trim($name) === '') {
            return null;
        }

        return Project::query()
            ->when($this->user()->isClient(), fn ($q) => $q->where('client_id', $this->user()->clientPic?->client_id))
            ->where(fn ($q) => $q->where('nama_proyek', $name)->orWhere('kode_proyek', $name))
            ->value('id');
    }

    public function rules(): array
    {
        $onSubmit = $this->isDraft() ? 'nullable' : 'required';

        return [
            'project_id' => 'required|integer|exists:projects,id',
            'judul' => 'required|string|max:155',
            'prioritas' => 'required|in:normal,urgent',
            'deskripsi' => $onSubmit . '|string',
            'cr_owner' => $onSubmit . '|string|max:50',
            'date' => 'bail|required|string|date',
            'request_date' => $this->isDraft() ? 'nullable|date' : 'required|date|after_or_equal:date',
            'catatan_pengajuan' => 'nullable|string|max:' . self::MAX_TEXT,
            'alasan' => 'nullable|string',
            'dokumen_cr' => 'nullable|mimes:pdf|max:5120',
            'dokumen_fsd' => 'nullable|mimes:pdf|max:5120',
            'dokumen_lainnya' => 'nullable|mimes:pdf|max:5120',
            'dokumen_link' => ['nullable', 'string', 'max:500', 'url:https', 'regex:~^https://(drive|docs)\.google\.com/~i'],
        ];
    }

    public function messages(): array
    {
        $pdfOnly = 'Format file ditolak! Dokumen CR wajib berformat PDF (.pdf). Dokumen selain PDF tidak diperbolehkan.';

        return [
            'project_id.required' => 'Pilih proyek yang sudah terdaftar. Bila belum ada, minta Admin menambahkannya.',
            'judul.max' => 'Judul CR maksimal 155 karakter.',
            'deskripsi.required' => 'Detail CR wajib diisi sebelum CR diajukan.',
            'cr_owner.required' => 'CR Owner wajib diisi sebelum CR diajukan.',
            'cr_owner.max' => 'CR Owner maksimal 50 karakter.',
            'request_date.required' => 'Target Go-Live wajib diisi sebelum CR diajukan.',
            'request_date.after_or_equal' => 'Target Go-Live tidak boleh sebelum tanggal pengajuan.',
            'catatan_pengajuan.max' => 'Catatan pengajuan maksimal 25.000 karakter.',
            'dokumen_cr.mimes' => $pdfOnly,
            'dokumen_fsd.mimes' => $pdfOnly,
            'dokumen_lainnya.mimes' => 'Hanya file berformat PDF (.pdf) yang diperbolehkan.',
            'dokumen_link.*' => 'Tautan dokumen harus berupa tautan Google Drive atau Google Docs (https://drive.google.com/...).',
        ];
    }

    public function after(): array
    {
        return [
            function (Validator $validator) {
                $html = $this->input('deskripsi');
                if (is_string($html) && $html !== '') {
                    $length = mb_strlen(trim(str_replace("\u{A0}", ' ', html_entity_decode(strip_tags($html)))));
                    if ($length > self::MAX_TEXT) {
                        $validator->errors()->add('deskripsi', 'Detail CR melebihi batas maksimal 25.000 karakter (terdeteksi ' . number_format($length) . ' karakter). Harap ringkas penjelasan Anda.');
                    } elseif ($length === 0 && !$this->isDraft()) {
                        $validator->errors()->add('deskripsi', $this->messages()['deskripsi.required']);
                    }
                }

                // CR yang sudah diajukan tetap dapat diperbaiki Admin walaupun proyeknya kemudian selesai.
                $current = $this->changeRequest();
                $keepsProject = $current && $current->status !== 'draft' && (int) $current->project_id === (int) $this->input('project_id');
                if (!$validator->errors()->has('project_id') && !$keepsProject && !Project::active()->whereKey($this->input('project_id'))->exists()) {
                    $validator->errors()->add('project_id', 'Proyek ini sudah selesai sehingga tidak dapat menerima Change Request baru.');
                }

                $user = $this->user();
                if ($user->isClient() && !$validator->errors()->has('project_id')) {
                    $clientId = $user->clientPic?->client_id ?? $this->changeRequest()?->client_id;
                    if (!$clientId || (int) Project::whereKey($this->input('project_id'))->value('client_id') !== (int) $clientId) {
                        $validator->errors()->add('project_id', 'Proyek yang dipilih tidak terdaftar untuk perusahaan Anda.');
                    }
                }
            },
        ];
    }

    /**
     * Nilai kolom pengajuan. Kolom alur kerja (status, harga, approval) sengaja tidak ada di sini
     * agar tidak bisa dimanipulasi dari form.
     */
    public function attributesToSave(): array
    {
        $data = $this->only(['project_id', 'judul', 'prioritas', 'catatan_pengajuan', 'alasan', 'cr_owner', 'dokumen_link']);
        $data['deskripsi'] = (string) $this->input('deskripsi');
        $data['tanggal_pengajuan'] = Carbon::parse($this->input('date'));
        if ($this->filled('request_date')) {
            $data['target_selesai'] = Carbon::parse($this->input('request_date'));
        }

        return $data;
    }

    /** @return array<string, UploadedFile> berkas baru per kolom */
    public function attachments(): array
    {
        return array_filter([
            'dokumen_cr' => $this->file('dokumen_cr') ?? $this->file('dokumen_fsd'),
            'dokumen_lainnya' => $this->file('dokumen_lainnya'),
        ]);
    }
}
