@extends('layouts.app')

@section('title', 'Edit Klien ' . $client->company . ' • PT. ITPI Technology')

@section('content')
<div class="page-shell" style="width: 100%; padding: 0.25rem 0.5rem 3rem; font-family: 'Plus Jakarta Sans', -apple-system, BlinkMacSystemFont, sans-serif;">

    {{-- ── 1. Page Header (Sesuai Gaya Ajukan CR) ── --}}
    <div class="mb-4">
        <h1 class="fw-bold mb-1" style="color: #0F172A; font-size: 1.68rem; font-weight: 800; letter-spacing: -0.02em; line-height: 1.2;">
            Edit Klien &amp; Akun PIC
        </h1>
        <div style="color: #64748B; font-size: 0.82rem; font-weight: 400;">
            Perbarui profil perusahaan klien atau perbarui nama, kontak, dan reset password login PIC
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

    <form action="{{ route('admin.clients.update', $client) }}" method="POST">
        @csrf
        @method('PUT')

        {{-- ── CARD 1: Profil Perusahaan Klien ── --}}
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
                    Informasi resmi badan usaha atau instansi mitra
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
                               value="{{ old('company', $client->company) }}" required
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
                               placeholder="ITPI"
                               value="{{ old('nickname', $client->nickname ?: 'ITPI') }}"
                               style="background-color: #E9EDF1; border: 1px solid #CBD5E1; border-radius: 8px; height: 42px; padding: 0 10px; font-size: 0.84rem; font-weight: 700; color: #475569; cursor: not-allowed;">
                        <input type="hidden" name="nickname" id="nickname_input" value="{{ old('nickname', $client->nickname ?: 'ITPI') }}">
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
                               value="{{ old('address', $client->address) }}"
                               placeholder="Contoh: Menara BCA Grand Indonesia Lt. 18, Jl. M.H. Thamrin No. 1, Jakarta Pusat"
                               style="background: #FFFFFF; border: 1px solid #CBD5E1; border-radius: 8px; height: 42px; padding: 0 14px; font-size: 0.84rem; font-weight: 500; color: #1E293B;">
                        @error('address')
                            <div class="invalid-feedback">{{ $message }}</div>
                        @enderror
                    </div>
                </div>
            </div>
        </div>

        {{-- ── CARD 2: Pembaruan Akun PIC Klien ── --}}
        <div class="card border-0 mb-4 shadow-xs" style="border-radius: 14px; background: #FFFFFF; border: 1px solid #E2E8F0 !important;">
            <div class="d-flex align-items-center justify-content-between px-4 py-3" style="background: #DFEDFD; border-bottom: 1px solid rgba(0,0,0,0.03); border-top-left-radius: 13px; border-top-right-radius: 13px;">
                <div class="d-flex align-items-center gap-2">
                    <div class="d-flex align-items-center justify-content-center text-white rounded-circle shadow-xs"
                         style="width: 32px; height: 32px; background: #156BE9; flex-shrink: 0;">
                        <i class="bi bi-people-fill" style="font-size: 1rem;"></i>
                    </div>
                    <span class="fw-bold" style="color: #0F172A; font-size: 0.95rem; letter-spacing: -0.01em;">2. Akun PIC Klien &amp; Reset Password</span>
                </div>
                <div class="d-none d-sm-block" style="font-size: 0.78rem; color: #64748B; font-weight: 400;">
                    Perbarui nama, kontak telepon, atau reset password login akun PIC
                </div>
            </div>
            <div class="p-4" style="background: #FFFFFF;">
                <div class="row g-4">
                    @forelse($client->pics as $idx => $pic)
                        @php
                            $roleMeta = match($pic->role_type) {
                                'marketing' => ['bg' => '#2563EB', 'text' => '#FFFFFF', 'border' => '#2563EB', 'badge' => 'PIC Marketing', 'icon' => 'bi-megaphone'],
                                'procurement' => ['bg' => '#059669', 'text' => '#FFFFFF', 'border' => '#059669', 'badge' => 'PIC Procurement', 'icon' => 'bi-cart-check'],
                                'it' => ['bg' => '#7C3AED', 'text' => '#FFFFFF', 'border' => '#7C3AED', 'badge' => 'PIC IT / Technical', 'icon' => 'bi-cpu'],
                                default => ['bg' => '#475569', 'text' => '#FFFFFF', 'border' => '#475569', 'badge' => ucfirst($pic->role_type), 'icon' => 'bi-person']
                            };
                        @endphp
                        <div class="col-lg-4 col-12">
                            <div class="p-4 h-100" style="background: #F8FAFC; border: 1.5px solid #E2E8F0; border-radius: 12px;">
                                <div class="d-flex align-items-center justify-content-between mb-3 pb-2.5 border-bottom">
                                    <span class="badge px-2.5 py-1" style="background: {{ $roleMeta['bg'] }}; color: {{ $roleMeta['text'] }}; font-size: 0.72rem; font-weight: 700; border-radius: 6px;">
                                        <i class="bi {{ $roleMeta['icon'] }} me-1"></i>{{ $roleMeta['badge'] }}
                                    </span>
                                    <span class="text-muted small font-monospace" style="font-size: 0.74rem;">ID #{{ $pic->id }}</span>
                                </div>

                                <input type="hidden" name="pics[{{ $idx }}][id]" value="{{ $pic->id }}">

                                <div class="mb-3">
                                    <label class="form-label fw-bold mb-1" style="font-size: 0.78rem; color: #0F172A;">Email Login (Tetap)</label>
                                    <input type="email" class="form-control" value="{{ $pic->email }}" disabled
                                           style="background: #EDF2F7; border: 1px solid #CBD5E1; border-radius: 8px; height: 42px; padding: 0 14px; font-size: 0.84rem; font-weight: 500; color: #64748B;">
                                </div>
                                <div class="mb-3">
                                    <label class="form-label fw-bold mb-1" style="font-size: 0.78rem; color: #0F172A;">Nama PIC <span style="color: #EF4444;">*</span></label>
                                    <input type="text" name="pics[{{ $idx }}][name]" maxlength="50" class="form-control"
                                           value="{{ old('pics.'.$idx.'.name', $pic->name) }}" required
                                           style="background: #FFFFFF; border: 1px solid #CBD5E1; border-radius: 8px; height: 42px; padding: 0 14px; font-size: 0.84rem; font-weight: 500; color: #1E293B;">
                                </div>
                                <div class="mb-3">
                                    <label class="form-label fw-bold mb-1" style="font-size: 0.78rem; color: #0F172A;">No. WhatsApp / HP <span style="color: #EF4444;">*</span></label>
                                    <input type="text" name="pics[{{ $idx }}][phone]" maxlength="19" class="form-control"
                                           value="{{ old('pics.'.$idx.'.phone', $pic->phone) }}" required
                                           onkeydown="handlePhoneKeydown(event)"
                                           oninput="formatPhoneInput(this)"
                                           onpaste="setTimeout(() => formatPhoneInput(this), 10)"
                                           style="background: #FFFFFF; border: 1px solid #CBD5E1; border-radius: 8px; height: 42px; padding: 0 14px; font-size: 0.84rem; font-weight: 500; color: #1E293B;">
                                </div>
                                <div>
                                    <label class="form-label fw-bold mb-1" style="font-size: 0.78rem; color: #0F172A;">
                                        Reset Password
                                    </label>
                                    <input type="password" name="pics[{{ $idx }}][password]" maxlength="255" class="form-control"
                                           placeholder="Kosongkan jika tidak diubah"
                                           style="background: #FFFFFF; border: 1px solid #CBD5E1; border-radius: 8px; height: 42px; padding: 0 14px; font-size: 0.84rem; font-weight: 500; color: #1E293B;">
                                    <div class="form-text small mt-1" style="font-size: 0.72rem; color: #64748B;">Isi hanya jika ingin mengganti password login akun PIC ini.</div>
                                </div>
                            </div>
                        </div>
                    @empty
                        <div class="col-12 text-center text-muted py-3">Belum ada akun PIC pada klien ini.</div>
                    @endforelse
                </div>
            </div>
        </div>

        {{-- ── Tombol Submit ── --}}
        <div class="d-flex justify-content-end align-items-center gap-3 pt-2 mb-5">
            <a href="{{ route('admin.clients.show', $client) }}"
               class="btn text-white fw-semibold d-inline-flex align-items-center justify-content-center"
               style="background: #DC2626; border-radius: 8px; font-size: 0.875rem; font-weight: 600; border: none; height: 42px; min-height: 42px; max-height: 42px; line-height: 1; padding: 0 22px; width: auto; white-space: nowrap; text-decoration: none; transition: transform 0.15s ease, opacity 0.15s ease; box-sizing: border-box;"
               onmouseover="this.style.opacity='0.9';" onmouseout="this.style.opacity='1';">
                Kembali
            </a>
            <button type="submit" class="btn text-white fw-semibold d-inline-flex align-items-center justify-content-center gap-2"
                    style="background: #10B981; border-radius: 8px; font-size: 0.875rem; font-weight: 600; border: none; height: 42px; min-height: 42px; max-height: 42px; line-height: 1; padding: 0 22px; width: auto; white-space: nowrap; transition: transform 0.15s ease, opacity 0.15s ease; box-sizing: border-box;"
                    onmouseover="this.style.opacity='0.9';" onmouseout="this.style.opacity='1';">
                <i class="bi bi-check-lg" style="font-size: 1.05rem;"></i>
                <span>Simpan Perubahan</span>
            </button>
        </div>
    </form>

</div>

<script>
    // Generator Singkatan Otomatis (4 Karakter Pertama dari Nama, Tanpa 'PT.', Default 'ITPI')
    function generateAutoNickname(company) {
        if (!company || !company.trim()) return 'ITPI';

        let clean = company.trim().replace(/^((p\.?t\.?|c\.?v\.?|u\.?d\.?|p\.?d\.?|yayasan|perum)\s*)+/i, '');
        clean = clean.replace(/[^a-zA-Z0-9]/g, '').toUpperCase();

        if (!clean) return 'ITPI';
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

        if (!/^[0-9]$/.test(e.key)) {
            e.preventDefault();
        }
    }

    document.addEventListener('DOMContentLoaded', function() {
        const companyInput = document.getElementById('company_input');
        const nickInput = document.getElementById('nickname_input');
        const nickDisplay = document.getElementById('nickname_display');

        if (nickInput && nickInput.value) {
            if (nickDisplay) nickDisplay.value = nickInput.value;
        } else if (companyInput && companyInput.value.trim()) {
            handleCompanyInput();
        } else {
            if (nickDisplay) nickDisplay.value = 'ITPI';
            if (nickInput) nickInput.value = 'ITPI';
        }

        document.querySelectorAll('input[name*="[phone]"]').forEach(function(input) {
            if (input.value) {
                formatPhoneInput(input);
            }
        });
    });
</script>
@endsection
