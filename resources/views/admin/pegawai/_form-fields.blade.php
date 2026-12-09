@php
    $isEdit = isset($pegawai) && $pegawai !== null;
    $loginRoles = ['pm', 'pmh', 'presales', 'admin'];

    $defaultRole = ($isEdit && $pegawai->user_id && in_array($pegawai->role, $loginRoles, true)) ? $pegawai->role : '';
    $selectedRole = old('_token') !== null ? (string) old('role', '') : $defaultRole;
    $hasSelectedRole = in_array($selectedRole, $loginRoles, true);

    $needsPasswordOnEnable = !$isEdit || !$pegawai->user;

    $divisiOptions = \App\Models\Pegawai::DIVISI_OPTIONS;
    $departemenOptions = \App\Models\Pegawai::DEPARTEMEN_OPTIONS;
    $jabatanOptions = \App\Models\Pegawai::JABATAN_OPTIONS;

    $selectedDivisi = old('divisi', $pegawai?->divisi);
    $selectedDepartemen = old('departemen', $pegawai?->departemen);
    $selectedPosition = old('position', $pegawai?->position);

    if (filled($selectedDivisi) && !in_array($selectedDivisi, $divisiOptions, true)) {
        $divisiOptions[] = $selectedDivisi;
    }
    if (filled($selectedDepartemen) && !in_array($selectedDepartemen, $departemenOptions, true)) {
        $departemenOptions[] = $selectedDepartemen;
    }
    if (filled($selectedPosition) && !in_array($selectedPosition, $jabatanOptions, true)) {
        $jabatanOptions[] = $selectedPosition;
    }

    $hasOrgError = $errors->has('divisi') || $errors->has('departemen') || $errors->has('position');
    $emailValue = old('email', $pegawai?->user?->email ?? $pegawai?->email);
@endphp

{{-- ── CARD 1: Data Identitas Pegawai (#DFEDFD Header Strip) ── --}}
<div class="card border-0 mb-4 shadow-xs" style="border-radius: 14px; background: #FFFFFF; border: 1px solid #E2E8F0 !important;">
    <div class="d-flex align-items-center justify-content-between px-4 py-3" style="background: #DFEDFD; border-bottom: 1px solid rgba(0,0,0,0.03); border-top-left-radius: 13px; border-top-right-radius: 13px;">
        <div class="d-flex align-items-center gap-2">
            <div class="d-flex align-items-center justify-content-center text-white rounded-circle shadow-xs"
                 style="width: 32px; height: 32px; background: #156BE9; flex-shrink: 0;">
                <i class="bi bi-person-vcard" style="font-size: 1rem;"></i>
            </div>
            <span class="fw-bold" style="color: #0F172A; font-size: 0.95rem; letter-spacing: -0.01em;">1. Data Identitas Pegawai</span>
        </div>
        <div class="d-none d-sm-block" style="font-size: 0.78rem; color: #64748B; font-weight: 400;">
            Informasi kepegawaian internal PT. ITPI Technology
        </div>
    </div>
    <div class="p-4" style="background: #FFFFFF;">
        <style>
            .card-pegawai-identity-grid {
                display: grid;
                grid-template-columns: minmax(150px, 190px) minmax(0, 1.4fr) minmax(0, 1.3fr) minmax(150px, 1.1fr);
                gap: 16px;
                align-items: start;
            }
            @media (max-width: 991px) {
                .card-pegawai-identity-grid {
                    grid-template-columns: 1fr;
                }
            }
        </style>
        {{-- Baris 1: NIP, Nama Lengkap, Email Pegawai, Nomor WhatsApp / HP --}}
        <div class="card-pegawai-identity-grid mb-3">
            {{-- Col 1: NIP --}}
            <div>
                <label class="form-label fw-bold mb-1 text-truncate w-100" style="font-size: 0.78rem; color: #0F172A;">
                    Nomor Induk Pegawai (NIP) <span style="color: #EF4444;">*</span>
                </label>
                <input type="text" name="nip" maxlength="50" class="form-control font-monospace text-uppercase @error('nip') is-invalid @enderror"
                       placeholder="Contoh: ITPI-2026-001"
                       value="{{ old('nip', $pegawai?->nip) }}" required
                       style="background: #FFFFFF; border: 1px solid #CBD5E1; border-radius: 8px; height: 42px; padding: 0 14px; font-size: 0.84rem; font-weight: 500; color: #1E293B;">
                @error('nip')
                    <div class="invalid-feedback">{{ $message }}</div>
                @enderror
            </div>

            {{-- Col 2: Nama Lengkap --}}
            <div>
                <label class="form-label fw-bold mb-1 text-truncate w-100" style="font-size: 0.78rem; color: #0F172A;">
                    Nama Lengkap <span style="color: #EF4444;">*</span>
                </label>
                <input type="text" name="name" maxlength="50" class="form-control @error('name') is-invalid @enderror"
                       placeholder="Contoh: Budi Santoso, S.Kom."
                       value="{{ old('name', $pegawai?->name) }}" required
                       style="background: #FFFFFF; border: 1px solid #CBD5E1; border-radius: 8px; height: 42px; padding: 0 14px; font-size: 0.84rem; font-weight: 500; color: #1E293B;">
                @error('name')
                    <div class="invalid-feedback">{{ $message }}</div>
                @enderror
            </div>

            {{-- Col 3: Email Pegawai --}}
            <div>
                <label class="form-label fw-bold mb-1 text-truncate w-100" style="font-size: 0.78rem; color: #0F172A;">
                    Email Pegawai <span style="color: #EF4444;">*</span>
                </label>
                <input type="email" name="email" id="pegawaiEmailInput" maxlength="255"
                       class="form-control @error('email') is-invalid @enderror"
                       placeholder="nama.pegawai@itpi.co.id"
                       value="{{ $emailValue }}" required
                       oninput="validatePegawaiEmail(this)"
                       onblur="validatePegawaiEmail(this)"
                       style="background: #FFFFFF; border: 1px solid #CBD5E1; border-radius: 8px; height: 42px; padding: 0 14px; font-size: 0.84rem; font-weight: 500; color: #1E293B;">
                <div class="invalid-email-alert text-danger small mt-1" id="pegawaiEmailError" style="display: none; font-size: 0.74rem;">
                    <i class="bi bi-exclamation-triangle-fill me-1"></i>Format email tidak valid.
                </div>
                @error('email')
                    <div class="invalid-feedback">{{ $message }}</div>
                @enderror
            </div>

            {{-- Col 4: Nomor WhatsApp / HP --}}
            <div>
                <label class="form-label fw-bold mb-1 text-truncate w-100" style="font-size: 0.78rem; color: #0F172A;">
                    Nomor WhatsApp / HP <span style="color: #EF4444;">*</span>
                </label>
                <input type="text" name="phone" id="pegawaiPhoneInput" maxlength="19" class="form-control @error('phone') is-invalid @enderror"
                       placeholder="0812-3456-7890"
                       value="{{ old('phone', $pegawai?->phone) }}" required
                       onkeydown="handlePhoneKeydown(event)"
                       oninput="formatPhoneInput(this)"
                       onpaste="setTimeout(() => formatPhoneInput(this), 10)"
                       style="background: #FFFFFF; border: 1px solid #CBD5E1; border-radius: 8px; height: 42px; padding: 0 14px; font-size: 0.84rem; font-weight: 500; color: #1E293B;">
                @error('phone')
                    <div class="invalid-feedback">{{ $message }}</div>
                @enderror
            </div>
        </div>

        <style>
            .card-pegawai-org-grid {
                display: grid;
                grid-template-columns: 270px 270px 270px minmax(0, 1fr);
                gap: 16px;
                align-items: start;
            }
            @media (max-width: 1199px) {
                .card-pegawai-org-grid {
                    grid-template-columns: 240px 240px 240px minmax(0, 1fr);
                }
            }
            @media (max-width: 991px) {
                .card-pegawai-org-grid {
                    grid-template-columns: 1fr 1fr;
                }
            }
            @media (max-width: 576px) {
                .card-pegawai-org-grid {
                    grid-template-columns: 1fr;
                }
            }
        </style>

        {{-- Baris 2: Penempatan Jabatan & Alamat Domisili (Tanpa Pembungkus) --}}
        <div class="card-pegawai-org-grid mb-2">
            {{-- Col 1: Divisi --}}
            <div class="org-field-col">
                <label for="pegawaiDivisiSelect" class="form-label fw-bold mb-1 text-truncate w-100" style="font-size: 0.78rem; color: #0F172A;">
                    Divisi <span class="org-req-star" style="color: #EF4444;">*</span><span class="org-opt-hint text-muted fw-normal small" style="display: none;">(Opsional)</span>
                </label>
                <select name="divisi" id="pegawaiDivisiSelect"
                        class="form-select org-select @error('divisi') is-invalid @enderror"
                        onchange="syncOrgMandatory()"
                        style="background-color: #FFFFFF; border: 1px solid #CBD5E1; border-radius: 8px; height: 42px; font-size: 0.84rem; font-weight: 500; color: #1E293B; padding-right: 36px; text-overflow: ellipsis;">
                    <option value="">-- Pilih Divisi --</option>
                    @foreach($divisiOptions as $opt)
                        <option value="{{ $opt }}" {{ $selectedDivisi === $opt ? 'selected' : '' }}>{{ $opt }}</option>
                    @endforeach
                </select>
            </div>

            {{-- Col 2: Departemen --}}
            <div class="org-field-col">
                <label for="pegawaiDepartemenSelect" class="form-label fw-bold mb-1 text-truncate w-100" style="font-size: 0.78rem; color: #0F172A;">
                    Departemen <span class="org-req-star" style="color: #EF4444;">*</span><span class="org-opt-hint text-muted fw-normal small" style="display: none;">(Opsional)</span>
                </label>
                <select name="departemen" id="pegawaiDepartemenSelect"
                        class="form-select org-select @error('departemen') is-invalid @enderror"
                        onchange="syncOrgMandatory()"
                        style="background-color: #FFFFFF; border: 1px solid #CBD5E1; border-radius: 8px; height: 42px; font-size: 0.84rem; font-weight: 500; color: #1E293B; padding-right: 36px; text-overflow: ellipsis;">
                    <option value="">-- Pilih Departemen --</option>
                    @foreach($departemenOptions as $opt)
                        <option value="{{ $opt }}" {{ $selectedDepartemen === $opt ? 'selected' : '' }}>{{ $opt }}</option>
                    @endforeach
                </select>
            </div>

            {{-- Col 3: Jabatan (Pilih Jabatan) --}}
            <div class="org-field-col">
                <label for="pegawaiPositionSelect" class="form-label fw-bold mb-1 text-truncate w-100" style="font-size: 0.78rem; color: #0F172A;">
                    Jabatan <span class="org-req-star" style="color: #EF4444;">*</span><span class="org-opt-hint text-muted fw-normal small" style="display: none;">(Opsional)</span>
                </label>
                <select name="position" id="pegawaiPositionSelect"
                        class="form-select org-select @error('position') is-invalid @enderror"
                        onchange="syncOrgMandatory()"
                        style="background-color: #FFFFFF; border: 1px solid #CBD5E1; border-radius: 8px; height: 42px; font-size: 0.84rem; font-weight: 500; color: #1E293B; padding-right: 36px; text-overflow: ellipsis;">
                    <option value="">-- Pilih Jabatan --</option>
                    @foreach($jabatanOptions as $opt)
                        <option value="{{ $opt }}" {{ $selectedPosition === $opt ? 'selected' : '' }}>{{ $opt }}</option>
                    @endforeach
                </select>
            </div>

            {{-- Col 4: Alamat Domisili (Satu Baris dengan Pilih Jabatan) --}}
            <div>
                <label class="form-label fw-bold mb-1 text-truncate w-100" style="font-size: 0.78rem; color: #0F172A;">
                    Alamat Domisili <span class="text-muted fw-normal small">(Opsional)</span>
                </label>
                <input type="text" name="address" maxlength="255" class="form-control @error('address') is-invalid @enderror"
                       placeholder="Contoh: Jl. Sudirman No. 12, Jakarta"
                       value="{{ old('address', $pegawai?->address) }}"
                       style="background: #FFFFFF; border: 1px solid #CBD5E1; border-radius: 8px; height: 42px; padding: 0 14px; font-size: 0.84rem; font-weight: 500; color: #1E293B;">
                @error('address')
                    <div class="invalid-feedback">{{ $message }}</div>
                @enderror
            </div>
        </div>

        <div class="d-flex align-items-center justify-content-between flex-wrap gap-2 mt-1">
            <span class="text-muted small" style="font-size: 0.73rem;">
                <i class="bi bi-info-circle me-1 text-primary"></i>Penempatan: Pilih minimal salah satu dari <strong>Divisi</strong>, <strong>Departemen</strong>, atau <strong>Jabatan</strong>.
            </span>
            @if($hasOrgError)
                <span class="text-danger small fw-semibold" style="font-size: 0.76rem;">
                    {{ $errors->first('divisi') ?: ($errors->first('departemen') ?: $errors->first('position')) }}
                </span>
            @endif
        </div>
    </div>
</div>

{{-- ── CARD 2: Role Sistem & Akses Login (#DFEDFD Header Strip) ── --}}
<div class="card border-0 mb-4 shadow-xs" style="border-radius: 14px; background: #FFFFFF; border: 1px solid #E2E8F0 !important;">
    <div class="d-flex align-items-center justify-content-between px-4 py-3" style="background: #DFEDFD; border-bottom: 1px solid rgba(0,0,0,0.03); border-top-left-radius: 13px; border-top-right-radius: 13px;">
        <div class="d-flex align-items-center gap-2">
            <div class="d-flex align-items-center justify-content-center text-white rounded-circle shadow-xs"
                 style="width: 32px; height: 32px; background: #156BE9; flex-shrink: 0;">
                <i class="bi bi-shield-lock-fill" style="font-size: 1rem;"></i>
            </div>
            <span class="fw-bold" style="color: #0F172A; font-size: 0.95rem; letter-spacing: -0.01em;">2. Role Sistem &amp; Akses Login</span>
        </div>
        <div class="d-none d-sm-block" style="font-size: 0.78rem; color: #64748B; font-weight: 400;">
            Opsional — pilih role hanya jika pegawai diberikan akses login ke sistem CR
        </div>
    </div>
    <div class="p-4" style="background: #FFFFFF;">
        <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-2.5">
            <label class="form-label fw-bold mb-0" style="font-size: 0.8rem; color: #0F172A;">
                Pilih Role Sistem CR <span class="text-muted fw-normal small">(Opsional — klik lagi untuk membatalkan)</span>
            </label>
            <button type="button" id="clearRoleBtn" onclick="clearSelectedRole()"
                    class="btn btn-sm btn-outline-secondary py-1 px-2.5"
                    style="font-size: 0.74rem; border-radius: 6px; {{ $hasSelectedRole ? '' : 'display: none;' }}">
                <i class="bi bi-x-circle me-1"></i>Kosongkan Role (Non-Login)
            </button>
        </div>

        <style>
            .role-selection-grid {
                display: grid;
                grid-template-columns: repeat(4, minmax(0, 1fr));
                gap: 12px;
            }
            .role-card {
                border: 1.5px solid #E2E8F0;
                border-radius: 10px;
                background: #FFFFFF;
                padding: 14px 16px;
                cursor: pointer;
                transition: all 0.18s ease;
                min-height: 116px;
                display: flex;
                flex-direction: column;
                justify-content: space-between;
                position: relative;
            }
            .role-card:hover {
                border-color: #93C5FD !important;
                box-shadow: 0 2px 8px rgba(0, 0, 0, 0.04);
            }
            @media (max-width: 991px) {
                .role-selection-grid {
                    grid-template-columns: repeat(2, minmax(0, 1fr));
                }
            }
            @media (max-width: 576px) {
                .role-selection-grid {
                    grid-template-columns: 1fr;
                }
            }
        </style>

        <div class="role-selection-grid">
            {{-- Role 1: PM --}}
            <label class="role-card" data-role-card>
                <div>
                    <div class="d-flex align-items-center justify-content-between mb-2">
                        <span class="badge bg-success" style="font-size: 0.72rem; font-weight: 700; padding: 4px 8px; border-radius: 6px;">PM</span>
                        <input type="radio" name="role" value="pm" class="form-check-input m-0 role-radio"
                               {{ $selectedRole === 'pm' ? 'checked' : '' }} onchange="syncRoleState()"
                               style="cursor: pointer; width: 1.15rem; height: 1.15rem;">
                    </div>
                    <div class="fw-bold text-dark" style="font-size: 0.86rem; letter-spacing: -0.01em;">
                        Project Manager
                    </div>
                    <div class="text-secondary small mt-1" style="font-size: 0.73rem; line-height: 1.38; color: #64748B;">
                        Verifikasi CR, Solution Paper, estimasi mandays, Dev Board &amp; Berita Acara.
                    </div>
                </div>
            </label>

            {{-- Role 2: PMH --}}
            <label class="role-card" data-role-card>
                <div>
                    <div class="d-flex align-items-center justify-content-between mb-2">
                        <span class="badge bg-danger" style="font-size: 0.72rem; font-weight: 700; padding: 4px 8px; border-radius: 6px;">PMH</span>
                        <input type="radio" name="role" value="pmh" class="form-check-input m-0 role-radio" id="rolePmhInput"
                               {{ $selectedRole === 'pmh' ? 'checked' : '' }} onchange="syncRoleState()"
                               style="cursor: pointer; width: 1.15rem; height: 1.15rem;">
                    </div>
                    <div class="fw-bold text-dark" style="font-size: 0.86rem; letter-spacing: -0.01em;">
                        PM Head
                    </div>
                    <div class="text-secondary small mt-1" style="font-size: 0.73rem; line-height: 1.38; color: #64748B;">
                        Validasi &amp; approval resmi CR, monitoring outstanding payment, validasi Go-Live.
                    </div>
                </div>
            </label>

            {{-- Role 3: Presales --}}
            <label class="role-card" data-role-card>
                <div>
                    <div class="d-flex align-items-center justify-content-between mb-2">
                        <span class="badge bg-primary" style="font-size: 0.72rem; font-weight: 700; padding: 4px 8px; border-radius: 6px;">Presales</span>
                        <input type="radio" name="role" value="presales" class="form-check-input m-0 role-radio"
                               {{ $selectedRole === 'presales' ? 'checked' : '' }} onchange="syncRoleState()"
                               style="cursor: pointer; width: 1.15rem; height: 1.15rem;">
                    </div>
                    <div class="fw-bold text-dark" style="font-size: 0.86rem; letter-spacing: -0.01em;">
                        Presales Engineer
                    </div>
                    <div class="text-secondary small mt-1" style="font-size: 0.73rem; line-height: 1.38; color: #64748B;">
                        Penyusunan penawaran harga/quotation CR, pipeline CR &amp; review teknis.
                    </div>
                </div>
            </label>

            {{-- Role 4: Admin --}}
            <label class="role-card" data-role-card>
                <div>
                    <div class="d-flex align-items-center justify-content-between mb-2">
                        <span class="badge text-white" style="background: #4F46E5; font-size: 0.72rem; font-weight: 700; padding: 4px 8px; border-radius: 6px;">Admin</span>
                        <input type="radio" name="role" value="admin" class="form-check-input m-0 role-radio"
                               {{ $selectedRole === 'admin' ? 'checked' : '' }} onchange="syncRoleState()"
                               style="cursor: pointer; width: 1.15rem; height: 1.15rem;">
                    </div>
                    <div class="fw-bold text-dark" style="font-size: 0.86rem; letter-spacing: -0.01em;">
                        Administrator
                    </div>
                    <div class="text-secondary small mt-1" style="font-size: 0.73rem; line-height: 1.38; color: #64748B;">
                        Master data perusahaan klien, pembuatan data pegawai &amp; master proyek.
                    </div>
                </div>
            </label>
        </div>

        {{-- Opsi Khusus PM Head --}}
        <div class="mt-3" id="pmhOptionsContainer" style="{{ $selectedRole === 'pmh' ? '' : 'display: none;' }}">
            <div class="p-3 rounded-3" style="background: #FFF1F2; border: 1px solid #FECDD3;">
                <div class="form-check">
                    <input class="form-check-input" type="checkbox" name="can_act_as_pm" value="1" id="canActAsPmCheck"
                           {{ old('can_act_as_pm', $pegawai?->user?->can_act_as_pm) ? 'checked' : '' }}>
                    <label class="form-check-label fw-bold text-dark" for="canActAsPmCheck" style="font-size: 0.84rem;">
                        Izinkan bertindak sebagai Project Manager (Fitur Switch Role)
                    </label>
                    <div class="text-muted small" style="font-size: 0.75rem;">
                        Jika dicentang, PM Head dapat beralih peran ke Dashboard PM untuk mengisi analisis teknis atau mengelola status secara langsung.
                    </div>
                </div>
            </div>
        </div>

        {{-- Info Akun & Password ketika Role Dipilih --}}
        <div id="roleLoginInfoBox" class="mt-3" style="{{ $hasSelectedRole ? '' : 'display: none;' }}">
            @if($needsPasswordOnEnable)
                <div class="alert d-flex align-items-start gap-2 mb-0" style="background: #EFF6FF; border: 1px solid #BFDBFE; border-radius: 10px; color: #1E3A8A; font-size: 0.82rem;">
                    <i class="bi bi-shield-check text-primary mt-1 flex-shrink-0"></i>
                    <div>
                        <strong>Akun Login Web Aktif:</strong> Email pada <em>Data Identitas Pegawai</em> di atas akan dipakai untuk login ke web dengan password default
                        <code class="px-2 py-1 rounded" style="background: #DBEAFE; color: #1D4ED8; font-weight: 700;">{{ \App\Models\User::DEFAULT_PASSWORD }}</code> (dapat diubah pegawai di menu Profil setelah login).
                    </div>
                </div>
            @else
                <div class="row g-3">
                    <div class="col-md-6 col-12">
                        <label class="form-label fw-bold mb-1" style="font-size: 0.78rem; color: #0F172A;">
                            Ubah Password Baru <span class="text-muted fw-normal small">(Kosongkan jika tidak diubah)</span>
                        </label>
                        <input type="password" name="password" id="pegawaiPasswordInput" maxlength="255"
                               class="form-control @error('password') is-invalid @enderror"
                               placeholder="Kosongkan jika mempertahankan password lama"
                               value=""
                               style="background: #FFFFFF; border: 1px solid #CBD5E1; border-radius: 8px; height: 42px; padding: 0 14px; font-size: 0.84rem; font-weight: 500; color: #1E293B;">
                        <div class="form-text small" style="font-size: 0.74rem; color: #64748B;">
                            Isi minimal 6 karakter hanya jika ingin mereset password akun ini.
                        </div>
                        @error('password')
                            <div class="invalid-feedback">{{ $message }}</div>
                        @enderror
                    </div>
                </div>
            @endif
        </div>
    </div>
</div>

{{-- ── Modal Verifikasi Role di Tengah Tampilan (Center Notification) ── --}}
<style>
    .role-verify-modal-overlay {
        position: fixed;
        top: 0;
        left: 0;
        width: 100vw;
        height: 100vh;
        background: rgba(15, 23, 42, 0.55);
        backdrop-filter: blur(4px);
        -webkit-backdrop-filter: blur(4px);
        z-index: 999999;
        display: flex;
        align-items: center;
        justify-content: center;
        padding: 1.25rem;
        animation: roleFadeIn 0.15s ease-out;
    }
    .role-verify-modal-dialog {
        background: #FFFFFF;
        border-radius: 16px;
        width: 100%;
        max-width: 440px;
        padding: 2rem 1.8rem 1.75rem;
        text-align: center;
        box-shadow: 0 25px 50px -12px rgba(15, 23, 42, 0.25);
        animation: rolePopIn 0.2s cubic-bezier(0.16, 1, 0.3, 1);
        border: 1px solid #E2E8F0;
    }
    .role-verify-icon-wrap {
        width: 58px;
        height: 58px;
        background: #FEF3C7;
        color: #D97706;
        border-radius: 50%;
        display: flex;
        align-items: center;
        justify-content: center;
        font-size: 1.8rem;
        margin: 0 auto 1.2rem;
    }
    @keyframes roleFadeIn {
        from { opacity: 0; }
        to { opacity: 1; }
    }
    @keyframes rolePopIn {
        from { opacity: 0; transform: scale(0.92); }
        to { opacity: 1; transform: scale(1); }
    }
</style>

<div id="roleVerificationModal" class="role-verify-modal-overlay" style="display: none;" onclick="if(event.target === this) closeRoleVerificationModal();">
    <div class="role-verify-modal-dialog">
        <div class="role-verify-icon-wrap">
            <i class="bi bi-shield-exclamation"></i>
        </div>
        <h5 class="fw-bold mb-2 text-dark" style="font-size: 1.15rem; letter-spacing: -0.01em;">Role Sistem Belum Dipilih</h5>
        <p class="text-secondary mb-4" style="font-size: 0.84rem; line-height: 1.55;">
            Anda belum memilih <strong>Role Sistem</strong> untuk pegawai ini. Pegawai akan disimpan <em>tanpa hak akses login</em> ke aplikasi web CR.<br><br>
            Apakah Anda ingin memilih role terlebih dahulu atau tetap menyimpannya tanpa role?
        </p>
        <div class="d-flex flex-column flex-sm-row align-items-center justify-content-center gap-3 w-100">
            {{-- Tombol 1: Pilih Role (Warna Kuning) --}}
            <button type="button" onclick="focusRoleSelection()"
                    class="btn text-white fw-semibold d-inline-flex align-items-center justify-content-center gap-1"
                    style="background: #FFC107; border-radius: 8px; height: 42px; font-size: 0.85rem; border: none; padding: 0 22px; width: auto; white-space: nowrap; transition: opacity 0.15s ease;"
                    onmouseover="this.style.opacity='0.9';" onmouseout="this.style.opacity='1';">
                <i class="bi bi-shield-plus" style="font-size: 1rem;"></i>
                <span>Pilih Role</span>
            </button>

            {{-- Tombol 2: Simpan Tanpa Role (Warna Hijau) --}}
            <button type="button" onclick="confirmSubmitWithoutRole()"
                    class="btn text-white fw-semibold d-inline-flex align-items-center justify-content-center gap-1"
                    style="background: #10B981; border-radius: 8px; height: 42px; font-size: 0.85rem; border: none; padding: 0 22px; width: auto; white-space: nowrap; transition: opacity 0.15s ease;"
                    onmouseover="this.style.opacity='0.9';" onmouseout="this.style.opacity='1';">
                <i class="bi bi-check-lg" style="font-size: 1.05rem;"></i>
                <span>Simpan Tanpa Role</span>
            </button>
        </div>
    </div>
</div>

<script>
    function syncOrgMandatory() {
        const divisi = document.getElementById('pegawaiDivisiSelect');
        const departemen = document.getElementById('pegawaiDepartemenSelect');
        const position = document.getElementById('pegawaiPositionSelect');
        const selects = [divisi, departemen, position].filter(Boolean);
        if (!selects.length) return;

        const hasAnyFilled = selects.some(function (el) {
            return el.value.trim() !== '';
        });

        selects.forEach(function (el) {
            const wrapper = el.closest('.org-field-col');
            const star = wrapper ? wrapper.querySelector('.org-req-star') : null;
            const optHint = wrapper ? wrapper.querySelector('.org-opt-hint') : null;

            if (!hasAnyFilled) {
                el.required = true;
                if (star) star.style.display = 'inline';
                if (optHint) optHint.style.display = 'none';
            } else {
                const isFilled = el.value.trim() !== '';
                el.required = isFilled;
                if (star) star.style.display = isFilled ? 'inline' : 'none';
                if (optHint) optHint.style.display = isFilled ? 'none' : 'inline';
            }
        });
    }

    function syncRoleState() {
        const radios = document.querySelectorAll('input.role-radio[name="role"]');
        const checkedRadio = Array.from(radios).find(function (r) { return r.checked; });
        const hasRole = Boolean(checkedRadio);

        radios.forEach(function (radio) {
            const card = radio.closest('.role-card');
            if (!card) return;
            card.style.borderColor = radio.checked ? '#2563EB' : '#E2E8F0';
            card.style.background = radio.checked ? '#F8FAFF' : '#FFFFFF';
        });

        const clearBtn = document.getElementById('clearRoleBtn');
        const roleLoginInfoBox = document.getElementById('roleLoginInfoBox');
        const pmhContainer = document.getElementById('pmhOptionsContainer');
        const pmhInput = document.getElementById('rolePmhInput');

        const emailInput = document.getElementById('pegawaiEmailInput');
        const emailReqStar = document.getElementById('emailRequiredStar');
        const emailOptHint = document.getElementById('emailOptionalHint');
        const emailHelperText = document.getElementById('emailHelperText');

        if (clearBtn) clearBtn.style.display = hasRole ? 'inline-flex' : 'none';
        if (roleLoginInfoBox) roleLoginInfoBox.style.display = hasRole ? 'block' : 'none';

        if (pmhContainer && pmhInput) {
            pmhContainer.style.display = pmhInput.checked ? 'block' : 'none';
        }

        if (emailInput) emailInput.required = true;
        if (emailHelperText) {
            emailHelperText.textContent = hasRole
                ? 'Digunakan sebagai email login web & tersimpan di data identitas pegawai.'
                : 'Tersimpan pada data identitas pegawai (dan digunakan untuk login jika role dipilih).';
        }
    }

    function clearSelectedRole() {
        document.querySelectorAll('input.role-radio[name="role"]').forEach(function (r) {
            r.checked = false;
        });
        syncRoleState();
    }

    function handlePhoneKeydown(e) {
        // Izinkan special / navigation keys
        const allowedNavKeys = ['Backspace', 'Tab', 'Enter', 'Delete', 'ArrowLeft', 'ArrowRight', 'ArrowUp', 'ArrowDown', 'Home', 'End'];
        if (allowedNavKeys.includes(e.key)) {
            if (e.key === 'Backspace') {
                const input = e.target;
                const start = input.selectionStart;
                const end = input.selectionEnd;
                if (start === end && start > 0 && input.value[start - 1] === '-') {
                    e.preventDefault();
                    const val = input.value;
                    input.value = val.substring(0, start - 2) + val.substring(start);
                    input.setSelectionRange(start - 2, start - 2);
                    formatPhoneInput(input);
                }
            }
            return;
        }

        // Izinkan shortcut keyboard (Ctrl+A, Ctrl+C, Ctrl+V, Ctrl+X)
        if ((e.ctrlKey || e.metaKey) && ['a', 'c', 'v', 'x'].includes(e.key.toLowerCase())) {
            return;
        }

        // Blokir semua karakter non-angka (termasuk 'e', 'E', '+', '-', '.', spasi)
        if (!/^\d$/.test(e.key)) {
            e.preventDefault();
        }
    }

    function formatPhoneInput(input) {
        if (!input) return;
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

    function validatePegawaiEmail(input) {
        if (!input) return true;
        const val = input.value.trim();
        const errEl = document.getElementById('pegawaiEmailError');
        const emailRegex = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;
        if (val.length > 0 && !emailRegex.test(val)) {
            if (errEl) errEl.style.display = 'block';
            input.classList.add('is-invalid');
            return false;
        } else {
            if (errEl) errEl.style.display = 'none';
            input.classList.remove('is-invalid');
            return true;
        }
    }

    let _confirmedWithoutRole = false;

    function openRoleVerificationModal() {
        const modal = document.getElementById('roleVerificationModal');
        if (modal) {
            modal.style.display = 'flex';
            document.body.style.overflow = 'hidden';
        }
    }

    function closeRoleVerificationModal() {
        const modal = document.getElementById('roleVerificationModal');
        if (modal) {
            modal.style.display = 'none';
            document.body.style.overflow = '';
        }
    }

    function focusRoleSelection() {
        closeRoleVerificationModal();
        const roleGrid = document.querySelector('.role-selection-grid');
        if (roleGrid) {
            roleGrid.scrollIntoView({ behavior: 'smooth', block: 'center' });
            roleGrid.style.outline = '2px solid #FFC107';
            roleGrid.style.borderRadius = '12px';
            setTimeout(() => { roleGrid.style.outline = ''; }, 2000);
        }
    }

    function confirmSubmitWithoutRole() {
        _confirmedWithoutRole = true;
        closeRoleVerificationModal();
        const form = document.getElementById('pegawaiForm');
        if (form) {
            form.submit();
        }
    }

    function validatePegawaiForm(e) {
        const form = document.getElementById('pegawaiForm');
        if (form && !form.checkValidity()) {
            form.reportValidity();
            if (e) e.preventDefault();
            return false;
        }

        const emailInput = document.getElementById('pegawaiEmailInput');
        if (emailInput) {
            const isValid = validatePegawaiEmail(emailInput);
            if (!isValid || !emailInput.value.trim()) {
                if (e) e.preventDefault();
                validatePegawaiEmail(emailInput);
                emailInput.focus();
                return false;
            }
        }

        // Cek pemilihan Role Sistem
        const checkedRadio = document.querySelector('input.role-radio[name="role"]:checked');
        const hasRole = Boolean(checkedRadio && checkedRadio.value);

        if (!hasRole && !_confirmedWithoutRole) {
            if (e) e.preventDefault();
            openRoleVerificationModal();
            return false;
        }

        return true;
    }

    document.addEventListener('DOMContentLoaded', function () {
        const phoneInput = document.getElementById('pegawaiPhoneInput');
        if (phoneInput && phoneInput.value) {
            formatPhoneInput(phoneInput);
        }

        document.querySelectorAll('.role-card[data-role-card]').forEach(function (card) {
            const radio = card.querySelector('input.role-radio[name="role"]');
            if (!radio) return;

            card.addEventListener('pointerdown', function () {
                card.dataset.wasChecked = radio.checked ? '1' : '0';
            });

            card.addEventListener('click', function (e) {
                if (card.dataset.wasChecked === '1') {
                    e.preventDefault();
                    radio.checked = false;
                    card.dataset.wasChecked = '0';
                    syncRoleState();
                }
            });
        });

        syncRoleState();
        syncOrgMandatory();
    });
</script>
