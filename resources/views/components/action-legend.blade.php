{{-- Keterangan ikon aksi di bawah tabel. Contoh: <x-action-legend :items="['detail', 'edit', 'delete']" /> --}}
@props(['items'])
@php
    $catalog = [
        'detail' => ['bi-chevron-right', '#155DFC', 'Buka detail data'],
        'review' => ['bi-chevron-right', '#155DFC', 'Buka detail atau proses tahap berikutnya'],
        'edit' => ['bi-pencil', '#B45309', 'Ubah data'],
        'delete' => ['bi-trash3', '#DC2626', 'Hapus data'],
        'status' => ['bi-arrow-repeat', '#0369A1', 'Perbarui status pengerjaan'],
        'toggle' => ['bi-toggle-on', '#15803D', 'Aktifkan atau nonaktifkan akun'],
    ];
@endphp
<div class="d-flex align-items-center flex-wrap gap-3 px-1 mt-2" style="font-size: 0.82rem; color: #334155;" aria-label="Keterangan ikon aksi">
    <span class="fw-bold">Keterangan ikon:</span>
    @foreach($items as $item)
        @php
            [$icon, $color, $text] = $catalog[$item];
        @endphp
        <span class="d-inline-flex align-items-center gap-2">
            <span class="d-inline-flex align-items-center justify-content-center text-white" style="width: 24px; height: 24px; border-radius: 6px; background: {{ $color }}; font-size: 0.8rem;"><i class="bi {{ $icon }}"></i></span>
            <span>{{ $text }}</span>
        </span>
    @endforeach
</div>
