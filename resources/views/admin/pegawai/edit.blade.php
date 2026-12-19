@extends('layouts.app')

@section('title', 'Edit Pegawai ' . $pegawai->name . ' • PT. ITPI Technology')

@section('content')
<div class="page-shell" style="width: 100%; padding: 0.25rem 0.5rem 3rem; font-family: 'Plus Jakarta Sans', -apple-system, BlinkMacSystemFont, sans-serif;">

    {{-- ── 1. Page Header (Sesuai Gaya Ajukan CR) ── --}}
    <div class="mb-4">
        <h1 class="fw-bold mb-1" style="color: #0F172A; font-size: 1.68rem; font-weight: 800; letter-spacing: -0.02em; line-height: 1.2;">
            Edit Data Pegawai
        </h1>
        <div style="color: #64748B; font-size: 0.82rem; font-weight: 400;">
            Perbarui informasi profil pegawai, status akses login web, atau role di sistem
        </div>
    </div>

    @if(session('error'))
        <div class="alert alert-danger mb-4 shadow-sm" style="border-radius: 12px; border: 1px solid #FECACA; background: #FEF2F2;">
            <i class="bi bi-exclamation-triangle-fill me-1 text-danger"></i> {{ session('error') }}
        </div>
    @endif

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

    <form action="{{ route('admin.pegawai.update', $pegawai) }}" method="POST" id="pegawaiForm" onsubmit="return validatePegawaiForm(event)">
        @csrf
        @method('PUT')

        @include('admin.pegawai._form-fields', ['pegawai' => $pegawai])

        {{-- ── Tombol Aksi Bawah ── --}}
        <div class="d-flex justify-content-end align-items-center gap-3 mt-4 pt-2 mb-4">
            {{-- Button 1: Kembali (Red Pill) --}}
            <a href="{{ route('admin.pegawai.index') }}"
               class="btn text-white fw-semibold d-inline-flex align-items-center justify-content-center"
               style="background: #DC2626; border-radius: 8px; font-size: 0.875rem; font-weight: 600; border: none; height: 42px; min-height: 42px; max-height: 42px; line-height: 1; padding: 0 22px; width: auto; white-space: nowrap; text-decoration: none; transition: transform 0.15s ease, opacity 0.15s ease; box-sizing: border-box;"
               onmouseover="this.style.opacity='0.9';" onmouseout="this.style.opacity='1';">
                Kembali
            </a>

            {{-- Button 2: Simpan Pegawai (Emerald Green Pill with Checkmark) --}}
            <button type="submit" class="btn text-white fw-semibold d-inline-flex align-items-center justify-content-center gap-2"
                    style="background: #047857; border-radius: 8px; font-size: 0.875rem; font-weight: 600; border: none; height: 42px; min-height: 42px; max-height: 42px; line-height: 1; padding: 0 22px; width: auto; white-space: nowrap; transition: transform 0.15s ease, opacity 0.15s ease; box-sizing: border-box;"
                    onmouseover="this.style.opacity='0.9';" onmouseout="this.style.opacity='1';">
                <i class="bi bi-check-lg" style="font-size: 1.05rem;"></i>
                <span>Simpan Pegawai</span>
            </button>
        </div>
    </form>

</div>
@endsection
