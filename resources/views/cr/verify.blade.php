@extends('layouts.app')

@section('title', 'Verifikasi CR · ' . ($changeRequest->kode_cr ?: 'CR-' . $changeRequest->id))

@section('content')
@php
    $crTitle = $changeRequest->judul ?: ('Change Request #' . $changeRequest->id);
    $crCode = $changeRequest->kode_cr ?: ('CR-' . str_pad($changeRequest->id, 4, '0', STR_PAD_LEFT));
    $companyName = $changeRequest->client?->company ?: ($changeRequest->klien ?: '-');
    $cleanName = trim(preg_replace('/^(pt\.?|cv\.?)\s+/i', '', $companyName));
    $words = preg_split('/\s+/', $cleanName);
    $clientInitial = $changeRequest->client?->nickname
        ?: (count($words) >= 2
            ? strtoupper(substr($words[0], 0, 1) . substr($words[1], 0, 1))
            : strtoupper(substr($cleanName ?: 'CR', 0, 2)));
    $picName = $changeRequest->pic_sales ?: ($changeRequest->owner_cr ?: ($changeRequest->user?->name ?: '-'));
    $projectName = $changeRequest->project?->nama_proyek ?: ($changeRequest->proyek_terkait ?: '-');
    $tanggalPengajuan = $changeRequest->tanggal_pengajuan
        ? $changeRequest->tanggal_pengajuan->translatedFormat('d M Y')
        : ($changeRequest->created_at ? $changeRequest->created_at->translatedFormat('d M Y') : '-');
    $priorityLabel = ucfirst($changeRequest->prioritas ?: 'Normal');
    $badgeCfg = $changeRequest->statusBadgeConfig();
    $oldAnalisis = old('mindesk_analisis', (string) ((int) ($changeRequest->mindesk_analisis ?? 0)));
    $oldDev = old('mindesk_development', (string) ((int) ($changeRequest->mindesk_development ?? 0)));
    $oldTest = old('mindesk_testing', (string) ((int) ($changeRequest->mindesk_testing ?? 0)));
    $oldTotal = (int) ($oldAnalisis ?: 0) + (int) ($oldDev ?: 0) + (int) ($oldTest ?: 0);
    $spRequiredVal = (int) old('solution_paper_required', $changeRequest->solution_paper_required ?? 1);
@endphp

<div style="font-family: 'Plus Jakarta Sans', sans-serif; color: #0F172A; width: 100%; box-sizing: border-box; padding-bottom: 3.5rem;">

    {{-- HEADER HALAMAN --}}
    <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 20px; flex-wrap: wrap; gap: 12px;">
        <div>
            <h1 style="font-size: 1.65rem; font-weight: 800; color: #0F172A; letter-spacing: -0.02em; margin: 0 0 3px; line-height: 1.2;">
                Verifikasi Change Request
            </h1>
            <p style="font-size: 0.82rem; color: #64748B; margin: 0;">Lengkapi estimasi mandays, catatan analisis, dan Solution Paper sebelum diteruskan ke PM Head</p>
        </div>
        <a href="{{ route('change-requests.show', $changeRequest) }}"
           class="btn btn-sm fw-bold d-inline-flex align-items-center gap-2"
           style="background: #FFFFFF; color: #334155; border: 1.5px solid #CBD5E1; border-radius: 10px; padding: 0.5rem 1rem; font-size: 0.82rem; text-decoration: none;">
            <i class="bi bi-arrow-left"></i>
            <span>Kembali ke Detail CR</span>
        </a>
    </div>
    <div style="height: 1.5px; background: #E2E8F0; margin: 0 0 20px;"></div>

    {{-- ALERT ERROR VALIDASI --}}
    @if($errors->any())
        <div class="alert alert-danger border-0 shadow-sm mb-4" style="background: #FEF2F2; color: #991B1B; border-left: 4px solid #DC2626 !important; border-radius: 10px;">
            <div class="fw-bold small mb-1"><i class="bi bi-exclamation-triangle-fill me-1"></i>Periksa kembali input berikut:</div>
            <ul class="mb-0 small ps-3">
                @foreach($errors->all() as $err)
                    <li>{{ $err }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    {{-- RINGKASAN REFERENSI CR --}}
    <div style="background: #FFFFFF; border: 1px solid #CBD5E1; border-radius: 16px; padding: 20px 24px; margin-bottom: 20px;">
        <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 pb-3 mb-3 border-bottom">
            <div class="d-flex align-items-center gap-2 flex-wrap">
                <span class="font-monospace fw-bold px-2 py-1" style="background: #EFF6FF; color: #1E40AF; border-radius: 6px; font-size: 0.78rem;">{{ $crCode }}</span>
                <h2 class="fw-bold mb-0" style="font-size: 1.15rem; color: #0F172A;">{{ $crTitle }}</h2>
                <span class="badge px-3 py-1 fw-bold" style="background: {{ $badgeCfg['bg'] }}; color: {{ $badgeCfg['color'] }}; border-radius: 999px; font-size: 0.72rem;">
                    {{ $badgeCfg['text'] }}
                </span>
            </div>
            <span class="px-3 py-1 fw-semibold" style="border: 1px solid #E2E8F0; background: #F8FAFC; color: #475569; border-radius: 6px; font-size: 0.75rem;">
                Prioritas: {{ $priorityLabel }}
            </span>
        </div>

        <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(160px, 1fr)); gap: 16px;">
            <div>
                <div style="color: #94A3B8; font-size: 0.66rem; font-weight: 700; text-transform: uppercase;">Nama Perusahaan</div>
                <div style="color: #0F172A; font-size: 0.84rem; font-weight: 800;">{{ $companyName }}</div>
            </div>
            <div>
                <div style="color: #94A3B8; font-size: 0.66rem; font-weight: 700; text-transform: uppercase;">Inisial Klien</div>
                <div style="color: #0F172A; font-size: 0.84rem; font-weight: 800;">{{ strtoupper($clientInitial) }}</div>
            </div>
            <div>
                <div style="color: #94A3B8; font-size: 0.66rem; font-weight: 700; text-transform: uppercase;">Nama PIC</div>
                <div style="color: #0F172A; font-size: 0.84rem; font-weight: 800;">{{ $picName }}</div>
            </div>
            <div>
                <div style="color: #94A3B8; font-size: 0.66rem; font-weight: 700; text-transform: uppercase;">Nama Project</div>
                <div style="color: #0F172A; font-size: 0.84rem; font-weight: 800;">{{ $projectName }}</div>
            </div>
            <div>
                <div style="color: #94A3B8; font-size: 0.66rem; font-weight: 700; text-transform: uppercase;">Tanggal Pengajuan</div>
                <div style="color: #0F172A; font-size: 0.84rem; font-weight: 800;">{{ $tanggalPengajuan }}</div>
            </div>
        </div>
    </div>

    {{-- FORM VERIFIKASI CR --}}
    <div style="background: #FFFFFF; border: 1.5px solid #DCE6F1; border-radius: 18px; padding: 26px 28px; box-shadow: 0 1px 4px rgba(15, 23, 42, 0.03);">
        <h3 style="font-size: 1.1rem; font-weight: 800; color: #0F172A; margin-bottom: 20px;">
            <i class="bi bi-clipboard2-check-fill text-primary me-2"></i>Form Verifikasi &amp; Estimasi PM
        </h3>

        <form id="formVerifikasiCr" method="POST" action="{{ route('change-requests.analysis', $changeRequest) }}" enctype="multipart/form-data"
              data-confirm-title="Konfirmasi Verifikasi CR"
              data-confirm="Data estimasi mandays dan Solution Paper akan disimpan ke database serta diteruskan ke PM Head. Lanjutkan?"
              data-confirm-variant="success"
              data-confirm-btn="Ya, Verifikasi CR"
              onsubmit="return validateVerifikasiCr(event)">
            @csrf

            <div style="margin-bottom: 22px;">
                <label style="font-size: 0.8rem; font-weight: 700; color: #1E293B; margin-bottom: 10px; display: block;">
                    Estimasi Mandays PM <span style="color: #EF4444;">*</span>
                </label>
                <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(160px, 1fr)); gap: 16px;">
                    <div>
                        <label style="font-size: 0.74rem; font-weight: 700; margin-bottom: 6px; display: block;">Analisis (hari) <span class="text-danger">*</span></label>
                        <input type="number" id="v_analisis" name="mindesk_analisis" min="0" step="1"
                               value="{{ $oldAnalisis }}"
                               placeholder="0"
                               onkeydown="if(['e','E','+','-','.'].includes(event.key)) event.preventDefault();"
                               onfocus="handleMandaysFocus(this)" onclick="handleMandaysFocus(this)" onblur="handleMandaysBlur(this)"
                               oninput="handleMandaysInput(this)" required
                               style="width: 100%; height: 42px; background: #FFFFFF; border: 1.5px solid #CBD5E1; border-radius: 8px; padding: 0 14px;">
                    </div>
                    <div>
                        <label style="font-size: 0.74rem; font-weight: 700; margin-bottom: 6px; display: block;">Development (hari) <span class="text-danger">*</span></label>
                        <input type="number" id="v_dev" name="mindesk_development" min="0" step="1"
                               value="{{ $oldDev }}"
                               placeholder="0"
                               onkeydown="if(['e','E','+','-','.'].includes(event.key)) event.preventDefault();"
                               onfocus="handleMandaysFocus(this)" onclick="handleMandaysFocus(this)" onblur="handleMandaysBlur(this)"
                               oninput="handleMandaysInput(this)" required
                               style="width: 100%; height: 42px; background: #FFFFFF; border: 1.5px solid #CBD5E1; border-radius: 8px; padding: 0 14px;">
                    </div>
                    <div>
                        <label style="font-size: 0.74rem; font-weight: 700; margin-bottom: 6px; display: block;">Testing (hari) <span class="text-danger">*</span></label>
                        <input type="number" id="v_test" name="mindesk_testing" min="0" step="1"
                               value="{{ $oldTest }}"
                               placeholder="0"
                               onkeydown="if(['e','E','+','-','.'].includes(event.key)) event.preventDefault();"
                               onfocus="handleMandaysFocus(this)" onclick="handleMandaysFocus(this)" onblur="handleMandaysBlur(this)"
                               oninput="handleMandaysInput(this)" required
                               style="width: 100%; height: 42px; background: #FFFFFF; border: 1.5px solid #CBD5E1; border-radius: 8px; padding: 0 14px;">
                    </div>
                    <div>
                        <label style="font-size: 0.74rem; font-weight: 700; margin-bottom: 6px; display: block;">Total Mandays</label>
                        <input type="text" id="v_total" readonly value="{{ $oldTotal }}"
                               style="width: 100%; height: 42px; background: #EEF2F6; border: 1.5px solid #CBD5E1; border-radius: 8px; padding: 0 14px; font-weight: 700; color: #0F172A;">
                    </div>
                </div>
            </div>

            <div style="margin-bottom: 22px;">
                <label style="font-size: 0.8rem; font-weight: 700; margin-bottom: 6px; display: block;">
                    CR Notes / Catatan Verifikasi atau Revisi
                </label>
                <textarea id="v_catatan_analisis" name="catatan_analisis" rows="4"
                          placeholder="Tulis hasil analisis atau catatan revisi jika dikembalikan ke Client..."
                          style="width: 100%; border: 1.5px solid #CBD5E1; border-radius: 8px; padding: 12px; font-size: 0.86rem;">{{ old('catatan_analisis', $changeRequest->catatan_analisis) }}</textarea>
            </div>

            {{-- TOGGLE SOLUTION PAPER (MANDATORY FILE KETIKA YA) --}}
            <div style="display: grid; grid-template-columns: auto 1fr; gap: 32px; align-items: start; margin-bottom: 30px;" class="flex-wrap">
                <div>
                    <label style="font-size: 0.76rem; font-weight: 700; color: #0F172A; margin-bottom: 8px; display: block;">
                        Butuh Solution Paper? <span class="text-danger">*</span>
                    </label>
                    <input type="hidden" id="input_sp_required" name="solution_paper_required" value="{{ $spRequiredVal }}">
                    <div style="display: flex; align-items: center; gap: 10px;">
                        <button type="button" id="btn_sp_ya" onclick="toggleSolutionPaper(1)"
                                style="background: {{ $spRequiredVal === 1 ? '#E0F2FE' : '#FFFFFF' }}; border: 1.5px solid {{ $spRequiredVal === 1 ? '#0098EA' : '#CBD5E1' }}; border-radius: 8px; padding: 8px 18px; display: inline-flex; align-items: center; gap: 8px; cursor: pointer; color: {{ $spRequiredVal === 1 ? '#0284C7' : '#64748B' }}; font-weight: {{ $spRequiredVal === 1 ? '700' : '600' }}; font-size: 0.82rem;">
                            <span id="dot_sp_ya" style="width: 16px; height: 16px; border-radius: 50%; border: 2px solid {{ $spRequiredVal === 1 ? '#0098EA' : '#CBD5E1' }}; display: inline-flex; align-items: center; justify-content: center;">
                                @if($spRequiredVal === 1)
                                    <span style="width: 8px; height: 8px; border-radius: 50%; background: #0098EA;"></span>
                                @endif
                            </span>
                            Ya
                        </button>
                        <button type="button" id="btn_sp_tidak" onclick="toggleSolutionPaper(0)"
                                style="background: {{ $spRequiredVal === 0 ? '#E0F2FE' : '#FFFFFF' }}; border: 1.5px solid {{ $spRequiredVal === 0 ? '#0098EA' : '#CBD5E1' }}; border-radius: 8px; padding: 8px 18px; display: inline-flex; align-items: center; gap: 8px; cursor: pointer; color: {{ $spRequiredVal === 0 ? '#0284C7' : '#64748B' }}; font-weight: {{ $spRequiredVal === 0 ? '700' : '600' }}; font-size: 0.82rem;">
                            <span id="dot_sp_tidak" style="width: 16px; height: 16px; border-radius: 50%; border: 2px solid {{ $spRequiredVal === 0 ? '#0098EA' : '#CBD5E1' }}; display: inline-flex; align-items: center; justify-content: center;">
                                @if($spRequiredVal === 0)
                                    <span style="width: 8px; height: 8px; border-radius: 50%; background: #0098EA;"></span>
                                @endif
                            </span>
                            Tidak
                        </button>
                    </div>
                </div>

                <div id="upload_sp_container" style="display: {{ $spRequiredVal === 1 ? 'block' : 'none' }};">
                    <label style="font-size: 0.76rem; font-weight: 700; color: #0F172A; margin-bottom: 8px; display: block;">
                        Upload Solution Paper (PDF, maks. 5 MB) <span class="text-danger">*</span>
                    </label>
                    <div id="sp_upload_box" style="display: flex; align-items: center; background: #FFFFFF; border: 1.5px solid #38BDF8; border-radius: 8px; height: 42px; overflow: hidden; width: 100%; max-width: 540px; transition: all 0.2s ease;">
                        <input type="file" id="sp_file_input" name="solution_paper_file" accept=".pdf,application/pdf" style="display: none;" onchange="handleSolutionPaperFile(this)">
                        <button type="button" onclick="document.getElementById('sp_file_input').click()"
                                style="background: #0B3C70; color: #FFFFFF; font-size: 0.78rem; font-weight: 700; height: 100%; padding: 0 16px; display: inline-flex; align-items: center; gap: 8px; border: none; cursor: pointer; flex-shrink: 0;">
                            <i class="bi bi-cloud-arrow-up-fill"></i> Pilih File
                        </button>
                        <span id="sp_file_name" style="padding: 0 16px; color: {{ !empty($changeRequest->solution_paper_file) ? '#0F172A' : '#94A3B8' }}; font-size: 0.78rem; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; flex: 1;">
                            @if(!empty($changeRequest->solution_paper_file))
                                File tersimpan: {{ basename($changeRequest->solution_paper_file) }}
                            @else
                                Tidak ada file yang dipilih
                            @endif
                        </span>
                    </div>
                </div>
            </div>

            <div style="display: flex; justify-content: flex-end; gap: 12px; flex-wrap: wrap;">
                <a href="{{ route('change-requests.show', $changeRequest) }}"
                   style="background: #FFFFFF; color: #475569; border: 1.5px solid #CBD5E1; border-radius: 8px; padding: 10px 20px; font-weight: 700; text-decoration: none; font-size: 0.86rem;">
                    Batal
                </a>
                <button type="submit" name="action" value="reject" formnovalidate
                        data-confirm-title="Konfirmasi Pengembalian Revisi"
                        data-confirm="Change Request ini akan dikembalikan ke Client dengan status Perlu Revisi beserta catatan yang Anda tulis. Lanjutkan?"
                        data-confirm-variant="warning"
                        data-confirm-btn="Ya, Kembalikan Revisi"
                        style="background: #F59E0B; color: #FFFFFF; border: none; border-radius: 8px; padding: 10px 22px; font-weight: 700; cursor: pointer; font-size: 0.86rem;">
                    Kembalikan untuk Revisi
                </button>
                <button type="submit" name="action" value="approve"
                        style="background: #10B981; color: #FFFFFF; border: none; border-radius: 8px; padding: 10px 24px; font-weight: 700; cursor: pointer; font-size: 0.86rem;">
                    <i class="bi bi-check-circle me-1"></i>Verifikasi CR
                </button>
            </div>
        </form>
    </div>
</div>

<script>
    function handleMandaysFocus(el) {
        if (el.value === '0') {
            el.value = '';
        }
    }

    function handleMandaysBlur(el) {
        if (el.value === '' || isNaN(parseInt(el.value, 10))) {
            el.value = '0';
        }
        calcTotalMandays();
    }

    function handleMandaysInput(el) {
        el.value = el.value.replace(/[^0-9]/g, '');
        calcTotalMandays();
    }

    function calcTotalMandays() {
        var a = parseInt(document.getElementById('v_analisis')?.value || 0, 10) || 0;
        var d = parseInt(document.getElementById('v_dev')?.value || 0, 10) || 0;
        var t = parseInt(document.getElementById('v_test')?.value || 0, 10) || 0;
        var totEl = document.getElementById('v_total');
        if (totEl) totEl.value = a + d + t;
    }

    function toggleSolutionPaper(isRequired) {
        document.getElementById('input_sp_required').value = isRequired;
        var box = document.getElementById('upload_sp_container');
        var btnYa = document.getElementById('btn_sp_ya');
        var btnTidak = document.getElementById('btn_sp_tidak');
        var dotYa = document.getElementById('dot_sp_ya');
        var dotTidak = document.getElementById('dot_sp_tidak');

        if (isRequired === 1) {
            if (box) box.style.display = 'block';
            if (btnYa) {
                btnYa.style.background = '#E0F2FE';
                btnYa.style.borderColor = '#0098EA';
                btnYa.style.color = '#0284C7';
                btnYa.style.fontWeight = '700';
            }
            if (dotYa) {
                dotYa.innerHTML = '<span style="width: 8px; height: 8px; border-radius: 50%; background: #0098EA;"></span>';
                dotYa.style.borderColor = '#0098EA';
            }
            if (btnTidak) {
                btnTidak.style.background = '#FFFFFF';
                btnTidak.style.borderColor = '#CBD5E1';
                btnTidak.style.color = '#64748B';
                btnTidak.style.fontWeight = '600';
            }
            if (dotTidak) {
                dotTidak.innerHTML = '';
                dotTidak.style.borderColor = '#CBD5E1';
            }
        } else {
            if (box) box.style.display = 'none';
            if (btnYa) {
                btnYa.style.background = '#FFFFFF';
                btnYa.style.borderColor = '#CBD5E1';
                btnYa.style.color = '#64748B';
                btnYa.style.fontWeight = '600';
            }
            if (dotYa) {
                dotYa.innerHTML = '';
                dotYa.style.borderColor = '#CBD5E1';
            }
            if (btnTidak) {
                btnTidak.style.background = '#E0F2FE';
                btnTidak.style.borderColor = '#0098EA';
                btnTidak.style.color = '#0284C7';
                btnTidak.style.fontWeight = '700';
            }
            if (dotTidak) {
                dotTidak.innerHTML = '<span style="width: 8px; height: 8px; border-radius: 50%; background: #0098EA;"></span>';
                dotTidak.style.borderColor = '#0098EA';
            }
        }
    }

    function handleSolutionPaperFile(input) {
        var fileNameSpan = document.getElementById('sp_file_name');
        var uploadBox = document.getElementById('sp_upload_box');
        if (input.files && input.files[0]) {
            var file = input.files[0];
            var ext = file.name.split('.').pop().toLowerCase();
            if (ext !== 'pdf') {
                if (typeof window.showAppToast === 'function') {
                    window.showAppToast('Format dokumen tidak didukung! Hanya menerima file PDF (.pdf).', 'error');
                }
                input.value = '';
                if (fileNameSpan) {
                    fileNameSpan.textContent = 'Tidak ada file yang dipilih';
                    fileNameSpan.style.color = '#94A3B8';
                }
                if (uploadBox) uploadBox.style.borderColor = '#EF4444';
                return;
            }
            if (file.size > 5 * 1024 * 1024) {
                if (typeof window.showAppToast === 'function') {
                    window.showAppToast('Ukuran file Solution Paper melebihi batas maksimal 5 MB!', 'error');
                }
                input.value = '';
                if (fileNameSpan) {
                    fileNameSpan.textContent = 'Tidak ada file yang dipilih';
                    fileNameSpan.style.color = '#94A3B8';
                }
                if (uploadBox) uploadBox.style.borderColor = '#EF4444';
                return;
            }
            if (fileNameSpan) {
                fileNameSpan.textContent = file.name;
                fileNameSpan.style.color = '#0F172A';
            }
            if (uploadBox) uploadBox.style.borderColor = '#10B981';
        }
    }

    function validateVerifikasiCr(event) {
        var submitter = event && event.submitter ? event.submitter : document.activeElement;
        if (submitter && submitter.value === 'reject') {
            var notesEl = document.getElementById('v_catatan_analisis');
            var notesVal = notesEl ? notesEl.value.trim() : '';
            if (!notesVal) {
                if (event) event.preventDefault();
                if (typeof window.showAppToast === 'function') {
                    window.showAppToast('Catatan revisi wajib diisi sebelum mengembalikan CR!', 'warning');
                }
                if (notesEl) notesEl.focus();
                return false;
            }
            return true;
        }

        ['v_analisis', 'v_dev', 'v_test'].forEach(function(id) {
            var el = document.getElementById(id);
            if (el && (el.value === '' || isNaN(parseInt(el.value, 10)))) {
                el.value = '0';
            }
        });
        var a = parseInt(document.getElementById('v_analisis')?.value || 0, 10) || 0;
        var d = parseInt(document.getElementById('v_dev')?.value || 0, 10) || 0;
        var t = parseInt(document.getElementById('v_test')?.value || 0, 10) || 0;

        if (a < 0 || d < 0 || t < 0) {
            if (event) event.preventDefault();
            if (typeof window.showAppToast === 'function') {
                window.showAppToast('Nilai estimasi mandays tidak boleh negatif!', 'warning');
            }
            return false;
        }

        var isSpRequired = document.getElementById('input_sp_required')?.value === '1';
        var fileInput = document.getElementById('sp_file_input');
        var hasExistingFile = {{ (!empty($changeRequest->solution_paper_file) || !empty($changeRequest->solution_paper_url)) ? 'true' : 'false' }};
        var uploadBox = document.getElementById('sp_upload_box');

        if (isSpRequired && !hasExistingFile && (!fileInput || !fileInput.files || fileInput.files.length === 0)) {
            if (event) event.preventDefault();
            if (typeof window.showAppToast === 'function') {
                window.showAppToast('Dokumen Solution Paper (PDF) wajib diunggah karena opsi "Butuh Solution Paper" dipilih YA.', 'error');
            }
            if (uploadBox) {
                uploadBox.style.borderColor = '#EF4444';
                uploadBox.scrollIntoView({ behavior: 'smooth', block: 'center' });
            }
            return false;
        }

        return true;
    }
</script>
@endsection
