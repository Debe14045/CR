@extends('layouts.app')

@section('title', 'Ajukan Change Request Baru')

@section('content')
<div class="page-shell" style="width: 100%; padding: 0.25rem 0.5rem 3rem; font-family: 'Plus Jakarta Sans', -apple-system, BlinkMacSystemFont, sans-serif;">

    @if ($errors->any())
        <div class="alert alert-danger mb-4 shadow-sm" style="border-radius: 12px; border: 1px solid #FECACA; background: #FEF2F2;">
            <div class="fw-bold small mb-1 text-danger"><i class="bi bi-exclamation-triangle-fill me-1"></i> Periksa kembali isian formulir:</div>
            <ul class="mb-0 small text-danger ps-3">
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    {{-- ── 1. Page Header (Figma Exact: Outside & Above the Cards) ── --}}
    @php
        $currentClient = $client ?? (Auth::user()?->clientPic?->client ?? Auth::user()?->client);
        $defaultComp = old('nama_perusahaan', !empty($changeRequest) ? ($changeRequest->client?->company ?: ($changeRequest->klien ?: '')) : ($currentClient?->company ?? ''));
        $defaultCompId = old('client_id', !empty($changeRequest) ? ($changeRequest->client_id ?: '') : ($currentClient?->id ?? ''));
        $defaultProj = old('nama_project', !empty($changeRequest) ? ($changeRequest->project?->nama_proyek ?: ($changeRequest->proyek_terkait ?: '')) : '');
        $defaultProjId = old('project_id', !empty($changeRequest) ? ($changeRequest->project_id ?: '') : '');
        $defaultInitial = old('inisial_klien', $currentClient?->nickname ?: '');
        if (!$defaultInitial && !empty($defaultComp)) {
            $cleanName = trim(preg_replace('/^(pt\.?|cv\.?)\s+/i', '', $defaultComp));
            $words = preg_split('/\s+/', $cleanName);
            if (count($words) >= 2) {
                $defaultInitial = strtoupper(substr($words[0], 0, 1) . substr($words[1], 0, 1));
            } elseif (!empty($words[0])) {
                $defaultInitial = strtoupper(substr($words[0], 0, min(2, strlen($words[0]))));
            }
        }
        if (!$defaultInitial) $defaultInitial = '-';

        // Koleksi PIC dari seluruh master client (untuk PM dropdown)
        $picItems = collect();
        if (isset($clients) && count($clients) > 0) {
            foreach ($clients as $cl) {
                if (is_object($cl) && isset($cl->pics)) {
                    foreach ($cl->pics as $p) {
                        $picItems->push([
                            'id' => $p->id,
                            'name' => $p->name,
                            'client_id' => $cl->id,
                            'company' => strtolower($cl->company ?? ''),
                            'role_type' => $p->role_type ? ucfirst($p->role_type) : '',
                        ]);
                    }
                }
            }
        }

        $defaultPic = old('nama_pic', !empty($changeRequest) ? ($changeRequest->nama_pic ?: ($changeRequest->user?->name ?: '')) : (Auth::user()?->isClient() ? Auth::user()?->name : ''));
        if (!$defaultPic && !empty($defaultCompId) && $picItems->isNotEmpty()) {
            $matchedPic = $picItems->firstWhere('client_id', $defaultCompId);
            if ($matchedPic) {
                $defaultPic = $matchedPic['name'];
            }
        }
    @endphp

    {{-- ── 1. Page Header (Dengan Info Client Ringkas di Sebelah Judul) ── --}}
    <div class="d-flex flex-column flex-xl-row align-items-xl-center justify-content-between gap-3 mb-4 pb-2">
        <div class="flex-shrink-0">
            <h1 class="fw-bold mb-1" style="color: #0F172A; font-size: 1.68rem; font-weight: 800; letter-spacing: -0.02em; line-height: 1.2;">
                {{ !empty($isEdit) ? 'Edit Draft Change Request' : 'Ajukan Change Request Baru' }}
            </h1>
            <div style="color: #64748B; font-size: 0.82rem; font-weight: 400;">
                {{ !empty($isEdit) ? 'Perbarui draft pengajuan Change Request sebelum disubmit' : 'Pembuatan Pengajuan CR' }}
            </div>
        </div>

        @if(Auth::user()?->isClient())
            {{-- Info Client Modern, Elegan & Responsif (Tidak Memotong Nama Perusahaan Panjang) --}}
            <div class="client-info-header-card d-inline-flex align-items-center">
                
                {{-- 1. Nama Perusahaan --}}
                <div class="d-flex align-items-center client-meta-item client-meta-company">
                    <div class="client-meta-icon client-icon-company">
                        <i class="bi bi-buildings-fill"></i>
                    </div>
                    <div class="client-meta-content">
                        <span class="client-meta-label">Nama Perusahaan</span>
                        <span class="client-meta-val client-meta-val-wrap" title="{{ $defaultComp ?: '-' }}">
                            {{ $defaultComp ?: '-' }}
                        </span>
                    </div>
                </div>

                {{-- Divider --}}
                <div class="client-meta-divider"></div>

                {{-- 2. Inisial Klien --}}
                <div class="d-flex align-items-center client-meta-item">
                    <div class="client-meta-icon client-icon-tag">
                        <i class="bi bi-tag-fill"></i>
                    </div>
                    <div class="client-meta-content">
                        <span class="client-meta-label">Inisial Klien</span>
                        <div class="client-meta-val">
                            <span class="client-initial-badge">
                                {{ $defaultInitial ?: '-' }}
                            </span>
                        </div>
                    </div>
                </div>

                {{-- Divider --}}
                <div class="client-meta-divider"></div>

                {{-- 3. Nama PIC --}}
                <div class="d-flex align-items-center client-meta-item">
                    <div class="client-meta-icon client-icon-pic">
                        <i class="bi bi-person-check-fill"></i>
                    </div>
                    <div class="client-meta-content">
                        <span class="client-meta-label d-flex align-items-center gap-1.5">
                            Nama PIC
                            <span class="client-status-dot"></span>
                        </span>
                        <span class="client-meta-val client-meta-val-wrap" style="max-width: 200px;" title="{{ Auth::user()?->name ?? '-' }}">
                            {{ Auth::user()?->name ?? '-' }}
                        </span>
                    </div>
                </div>

            </div>
        @endif
    </div>

    <form method="POST" action="{{ !empty($isEdit) ? route('change-requests.update', $changeRequest) : route('change-requests.store') }}" enctype="multipart/form-data" id="figmaCrForm" onsubmit="return validateFormBeforeSubmit()">
        @csrf
        @if (!empty($isEdit))
            @method('PUT')
        @endif

        {{-- Hidden inputs for backend compatibility --}}
        <input type="hidden" name="client_id" id="client_id_input" value="{{ $defaultCompId }}">
        <input type="hidden" name="nama_perusahaan" id="nama_perusahaan_input" value="{{ $defaultComp }}">
        <input type="hidden" name="nama_project" id="nama_project_input" value="{{ $defaultProj }}">
        <input type="hidden" name="project_id" id="project_id_input" value="{{ $defaultProjId }}">
        <input type="hidden" name="prioritas" id="prioritas_input" value="{{ old('prioritas', !empty($changeRequest) ? ($changeRequest->prioritas ?: 'normal') : 'normal') }}">
        @if(Auth::user()?->isClient())
            <input type="hidden" name="inisial_klien" id="inisial_klien" value="{{ old('inisial_klien', $defaultInitial) }}">
            <input type="hidden" name="nama_pic" id="nama_pic" value="{{ old('nama_pic', Auth::user()?->name ?? '') }}">
        @endif

        {{-- ━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━
             CARD: INFORMASI CHANGE REQUEST (#E1F6F1 Header Strip)
        ━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━ --}}
        <div class="card border-0 mb-4 shadow-xs" style="border-radius: 14px; background: #FFFFFF; border: 1px solid #E2E8F0 !important; position: relative; z-index: 30; overflow: visible !important;">
            
            {{-- Header Strip --}}
            <div class="d-flex align-items-center justify-content-between px-4 py-3" style="background: #E1F6F1; border-bottom: 1px solid rgba(0,0,0,0.03); border-top-left-radius: 13px; border-top-right-radius: 13px;">
                <div class="d-flex align-items-center gap-2">
                    <div class="d-flex align-items-center justify-content-center text-white rounded-circle shadow-xs"
                         style="width: 30px; height: 30px; background: #03A086; flex-shrink: 0;">
                        <i class="bi bi-file-earmark-text-fill" style="font-size: 1rem;"></i>
                    </div>
                    <span class="fw-bold" style="color: #0F172A; font-size: 0.95rem; letter-spacing: -0.01em;">Informasi Change Request</span>
                </div>
                <div class="d-none d-sm-block" style="font-size: 0.78rem; color: #64748B; font-weight: 400;">
                    Lengkapi detail informasi perubahan yang akan diajukan
                </div>
            </div>

            {{-- Card Body --}}
            <div class="p-4" style="background: #FFFFFF;">
                
                @if(Auth::user()?->isClient())
                    {{-- ── TAMPILAN KHUSUS CLIENT ── --}}
                    {{-- Row 1: CR Owner, Nama Project, Tanggal (1 Baris) --}}
                    <div class="card-cr-row1 mb-3">
                        
                        {{-- Col 1: CR Owner* --}}
                        <div>
                            <label class="form-label fw-bold mb-1" style="font-size: 0.78rem; color: #0F172A; line-height: 1.2;">
                                CR Owner <span style="color: #EF4444;">*</span>
                            </label>
                            <input type="text" name="cr_owner" id="cr_owner_client" maxlength="50"
                                   value="{{ old('cr_owner', !empty($changeRequest) ? ($changeRequest->owner_cr ?? '') : '') }}" required
                                   placeholder="Nama pemohon / CR Owner"
                                   style="background-color: #FFFFFF; border: 1px solid #CBD5E1; border-radius: 8px; height: 42px; padding: 0 14px; font-size: 0.84rem; color: #1E293B; width: 100%;">
                        </div>

                        {{-- Col 2: Nama Project (Dropdown) --}}
                        <div>
                            <label class="form-label fw-bold mb-1" style="font-size: 0.78rem; color: #0F172A; line-height: 1.2;">
                                Nama Project <span style="color: #EF4444;">*</span>
                            </label>
                            <div class="position-relative" id="projectDropdownWrapper" style="position: relative; z-index: 40;">
                                <button type="button" class="btn w-100 d-flex align-items-center justify-content-between text-start"
                                        id="projectDropdownBtn"
                                        onclick="toggleCustomDropdown('projectDropdownMenu', event)"
                                        style="background: #FFFFFF; border: 1px solid #CBD5E1; border-radius: 8px; height: 42px; padding: 0 14px; font-size: 0.84rem; font-weight: 500; color: #1E293B; transition: all 0.15s ease;">
                                    <span id="selectedProjectName" class="text-truncate">{{ $defaultProj ?: 'Pilih Project' }}</span>
                                    <svg id="projectDropdownChevron" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="#0F172A" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" class="ms-2 flex-shrink-0" style="transition: transform 0.2s ease;">
                                        <polyline points="6 9 12 15 18 9"></polyline>
                                    </svg>
                                </button>
                                
                                <div class="position-absolute w-100 py-1" id="projectDropdownMenu"
                                     style="display: none; top: calc(100% + 4px); left: 0; z-index: 9999; background: #FFFFFF; border: 1.5px solid #0098EA; border-radius: 8px; box-shadow: 0 12px 28px -4px rgba(15, 23, 42, 0.18), 0 4px 8px -2px rgba(15, 23, 42, 0.08); max-height: 240px; overflow-y: auto;">
                                    @php
                                        $projectItems = collect();
                                        if (isset($projects) && count($projects) > 0) {
                                            foreach ($projects as $p) {
                                                if (is_object($p)) {
                                                    $projectItems->push([
                                                        'id' => $p->id,
                                                        'name' => $p->nama_proyek,
                                                        'client_id' => $p->client_id,
                                                        'company' => strtolower($p->client?->company ?? '')
                                                    ]);
                                                } else {
                                                    $projectItems->push([
                                                        'id' => '',
                                                        'name' => (string)$p,
                                                        'client_id' => '',
                                                        'company' => ''
                                                    ]);
                                                }
                                            }
                                        }
                                        if (!empty($changeRequest?->project) && !$projectItems->contains('id', $changeRequest->project->id)) {
                                            $projectItems->prepend([
                                                'id' => $changeRequest->project->id,
                                                'name' => $changeRequest->project->nama_proyek,
                                                'client_id' => $changeRequest->project->client_id,
                                                'company' => strtolower($changeRequest->project->client?->company ?? '')
                                            ]);
                                        }
                                    @endphp

                                    <div id="noProjectsMessage" class="px-3 py-2 text-muted small fst-italic" style="display: {{ $projectItems->isEmpty() ? 'block' : 'none' }};">
                                        Belum ada proyek terdaftar untuk perusahaan ini.
                                    </div>

                                    @foreach ($projectItems as $pItem)
                                        <div class="dropdown-item py-2 px-3 cursor-pointer text-truncate project-item"
                                             data-project-id="{{ $pItem['id'] }}"
                                             data-project-name="{{ $pItem['name'] }}"
                                             data-client-id="{{ $pItem['client_id'] }}"
                                             data-company="{{ $pItem['company'] }}"
                                             onclick="selectProject(this.dataset.projectName, this.dataset.projectId)"
                                             style="display: none; font-size: 0.84rem; color: #1E293B; cursor: pointer; transition: background 0.15s ease;"
                                             onmouseover="this.style.background='#F0F9FF'; this.style.color='#0098EA';"
                                             onmouseout="this.style.background='transparent'; this.style.color='#1E293B';">
                                            {{ $pItem['name'] }}
                                        </div>
                                    @endforeach
                                </div>
                            </div>
                        </div>

                        {{-- Col 3: Tanggal --}}
                        <div>
                            <label class="form-label fw-bold mb-1" style="font-size: 0.78rem; color: #0F172A; line-height: 1.2;">
                                Tanggal
                            </label>
                            <div class="position-relative cursor-pointer" onclick="openDatePicker('date_input_1', event)">
                                <input type="text" name="date" id="date_input_1"
                                        value="{{ old('date', !empty($changeRequest?->tanggal_pengajuan) ? $changeRequest->tanggal_pengajuan->format('d M Y') : now()->format('d M Y')) }}" readonly
                                        onclick="openDatePicker('date_input_1', event)"
                                        style="background-color: #FFFFFF; border: 1px solid #CBD5E1; border-radius: 8px; height: 42px; padding: 0 34px 0 12px; font-size: 0.84rem; color: #1E293B; width: 100%; cursor: pointer;">
                                <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="#64748B" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"
                                     style="position: absolute; right: 12px; top: 50%; transform: translateY(-50%); pointer-events: none;">
                                    <rect x="3" y="4" width="18" height="18" rx="2" ry="2"></rect>
                                    <line x1="16" y1="2" x2="16" y2="6"></line>
                                    <line x1="8" y1="2" x2="8" y2="6"></line>
                                    <line x1="3" y1="10" x2="21" y2="10"></line>
                                </svg>
                            </div>
                        </div>

                    </div>

                    {{-- Row 2: Nama CR & Request Date (Di Bawah Baris Pertama) --}}
                    <div class="card-cr-row2 mb-3">
                        
                        {{-- Col 1: Nama CR* --}}
                        <div>
                            <label class="form-label fw-bold mb-1" style="font-size: 0.78rem; color: #0F172A; line-height: 1.2;">
                                Nama CR <span style="color: #EF4444;">*</span>
                            </label>
                            <input type="text" name="cr_name" id="cr_name" maxlength="155"
                                   placeholder="Contoh: Integrasi API Pembayaran OVO"
                                   value="{{ old('cr_name', old('judul', !empty($changeRequest) ? $changeRequest->judul : '')) }}" required
                                   oninput="updateCrNameCounter()"
                                   onkeyup="updateCrNameCounter()"
                                   onpaste="setTimeout(updateCrNameCounter, 20);"
                                   style="background-color: #FFFFFF; border: 1px solid #CBD5E1; border-radius: 8px; height: 42px; padding: 0 14px; font-size: 0.84rem; color: #1E293B; width: 100%;">
                            <input type="hidden" name="judul" id="judul_hidden" value="{{ old('judul', old('cr_name', !empty($changeRequest) ? $changeRequest->judul : '')) }}">
                        </div>

                        {{-- Col 2: Request Date* (Ukuran & Tampilan Sama Persis dengan Tanggal) --}}
                        <div>
                            <label class="form-label fw-bold mb-1 text-nowrap" style="font-size: 0.78rem; color: #0F172A; line-height: 1.2;">
                                Request Date <span style="color: #EF4444;">*</span>
                            </label>
                            <div class="position-relative cursor-pointer" onclick="openDatePicker('date_input_2', event)">
                                <input type="text" name="request_date" id="date_input_2"
                                        value="{{ old('request_date', old('target_golive', !empty($changeRequest?->target_selesai) ? $changeRequest->target_selesai->format('d M Y') : now()->addMonth()->format('d M Y'))) }}" readonly
                                        onclick="openDatePicker('date_input_2', event)"
                                        style="background-color: #FFFFFF; border: 1px solid #CBD5E1; border-radius: 8px; height: 42px; padding: 0 34px 0 12px; font-size: 0.84rem; color: #1E293B; width: 100%; cursor: pointer;">
                                <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="#64748B" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"
                                     style="position: absolute; right: 12px; top: 50%; transform: translateY(-50%); pointer-events: none;">
                                    <rect x="3" y="4" width="18" height="18" rx="2" ry="2"></rect>
                                    <line x1="16" y1="2" x2="16" y2="6"></line>
                                    <line x1="8" y1="2" x2="8" y2="6"></line>
                                    <line x1="3" y1="10" x2="21" y2="10"></line>
                                </svg>
                            </div>
                        </div>

                    </div>
                @else
                    {{-- ── TAMPILAN PM / INTERNAL (Info Client digabung ke Info CR, ditata rapi & presisi) ── --}}
                    
                    {{-- Row 1: Informasi Klien (Nama Perusahaan, Inisial Klien & Nama PIC, CR Owner) --}}
                    <div class="figma-grid-3col mb-3" style="position: relative; z-index: 50;">
                        
                        {{-- Col 1: Nama Perusahaan (Dropdown) --}}
                        <div class="grid-col-1">
                            <label class="form-label fw-bold mb-1" style="font-size: 0.78rem; color: #0F172A; line-height: 1.2;">
                                Nama Perusahaan <span style="color: #EF4444;">*</span>
                            </label>
                            <div class="position-relative" id="companyDropdownWrapper" style="position: relative; z-index: 60;">
                                <button type="button" class="btn w-100 d-flex align-items-center justify-content-between text-start"
                                        id="companyDropdownBtn"
                                        onclick="toggleCustomDropdown('companyDropdownMenu', event)"
                                        style="background: #FFFFFF; border: 1px solid #CBD5E1; border-radius: 8px; min-height: 42px; padding: 8px 14px; font-size: 0.84rem; font-weight: 500; color: #1E293B; transition: all 0.15s ease;">
                                    <span id="selectedCompanyName" style="white-space: normal; word-break: break-word; line-height: 1.25;">{{ $defaultComp ?: 'Pilih Nama Perusahaan' }}</span>
                                    <svg id="companyDropdownChevron" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="#0F172A" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" class="ms-2 flex-shrink-0" style="transition: transform 0.2s ease;">
                                        <polyline points="6 9 12 15 18 9"></polyline>
                                    </svg>
                                </button>
                                
                                <div class="position-absolute w-100 py-1" id="companyDropdownMenu"
                                     style="display: none; top: calc(100% + 4px); left: 0; z-index: 9999; background: #FFFFFF; border: 1.5px solid #0098EA; border-radius: 8px; box-shadow: 0 12px 28px -4px rgba(15, 23, 42, 0.18), 0 4px 8px -2px rgba(15, 23, 42, 0.08); max-height: 240px; overflow-y: auto;">
                                    @php
                                        $companies = [];
                                        if (isset($clients) && count($clients) > 0) {
                                            foreach ($clients as $cl) {
                                                $clName = is_object($cl) ? $cl->company : $cl;
                                                $clId = is_object($cl) ? $cl->id : '';
                                                $clClean = trim(preg_replace('/^(pt\.?|cv\.?)\s+/i', '', $clName));
                                                $clInit = strtoupper(substr($clClean, 0, 2)) ?: 'CL';
                                                $companies[] = ['id' => $clId, 'name' => $clName, 'initial' => $clInit];
                                            }
                                        }
                                    @endphp
                                    @forelse ($companies as $comp)
                                        <div class="dropdown-item py-2 px-3 cursor-pointer d-flex align-items-center justify-content-between gap-2"
                                             data-company-name="{{ $comp['name'] }}"
                                             data-company-initial="{{ $comp['initial'] }}"
                                             data-company-id="{{ $comp['id'] }}"
                                             onclick="selectCompany(this.dataset.companyName, this.dataset.companyInitial, this.dataset.companyId)"
                                             style="font-size: 0.84rem; color: #1E293B; cursor: pointer; transition: background 0.15s ease; white-space: normal;"
                                             onmouseover="this.style.background='#F0F9FF'; this.style.color='#0098EA';"
                                             onmouseout="this.style.background='transparent'; this.style.color='#1E293B';">
                                            <span style="font-weight: 600; word-break: break-word; line-height: 1.25;">{{ $comp['name'] }}</span>
                                            <span class="flex-shrink-0" style="background: #E0F2FE; color: #0284C7; font-size: 0.70rem; font-weight: 700; padding: 2px 8px; border-radius: 4px;">{{ $comp['initial'] }}</span>
                                        </div>
                                    @empty
                                        <div class="px-3 py-2 text-muted small fst-italic">
                                             Belum ada perusahaan klien terdaftar.
                                        </div>
                                    @endforelse
                                </div>
                            </div>
                        </div>

                        {{-- Col 2: Inisial Klien (Small box) + Nama PIC (Dropdown sesuai PT yang dipilih) --}}
                        <div class="grid-col-2">
                            <div class="d-flex align-items-start gap-2 w-100">
                                {{-- Inisial Klien --}}
                                <div style="width: 72px; flex-shrink: 0;">
                                    <label class="form-label fw-bold mb-1" style="font-size: 0.78rem; color: #0F172A; line-height: 1.2;">
                                        Inisial Klien
                                    </label>
                                    <input type="text" name="inisial_klien" id="inisial_klien" maxlength="50"
                                           value="{{ old('inisial_klien', $defaultInitial) }}" readonly
                                           style="background-color: #E9EDF1; color: #475569; font-weight: 600; border: none; border-radius: 8px; height: 42px; padding: 0 8px; font-size: 0.84rem; width: 100%; text-align: center;">
                                </div>

                                {{-- Nama PIC (Dropdown sesuai PT) --}}
                                <div style="flex: 1 1 auto; min-width: 0;">
                                    <label class="form-label fw-bold mb-1" style="font-size: 0.78rem; color: #0F172A; line-height: 1.2;">
                                        Nama PIC <span style="color: #EF4444;">*</span>
                                    </label>
                                    <div class="position-relative" id="picDropdownWrapper" style="position: relative; z-index: 60;">
                                        <button type="button" class="btn w-100 d-flex align-items-center justify-content-between text-start"
                                                id="picDropdownBtn"
                                                onclick="toggleCustomDropdown('picDropdownMenu', event)"
                                                style="background: #FFFFFF; border: 1px solid #CBD5E1; border-radius: 8px; height: 42px; padding: 0 14px; font-size: 0.84rem; font-weight: 500; color: #1E293B; transition: all 0.15s ease;">
                                            <span id="selectedPicName" class="text-truncate">{{ $defaultPic ?: 'Pilih PIC' }}</span>
                                            <svg id="picDropdownChevron" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="#0F172A" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" class="ms-2 flex-shrink-0" style="transition: transform 0.2s ease;">
                                                <polyline points="6 9 12 15 18 9"></polyline>
                                            </svg>
                                        </button>
                                        
                                        <div class="position-absolute w-100 py-1" id="picDropdownMenu"
                                             style="display: none; top: calc(100% + 4px); left: 0; z-index: 9999; background: #FFFFFF; border: 1.5px solid #0098EA; border-radius: 8px; box-shadow: 0 12px 28px -4px rgba(15, 23, 42, 0.18), 0 4px 8px -2px rgba(15, 23, 42, 0.08); max-height: 240px; overflow-y: auto;">
                                            
                                            <div id="noPicsMessage" class="px-3 py-2 text-muted small fst-italic" style="display: none;">
                                                Belum ada PIC terdaftar untuk perusahaan ini.
                                            </div>

                                            @foreach ($picItems as $pc)
                                                <div class="dropdown-item py-2 px-3 cursor-pointer pic-item"
                                                     data-pic-id="{{ $pc['id'] }}"
                                                     data-pic-name="{{ $pc['name'] }}"
                                                     data-client-id="{{ $pc['client_id'] }}"
                                                     data-company="{{ $pc['company'] }}"
                                                     onclick="selectPic(this.dataset.picName)"
                                                     style="display: none; align-items: center; justify-content: space-between; font-size: 0.84rem; color: #1E293B; cursor: pointer; transition: background 0.15s ease;"
                                                     onmouseover="this.style.background='#F0F9FF'; this.style.color='#0098EA';"
                                                     onmouseout="this.style.background='transparent'; this.style.color='#1E293B';">
                                                    <span class="text-truncate" style="font-weight: 500;">{{ $pc['name'] }}</span>
                                                    @if($pc['role_type'])
                                                        <span style="background: #E0F2FE; color: #0284C7; font-size: 0.68rem; font-weight: 700; padding: 2px 6px; border-radius: 4px; margin-left: 6px; flex-shrink: 0;">{{ $pc['role_type'] }}</span>
                                                    @endif
                                                </div>
                                            @endforeach
                                        </div>
                                    </div>
                                    <input type="hidden" name="nama_pic" id="nama_pic" value="{{ $defaultPic }}">
                                </div>
                            </div>
                        </div>

                        {{-- Col 3: CR Owner* --}}
                        <div class="grid-col-3">
                            <label class="form-label fw-bold mb-1" style="font-size: 0.78rem; color: #0F172A; line-height: 1.2;">
                                CR Owner <span style="color: #EF4444;">*</span>
                            </label>
                            <input type="text" name="cr_owner" id="cr_owner" maxlength="50"
                                   value="{{ old('cr_owner', !empty($changeRequest) ? ($changeRequest->owner_cr ?? '') : '') }}" required
                                   placeholder="Nama pemohon / CR Owner"
                                   style="background-color: #FFFFFF; border: 1px solid #CBD5E1; border-radius: 8px; height: 42px; padding: 0 14px; font-size: 0.84rem; color: #1E293B; width: 100%;">
                        </div>

                    </div>

                    {{-- Row 2: Informasi Project & Tanggal (Nama Project, Tanggal, Request Date) --}}
                    <div class="figma-grid-3col mb-3" style="position: relative; z-index: 40;">
                        
                        {{-- Col 1: Nama Project (Dropdown) --}}
                        <div class="grid-col-1">
                            <label class="form-label fw-bold mb-1" style="font-size: 0.78rem; color: #0F172A; line-height: 1.2;">
                                Nama Project <span style="color: #EF4444;">*</span>
                            </label>
                            <div class="position-relative" id="projectDropdownWrapper" style="position: relative; z-index: 40;">
                                <button type="button" class="btn w-100 d-flex align-items-center justify-content-between text-start"
                                        id="projectDropdownBtn"
                                        onclick="toggleCustomDropdown('projectDropdownMenu', event)"
                                        style="background: #FFFFFF; border: 1px solid #CBD5E1; border-radius: 8px; height: 42px; padding: 0 14px; font-size: 0.84rem; font-weight: 500; color: #1E293B; transition: all 0.15s ease;">
                                    <span id="selectedProjectName" class="text-truncate">{{ $defaultProj ?: 'Pilih Project' }}</span>
                                    <svg id="projectDropdownChevron" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="#0F172A" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" class="ms-2 flex-shrink-0" style="transition: transform 0.2s ease;">
                                        <polyline points="6 9 12 15 18 9"></polyline>
                                    </svg>
                                </button>
                                
                                <div class="position-absolute w-100 py-1" id="projectDropdownMenu"
                                     style="display: none; top: calc(100% + 4px); left: 0; z-index: 9999; background: #FFFFFF; border: 1.5px solid #0098EA; border-radius: 8px; box-shadow: 0 12px 28px -4px rgba(15, 23, 42, 0.18), 0 4px 8px -2px rgba(15, 23, 42, 0.08); max-height: 240px; overflow-y: auto;">
                                    @php
                                        $projectItems = collect();
                                        if (isset($projects) && count($projects) > 0) {
                                            foreach ($projects as $p) {
                                                if (is_object($p)) {
                                                    $projectItems->push([
                                                        'id' => $p->id,
                                                        'name' => $p->nama_proyek,
                                                        'client_id' => $p->client_id,
                                                        'company' => strtolower($p->client?->company ?? '')
                                                    ]);
                                                } else {
                                                    $projectItems->push([
                                                        'id' => '',
                                                        'name' => (string)$p,
                                                        'client_id' => '',
                                                        'company' => ''
                                                    ]);
                                                }
                                            }
                                        }
                                        if (!empty($changeRequest?->project) && !$projectItems->contains('id', $changeRequest->project->id)) {
                                            $projectItems->prepend([
                                                'id' => $changeRequest->project->id,
                                                'name' => $changeRequest->project->nama_proyek,
                                                'client_id' => $changeRequest->project->client_id,
                                                'company' => strtolower($changeRequest->project->client?->company ?? '')
                                            ]);
                                        }
                                    @endphp

                                    <div id="noProjectsMessage" class="px-3 py-2 text-muted small fst-italic" style="display: {{ $projectItems->isEmpty() ? 'block' : 'none' }};">
                                        Belum ada proyek terdaftar untuk perusahaan ini.
                                    </div>

                                    @foreach ($projectItems as $pItem)
                                        <div class="dropdown-item py-2 px-3 cursor-pointer text-truncate project-item"
                                             data-project-id="{{ $pItem['id'] }}"
                                             data-project-name="{{ $pItem['name'] }}"
                                             data-client-id="{{ $pItem['client_id'] }}"
                                             data-company="{{ $pItem['company'] }}"
                                             onclick="selectProject(this.dataset.projectName, this.dataset.projectId)"
                                             style="display: none; font-size: 0.84rem; color: #1E293B; cursor: pointer; transition: background 0.15s ease;"
                                             onmouseover="this.style.background='#F0F9FF'; this.style.color='#0098EA';"
                                             onmouseout="this.style.background='transparent'; this.style.color='#1E293B';">
                                            {{ $pItem['name'] }}
                                        </div>
                                    @endforeach
                                </div>
                            </div>
                        </div>

                        {{-- Col 2: Tanggal --}}
                        <div class="grid-col-2">
                            <label class="form-label fw-bold mb-1" style="font-size: 0.78rem; color: #0F172A; line-height: 1.2;">
                                Tanggal
                            </label>
                            <div class="position-relative cursor-pointer" onclick="openDatePicker('date_input_1', event)">
                                <input type="text" name="date" id="date_input_1"
                                        value="{{ old('date', !empty($changeRequest?->tanggal_pengajuan) ? $changeRequest->tanggal_pengajuan->format('d M Y') : now()->format('d M Y')) }}" readonly
                                        onclick="openDatePicker('date_input_1', event)"
                                        style="background-color: #FFFFFF; border: 1px solid #CBD5E1; border-radius: 8px; height: 42px; padding: 0 38px 0 14px; font-size: 0.84rem; color: #1E293B; width: 100%; cursor: pointer;">
                                <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="#64748B" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"
                                     style="position: absolute; right: 14px; top: 50%; transform: translateY(-50%); pointer-events: none;">
                                    <rect x="3" y="4" width="18" height="18" rx="2" ry="2"></rect>
                                    <line x1="16" y1="2" x2="16" y2="6"></line>
                                    <line x1="8" y1="2" x2="8" y2="6"></line>
                                    <line x1="3" y1="10" x2="21" y2="10"></line>
                                </svg>
                            </div>
                        </div>

                        {{-- Col 3: Request Date* --}}
                        <div class="grid-col-3">
                            <label class="form-label fw-bold mb-1" style="font-size: 0.78rem; color: #0F172A; line-height: 1.2;">
                                Request Date <span style="color: #EF4444;">*</span>
                            </label>
                            <div class="position-relative cursor-pointer" onclick="openDatePicker('date_input_2', event)">
                                <input type="text" name="request_date" id="date_input_2"
                                        value="{{ old('request_date', old('target_golive', !empty($changeRequest?->target_selesai) ? $changeRequest->target_selesai->format('d M Y') : now()->addMonth()->format('d M Y'))) }}" readonly
                                        onclick="openDatePicker('date_input_2', event)"
                                        style="background-color: #FFFFFF; border: 1px solid #CBD5E1; border-radius: 8px; height: 42px; padding: 0 38px 0 14px; font-size: 0.84rem; color: #1E293B; width: 100%; cursor: pointer;">
                                <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="#64748B" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"
                                     style="position: absolute; right: 14px; top: 50%; transform: translateY(-50%); pointer-events: none;">
                                    <rect x="3" y="4" width="18" height="18" rx="2" ry="2"></rect>
                                    <line x1="16" y1="2" x2="16" y2="6"></line>
                                    <line x1="8" y1="2" x2="8" y2="6"></line>
                                    <line x1="3" y1="10" x2="21" y2="10"></line>
                                </svg>
                            </div>
                        </div>

                    </div>

                    {{-- Row 3: Nama CR* (Full Width dengan Karakter Counter) --}}
                    <div class="mb-3">
                        <div class="d-flex align-items-center justify-content-between mb-1">
                            <label class="form-label fw-bold mb-0" style="font-size: 0.78rem; color: #0F172A; line-height: 1.2;">
                                Nama CR <span style="color: #EF4444;">*</span>
                            </label>
                            <span id="crNameCounter" style="font-size: 0.72rem; color: #94A3B8; font-weight: 500;">0 / 155 karakter</span>
                        </div>
                        <input type="text" name="cr_name" id="cr_name" maxlength="155"
                               placeholder="Contoh: Integrasi API Pembayaran OVO"
                               value="{{ old('cr_name', old('judul', !empty($changeRequest) ? $changeRequest->judul : '')) }}" required
                               oninput="updateCrNameCounter()"
                               onkeyup="updateCrNameCounter()"
                               onpaste="setTimeout(updateCrNameCounter, 20);"
                               style="background-color: #FFFFFF; border: 1px solid #CBD5E1; border-radius: 8px; height: 42px; padding: 0 14px; font-size: 0.84rem; color: #1E293B; width: 100%;">
                        <input type="hidden" name="judul" id="judul_hidden" value="{{ old('judul', old('cr_name', !empty($changeRequest) ? $changeRequest->judul : '')) }}">
                    </div>
                @endif

                {{-- Row 2: Detail CR* (Interactive TinyMCE Style Editor) --}}
                <div>
                    <label class="form-label fw-bold mb-1" style="font-size: 0.78rem; color: #0F172A;">
                        Detail CR <span style="color: #EF4444;">*</span>
                    </label>
                    
                    <div style="border: 1px solid #CBD5E1; border-radius: 8px; overflow: hidden; background: #FFFFFF;" id="editorWrapper">
                        
                        {{-- ── Menubar with Working Dropdowns ── --}}
                        <div class="d-flex align-items-center gap-1 px-2 py-1 bg-white border-bottom position-relative"
                             style="font-size: 0.78rem; user-select: none; color: #475569; border-color: #F1F5F9 !important;">
                            
                            {{-- File Menu --}}
                            <div class="dropdown d-inline-block">
                                <span class="cursor-pointer py-1 px-2 rounded menubar-btn" data-bs-toggle="dropdown" aria-expanded="false" role="button">File</span>
                                <ul class="dropdown-menu shadow-sm border py-1" style="font-size: 0.8rem; border-radius: 8px; min-width: 140px;">
                                    <li><a class="dropdown-item py-1 px-3" href="javascript:void(0)" onclick="editorAction('new')"><i class="bi bi-file-earmark me-2"></i> Dokumen Baru</a></li>
                                    <li><a class="dropdown-item py-1 px-3" href="javascript:void(0)" onclick="window.print()"><i class="bi bi-printer me-2"></i> Cetak (Print)</a></li>
                                </ul>
                            </div>

                            {{-- Edit Menu --}}
                            <div class="dropdown d-inline-block">
                                <span class="cursor-pointer py-1 px-2 rounded menubar-btn" data-bs-toggle="dropdown" aria-expanded="false" role="button">Edit</span>
                                <ul class="dropdown-menu shadow-sm border py-1" style="font-size: 0.8rem; border-radius: 8px; min-width: 150px;">
                                    <li><a class="dropdown-item py-1 px-3 d-flex justify-content-between" href="javascript:void(0)" onmousedown="event.preventDefault();" onclick="execCmd('undo')"><span><i class="bi bi-arrow-counterclockwise me-2"></i> Undo</span> <small class="text-muted">Ctrl+Z</small></a></li>
                                    <li><a class="dropdown-item py-1 px-3 d-flex justify-content-between" href="javascript:void(0)" onmousedown="event.preventDefault();" onclick="execCmd('redo')"><span><i class="bi bi-arrow-clockwise me-2"></i> Redo</span> <small class="text-muted">Ctrl+Y</small></a></li>
                                    <li><hr class="dropdown-divider my-1"></li>
                                    <li><a class="dropdown-item py-1 px-3 d-flex justify-content-between" href="javascript:void(0)" onmousedown="event.preventDefault();" onclick="execCmd('selectAll')"><span><i class="bi bi-check-all me-2"></i> Pilih Semua</span> <small class="text-muted">Ctrl+A</small></a></li>
                                </ul>
                            </div>

                            {{-- View Menu --}}
                            <div class="dropdown d-inline-block">
                                <span class="cursor-pointer py-1 px-2 rounded menubar-btn" data-bs-toggle="dropdown" aria-expanded="false" role="button">View</span>
                                <ul class="dropdown-menu shadow-sm border py-1" style="font-size: 0.8rem; border-radius: 8px; min-width: 140px;">
                                    <li><a class="dropdown-item py-1 px-3" href="javascript:void(0)" onclick="openPreviewModal()"><i class="bi bi-eye me-2"></i> Preview CR</a></li>
                                    <li><a class="dropdown-item py-1 px-3" href="javascript:void(0)" onclick="toggleEditorFullscreen()"><i class="bi bi-arrows-fullscreen me-2"></i> Layar Penuh</a></li>
                                </ul>
                            </div>

                            {{-- Insert Menu --}}
                            <div class="dropdown d-inline-block">
                                <span class="cursor-pointer py-1 px-2 rounded menubar-btn" data-bs-toggle="dropdown" aria-expanded="false" role="button">Insert</span>
                                <ul class="dropdown-menu shadow-sm border py-1" style="font-size: 0.8rem; border-radius: 8px; min-width: 160px;">
                                    <li><a class="dropdown-item py-1 px-3" href="javascript:void(0)" onclick="insertLinkPrompt()"><i class="bi bi-link-45deg me-2"></i> Tautan Link</a></li>
                                    <li><a class="dropdown-item py-1 px-3" href="javascript:void(0)" onclick="insertImagePrompt()"><i class="bi bi-image me-2"></i> Gambar / Mockup</a></li>
                                    <li><a class="dropdown-item py-1 px-3" href="javascript:void(0)" onmousedown="event.preventDefault();" onclick="execCmd('insertHorizontalRule')"><i class="bi bi-dash-lg me-2"></i> Garis Horizontal</a></li>
                                    <li><a class="dropdown-item py-1 px-3" href="javascript:void(0)" onclick="insertCurrentDate()"><i class="bi bi-calendar-event me-2"></i> Tanggal Hari Ini</a></li>
                                </ul>
                            </div>

                            {{-- Format Menu --}}
                            <div class="dropdown d-inline-block">
                                <span class="cursor-pointer py-1 px-2 rounded menubar-btn" data-bs-toggle="dropdown" aria-expanded="false" role="button">Format</span>
                                <ul class="dropdown-menu shadow-sm border py-1" style="font-size: 0.8rem; border-radius: 8px; min-width: 150px;">
                                    <li><a class="dropdown-item py-1 px-3" href="javascript:void(0)" onmousedown="event.preventDefault();" onclick="execCmd('bold')"><strong>Tebal (Bold)</strong></a></li>
                                    <li><a class="dropdown-item py-1 px-3" href="javascript:void(0)" onmousedown="event.preventDefault();" onclick="execCmd('italic')"><em>Miring (Italic)</em></a></li>
                                    <li><a class="dropdown-item py-1 px-3" href="javascript:void(0)" onmousedown="event.preventDefault();" onclick="execCmd('underline')"><u>Garis Bawah</u></a></li>
                                    <li><a class="dropdown-item py-1 px-3" href="javascript:void(0)" onmousedown="event.preventDefault();" onclick="execCmd('strikeThrough')"><del>Coret</del></a></li>
                                    <li><hr class="dropdown-divider my-1"></li>
                                    <li><a class="dropdown-item py-1 px-3 text-danger" href="javascript:void(0)" onmousedown="event.preventDefault();" onclick="execCmd('removeFormat')"><i class="bi bi-eraser me-2"></i> Hapus Format</a></li>
                                </ul>
                            </div>

                            {{-- Tools Menu --}}
                            <div class="dropdown d-inline-block">
                                <span class="cursor-pointer py-1 px-2 rounded menubar-btn" data-bs-toggle="dropdown" aria-expanded="false" role="button">Tools</span>
                                <ul class="dropdown-menu shadow-sm border py-1" style="font-size: 0.8rem; border-radius: 8px; min-width: 150px;">
                                    <li><a class="dropdown-item py-1 px-3" href="javascript:void(0)" onclick="showWordCount()"><i class="bi bi-calculator me-2"></i> Hitung Kata</a></li>
                                    <li><a class="dropdown-item py-1 px-3" href="javascript:void(0)" onclick="openSourceModal()"><i class="bi bi-code-slash me-2"></i> Kode Sumber HTML</a></li>
                                </ul>
                            </div>

                            {{-- Table Menu --}}
                            <div class="dropdown d-inline-block">
                                <span class="cursor-pointer py-1 px-2 rounded menubar-btn" data-bs-toggle="dropdown" aria-expanded="false" role="button">Table</span>
                                <ul class="dropdown-menu shadow-sm border py-1" style="font-size: 0.8rem; border-radius: 8px; min-width: 140px;">
                                    <li><a class="dropdown-item py-1 px-3" href="javascript:void(0)" onclick="insertTable(2, 2)"><i class="bi bi-table me-2"></i> Tabel 2 x 2</a></li>
                                    <li><a class="dropdown-item py-1 px-3" href="javascript:void(0)" onclick="insertTable(3, 3)"><i class="bi bi-table me-2"></i> Tabel 3 x 3</a></li>
                                </ul>
                            </div>

                            {{-- Help Menu --}}
                            <div class="dropdown d-inline-block">
                                <span class="cursor-pointer py-1 px-2 rounded menubar-btn" data-bs-toggle="dropdown" aria-expanded="false" role="button">Help</span>
                                <ul class="dropdown-menu shadow-sm border py-1" style="font-size: 0.8rem; border-radius: 8px; min-width: 160px;">
                                    <li><a class="dropdown-item py-1 px-3" href="javascript:void(0)" onclick="openHelpModal()"><i class="bi bi-question-circle me-2"></i> Bantuan &amp; Shortcut</a></li>
                                </ul>
                            </div>

                        </div>

                        {{-- ── Toolbar Icons (with onmousedown preventDefault to maintain selection) ── --}}
                        <div class="d-flex align-items-center gap-1 px-3 py-1 border-bottom bg-white flex-wrap" style="font-size: 0.82rem; color: #334155; border-color: #F1F5F9 !important;">
                            
                            {{-- Undo / Redo --}}
                            <button type="button" class="btn btn-sm btn-light border-0 p-1 text-secondary"
                                    onmousedown="event.preventDefault();" onclick="execCmd('undo')" title="Undo">
                                <i class="bi bi-arrow-counterclockwise"></i>
                            </button>
                            <button type="button" class="btn btn-sm btn-light border-0 p-1 text-secondary"
                                    onmousedown="event.preventDefault();" onclick="execCmd('redo')" title="Redo">
                                <i class="bi bi-arrow-clockwise"></i>
                            </button>

                            <div class="vr my-1 mx-1 text-muted" style="opacity: 0.25;"></div>

                            {{-- Paragraph Dropdown (Functional with tags) --}}
                            <div class="dropdown d-inline-block">
                                <button type="button" class="btn btn-sm btn-light border-0 px-2 py-0 text-dark d-flex align-items-center gap-1"
                                        id="paragraphDropdownBtn" data-bs-toggle="dropdown" aria-expanded="false"
                                        style="font-size: 0.78rem; font-weight: 500; height: 26px;">
                                    <span id="currentParagraphLabel">Paragraph</span>
                                    <i class="bi bi-chevron-down" style="font-size: 0.65rem;"></i>
                                </button>
                                <ul class="dropdown-menu shadow-sm border py-1" style="font-size: 0.8rem; border-radius: 8px; min-width: 140px;">
                                    <li><a class="dropdown-item py-1 px-3" href="javascript:void(0)" onmousedown="event.preventDefault();" onclick="applyFormatBlock('p', 'Paragraph')">Paragraph</a></li>
                                    <li><a class="dropdown-item py-1 px-3 fw-bold" href="javascript:void(0)" onmousedown="event.preventDefault();" onclick="applyFormatBlock('h1', 'Heading 1')">Heading 1</a></li>
                                    <li><a class="dropdown-item py-1 px-3 fw-bold" href="javascript:void(0)" onmousedown="event.preventDefault();" onclick="applyFormatBlock('h2', 'Heading 2')">Heading 2</a></li>
                                    <li><a class="dropdown-item py-1 px-3 fw-bold" href="javascript:void(0)" onmousedown="event.preventDefault();" onclick="applyFormatBlock('h3', 'Heading 3')">Heading 3</a></li>
                                    <li><a class="dropdown-item py-1 px-3 fst-italic" href="javascript:void(0)" onmousedown="event.preventDefault();" onclick="applyFormatBlock('blockquote', 'Quote')">Quote</a></li>
                                    <li><a class="dropdown-item py-1 px-3 font-monospace" href="javascript:void(0)" onmousedown="event.preventDefault();" onclick="applyFormatBlock('pre', 'Code')">Code Block</a></li>
                                </ul>
                            </div>

                            <div class="vr my-1 mx-1 text-muted" style="opacity: 0.25;"></div>

                            {{-- Bold, Italic, Underline, Strikethrough --}}
                            <button type="button" class="btn btn-sm btn-light border-0 px-2 py-0 fw-bold text-dark"
                                    onmousedown="event.preventDefault();" onclick="execCmd('bold')" title="Bold (Ctrl+B)">B</button>
                            <button type="button" class="btn btn-sm btn-light border-0 px-2 py-0 fst-italic text-dark"
                                    onmousedown="event.preventDefault();" onclick="execCmd('italic')" title="Italic (Ctrl+I)">I</button>
                            <button type="button" class="btn btn-sm btn-light border-0 px-2 py-0 text-decoration-underline text-dark"
                                    onmousedown="event.preventDefault();" onclick="execCmd('underline')" title="Underline (Ctrl+U)">U</button>
                            <button type="button" class="btn btn-sm btn-light border-0 px-2 py-0 text-decoration-line-through text-dark"
                                    onmousedown="event.preventDefault();" onclick="execCmd('strikeThrough')" title="Strikethrough">S</button>

                            <div class="vr my-1 mx-1 text-muted" style="opacity: 0.25;"></div>

                            {{-- Alignments --}}
                            <button type="button" class="btn btn-sm btn-light border-0 p-1 text-secondary"
                                    onmousedown="event.preventDefault();" onclick="execCmd('justifyLeft')" title="Align Left"><i class="bi bi-text-left"></i></button>
                            <button type="button" class="btn btn-sm btn-light border-0 p-1 text-secondary"
                                    onmousedown="event.preventDefault();" onclick="execCmd('justifyCenter')" title="Align Center"><i class="bi bi-text-center"></i></button>
                            <button type="button" class="btn btn-sm btn-light border-0 p-1 text-secondary"
                                    onmousedown="event.preventDefault();" onclick="execCmd('justifyRight')" title="Align Right"><i class="bi bi-text-right"></i></button>
                            <button type="button" class="btn btn-sm btn-light border-0 p-1 text-secondary"
                                    onmousedown="event.preventDefault();" onclick="execCmd('justifyFull')" title="Justify"><i class="bi bi-justify"></i></button>

                            <div class="vr my-1 mx-1 text-muted" style="opacity: 0.25;"></div>

                            {{-- Lists & Indents --}}
                            <button type="button" class="btn btn-sm btn-light border-0 p-1 text-secondary"
                                    onmousedown="event.preventDefault();" onclick="execCmd('insertUnorderedList')" title="Bullet List"><i class="bi bi-list-ul"></i></button>
                            <button type="button" class="btn btn-sm btn-light border-0 p-1 text-secondary"
                                    onmousedown="event.preventDefault();" onclick="execCmd('insertOrderedList')" title="Numbered List"><i class="bi bi-list-ol"></i></button>
                            <button type="button" class="btn btn-sm btn-light border-0 p-1 text-secondary"
                                    onmousedown="event.preventDefault();" onclick="execCmd('outdent')" title="Kurangi Inden"><i class="bi bi-text-indent-right"></i></button>
                            <button type="button" class="btn btn-sm btn-light border-0 p-1 text-secondary"
                                    onmousedown="event.preventDefault();" onclick="execCmd('indent')" title="Tambah Inden"><i class="bi bi-text-indent-left"></i></button>

                            <div class="vr my-1 mx-1 text-muted" style="opacity: 0.25;"></div>

                            {{-- Link --}}
                            <button type="button" class="btn btn-sm btn-light border-0 p-1 text-secondary"
                                    onmousedown="event.preventDefault();" onclick="insertLinkPrompt()" title="Insert Link"><i class="bi bi-link-45deg"></i></button>
                        </div>

                        {{-- Contenteditable Area --}}
                        <div id="editorBody" contenteditable="true"
                             style="min-height: 250px; padding: 16px; outline: none; font-size: 0.88rem; line-height: 1.6; color: #1E293B;"
                             onkeydown="handleEditorKeydown(event)"
                             oninput="handleEditorInput(event)"
                             onkeyup="syncEditor(); updateDetailWordCount();"
                             onpaste="handleEditorPaste(event)"
                             data-placeholder="Tuliskan rincian kebutuhan perubahan sistem, spesifikasi fitur baru, atau alur kerja yang diinginkan...">{!! \App\Models\ChangeRequest::sanitizeHtml(old('detail_cr', old('deskripsi_cr', old('deskripsi', !empty($changeRequest) ? $changeRequest->deskripsi : '')))) !!}</div>
                        <textarea name="detail_cr" id="deskripsi_cr_hidden" class="d-none" maxlength="25000">{{ old('detail_cr', old('deskripsi_cr', old('deskripsi', !empty($changeRequest) ? $changeRequest->deskripsi : ''))) }}</textarea>
                        <textarea name="deskripsi" id="deskripsi_hidden" class="d-none" maxlength="25000">{{ old('deskripsi', old('detail_cr', !empty($changeRequest) ? $changeRequest->deskripsi : '')) }}</textarea>

                        {{-- TinyMCE Statusbar at bottom --}}
                        <div class="px-3 py-1.5 border-top d-flex justify-content-between align-items-center text-muted"
                             style="background: #F8FAFC; font-size: 0.72rem; user-select: none; border-color: #F1F5F9 !important;">
                            <div class="d-flex align-items-center gap-2">
                                <span style="color: #64748B; font-weight: 600;">p</span>
                            </div>
                            <span style="color: #94A3B8; cursor: pointer;" onclick="openHelpModal()" title="Klik untuk bantuan shortcut">Press ⌥0 for help</span>
                            <div class="d-flex align-items-center gap-1" style="color: #64748B;">
                                <span>Build with</span>
                                <span class="fw-bold" style="color: #1E293B;">tinyMCE</span>
                                <svg width="10" height="10" viewBox="0 0 10 10" fill="none" style="margin-left: 4px; opacity: 0.5;">
                                    <path d="M9 1L1 9M9 5L5 9M9 9H9.01" stroke="#475569" stroke-width="1.5" stroke-linecap="round"/>
                                </svg>
                            </div>
                        </div>

                    </div>
                </div>

            </div>
        </div>

        {{-- ━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━
             CARD 3: DOKUMEN DAN LAINNYA (#ECEAFD Header Strip)
        ━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━ --}}
        <div class="card border-0 mb-4 shadow-xs" style="border-radius: 14px; background: #FFFFFF; border: 1px solid #E2E8F0 !important; position: relative; z-index: 10;">
            
            {{-- Header Strip --}}
            <div class="d-flex align-items-center justify-content-between px-4 py-3" style="background: #ECEAFD; border-bottom: 1px solid rgba(0,0,0,0.03); border-top-left-radius: 13px; border-top-right-radius: 13px;">
                <div class="d-flex align-items-center gap-2">
                    <div class="d-flex align-items-center justify-content-center text-white rounded-circle shadow-xs"
                         style="width: 30px; height: 30px; background: #907CF8; flex-shrink: 0;">
                        <i class="bi bi-file-earmark-text-fill" style="font-size: 1rem;"></i>
                    </div>
                    <span class="fw-bold" style="color: #0F172A; font-size: 0.95rem; letter-spacing: -0.01em;">Dokumen Dan Lainnya</span>
                </div>
                <div class="d-none d-sm-block" style="font-size: 0.78rem; color: #64748B; font-weight: 400;">
                    Lengkapi detail informasi perubahan yang akan diajukan
                </div>
            </div>

            {{-- Card Body --}}
            <div class="p-4" style="background: #FFFFFF;">
                
                {{-- Row 1: Dokumen CR (50%) & Prioritas CR (50%) --}}
                <div class="row g-3 mb-3 align-items-start">
                    
                    {{-- Left: Dokumen CR Upload (Desain seperti di Verifikasi CR Admin) --}}
                    <div class="col-lg-6 col-12">
                        <label class="form-label fw-bold mb-1" style="font-size: 0.78rem; color: #0F172A;">
                            Dokumen CR
                        </label>
                        
                        <div id="dokumen_cr_upload_box"
                             onclick="triggerFileInput()"
                             ondragover="handleDragOver(event)"
                             ondragleave="handleDragLeave(event)"
                             ondrop="handleFileDrop(event)"
                             style="display: flex; align-items: center; background: #FFFFFF; border: 1.5px solid #CBD5E1; border-radius: 8px; height: 42px; overflow: hidden; width: 100%; cursor: pointer; transition: all 0.2s ease;">
                            
                            <button type="button" onclick="triggerFileInput()"
                                    style="background: #0B3C70; color: #FFFFFF; font-size: 0.8rem; font-weight: 700; height: 100%; padding: 0 16px; display: inline-flex; align-items: center; gap: 8px; border: none; cursor: pointer; flex-shrink: 0; transition: background 0.15s ease;">
                                <i class="bi bi-cloud-arrow-up-fill"></i> Pilih File
                            </button>
                            
                            <span id="fileNameDisplay" style="padding: 0 14px; color: {{ !empty($changeRequest?->dokumen_cr) ? '#0F172A' : '#94A3B8' }}; font-size: 0.82rem; font-weight: 500; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; flex: 1;">
                                {{ !empty($changeRequest?->dokumen_cr) ? basename($changeRequest->dokumen_cr) : 'Tidak ada file yang dipilih' }}
                            </span>
                            
                            <button type="button" id="btnRemoveFile" class="btn btn-sm text-danger p-0 me-2 border-0 bg-transparent"
                                    onclick="removeSelectedFile(event)" title="Hapus file" style="{{ !empty($changeRequest?->dokumen_cr) ? 'display: inline-block;' : 'display: none;' }} font-size: 1rem; line-height: 1;">
                                <i class="bi bi-x-circle-fill"></i>
                            </button>

                            <input type="file" name="dokumen_fsd" id="dokumen_fsd_file" class="d-none"
                                   accept="application/pdf,.pdf"
                                   onchange="handleFileChange(this)">
                        </div>
                        <div class="text-muted small mt-1" style="font-size: 0.72rem;">
                            Hanya file <strong>.pdf</strong> (Maksimal 5 MB, dokumen lain ditolak)
                        </div>
                    </div>

                    {{-- Right: Prioritas CR (Bersebelahan & Sesuai Ukuran 42px) --}}
                    <div class="col-lg-6 col-12">
                        <label class="form-label fw-bold mb-1" style="font-size: 0.78rem; color: #0F172A;">
                            Prioritas CR <span style="color: #EF4444;">*</span>
                        </label>

                        <div class="d-flex align-items-center gap-2" style="width: 100%;">
                            {{-- Normal Option Card (Active by Default) --}}
                            <div id="priorityCardNormal"
                                 class="px-3 d-flex align-items-center justify-content-between cursor-pointer flex-fill"
                                 onclick="selectPriority('normal')"
                                 style="border: 1.5px solid #00A3FF; background: #FFFFFF; height: 42px; border-radius: 8px; transition: all 0.15s ease;">
                                <div class="d-flex align-items-center gap-2">
                                    <span style="width: 10px; height: 10px; border-radius: 50%; background: radial-gradient(circle at 35% 35%, #4ADE80, #16A34A); display: inline-block; box-shadow: 0 1px 3px rgba(22,163,74,0.4);"></span>
                                    <span class="fw-semibold" id="labelNormal" style="font-size: 0.85rem; color: #0284C7;">Normal</span>
                                </div>
                                <span id="radioIndicatorNormal">
                                    <span style="width: 16px; height: 16px; border-radius: 50%; border: 1.5px solid #00A3FF; display: inline-flex; align-items: center; justify-content: center;"><span style="width: 8px; height: 8px; border-radius: 50%; background: #00A3FF; display: inline-block;"></span></span>
                                </span>
                            </div>

                            {{-- Urgent Option Card --}}
                            <div id="priorityCardUrgent"
                                 class="px-3 d-flex align-items-center justify-content-between cursor-pointer flex-fill"
                                 onclick="selectPriority('urgent')"
                                 style="border: 1px solid #CBD5E1; background: #FFFFFF; height: 42px; border-radius: 8px; transition: all 0.15s ease;">
                                <div class="d-flex align-items-center gap-2">
                                    <span style="width: 10px; height: 10px; border-radius: 50%; background: radial-gradient(circle at 35% 35%, #F87171, #DC2626); display: inline-block; box-shadow: 0 1px 3px rgba(220,38,38,0.4);"></span>
                                    <span class="fw-semibold" id="labelUrgent" style="font-size: 0.85rem; color: #64748B;">Urgent</span>
                                </div>
                                <span id="radioIndicatorUrgent">
                                    <span style="width: 16px; height: 16px; border-radius: 50%; border: 1.5px solid #CBD5E1; display: inline-block;"></span>
                                </span>
                            </div>

                        </div>
                        <div class="form-text small mt-1" style="font-size: 0.72rem; color: #64748B;">
                            Tingkat urgensi pengerjaan Change Request.
                        </div>
                    </div>

                </div>

                {{-- Row 2: CR Notes --}}
                <div>
                    <label class="form-label fw-bold mb-1" style="font-size: 0.78rem; color: #0F172A;">
                        CR Notes <small class="text-muted fw-normal ms-1">(Catatan tambahan atau konteks khusus untuk PM)</small>
                    </label>
                    <textarea name="cr_notes" id="cr_notes" rows="3" class="form-control" maxlength="25000"
                              oninput="updateCrNotesCounter()"
                              onkeyup="updateCrNotesCounter()"
                              style="background-color: #FFFFFF; border: 1px solid #CBD5E1; border-radius: 8px; font-size: 0.84rem; padding: 12px 14px; width: 100%; height: 85px; outline: none;"
                              placeholder="Catatan tambahan, prioritas, atau informasi lain yang perlu diketahui PM...">{{ old('cr_notes', !empty($changeRequest) ? $changeRequest->catatan_pengajuan : '') }}</textarea>
                </div>

            </div>
        </div>

        {{-- ── 4. Bottom Action Buttons (Outside Cards at Bottom Right) ── --}}
        <div class="d-flex align-items-center justify-content-end gap-3 mt-4 mb-4">
            
            {{-- Button 1: Kembali (Red Pill) --}}
            <a href="{{ route('change-requests.index') }}"
               class="btn text-white fw-semibold d-inline-flex align-items-center justify-content-center"
               style="background: #DC2626; border-radius: 8px; font-size: 0.875rem; font-weight: 600; border: none; height: 42px; min-height: 42px; max-height: 42px; line-height: 1; padding: 0 22px; width: auto; white-space: nowrap; text-decoration: none; transition: transform 0.15s ease, opacity 0.15s ease; box-sizing: border-box;"
               onmouseover="this.style.opacity='0.9';" onmouseout="this.style.opacity='1';">
                Kembali
            </a>

            {{-- Button 2: Simpan Draft (Yellow/Amber Pill with Checkmark) --}}
            <button type="submit" name="action" value="draft" formnovalidate
                    onclick="prepareDraftSubmit()"
                    data-confirm-title="Konfirmasi Simpan Draft CR"
                    data-confirm="Pengajuan Change Request akan disimpan sebagai Draft ke database. Lanjutkan?"
                    data-confirm-variant="warning"
                    data-confirm-btn="Ya, Simpan Draft"
                    class="btn text-white fw-semibold d-inline-flex align-items-center justify-content-center gap-2"
                    style="background: #FFC107; border-radius: 8px; font-size: 0.875rem; font-weight: 600; border: none; height: 42px; min-height: 42px; max-height: 42px; line-height: 1; padding: 0 22px; width: auto; white-space: nowrap; transition: transform 0.15s ease, opacity 0.15s ease; box-sizing: border-box;"
                    onmouseover="this.style.opacity='0.9';" onmouseout="this.style.opacity='1';">
                <i class="bi bi-check-lg" style="font-size: 1.05rem;"></i>
                <span>Simpan Draft</span>
            </button>

            {{-- Button 3: Submit CR (Emerald Green Pill with Checkmark) --}}
            <button type="submit" name="action" value="submit"
                    onclick="syncEditor()"
                    data-confirm-title="Konfirmasi Pengajuan CR"
                    data-confirm="Pengajuan Change Request akan disimpan ke database dan diteruskan ke PM untuk diverifikasi. Lanjutkan?"
                    data-confirm-variant="success"
                    data-confirm-btn="Ya, Submit CR"
                    class="btn text-white fw-semibold d-inline-flex align-items-center justify-content-center gap-2"
                    style="background: #10B981; border-radius: 8px; font-size: 0.875rem; font-weight: 600; border: none; height: 42px; min-height: 42px; max-height: 42px; line-height: 1; padding: 0 22px; width: auto; white-space: nowrap; transition: transform 0.15s ease, opacity 0.15s ease; box-sizing: border-box;"
                    onmouseover="this.style.opacity='0.9';" onmouseout="this.style.opacity='1';">
                <i class="bi bi-check-lg" style="font-size: 1.05rem;"></i>
                <span>Submit CR</span>
            </button>

        </div>

    </form>

</div>

{{-- ━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━
     DATE PICKER POPUP (Instant Click-to-Select & Close)
━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━ --}}
<div id="customDatePickerModal" class="shadow-lg" onclick="event.stopPropagation()"
     style="display: none; position: absolute; z-index: 99999; background: #FFFFFF; border-radius: 12px; border: 1px solid #CBD5E1; width: 295px; padding: 14px; box-shadow: 0 20px 25px -5px rgba(0, 0, 0, 0.16), 0 8px 10px -6px rgba(0, 0, 0, 0.08);">
    
    {{-- Header: [<<] [<] Month Year [>] [>>] --}}
    <div class="d-flex align-items-center justify-content-between mb-2 px-1">
        <div class="d-flex align-items-center gap-1">
            <button type="button" id="prevYearBtn" class="btn btn-sm p-0 text-muted border d-flex align-items-center justify-content-center"
                    onclick="prevYear(event)" title="Tahun Sebelumnya"
                    style="width: 24px; height: 24px; border-radius: 6px; border-color: #E2E8F0 !important; background: #FFFFFF; font-size: 0.75rem; font-weight: bold; transition: all 0.15s ease;">
                &laquo;
            </button>
            <button type="button" id="prevMonthBtn" class="btn btn-sm p-0 text-muted border d-flex align-items-center justify-content-center"
                    onclick="prevMonth(event)" title="Bulan Sebelumnya"
                    style="width: 24px; height: 24px; border-radius: 6px; border-color: #E2E8F0 !important; background: #FFFFFF; font-size: 0.75rem; font-weight: bold; transition: all 0.15s ease;">
                &lsaquo;
            </button>
        </div>
        <div class="fw-bold text-dark text-truncate px-1" id="calendarMonthYear" style="font-size: 0.85rem; color: #18181B;">-</div>
        <div class="d-flex align-items-center gap-1">
            <button type="button" id="nextMonthBtn" class="btn btn-sm p-0 text-muted border d-flex align-items-center justify-content-center"
                    onclick="nextMonth(event)" title="Bulan Berikutnya"
                    style="width: 24px; height: 24px; border-radius: 6px; border-color: #E2E8F0 !important; background: #FFFFFF; font-size: 0.75rem; font-weight: bold; transition: all 0.15s ease;">
                &rsaquo;
            </button>
            <button type="button" id="nextYearBtn" class="btn btn-sm p-0 text-muted border d-flex align-items-center justify-content-center"
                    onclick="nextYear(event)" title="Tahun Berikutnya"
                    style="width: 24px; height: 24px; border-radius: 6px; border-color: #E2E8F0 !important; background: #FFFFFF; font-size: 0.75rem; font-weight: bold; transition: all 0.15s ease;">
                &raquo;
            </button>
        </div>
    </div>

    {{-- Subheader: Min Date Guidance Notice --}}
    <div id="calendarMinNotice" class="text-center py-0.5 px-2 mb-2 rounded" style="font-size: 0.69rem; background: #F8FAFC; color: #64748B; border: 1px dashed #E2E8F0; display: none;">
        <i class="bi bi-shield-check text-success me-1"></i><span>Pilih tanggal mulai hari ini</span>
    </div>

    {{-- Day names header (Mo, Tu, We, Th, Fr, Sa, Su) --}}
    <div class="d-grid mb-2 text-center text-muted" style="grid-template-columns: repeat(7, 1fr); font-size: 0.72rem; font-weight: 600; color: #94A3B8;">
        <span>Mo</span><span>Tu</span><span>We</span><span>Th</span><span>Fr</span><span>Sa</span><span>Su</span>
    </div>

    {{-- Days grid --}}
    <div id="calendarDaysGrid" class="d-grid text-center" style="grid-template-columns: repeat(7, 1fr); gap: 2px; font-size: 0.78rem;">
        {{-- Filled by JS --}}
    </div>

    {{-- Footer Actions: Cancel and Apply --}}
    <div class="d-flex align-items-center justify-content-end gap-2 mt-3 pt-2 border-top" style="border-color: #F1F5F9 !important;">
        <button type="button" class="btn btn-sm px-3" onclick="closeDatePicker(event)"
                style="background: #FFFFFF; border: 1px solid #E2E8F0; border-radius: 6px; font-size: 0.76rem; color: #475569; font-weight: 500; height: 28px;">
            Cancel
        </button>
        <button type="button" class="btn btn-sm px-3 text-white" onclick="applyDatePicker(event)"
                style="background: #18181B; border: none; border-radius: 6px; font-size: 0.76rem; font-weight: 600; height: 28px;">
            Apply
        </button>
    </div>

</div>

{{-- ━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━
     MODALS FOR TINYMCE ACTIONS
━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━ --}}

{{-- 1. Source Code Modal --}}
<div class="modal fade" id="sourceCodeModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <div class="modal-content" style="border-radius: 14px;">
            <div class="modal-header">
                <h6 class="modal-title fw-bold"><i class="bi bi-code-slash me-2"></i> Kode Sumber HTML</h6>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <textarea id="rawHtmlTextarea" class="form-control font-monospace" rows="10" style="font-size: 0.82rem;"></textarea>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-sm btn-light" data-bs-dismiss="modal">Batal</button>
                <button type="button" class="btn btn-sm btn-primary" onclick="saveSourceHtml()">Simpan Perubahan</button>
            </div>
        </div>
    </div>
</div>

{{-- 2. Preview Modal --}}
<div class="modal fade" id="previewModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <div class="modal-content" style="border-radius: 14px;">
            <div class="modal-header">
                <h6 class="modal-title fw-bold"><i class="bi bi-eye me-2"></i> Pratinjau Detail CR</h6>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body p-4" id="previewModalBody" style="font-size: 0.88rem; line-height: 1.6;">
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-sm btn-secondary" data-bs-dismiss="modal">Tutup</button>
            </div>
        </div>
    </div>
</div>

{{-- 3. Help / Shortcuts Modal --}}
<div class="modal fade" id="helpModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content" style="border-radius: 14px;">
            <div class="modal-header">
                <h6 class="modal-title fw-bold"><i class="bi bi-keyboard me-2"></i> Pintasan Keyboard</h6>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body p-3">
                <table class="table table-sm table-borderless mb-0" style="font-size: 0.82rem;">
                    <tr><td class="fw-bold">Ctrl + B</td><td>Teks Tebal (Bold)</td></tr>
                    <tr><td class="fw-bold">Ctrl + I</td><td>Teks Miring (Italic)</td></tr>
                    <tr><td class="fw-bold">Ctrl + U</td><td>Garis Bawah (Underline)</td></tr>
                    <tr><td class="fw-bold">Ctrl + Z</td><td>Undo (Batalkan aksi)</td></tr>
                    <tr><td class="fw-bold">Ctrl + Y</td><td>Redo (Ulangi aksi)</td></tr>
                    <tr><td class="fw-bold">Ctrl + A</td><td>Pilih Semua Teks</td></tr>
                </table>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-sm btn-primary" data-bs-dismiss="modal">Mengerti</button>
            </div>
        </div>
    </div>
</div>

<style>
/* Modern & Elegant Client Info Header Badge (Lega & Nyaman Dipandang) */
.client-info-header-card {
    background: #FFFFFF;
    border: 1px solid #E2E8F0;
    border-radius: 16px;
    padding: 12px 24px;
    max-width: 100%;
    min-width: 0;
    flex-wrap: wrap;
    row-gap: 12px;
    box-shadow: 0 4px 20px -2px rgba(15, 23, 42, 0.05), 0 2px 6px -1px rgba(15, 23, 42, 0.02);
    transition: all 0.25s cubic-bezier(0.16, 1, 0.3, 1);
    background: linear-gradient(180deg, #FFFFFF 0%, #F8FAFC 100%);
}

.client-info-header-card:hover {
    border-color: #CBD5E1;
    box-shadow: 0 8px 25px -4px rgba(15, 23, 42, 0.08), 0 3px 8px -2px rgba(15, 23, 42, 0.03);
    transform: translateY(-1px);
}

.client-meta-item {
    gap: 12px;
    min-width: 0;
}

.client-meta-company {
    max-width: 340px;
}

.client-meta-icon {
    width: 40px;
    height: 40px;
    border-radius: 11px;
    display: flex;
    align-items: center;
    justify-content: center;
    flex-shrink: 0;
    transition: transform 0.2s ease;
}

.client-icon-company {
    background: linear-gradient(135deg, #EFF6FF 0%, #DBEAFE 100%);
    border: 1px solid #BFDBFE;
    color: #0284C7;
    font-size: 1.1rem;
}

.client-icon-tag {
    background: linear-gradient(135deg, #F8FAFC 0%, #F1F5F9 100%);
    border: 1px solid #E2E8F0;
    color: #0284C7;
    font-size: 1.05rem;
}

.client-icon-pic {
    background: linear-gradient(135deg, #ECFDF5 0%, #D1FAE5 100%);
    border: 1px solid #A7F3D0;
    color: #059669;
    font-size: 1.15rem;
}

.client-meta-content {
    display: flex;
    flex-direction: column;
    justify-content: center;
    min-width: 0;
}

.client-meta-label {
    color: #64748B;
    font-size: 0.66rem;
    font-weight: 700;
    text-transform: uppercase;
    letter-spacing: 0.07em;
    line-height: 1.1;
    margin-bottom: 5px;
}

.client-meta-val {
    color: #0F172A;
    font-size: 0.9rem;
    font-weight: 800;
    line-height: 1.3;
}

.client-meta-val-wrap {
    white-space: normal;
    word-break: break-word;
    overflow-wrap: anywhere;
}

.client-meta-divider {
    width: 1px;
    height: 34px;
    background: linear-gradient(180deg, rgba(226, 232, 240, 0) 0%, #CBD5E1 50%, rgba(226, 232, 240, 0) 100%);
    margin: 0 20px;
    flex-shrink: 0;
}

.client-initial-badge {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    min-width: 36px;
    height: 24px;
    padding: 0 10px;
    border-radius: 6px;
    background: linear-gradient(135deg, #0284C7 0%, #0098EA 100%);
    color: #FFFFFF;
    font-size: 0.78rem;
    font-weight: 800;
    letter-spacing: 0.06em;
    box-shadow: 0 2px 6px rgba(2, 132, 199, 0.25);
}

.client-status-dot {
    width: 6px;
    height: 6px;
    border-radius: 50%;
    background: #10B981;
    display: inline-block;
    box-shadow: 0 0 0 2px rgba(16, 185, 129, 0.25);
}

@media (max-width: 991.98px) {
    .client-info-header-card {
        width: 100%;
        justify-content: flex-start;
        padding: 12px 18px;
        gap: 12px 18px;
    }
    .client-meta-company {
        max-width: 100%;
    }
    .client-meta-divider {
        margin: 0 6px;
    }
    .client-meta-val {
        font-size: 0.86rem;
    }
}

@media (max-width: 767.98px) {
    .client-info-header-card {
        padding: 12px 14px;
        gap: 12px 16px;
    }
    .client-meta-divider {
        display: none;
    }
    .client-meta-item {
        gap: 10px;
    }
    .client-meta-icon {
        width: 34px;
        height: 34px;
    }
}

/* 3-Column Unified CSS Grid matching Figma layout (PM / Internal View) */
.figma-grid-3col {
    display: grid;
    grid-template-columns: minmax(0, 3.8fr) minmax(0, 3fr) minmax(0, 3.2fr);
    gap: 16px;
    align-items: start;
}

@media (max-width: 991.98px) {
    .figma-grid-3col {
        grid-template-columns: 1fr;
        gap: 12px;
    }
}

/* Full Width Form Canvas (Sesuai Layout Awal) */
.page-shell {
    width: 100%;
}

.card-client-grid {
    display: grid;
    grid-template-columns: minmax(0, 1.4fr) 90px minmax(0, 1.4fr);
    gap: 16px;
    align-items: start;
    width: 100%;
}

@media (max-width: 991.98px) {
    .card-client-grid {
        grid-template-columns: 1fr;
        gap: 12px;
    }
}

.card-cr-row1 {
    display: grid;
    grid-template-columns: minmax(0, 1fr) minmax(0, 1fr) 180px;
    gap: 20px;
    align-items: start;
    width: 100%;
}

.card-cr-row2 {
    display: grid;
    grid-template-columns: minmax(0, 1fr) 180px;
    gap: 20px;
    align-items: start;
    width: 100%;
}

@media (max-width: 991.98px) {
    .card-cr-row1,
    .card-cr-row2 {
        grid-template-columns: 1fr;
        gap: 14px;
    }
}

.card {
    transition: transform 0.15s ease, box-shadow 0.15s ease;
}

input:focus, select:focus, textarea:focus, .form-control:focus {
    border-color: #0098EA !important;
    box-shadow: 0 0 0 3px rgba(0, 152, 234, 0.12) !important;
}

.menubar-btn {
    transition: background 0.15s ease;
}
.menubar-btn:hover {
    background: #F1F5F9;
    color: #0F172A;
}

#editorBody:empty::before {
    content: attr(data-placeholder);
    color: #94A3B8;
    pointer-events: none;
    display: block;
}
#editorBody:focus:empty::before {
    content: '';
}
</style>

{{-- ━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━
     SCRIPTS & MICRO-INTERACTION LOGIC
━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━ --}}
<script>
    // 1. Dropdown Toggle Helper
    function toggleCustomDropdown(menuId, event) {
        if (event) event.stopPropagation();
        const menu = document.getElementById(menuId);
        const isOpen = menu && menu.style.display === 'block';
        
        // Close all custom dropdowns first & reset chevrons
        const m1 = document.getElementById('companyDropdownMenu');
        const m2 = document.getElementById('projectDropdownMenu');
        const m3 = document.getElementById('picDropdownMenu');
        const c1 = document.getElementById('companyDropdownChevron');
        const c2 = document.getElementById('projectDropdownChevron');
        const c3 = document.getElementById('picDropdownChevron');

        if (m1) m1.style.display = 'none';
        if (m2) m2.style.display = 'none';
        if (m3) m3.style.display = 'none';
        if (c1) c1.style.transform = 'rotate(0deg)';
        if (c2) c2.style.transform = 'rotate(0deg)';
        if (c3) c3.style.transform = 'rotate(0deg)';
        
        if (!isOpen && menu) {
            menu.style.display = 'block';
            if (menuId === 'companyDropdownMenu' && c1) c1.style.transform = 'rotate(180deg)';
            if (menuId === 'projectDropdownMenu') {
                if (c2) c2.style.transform = 'rotate(180deg)';
                const curClientId = document.getElementById('client_id_input')?.value;
                const curCompName = document.getElementById('nama_perusahaan_input')?.value;
                filterProjectsByClient(curClientId, curCompName);
            }
            if (menuId === 'picDropdownMenu') {
                if (c3) c3.style.transform = 'rotate(180deg)';
                const curClientId = document.getElementById('client_id_input')?.value;
                const curCompName = document.getElementById('nama_perusahaan_input')?.value;
                filterPicsByClient(curClientId, curCompName);
            }
        }
    }

    function selectPic(picName) {
        const selectedEl = document.getElementById('selectedPicName');
        const inputEl = document.getElementById('nama_pic');
        if (selectedEl) selectedEl.innerText = picName;
        if (inputEl) inputEl.value = picName;
        const m3 = document.getElementById('picDropdownMenu');
        const c3 = document.getElementById('picDropdownChevron');
        if (m3) m3.style.display = 'none';
        if (c3) c3.style.transform = 'rotate(0deg)';
    }

    function filterPicsByClient(clientId, companyName) {
        const items = document.querySelectorAll('.pic-item');
        const noPicMsg = document.getElementById('noPicsMessage');
        let visibleCount = 0;
        let firstVisibleName = '';
        const compLower = (companyName || '').toLowerCase().trim();
        const hasCompany = Boolean((clientId && String(clientId).trim() !== '') || compLower);

        items.forEach(item => {
            const itemClientId = (item.getAttribute('data-client-id') || '').trim();
            const itemCompany = (item.getAttribute('data-company') || '').trim().toLowerCase();

            let match = false;
            if (hasCompany) {
                if (clientId && itemClientId) {
                    match = (String(itemClientId) === String(clientId));
                } else if (compLower && itemCompany) {
                    match = (itemCompany === compLower);
                }
            }

            if (match) {
                item.style.setProperty('display', 'flex', 'important');
                if (!firstVisibleName) {
                    firstVisibleName = item.getAttribute('data-pic-name');
                }
                visibleCount++;
            } else {
                item.style.setProperty('display', 'none', 'important');
            }
        });

        if (noPicMsg) {
            if (!hasCompany) {
                noPicMsg.innerText = 'Silakan pilih Nama Perusahaan terlebih dahulu.';
                noPicMsg.style.setProperty('display', 'block', 'important');
            } else if (visibleCount === 0) {
                noPicMsg.innerText = 'Belum ada PIC terdaftar untuk perusahaan ini.';
                noPicMsg.style.setProperty('display', 'block', 'important');
            } else {
                noPicMsg.style.setProperty('display', 'none', 'important');
            }
        }

        const picInput = document.getElementById('nama_pic');
        const currentPicName = picInput?.value;
        let isCurrentValid = false;
        if (currentPicName && hasCompany) {
            items.forEach(item => {
                const isItemVisible = item.style.display !== 'none';
                if (isItemVisible && item.getAttribute('data-pic-name') === currentPicName) {
                    isCurrentValid = true;
                }
            });
        }

        if (!isCurrentValid) {
            if (firstVisibleName) {
                selectPic(firstVisibleName);
            } else {
                const selectedEl = document.getElementById('selectedPicName');
                if (selectedEl) selectedEl.innerText = 'Pilih PIC';
                if (picInput) picInput.value = '';
            }
        }
    }

    function filterProjectsByClient(clientId, companyName) {
        const items = document.querySelectorAll('.project-item');
        const noProjMsg = document.getElementById('noProjectsMessage');
        let visibleCount = 0;
        const compLower = (companyName || '').toLowerCase().trim();
        const hasCompany = Boolean((clientId && String(clientId).trim() !== '') || compLower);

        items.forEach(item => {
            const itemClientId = (item.getAttribute('data-client-id') || '').trim();
            const itemCompany = (item.getAttribute('data-company') || '').trim().toLowerCase();

            let match = false;
            if (hasCompany) {
                if (clientId && itemClientId) {
                    match = (String(itemClientId) === String(clientId));
                } else if (compLower && itemCompany) {
                    match = (itemCompany === compLower);
                }
            }

            if (match) {
                item.style.setProperty('display', 'block', 'important');
                visibleCount++;
            } else {
                item.style.setProperty('display', 'none', 'important');
            }
        });

        if (noProjMsg) {
            if (!hasCompany) {
                noProjMsg.innerText = 'Silakan pilih Nama Perusahaan terlebih dahulu.';
                noProjMsg.style.setProperty('display', 'block', 'important');
            } else if (visibleCount === 0) {
                noProjMsg.innerText = 'Belum ada proyek terdaftar untuk perusahaan ini.';
                noProjMsg.style.setProperty('display', 'block', 'important');
            } else {
                noProjMsg.style.setProperty('display', 'none', 'important');
            }
        }

        // Jika proyek yang sedang terpilih tidak cocok dengan client baru, reset pilihan proyek
        const currentProjId = document.getElementById('project_id_input')?.value;
        if (currentProjId) {
            const activeItem = document.querySelector(`.project-item[data-project-id="${currentProjId}"]`);
            if (!activeItem || activeItem.style.display === 'none') {
                document.getElementById('selectedProjectName').innerText = 'Pilih Project';
                document.getElementById('nama_project_input').value = '';
                document.getElementById('project_id_input').value = '';
            }
        }
    }

    function selectCompany(companyName, initial, clientId = '') {
        document.getElementById('selectedCompanyName').innerText = companyName;
        document.getElementById('nama_perusahaan_input').value = companyName;
        const clientInput = document.getElementById('client_id_input');
        if (clientInput && clientId) {
            clientInput.value = clientId;
        }
        document.getElementById('inisial_klien').value = initial;

        // Filter dropdown proyek & PIC agar HANYA milik PT tersebut yang ditampilkan
        filterProjectsByClient(clientId, companyName);
        filterPicsByClient(clientId, companyName);

        const m1 = document.getElementById('companyDropdownMenu');
        const c1 = document.getElementById('companyDropdownChevron');
        if (m1) m1.style.display = 'none';
        if (c1) c1.style.transform = 'rotate(0deg)';
    }

    function selectProject(projectName, projectId = '') {
        document.getElementById('selectedProjectName').innerText = projectName;
        document.getElementById('nama_project_input').value = projectName;
        const idInput = document.getElementById('project_id_input');
        if (idInput && projectId) {
            idInput.value = projectId;
        }
        const m2 = document.getElementById('projectDropdownMenu');
        const c2 = document.getElementById('projectDropdownChevron');
        if (m2) m2.style.display = 'none';
        if (c2) c2.style.transform = 'rotate(0deg)';
    }

    // Close dropdowns on outside click
    document.addEventListener('click', function(e) {
        if (!e.target.closest('#companyDropdownWrapper')) {
            const m1 = document.getElementById('companyDropdownMenu');
            const c1 = document.getElementById('companyDropdownChevron');
            if (m1) m1.style.display = 'none';
            if (c1) c1.style.transform = 'rotate(0deg)';
        }
        if (!e.target.closest('#projectDropdownWrapper')) {
            const m2 = document.getElementById('projectDropdownMenu');
            const c2 = document.getElementById('projectDropdownChevron');
            if (m2) m2.style.display = 'none';
            if (c2) c2.style.transform = 'rotate(0deg)';
        }
        if (!e.target.closest('#picDropdownWrapper')) {
            const m3 = document.getElementById('picDropdownMenu');
            const c3 = document.getElementById('picDropdownChevron');
            if (m3) m3.style.display = 'none';
            if (c3) c3.style.transform = 'rotate(0deg)';
        }
    });

    // 2. Priority Selection Handler
    function selectPriority(val) {
        document.getElementById('prioritas_input').value = val;
        
        const cardNormal = document.getElementById('priorityCardNormal');
        const cardUrgent = document.getElementById('priorityCardUrgent');
        const labelNormal = document.getElementById('labelNormal');
        const labelUrgent = document.getElementById('labelUrgent');
        const radioNormal = document.getElementById('radioIndicatorNormal');
        const radioUrgent = document.getElementById('radioIndicatorUrgent');

        if (val === 'normal') {
            cardNormal.style.borderColor = '#00A3FF';
            cardNormal.style.borderWidth = '1.5px';
            labelNormal.style.color = '#0284C7';
            radioNormal.innerHTML = '<span style="width: 17px; height: 17px; border-radius: 50%; border: 1.5px solid #00A3FF; display: inline-flex; align-items: center; justify-content: center;"><span style="width: 9px; height: 9px; border-radius: 50%; background: #00A3FF; display: inline-block;"></span></span>';

            cardUrgent.style.borderColor = '#CBD5E1';
            cardUrgent.style.borderWidth = '1px';
            labelUrgent.style.color = '#64748B';
            radioUrgent.innerHTML = '<span style="width: 17px; height: 17px; border-radius: 50%; border: 1.5px solid #CBD5E1; display: inline-block;"></span>';
        } else {
            cardUrgent.style.borderColor = '#EF4444';
            cardUrgent.style.borderWidth = '1.5px';
            labelUrgent.style.color = '#DC2626';
            radioUrgent.innerHTML = '<span style="width: 17px; height: 17px; border-radius: 50%; border: 1.5px solid #EF4444; display: inline-flex; align-items: center; justify-content: center;"><span style="width: 9px; height: 9px; border-radius: 50%; background: #EF4444; display: inline-block;"></span></span>';

            cardNormal.style.borderColor = '#CBD5E1';
            cardNormal.style.borderWidth = '1px';
            labelNormal.style.color = '#64748B';
            radioNormal.innerHTML = '<span style="width: 17px; height: 17px; border-radius: 50%; border: 1.5px solid #CBD5E1; display: inline-block;"></span>';
        }
            }

    // 3. TinyMCE Editor Logic
    function execCmd(command, value = null) {
        document.execCommand(command, false, value);
        syncEditor();
    }

    function applyFormatBlock(tag, label) {
        document.execCommand('formatBlock', false, '<' + tag + '>');
        document.getElementById('currentParagraphLabel').innerText = label;
        syncEditor();
    }

    const MAX_DETAIL_CHARS = 25000;

    function getEditorPlainLength(editor) {
        if (!editor) return 0;
        return (editor.innerText || editor.textContent || '').replace(/\r/g, '').length;
    }

    function handleEditorKeydown(e) {
        const editor = document.getElementById('editorBody');
        if (!editor) return;

        // Jangan cegah tombol kombinasi shortcut / kontrol
        if (e.ctrlKey || e.metaKey || e.altKey) return;
        const allowedNavKeys = [
            'Backspace', 'Delete', 'ArrowLeft', 'ArrowRight', 'ArrowUp', 'ArrowDown',
            'Home', 'End', 'PageUp', 'PageDown', 'Tab', 'Escape'
        ];
        if (allowedNavKeys.includes(e.key)) return;

        const sel = window.getSelection();
        const selectedLength = sel ? sel.toString().replace(/\r/g, '').length : 0;
        const currentLength = getEditorPlainLength(editor);

        // Jika tombol menghasilkan karakter input baru (huruf, angka, simbol, Enter)
        if (e.key.length === 1 || e.key === 'Enter') {
            if ((currentLength - selectedLength) >= MAX_DETAIL_CHARS) {
                e.preventDefault();
            }
        }
    }

    function handleEditorPaste(e) {
        const editor = document.getElementById('editorBody');
        if (!editor) return;

        const pastedText = (e.clipboardData || window.clipboardData)?.getData('text') || '';
        if (!pastedText) return;

        const sel = window.getSelection();
        const selectedLength = sel ? sel.toString().replace(/\r/g, '').length : 0;
        const currentLength = getEditorPlainLength(editor);
        const roomLeft = MAX_DETAIL_CHARS - (currentLength - selectedLength);

        if (roomLeft <= 0) {
            e.preventDefault();
            return;
        }

        if (pastedText.length > roomLeft) {
            e.preventDefault();
            const allowedSnippet = pastedText.substring(0, roomLeft);
            document.execCommand('insertText', false, allowedSnippet);
            syncEditor();
            updateDetailWordCount();
        } else {
            setTimeout(function() {
                syncEditor();
                updateDetailWordCount();
            }, 10);
        }
    }

    function handleEditorInput(e) {
        syncEditor();
        updateDetailWordCount();
    }

    function syncEditor() {
        const editor = document.getElementById('editorBody');
        const content = editor ? editor.innerHTML : '';
        const h1 = document.getElementById('deskripsi_cr_hidden');
        const h2 = document.getElementById('deskripsi_hidden');
        if (h1) h1.value = content;
        if (h2) h2.value = content;
        updateDetailWordCount();
    }

    function insertLinkPrompt() {
        const url = prompt('Masukkan URL Link:', 'https://');
        if (url) {
            execCmd('createLink', url);
        }
    }

    function insertImagePrompt() {
        const url = prompt('Masukkan URL Gambar/Mockup:', 'https://');
        if (url) {
            execCmd('insertImage', url);
        }
    }

    function insertCurrentDate() {
        const now = new Date();
        const str = now.toLocaleDateString('id-ID', { day: '2-digit', month: 'short', year: 'numeric' });
        execCmd('insertHTML', '<strong>' + str + '</strong>');
    }

    function insertTable(rows, cols) {
        let html = '<table style="width:100%; border-collapse: collapse; margin: 10px 0;" border="1">';
        for (let r = 0; r < rows; r++) {
            html += '<tr>';
            for (let c = 0; c < cols; c++) {
                html += '<td style="padding: 8px; border: 1px solid #CBD5E1;">Sel ' + (r + 1) + ',' + (c + 1) + '</td>';
            }
            html += '</tr>';
        }
        html += '</table><p></p>';
        execCmd('insertHTML', html);
    }

    async function editorAction(act) {
        if (act === 'new') {
            const ok = typeof window.showAppConfirm === 'function'
                ? await window.showAppConfirm({
                    title: 'Bersihkan Editor',
                    message: 'Bersihkan seluruh konten deskripsi pada editor ini?',
                    variant: 'warning',
                    confirmText: 'Ya, Bersihkan',
                    cancelText: 'Batal'
                })
                : confirm('Bersihkan konten editor ini?');
            if (ok) {
                document.getElementById('editorBody').innerHTML = '';
                syncEditor();
            }
        }
    }

    function showWordCount() {
        const text = document.getElementById('editorBody').innerText || '';
        const words = text.trim() ? text.trim().split(/\s+/).length : 0;
        const chars = text.length;
        if (typeof window.showAppToast === 'function') {
            window.showAppToast('Statistik Teks: ' + words + ' kata, ' + chars + ' karakter.', 'success');
        }
    }

    function openSourceModal() {
        document.getElementById('rawHtmlTextarea').value = document.getElementById('editorBody').innerHTML;
        new bootstrap.Modal(document.getElementById('sourceCodeModal')).show();
    }

    function sanitizeEditorHtmlClient(rawHtml) {
        const tmpl = document.createElement('template');
        tmpl.innerHTML = String(rawHtml || '');
        const blocked = new Set(['SCRIPT', 'STYLE', 'IFRAME', 'OBJECT', 'EMBED', 'SVG', 'MATH', 'FORM', 'INPUT', 'BUTTON']);
        const clean = (node) => {
            Array.from(node.childNodes).forEach(child => {
                if (child.nodeType === 1) {
                    if (blocked.has(child.tagName)) { child.remove(); return; }
                    Array.from(child.attributes).forEach(attr => {
                        const n = attr.name.toLowerCase();
                        const v = String(attr.value || '').trim().toLowerCase().replace(/[\x00-\x20]+/g, '');
                        if (n.startsWith('on') || ((n === 'href' || n === 'src') && (v.startsWith('javascript:') || v.startsWith('data:text/html')))) {
                            child.removeAttribute(attr.name);
                        }
                    });
                    clean(child);
                }
            });
        };
        clean(tmpl.content);
        return tmpl.innerHTML;
    }

    function saveSourceHtml() {
        document.getElementById('editorBody').innerHTML = sanitizeEditorHtmlClient(document.getElementById('rawHtmlTextarea').value);
        syncEditor();
        bootstrap.Modal.getInstance(document.getElementById('sourceCodeModal')).hide();
    }

    function openPreviewModal() {
        const safePreview = sanitizeEditorHtmlClient(document.getElementById('editorBody').innerHTML);
        document.getElementById('previewModalBody').innerHTML = safePreview || '<div class="text-muted fst-italic">Belum ada konten.</div>';
        new bootstrap.Modal(document.getElementById('previewModal')).show();
    }

    function openHelpModal() {
        new bootstrap.Modal(document.getElementById('helpModal')).show();
    }

    function toggleEditorFullscreen() {
        const wrap = document.getElementById('editorWrapper');
        if (!document.fullscreenElement) {
            wrap.requestFullscreen().catch(err => {
                alert(`Gagal layar penuh: ${err.message}`);
            });
        } else {
            document.exitFullscreen();
        }
    }

    // 4. File Upload & Dropzone Handling (Khusus Dokumen PDF Saja)
    function triggerFileInput() {
        document.getElementById('dokumen_fsd_file').click();
    }

    function validatePdfFile(file) {
        if (!file) return false;
        const fileName = (file.name || '').toLowerCase();
        const isPdf = file.type === 'application/pdf' || fileName.endsWith('.pdf');
        if (!isPdf) {
            if (typeof window.showAppToast === 'function') window.showAppToast('Format dokumen tidak didukung! Hanya menerima file PDF (.pdf).', 'error');
            return false;
        }
        if (file.size > 5 * 1024 * 1024) {
            if (typeof window.showAppToast === 'function') window.showAppToast('Ukuran file melebihi batas maksimal 5 MB!', 'error');
            return false;
        }
        return true;
    }

    function handleFileChange(input) {
        if (input.files && input.files[0]) {
            const file = input.files[0];
            if (!validatePdfFile(file)) {
                input.value = '';
                return;
            }
            displaySelectedFile(file);
        }
    }

    function displaySelectedFile(file) {
                const fileNameDisplay = document.getElementById('fileNameDisplay');
        const box = document.getElementById('dokumen_cr_upload_box');
        const btnRemove = document.getElementById('btnRemoveFile');

        if (fileNameDisplay) {
            fileNameDisplay.innerText = file.name + ' (' + (file.size / 1024).toFixed(1) + ' KB)';
            fileNameDisplay.style.color = '#0F172A';
            fileNameDisplay.style.fontWeight = '600';
        }
        if (box) {
            box.style.borderColor = '#10B981';
            box.style.background = '#F0FDF4';
        }
        if (btnRemove) {
            btnRemove.style.display = 'inline-block';
        }
    }

    function removeSelectedFile(event) {
                if (event) event.stopPropagation();
        const input = document.getElementById('dokumen_fsd_file');
        if (input) input.value = '';

        const fileNameDisplay = document.getElementById('fileNameDisplay');
        const box = document.getElementById('dokumen_cr_upload_box');
        const btnRemove = document.getElementById('btnRemoveFile');

        if (fileNameDisplay) {
            fileNameDisplay.innerText = 'Tidak ada file yang dipilih';
            fileNameDisplay.style.color = '#94A3B8';
            fileNameDisplay.style.fontWeight = '500';
        }
        if (box) {
            box.style.borderColor = '#CBD5E1';
            box.style.background = '#FFFFFF';
        }
        if (btnRemove) {
            btnRemove.style.display = 'none';
        }
    }

    function handleDragOver(e) {
        e.preventDefault();
        e.stopPropagation();
        const box = document.getElementById('dokumen_cr_upload_box');
        if (box) {
            box.style.borderColor = '#0063D7';
            box.style.background = '#EFF6FF';
        }
    }

    function handleDragLeave(e) {
        e.preventDefault();
        e.stopPropagation();
        const box = document.getElementById('dokumen_cr_upload_box');
        const input = document.getElementById('dokumen_fsd_file');
        if (box) {
            if (input && input.files && input.files.length > 0) {
                box.style.borderColor = '#10B981';
                box.style.background = '#F0FDF4';
            } else {
                box.style.borderColor = '#CBD5E1';
                box.style.background = '#FFFFFF';
            }
        }
    }

    function handleFileDrop(e) {
        e.preventDefault();
        e.stopPropagation();
        const box = document.getElementById('dokumen_cr_upload_box');
        if (box) {
            box.style.borderColor = '#CBD5E1';
            box.style.background = '#FFFFFF';
        }
        if (e.dataTransfer && e.dataTransfer.files && e.dataTransfer.files.length > 0) {
            const file = e.dataTransfer.files[0];
            if (!validatePdfFile(file)) {
                return;
            }
            const fileInput = document.getElementById('dokumen_fsd_file');
            
            const dt = new DataTransfer();
            dt.items.add(file);
            fileInput.files = dt.files;
            
            displaySelectedFile(file);
        }
    }

    // 5. Draft submission helper & Form Validation
    let isDraftSubmitAction = false;
    function prepareDraftSubmit() {
        isDraftSubmitAction = true;
        syncEditor();
        const crNameInput = document.getElementById('cr_name');
        if (crNameInput && !crNameInput.value.trim()) {
            crNameInput.value = 'Draft Pengajuan CR';
        }
    }

    function validateFormBeforeSubmit() {
        syncEditor();
        if (isDraftSubmitAction) {
            isDraftSubmitAction = false;
            return true;
        }

        const projId = document.getElementById('project_id_input')?.value;
        const projName = document.getElementById('nama_project_input')?.value;
        if (!projId && !projName) {
            if (typeof window.showAppToast === 'function') window.showAppToast('Silakan pilih Nama Project terlebih dahulu sebelum mengirim pengajuan.', 'warning');
            const btn = document.getElementById('projectDropdownBtn');
            if (btn) btn.focus();
            return false;
        }

        const picName = document.getElementById('nama_pic')?.value;
        const picBtn = document.getElementById('picDropdownBtn');
        const hasVisiblePics = document.querySelectorAll('.pic-item:not([style*="display: none"])').length > 0;
        if (picBtn && hasVisiblePics && !picName) {
            if (typeof window.showAppToast === 'function') window.showAppToast('Silakan pilih Nama PIC yang mewakili perusahaan klien sebelum mengirim pengajuan.', 'warning');
            picBtn.focus();
            return false;
        }

        const crName = document.getElementById('cr_name');
        if (crName && crName.value.length > 155) {
            if (typeof window.showAppToast === 'function') window.showAppToast('Judul / Nama CR melebihi batas maksimal 155 karakter!', 'warning');
            crName.focus();
            return false;
        }

        const editor = document.getElementById('editorBody');
        const text = (editor ? (editor.innerText || editor.textContent || '') : '').replace(/\r/g, '').trim();
        const chars = text.length;

        if (chars > 25000) {
            if (typeof window.showAppToast === 'function') window.showAppToast('Detail CR melebihi batas maksimal 25.000 karakter (' + chars.toLocaleString('id-ID') + ' karakter).', 'warning');
            if (editor) editor.focus();
            return false;
        }

        const crNotes = document.getElementById('cr_notes');
        if (crNotes && crNotes.value.length > 25000) {
            if (typeof window.showAppToast === 'function') window.showAppToast('Catatan pengajuan (CR Notes) melebihi batas maksimal 25.000 karakter!', 'warning');
            crNotes.focus();
            return false;
        }

        const fileInput = document.getElementById('dokumen_fsd_file');
        if (fileInput && fileInput.files && fileInput.files.length > 0) {
            const file = fileInput.files[0];
            if (!validatePdfFile(file)) {
                return false;
            }
        }
        return true;
    }

    // 6. Real-time Counter & Limit Reminder for Judul CR & Detail CR (Sesuai Kolom Database)
        // 6b. Counter untuk CR Notes (Maks 25.000 karakter)
    function updateCrNotesCounter() {
        const input = document.getElementById('cr_notes');
        const counterWrap = document.getElementById('crNotesCounter');
        if (!input || !counterWrap) return;
        const len = (input.value || '').length;
        counterWrap.innerHTML = `<span>${len.toLocaleString('id-ID')}</span> / 25.000 karakter`;
            }

    function updateCrNameCounter() {
                const input = document.getElementById('cr_name');
        const hiddenJudul = document.getElementById('judul_hidden');
        if (!input) return;

        const val = input.value || '';
        const len = val.length;
        if (hiddenJudul) hiddenJudul.value = val;

        const counterWrap = document.getElementById('crNameCounter');
        if (!counterWrap) return;

        if (len >= 155) {
            counterWrap.style.color = '#DC2626';
            counterWrap.innerHTML = `<span class="badge bg-danger text-white me-1" style="font-size: 0.68rem;"><i class="bi bi-exclamation-triangle-fill me-1"></i>Maksimal 155 Tercapai</span> <span>155 / 155 karakter</span>`;
        } else if (len >= 140) {
            counterWrap.style.color = '#D97706';
            counterWrap.innerHTML = `<span class="badge bg-warning text-dark me-1" style="font-size: 0.68rem;">Mendekati Batas</span> <span>${len} / 155 karakter</span>`;
        } else {
            counterWrap.style.color = '#64748B';
            counterWrap.innerHTML = `<span>${len}</span> / 155 karakter`;
        }
    }

    function updateDetailWordCount() {
                const editor = document.getElementById('editorBody');
        const wordEl = document.getElementById('editorWordCount');
        const charEl = document.getElementById('editorCharCount');
        const badge = document.getElementById('editorWordBadge');
        const wrapper = document.getElementById('editorWrapper');
        if (!editor) return;

        // Ambil plain text tanpa tag HTML
        const text = (editor.innerText || editor.textContent || '').replace(/\u00a0/g, ' ').trim();
        const words = text ? text.split(/\s+/).filter(Boolean).length : 0;
        const chars = text.length;

        if (wordEl) wordEl.innerText = words;
        if (charEl) charEl.innerText = chars;

        if (badge) {
            if (words === 0) {
                badge.className = 'badge bg-secondary-subtle text-secondary border px-2 py-1';
                badge.innerHTML = '<i class="bi bi-chat-left-text me-1"></i>0 / 5.000 kata (Belum ada konten)';
                if (wrapper) wrapper.style.borderColor = '#CBD5E1';
            } else if (words > 5000) {
                badge.className = 'badge bg-danger text-white px-2 py-1';
                badge.innerHTML = `<i class="bi bi-exclamation-octagon-fill me-1"></i>${words} / 5.000 kata (Maksimal 5.000 Kata Terlampaui!)`;
                if (wrapper) wrapper.style.borderColor = '#EF4444';
            } else if (words >= 4500) {
                badge.className = 'badge bg-warning text-dark px-2 py-1';
                badge.innerHTML = `<i class="bi bi-exclamation-triangle-fill me-1"></i>${words} / 5.000 kata (Mendekati Batas Maksimal)`;
                if (wrapper) wrapper.style.borderColor = '#F59E0B';
            } else if (words < 10) {
                badge.className = 'badge bg-warning-subtle text-warning-emphasis border border-warning-subtle px-2 py-1';
                badge.innerHTML = `<i class="bi bi-exclamation-circle me-1"></i>${words} / 5.000 kata (Disarankan min. 10 kata)`;
                if (wrapper) wrapper.style.borderColor = '#CBD5E1';
            } else {
                badge.className = 'badge bg-success-subtle text-success border border-success-subtle px-2 py-1';
                badge.innerHTML = `<i class="bi bi-check-circle-fill me-1"></i>${words} / 5.000 kata (Deskripsi Memadai)`;
                if (wrapper) wrapper.style.borderColor = '#CBD5E1';
            }
        }
    }

    // 7. Custom Date Picker Logic (Stay Tepat Di Bawah Input Tanggal & Larangan Tanggal Mundur)
    let currentActiveDateInputId = null;
    let pickerDate = new Date();
    let selectedDay = pickerDate.getDate();

    const monthNames = [
        "Januari", "Februari", "Maret", "April", "Mei", "Juni",
        "Juli", "Agustus", "September", "Oktober", "November", "Desember"
    ];
    const monthShortNames = [
        "Jan", "Feb", "Mar", "Apr", "Mei", "Jun",
        "Jul", "Agu", "Sep", "Okt", "Nov", "Des"
    ];

    function parseMonthIndex(str) {
        if (!str) return -1;
        const s = str.trim().toLowerCase();
        const map = {
            'jan': 0, 'januari': 0, 'january': 0,
            'feb': 1, 'februari': 1, 'february': 1,
            'mar': 2, 'maret': 2, 'march': 2,
            'apr': 3, 'april': 3,
            'mei': 4, 'may': 4,
            'jun': 5, 'juni': 5, 'june': 5,
            'jul': 6, 'juli': 6, 'july': 6,
            'agu': 7, 'aug': 7, 'agustus': 7, 'august': 7,
            'sep': 8, 'september': 8,
            'okt': 9, 'oct': 9, 'oktober': 9, 'october': 9,
            'nov': 10, 'november': 10,
            'des': 11, 'dec': 11, 'desember': 11, 'december': 11
        };
        return map[s] !== undefined ? map[s] : -1;
    }

    function parseDateString(str) {
        if (!str) return null;
        const parts = str.trim().split(/\s+/);
        if (parts.length === 3) {
            const day = parseInt(parts[0], 10);
            const mIdx = parseMonthIndex(parts[1]);
            const yr = parseInt(parts[2], 10);
            if (!isNaN(day) && mIdx !== -1 && !isNaN(yr)) {
                const d = new Date(yr, mIdx, day);
                d.setHours(0, 0, 0, 0);
                return d;
            }
        }
        return null;
    }

    function getMinSelectableDate(inputId) {
        const today = new Date();
        today.setHours(0, 0, 0, 0);

        if (inputId === 'date_input_2') {
            // Request Date tidak boleh lebih awal dari Tanggal Pengajuan (date_input_1)
            const input1 = document.getElementById('date_input_1');
            if (input1 && input1.value) {
                const parsed1 = parseDateString(input1.value);
                if (parsed1 && parsed1 >= today) {
                    return parsed1;
                }
            }
        }
        return today;
    }

    function openDatePicker(inputId, event) {
        if (event) event.stopPropagation();
        currentActiveDateInputId = inputId;
        const targetInput = document.getElementById(inputId);
        const modal = document.getElementById('customDatePickerModal');
        if (!targetInput || !modal) return;
        
        // POSISI: PINDAHKAN MODAL LANGSUNG KE DALAM WRAPPER INPUT AGAR SELALU STAY TEPAT DI BAWAH KOLOM TANGGAL
        const wrapper = targetInput.closest('.position-relative') || targetInput.parentElement;
        if (wrapper) {
            wrapper.appendChild(modal);
            modal.style.position = 'absolute';
            modal.style.top = 'calc(100% + 4px)';
            modal.style.zIndex = '99999';

            if (inputId === 'date_input_2') {
                modal.style.left = 'auto';
                modal.style.right = '0px';
            } else if (inputId === 'date_input_1') {
                if (document.querySelector('.card-cr-row1')) {
                    modal.style.left = 'auto';
                    modal.style.right = '0px';
                } else {
                    modal.style.left = '0px';
                    modal.style.right = 'auto';
                }
            } else {
                modal.style.left = '0px';
                modal.style.right = 'auto';
            }
        }
        modal.style.display = 'block';

        const minDate = getMinSelectableDate(inputId);

        // Parse current input date if available
        if (targetInput.value) {
            const parsed = parseDateString(targetInput.value);
            if (parsed && parsed >= minDate) {
                pickerDate = new Date(parsed);
                selectedDay = parsed.getDate();
            } else {
                pickerDate = new Date(minDate);
                selectedDay = minDate.getDate();
            }
        } else {
            pickerDate = new Date(minDate);
            selectedDay = minDate.getDate();
        }

        renderCalendar();
    }

    function closeDatePicker(e) {
        if (e) e.stopPropagation();
        const modal = document.getElementById('customDatePickerModal');
        if (modal) modal.style.display = 'none';
        currentActiveDateInputId = null;
    }

    function prevMonth(e) {
        if (e) e.stopPropagation();
        const minDate = getMinSelectableDate(currentActiveDateInputId);
        const curYear = pickerDate.getFullYear();
        const curMonth = pickerDate.getMonth();

        // Cegah mundur ke bulan sebelum minDate
        if (curYear < minDate.getFullYear() || (curYear === minDate.getFullYear() && curMonth <= minDate.getMonth())) {
            return;
        }

        pickerDate.setDate(1);
        pickerDate.setMonth(pickerDate.getMonth() - 1);
        renderCalendar();
    }

    function nextMonth(e) {
        if (e) e.stopPropagation();
        pickerDate.setDate(1);
        pickerDate.setMonth(pickerDate.getMonth() + 1);
        renderCalendar();
    }

    function prevYear(e) {
        if (e) e.stopPropagation();
        const minDate = getMinSelectableDate(currentActiveDateInputId);
        const curYear = pickerDate.getFullYear();

        // Cegah mundur ke tahun sebelum minDate
        if (curYear <= minDate.getFullYear()) {
            return;
        }

        pickerDate.setFullYear(pickerDate.getFullYear() - 1);
        // Pastikan tidak jatuh sebelum minDate
        if (pickerDate < minDate) {
            pickerDate = new Date(minDate);
        }
        renderCalendar();
    }

    function nextYear(e) {
        if (e) e.stopPropagation();
        pickerDate.setFullYear(pickerDate.getFullYear() + 1);
        renderCalendar();
    }

    function renderCalendar() {
        const year = pickerDate.getFullYear();
        const month = pickerDate.getMonth();
        const minDate = getMinSelectableDate(currentActiveDateInputId);

        // Header Title
        const monthYearEl = document.getElementById('calendarMonthYear');
        if (monthYearEl) {
            monthYearEl.innerText = monthNames[month] + " " + year;
        }

        // Subheader Notice Batas Tanggal
        const noticeEl = document.getElementById('calendarMinNotice');
        if (noticeEl) {
            const minDayStr = String(minDate.getDate()).padStart(2, '0') + ' ' + monthShortNames[minDate.getMonth()] + ' ' + minDate.getFullYear();
            if (currentActiveDateInputId === 'date_input_2') {
                noticeEl.innerHTML = `<i class="bi bi-shield-check text-primary me-1"></i><span>Min. Target: <strong>${minDayStr}</strong></span>`;
            } else {
                noticeEl.innerHTML = `<i class="bi bi-shield-check text-success me-1"></i><span>Min. Pengajuan: <strong>${minDayStr}</strong></span>`;
            }
            noticeEl.style.display = 'block';
        }

        // Kontrol Disabled pada Tombol Prev
        const prevMonthBtn = document.getElementById('prevMonthBtn');
        const prevYearBtn = document.getElementById('prevYearBtn');

        const isAtMinYear = year <= minDate.getFullYear();
        const isAtMinMonth = isAtMinYear && (month <= minDate.getMonth());

        if (prevMonthBtn) {
            prevMonthBtn.disabled = isAtMinMonth;
            prevMonthBtn.style.opacity = isAtMinMonth ? '0.25' : '1';
            prevMonthBtn.style.cursor = isAtMinMonth ? 'not-allowed' : 'pointer';
        }
        if (prevYearBtn) {
            prevYearBtn.disabled = isAtMinYear;
            prevYearBtn.style.opacity = isAtMinYear ? '0.25' : '1';
            prevYearBtn.style.cursor = isAtMinYear ? 'not-allowed' : 'pointer';
        }

        const firstDay = new Date(year, month, 1).getDay(); // 0 is Sun
        const startOffset = (firstDay === 0 ? 6 : firstDay - 1); // Monday is 0
        const daysInMonth = new Date(year, month + 1, 0).getDate();
        const prevMonthDays = new Date(year, month, 0).getDate();

        const grid = document.getElementById('calendarDaysGrid');
        grid.innerHTML = '';

        // Hari dari bulan sebelumnya (Dinonaktifkan)
        for (let i = startOffset - 1; i >= 0; i--) {
            const prevCell = document.createElement('div');
            prevCell.innerText = prevMonthDays - i;
            prevCell.className = 'py-1 text-muted d-flex align-items-center justify-content-center';
            prevCell.style.height = '28px';
            prevCell.style.width = '28px';
            prevCell.style.margin = '0 auto';
            prevCell.style.color = '#E2E8F0';
            prevCell.style.fontSize = '0.76rem';
            prevCell.style.userSelect = 'none';
            grid.appendChild(prevCell);
        }

        // Hari-hari bulan berjalan
        for (let day = 1; day <= daysInMonth; day++) {
            const cellDate = new Date(year, month, day);
            cellDate.setHours(0, 0, 0, 0);

            // Validasi: Apakah tanggal berada di masa lalu sebelum batas minimal?
            const isPastDate = cellDate < minDate;

            const cell = document.createElement('div');
            cell.innerText = day;
            cell.className = 'py-1 rounded d-flex align-items-center justify-content-center';
            cell.style.height = '28px';
            cell.style.width = '28px';
            cell.style.margin = '0 auto';
            cell.style.fontSize = '0.78rem';
            cell.style.userSelect = 'none';

            if (isPastDate) {
                // TANGGAL MUNDUR DINONAKTIFKAN (Tidak bisa diklik)
                cell.style.color = '#CBD5E1';
                cell.style.backgroundColor = '#F8FAFC';
                cell.style.cursor = 'not-allowed';
                cell.style.pointerEvents = 'none';
                cell.title = 'Tanggal tidak dapat dipilih (tidak boleh tanggal mundur)';
            } else {
                // TANGGAL VALID (Bisa dipilih)
                cell.style.cursor = 'pointer';
                cell.style.transition = 'all 0.15s ease';

                if (day === selectedDay && year === pickerDate.getFullYear() && month === pickerDate.getMonth()) {
                    // Lingkaran hitam solid (#18181B) sesuai desain Figma
                    cell.style.background = '#18181B';
                    cell.style.color = '#FFFFFF';
                    cell.style.fontWeight = 'bold';
                    cell.style.borderRadius = '50%';
                } else {
                    cell.style.color = '#1E293B';
                    cell.onmouseover = function() {
                        this.style.background = '#F1F5F9';
                        this.style.borderRadius = '50%';
                    };
                    cell.onmouseout = function() {
                        if (day !== selectedDay || year !== pickerDate.getFullYear() || month !== pickerDate.getMonth()) {
                            this.style.background = 'transparent';
                        }
                    };
                }

                cell.onclick = function(e) {
                    e.stopPropagation();
                    selectedDay = day;
                    renderCalendar();
                };

                // Dobel klik langsung terapkan tanggal
                cell.ondblclick = function(e) {
                    e.stopPropagation();
                    selectedDay = day;
                    applyDatePicker();
                };
            }

            grid.appendChild(cell);
        }

        // Sisa grid untuk baris rapi
        const totalRendered = startOffset + daysInMonth;
        const remainder = (7 - (totalRendered % 7)) % 7;
        for (let nextDay = 1; nextDay <= remainder; nextDay++) {
            const nextCell = document.createElement('div');
            nextCell.innerText = nextDay;
            nextCell.className = 'py-1 text-muted d-flex align-items-center justify-content-center';
            nextCell.style.height = '28px';
            nextCell.style.width = '28px';
            nextCell.style.margin = '0 auto';
            nextCell.style.color = '#E2E8F0';
            nextCell.style.fontSize = '0.76rem';
            nextCell.style.userSelect = 'none';
            grid.appendChild(nextCell);
        }
    }

    function applyDatePicker(e) {
        if (e) e.stopPropagation();
        if (!currentActiveDateInputId) return;
        const minDate = getMinSelectableDate(currentActiveDateInputId);
        const targetDate = new Date(pickerDate.getFullYear(), pickerDate.getMonth(), selectedDay);
        targetDate.setHours(0, 0, 0, 0);

        if (targetDate < minDate) {
            if (typeof window.showAppToast === 'function') window.showAppToast('Tanggal tidak boleh lebih awal dari batas minimal yang diizinkan!', 'warning');
            return;
        }

        const dayStr = String(selectedDay).padStart(2, '0');
        const monthStr = monthShortNames[pickerDate.getMonth()];
        const yearStr = pickerDate.getFullYear();
        const formatted = dayStr + " " + monthStr + " " + yearStr;

        const activeInput = document.getElementById(currentActiveDateInputId);
        if (activeInput) {
            activeInput.value = formatted;
        }

        // Jika mengubah Tanggal Pengajuan (date_input_1), sinkronkan Request Date (date_input_2) agar tidak lebih awal
        if (currentActiveDateInputId === 'date_input_1') {
            const input2 = document.getElementById('date_input_2');
            if (input2 && input2.value) {
                const parsed2 = parseDateString(input2.value);
                if (!parsed2 || parsed2 < targetDate) {
                    // Set minimal +14 hari atau sama dengan tanggal pengajuan
                    const autoTarget = new Date(targetDate);
                    autoTarget.setDate(autoTarget.getDate() + 14);
                    const d2 = String(autoTarget.getDate()).padStart(2, '0');
                    const m2 = monthShortNames[autoTarget.getMonth()];
                    const y2 = autoTarget.getFullYear();
                    input2.value = d2 + " " + m2 + " " + y2;
                }
            }
        }

        closeDatePicker(e);
            }

    // Inisialisasi Counter & Filter Proyek saat halaman selesai dimuat
    document.addEventListener('DOMContentLoaded', function() {
        const editorEl = document.getElementById('editorBody');
        if (editorEl && (editorEl.innerText || '').trim() === '' && !editorEl.querySelector('img, table, ul, ol')) {
            editorEl.innerHTML = '';
        }
        updateCrNameCounter();
        updateDetailWordCount();
        updateCrNotesCounter();
        
        const initialClientId = document.getElementById('client_id_input')?.value;
        const initialCompanyName = document.getElementById('nama_perusahaan_input')?.value;
        filterProjectsByClient(initialClientId, initialCompanyName);
        filterPicsByClient(initialClientId, initialCompanyName);

        const initPriority = document.getElementById('prioritas_input')?.value;
        if (initPriority) {
            selectPriority(initPriority);
        }
    });

    // Close calendar on outside click
    document.addEventListener('click', function(e) {
        const modal = document.getElementById('customDatePickerModal');
        if (modal && modal.style.display === 'block') {
            if (!e.target.closest('#customDatePickerModal') && !e.target.closest('#date_input_1') && !e.target.closest('#date_input_2')) {
                closeDatePicker(e);
            }
        }
    });
</script>
@endsection
