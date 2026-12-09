@extends('layouts.app')

@section('title', 'Tambah Klien & Akun PIC • PT. ITPI Technology')

@section('content')
<div class="page-shell" style="width: 100%; padding: 0.25rem 0.5rem 3rem; font-family: 'Plus Jakarta Sans', -apple-system, BlinkMacSystemFont, sans-serif;">

    {{-- ── 1. Page Header (Sesuai Gaya Ajukan CR) ── --}}
    <div class="mb-4">
        <h1 class="fw-bold mb-1" style="color: #0F172A; font-size: 1.68rem; font-weight: 800; letter-spacing: -0.02em; line-height: 1.2;">
            Tambah Klien &amp; Akun Login PIC
        </h1>
        <div style="color: #64748B; font-size: 0.82rem; font-weight: 400;">
            Daftarkan perusahaan klien mitra dan buatkan akun login PIC resmi
        </div>
    </div>

    @if($errors->any())
        <div class="alert alert-danger mb-4 shadow-sm" style="border-radius: 12px; border: 1px solid #FECACA; background: #FEF2F2;">
            <div class="fw-bold small mb-1 text-danger">
                <i class="bi bi-exclamation-triangle-fill me-1"></i> Terdapat kesalahan pada formulir:
            </div>
            <ul class="mb-0 small text-danger ps-3">
                @foreach($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <form action="{{ route('admin.clients.store') }}" method="POST" id="createClientForm" onsubmit="return validateClientForm(event)">
        @csrf

        {{-- ── CARD 1: Data Perusahaan Klien ── --}}
        <div class="card border-0 mb-4 shadow-xs" style="border-radius: 14px; background: #FFFFFF; border: 1px solid #E2E8F0 !important;">
            <div class="d-flex align-items-center justify-content-between px-4 py-3" style="background: #DFEDFD; border-bottom: 1px solid rgba(0,0,0,0.03); border-top-left-radius: 13px; border-top-right-radius: 13px;">
                <div class="d-flex align-items-center gap-2">
                    <div class="d-flex align-items-center justify-content-center text-white rounded-circle shadow-xs"
                         style="width: 32px; height: 32px; background: #156BE9; flex-shrink: 0;">
                        <i class="bi bi-buildings" style="font-size: 1rem;"></i>
                    </div>
                    <span class="fw-bold" style="color: #0F172A; font-size: 0.95rem; letter-spacing: -0.01em;">1. Profil Perusahaan Klien</span>
                </div>
                <div class="d-none d-sm-block" style="font-size: 0.78rem; color: #64748B; font-weight: 400;">
                    Lengkapi informasi resmi badan usaha atau instansi mitra klien
                </div>
            </div>
            <div class="p-4" style="background: #FFFFFF;">
                <style>
                    .card-client-profile-grid {
                        display: grid;
                        grid-template-columns: minmax(240px, 340px) 130px minmax(0, 1fr);
                        gap: 16px;
                        align-items: start;
                    }
                    @media (max-width: 820px) {
                        .card-client-profile-grid {
                            grid-template-columns: 1fr;
                        }
                    }
                </style>
                <div class="card-client-profile-grid">
                    {{-- 1. Nama Perusahaan / Instansi (Dikecilkan proporsinya) --}}
                    <div>
                        <label class="form-label fw-bold mb-1 text-truncate w-100" style="font-size: 0.78rem; color: #0F172A;">
                            Nama Perusahaan / Instansi <span style="color: #EF4444;">*</span>
                        </label>
                        <input type="text" name="company" id="company_input" maxlength="50" class="form-control @error('company') is-invalid @enderror"
                               placeholder="Contoh: PT. Bank Central Asia Tbk"
                               value="{{ old('company') }}" required
                               oninput="handleCompanyInput()"
                               style="background: #FFFFFF; border: 1px solid #CBD5E1; border-radius: 8px; height: 42px; padding: 0 14px; font-size: 0.84rem; font-weight: 500; color: #1E293B;">
                        @error('company')
                            <div class="invalid-feedback">{{ $message }}</div>
                        @enderror
                    </div>

                    {{-- 2. Nama Singkat (Dikecilkan, Otomatis 4 Karakter, & Disable) --}}
                    <div>
                        <label class="form-label fw-bold mb-1 text-truncate" style="font-size: 0.78rem; color: #0F172A;">
                            Singkatan
                        </label>
                        <input type="text" id="nickname_display" disabled
                               class="form-control text-uppercase font-monospace fw-bold text-center @error('nickname') is-invalid @enderror"
                               placeholder="Otomatis"
                               value="{{ old('nickname', '') }}"
                               style="background-color: #E9EDF1; border: 1px solid #CBD5E1; border-radius: 8px; height: 42px; padding: 0 10px; font-size: 0.84rem; font-weight: 700; color: #475569; cursor: not-allowed;">
                        <input type="hidden" name="nickname" id="nickname_input" value="{{ old('nickname', 'ITPI') }}">
                        @error('nickname')
                            <div class="invalid-feedback d-block">{{ $message }}</div>
                        @enderror
                    </div>

                    {{-- 3. Alamat Kantor Operasional (Mengisi sisa ruang secara proporsional) --}}
                    <div>
                        <label class="form-label fw-bold mb-1 text-truncate w-100" style="font-size: 0.78rem; color: #0F172A;">
                            Alamat Kantor Operasional <span class="text-muted fw-normal small">(Opsional)</span>
                        </label>
                        <input type="text" name="address" id="address_input" maxlength="255" class="form-control @error('address') is-invalid @enderror"
                               placeholder="Contoh: Menara BCA Grand Indonesia Lt. 18, Jl. M.H. Thamrin No. 1, Jakarta Pusat"
                               value="{{ old('address') }}"
                               style="background: #FFFFFF; border: 1px solid #CBD5E1; border-radius: 8px; height: 42px; padding: 0 14px; font-size: 0.84rem; font-weight: 500; color: #1E293B;">
                        @error('address')
                            <div class="invalid-feedback">{{ $message }}</div>
                        @enderror
                    </div>
                </div>
            </div>
        </div>

        {{-- ── CARD 2: Akun Login PIC Resmi (Marketing, Procurement, IT) ── --}}
        <div class="card border-0 mb-4 shadow-xs" style="border-radius: 14px; background: #FFFFFF; border: 1px solid #E2E8F0 !important;">
            <div class="d-flex align-items-center justify-content-between px-4 py-3" style="background: #DFEDFD; border-bottom: 1px solid rgba(0,0,0,0.03); border-top-left-radius: 13px; border-top-right-radius: 13px;">
                <div class="d-flex align-items-center gap-2">
                    <div class="d-flex align-items-center justify-content-center text-white rounded-circle shadow-xs"
                         style="width: 32px; height: 32px; background: #156BE9; flex-shrink: 0;">
                        <i class="bi bi-people-fill" style="font-size: 1rem;"></i>
                    </div>
                    <span class="fw-bold" style="color: #0F172A; font-size: 0.95rem; letter-spacing: -0.01em;">2. Pembuatan Akun Login PIC Resmi (Client)</span>
                </div>
                <div class="d-none d-sm-block" style="font-size: 0.78rem; color: #64748B; font-weight: 400;">
                    Setiap PIC akan dibuatkan akun pengguna agar bisa login ke sistem CR
                </div>
            </div>
            <div class="p-4" style="background: #FFFFFF;">
                <div class="row g-4">
                    {{-- PIC 1: MARKETING --}}
                    <div class="col-lg-4 col-12">
                        <div class="p-4 h-100" style="background: #F8FAFC; border: 1.5px solid #E2E8F0; border-radius: 12px;">
                            <div class="d-flex align-items-center justify-content-between mb-3 pb-2 border-bottom">
                                <div class="d-flex align-items-center gap-2">
                                    <span class="badge px-2 py-1" style="background: #2563EB; color: #FFFFFF; font-size: 0.72rem; font-weight: 700; border-radius: 6px;">Divisi 1</span>
                                    <span class="fw-bold text-dark" style="font-size: 0.92rem;">PIC Marketing</span>
                                </div>
                                <i class="bi bi-megaphone fs-5 text-primary"></i>
                            </div>
                            <input type="hidden" name="pics[0][role_type]" value="marketing">

                            <div class="mb-3">
                                <label class="form-label fw-bold mb-1" style="font-size: 0.78rem; color: #0F172A;">Nama Lengkap <span style="color: #EF4444;">*</span></label>
                                <input type="text" name="pics[0][name]" maxlength="50" class="form-control"
                                       placeholder="Nama PIC Marketing"
                                       value="{{ old('pics.0.name') }}" required
                                       style="background: #FFFFFF; border: 1px solid #CBD5E1; border-radius: 8px; height: 42px; padding: 0 14px; font-size: 0.84rem; font-weight: 500; color: #1E293B;">
                            </div>
                            <div class="mb-3">
                                <label class="form-label fw-bold mb-1" style="font-size: 0.78rem; color: #0F172A;">Email Login <span style="color: #EF4444;">*</span></label>
                                <input type="email" name="pics[0][email]" id="pics_0_email" maxlength="255" class="form-control"
                                       placeholder="marketing@klien.com"
                                       value="{{ old('pics.0.email') }}" required
                                       oninput="validateEmailInput(this, 'email_error_0')"
                                       onblur="validateEmailInput(this, 'email_error_0')"
                                       style="background: #FFFFFF; border: 1px solid #CBD5E1; border-radius: 8px; height: 42px; padding: 0 14px; font-size: 0.84rem; font-weight: 500; color: #1E293B;">
                                <div class="invalid-email-alert text-danger small mt-1" id="email_error_0" style="display: none; font-size: 0.74rem;">
                                    <i class="bi bi-exclamation-triangle-fill me-1"></i>Format email tidak valid (wajib menyertakan @ dan domain, contoh: nama@perusahaan.com).
                                </div>
                            </div>
                            <div>
                                <label class="form-label fw-bold mb-1" style="font-size: 0.78rem; color: #0F172A;">No. WhatsApp / HP <span style="color: #EF4444;">*</span></label>
                                <input type="text" name="pics[0][phone]" maxlength="19" class="form-control"
                                       placeholder="0812-3456-7890"
                                       value="{{ old('pics.0.phone') }}" required
                                       onkeydown="handlePhoneKeydown(event)"
                                       oninput="formatPhoneInput(this)"
                                       onpaste="setTimeout(() => formatPhoneInput(this), 10)"
                                       style="background: #FFFFFF; border: 1px solid #CBD5E1; border-radius: 8px; height: 42px; padding: 0 14px; font-size: 0.84rem; font-weight: 500; color: #1E293B;">
                            </div>
                        </div>
                    </div>

                    {{-- PIC 2: PROCUREMENT --}}
                    <div class="col-lg-4 col-12">
                        <div class="p-4 h-100" style="background: #F8FAFC; border: 1.5px solid #E2E8F0; border-radius: 12px;">
                            <div class="d-flex align-items-center justify-content-between mb-3 pb-2 border-bottom">
                                <div class="d-flex align-items-center gap-2">
                                    <span class="badge px-2 py-1" style="background: #059669; color: #FFFFFF; font-size: 0.72rem; font-weight: 700; border-radius: 6px;">Divisi 2</span>
                                    <span class="fw-bold text-dark" style="font-size: 0.92rem;">PIC Procurement</span>
                                </div>
                                <i class="bi bi-cart-check fs-5 text-success"></i>
                            </div>
                            <input type="hidden" name="pics[1][role_type]" value="procurement">

                            <div class="mb-3">
                                <label class="form-label fw-bold mb-1" style="font-size: 0.78rem; color: #0F172A;">Nama Lengkap <span style="color: #EF4444;">*</span></label>
                                <input type="text" name="pics[1][name]" maxlength="50" class="form-control"
                                       placeholder="Nama PIC Procurement"
                                       value="{{ old('pics.1.name') }}" required
                                       style="background: #FFFFFF; border: 1px solid #CBD5E1; border-radius: 8px; height: 42px; padding: 0 14px; font-size: 0.84rem; font-weight: 500; color: #1E293B;">
                            </div>
                            <div class="mb-3">
                                <label class="form-label fw-bold mb-1" style="font-size: 0.78rem; color: #0F172A;">Email Login <span style="color: #EF4444;">*</span></label>
                                <input type="email" name="pics[1][email]" id="pics_1_email" maxlength="255" class="form-control"
                                       placeholder="procurement@klien.com"
                                       value="{{ old('pics.1.email') }}" required
                                       oninput="validateEmailInput(this, 'email_error_1')"
                                       onblur="validateEmailInput(this, 'email_error_1')"
                                       style="background: #FFFFFF; border: 1px solid #CBD5E1; border-radius: 8px; height: 42px; padding: 0 14px; font-size: 0.84rem; font-weight: 500; color: #1E293B;">
                                <div class="invalid-email-alert text-danger small mt-1" id="email_error_1" style="display: none; font-size: 0.74rem;">
                                    <i class="bi bi-exclamation-triangle-fill me-1"></i>Format email tidak valid (wajib menyertakan @ dan domain, contoh: nama@perusahaan.com).
                                </div>
                            </div>
                            <div>
                                <label class="form-label fw-bold mb-1" style="font-size: 0.78rem; color: #0F172A;">No. WhatsApp / HP <span style="color: #EF4444;">*</span></label>
                                <input type="text" name="pics[1][phone]" maxlength="19" class="form-control"
                                       placeholder="0813-xxxx-xxxx"
                                       value="{{ old('pics.1.phone') }}" required
                                       onkeydown="handlePhoneKeydown(event)"
                                       oninput="formatPhoneInput(this)"
                                       onpaste="setTimeout(() => formatPhoneInput(this), 10)"
                                       style="background: #FFFFFF; border: 1px solid #CBD5E1; border-radius: 8px; height: 42px; padding: 0 14px; font-size: 0.84rem; font-weight: 500; color: #1E293B;">
                            </div>
                        </div>
                    </div>

                    {{-- PIC 3: IT / TECHNICAL --}}
                    <div class="col-lg-4 col-12">
                        <div class="p-4 h-100" style="background: #F8FAFC; border: 1.5px solid #E2E8F0; border-radius: 12px;">
                            <div class="d-flex align-items-center justify-content-between mb-3 pb-2 border-bottom">
                                <div class="d-flex align-items-center gap-2">
                                    <span class="badge px-2 py-1" style="background: #7C3AED; color: #FFFFFF; font-size: 0.72rem; font-weight: 700; border-radius: 6px;">Divisi 3</span>
                                    <span class="fw-bold text-dark" style="font-size: 0.92rem;">PIC IT / Technical</span>
                                </div>
                                <i class="bi bi-cpu fs-5" style="color: #7C3AED;"></i>
                            </div>
                            <input type="hidden" name="pics[2][role_type]" value="it">

                            <div class="mb-3">
                                <label class="form-label fw-bold mb-1" style="font-size: 0.78rem; color: #0F172A;">Nama Lengkap <span style="color: #EF4444;">*</span></label>
                                <input type="text" name="pics[2][name]" maxlength="50" class="form-control"
                                       placeholder="Nama PIC IT"
                                       value="{{ old('pics.2.name') }}" required
                                       style="background: #FFFFFF; border: 1px solid #CBD5E1; border-radius: 8px; height: 42px; padding: 0 14px; font-size: 0.84rem; font-weight: 500; color: #1E293B;">
                            </div>
                            <div class="mb-3">
                                <label class="form-label fw-bold mb-1" style="font-size: 0.78rem; color: #0F172A;">Email Login <span style="color: #EF4444;">*</span></label>
                                <input type="email" name="pics[2][email]" id="pics_2_email" maxlength="255" class="form-control"
                                       placeholder="it@klien.com"
                                       value="{{ old('pics.2.email') }}" required
                                       oninput="validateEmailInput(this, 'email_error_2')"
                                       onblur="validateEmailInput(this, 'email_error_2')"
                                       style="background: #FFFFFF; border: 1px solid #CBD5E1; border-radius: 8px; height: 42px; padding: 0 14px; font-size: 0.84rem; font-weight: 500; color: #1E293B;">
                                <div class="invalid-email-alert text-danger small mt-1" id="email_error_2" style="display: none; font-size: 0.74rem;">
                                    <i class="bi bi-exclamation-triangle-fill me-1"></i>Format email tidak valid (wajib menyertakan @ dan domain, contoh: nama@perusahaan.com).
                                </div>
                            </div>
                            <div>
                                <label class="form-label fw-bold mb-1" style="font-size: 0.78rem; color: #0F172A;">No. WhatsApp / HP <span style="color: #EF4444;">*</span></label>
                                <input type="text" name="pics[2][phone]" maxlength="19" class="form-control"
                                       placeholder="0811-xxxx-xxxx"
                                       value="{{ old('pics.2.phone') }}" required
                                       onkeydown="handlePhoneKeydown(event)"
                                       oninput="formatPhoneInput(this)"
                                       onpaste="setTimeout(() => formatPhoneInput(this), 10)"
                                       style="background: #FFFFFF; border: 1px solid #CBD5E1; border-radius: 8px; height: 42px; padding: 0 14px; font-size: 0.84rem; font-weight: 500; color: #1E293B;">
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        {{-- ── Tombol Aksi Bawah ── --}}
        <div class="d-flex justify-content-end align-items-center gap-3 pt-2 mb-5">
            {{-- Button 1: Kembali (Red Pill) --}}
            <a href="{{ route('admin.clients.index') }}"
               class="btn text-white fw-semibold d-inline-flex align-items-center justify-content-center"
               style="background: #DC2626; border-radius: 8px; font-size: 0.875rem; font-weight: 600; border: none; height: 42px; min-height: 42px; max-height: 42px; line-height: 1; padding: 0 22px; width: auto; white-space: nowrap; text-decoration: none; transition: transform 0.15s ease, opacity 0.15s ease; box-sizing: border-box;"
               onmouseover="this.style.opacity='0.9';" onmouseout="this.style.opacity='1';">
                Kembali
            </a>

            {{-- Button 2: Simpan Klien (Emerald Green Pill with Checkmark) --}}
            <button type="submit" class="btn text-white fw-semibold d-inline-flex align-items-center justify-content-center gap-2"
                    style="background: #10B981; border-radius: 8px; font-size: 0.875rem; font-weight: 600; border: none; height: 42px; min-height: 42px; max-height: 42px; line-height: 1; padding: 0 22px; width: auto; white-space: nowrap; transition: transform 0.15s ease, opacity 0.15s ease; box-sizing: border-box;"
                    onmouseover="this.style.opacity='0.9';" onmouseout="this.style.opacity='1';">
                <i class="bi bi-check-lg" style="font-size: 1.05rem;"></i>
                <span>Simpan Klien</span>
            </button>
        </div>
    </form>

</div>

<script>
    // 0. Generator Singkatan Otomatis (4 Karakter Pertama dari Nama, Tanpa 'PT.', Default 'ITPI')
    function generateAutoNickname(company) {
        if (!company || !company.trim()) return 'ITPI';

        // Hapus awalan PT / CV / UD / Yayasan / Perum dsb beserta tanda baca (titik, spasi)
        let clean = company.trim().replace(/^((p\.?t\.?|c\.?v\.?|u\.?d\.?|p\.?d\.?|yayasan|perum)\s*)+/i, '');

        // Ambil hanya karakter alfanumerik dan jadikan huruf kapital
        clean = clean.replace(/[^a-zA-Z0-9]/g, '').toUpperCase();

        // Jika setelah dibersihkan kosong (misal hanya mengetik 'PT.'), kembalikan default 'ITPI'
        if (!clean) return 'ITPI';

        // Ambil 4 karakter pertama dari nama perusahaan
        return clean.substring(0, 4);
    }

    function handleCompanyInput() {
        const companyInput = document.getElementById('company_input');
        const companyVal = companyInput ? companyInput.value : '';
        const autoNick = generateAutoNickname(companyVal);

        const nickDisplay = document.getElementById('nickname_display');
        const nickInput = document.getElementById('nickname_input');

        if (nickDisplay) nickDisplay.value = autoNick;
        if (nickInput) nickInput.value = autoNick;
    }

    // 1. Format No. HP / WhatsApp: Hanya angka, cegah 'e'/'E', sisipkan '-' setiap 4 angka
    function formatPhoneInput(input) {
        let digits = input.value.replace(/\D/g, '');
        if (digits.length > 15) {
            digits = digits.substring(0, 15);
        }
        let parts = [];
        for (let i = 0; i < digits.length; i += 4) {
            parts.push(digits.substring(i, i + 4));
        }
        input.value = parts.join('-');
    }

    function handlePhoneKeydown(e) {
        if (e.ctrlKey || e.metaKey || e.altKey) return;
        const allowedKeys = ['Delete', 'ArrowLeft', 'ArrowRight', 'Tab', 'Home', 'End'];
        if (allowedKeys.includes(e.key)) return;

        if (e.key === 'Backspace') {
            const input = e.target;
            const selStart = input.selectionStart;
            const selEnd = input.selectionEnd;
            if (selStart === selEnd && selStart > 0) {
                if (input.value[selStart - 1] === '-') {
                    e.preventDefault();
                    const val = input.value;
                    input.value = val.substring(0, selStart - 2) + val.substring(selStart);
                    input.setSelectionRange(selStart - 2, selStart - 2);
                    formatPhoneInput(input);
                }
            }
            return;
        }

        // Blokir semua input selain angka 0-9 (memastikan huruf 'e', 'E', simbol, dsb tidak bisa diketik)
        if (!/^[0-9]$/.test(e.key)) {
            e.preventDefault();
        }
    }

    // 3. Validasi Email Wajib Format Email (Tampilkan Notifikasi jika Tidak Valid)
    function validateEmailInput(input, errorId) {
        const errorEl = document.getElementById(errorId);
        const val = input.value.trim();
        if (!val) {
            if (errorEl) errorEl.style.display = 'none';
            input.classList.remove('is-invalid');
            return true;
        }
        const emailRegex = /^[^\s@]+@[^\s@]+\.[^\s@]{2,}$/;
        if (!emailRegex.test(val)) {
            if (errorEl) errorEl.style.display = 'block';
            input.classList.add('is-invalid');
            return false;
        } else {
            if (errorEl) errorEl.style.display = 'none';
            input.classList.remove('is-invalid');
            return true;
        }
    }

    // 4. Validasi Form saat Submit
    function validateClientForm(e) {
        const emailInputs = document.querySelectorAll('#createClientForm input[type="email"]');
        const emailRegex = /^[^\s@]+@[^\s@]+\.[^\s@]{2,}$/;
        let firstInvalid = null;

        emailInputs.forEach((input, idx) => {
            const val = input.value.trim();
            const errorEl = document.getElementById('email_error_' + idx);
            if (!val || !emailRegex.test(val)) {
                input.classList.add('is-invalid');
                if (errorEl) errorEl.style.display = 'block';
                if (!firstInvalid) firstInvalid = input;
            } else {
                input.classList.remove('is-invalid');
                if (errorEl) errorEl.style.display = 'none';
            }
        });

        if (firstInvalid) {
            if (e) e.preventDefault();
            firstInvalid.focus();
            alert('Format email salah! Mohon masukkan alamat email yang benar dengan menyertakan tanda @ dan domain (contoh: pic@perusahaan.com).');
            return false;
        }

        return true;
    }

    // Jalankan inisialisasi saat halaman selesai dimuat
    document.addEventListener('DOMContentLoaded', function() {
        const companyInput = document.getElementById('company_input');
        const nickInput = document.getElementById('nickname_input');
        const nickDisplay = document.getElementById('nickname_display');

        if (companyInput && companyInput.value.trim()) {
            handleCompanyInput();
        } else {
            if (nickDisplay) nickDisplay.value = '';
            if (nickInput) nickInput.value = 'ITPI';
        }

        // Format nomor hp yang sudah ada isinya (misalnya saat old() terisi)
        document.querySelectorAll('input[name*="[phone]"]').forEach(function(input) {
            if (input.value) {
                formatPhoneInput(input);
            }
        });
    });
</script>
@endsection
