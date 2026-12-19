{{-- Kaki tabel: total data, jumlah baris per halaman, dan navigasi halaman. --}}
@props(['paginator'])
@php
    $links = [
        ['bi-chevron-double-left', 'Halaman pertama', $paginator->url(1), $paginator->onFirstPage()],
        ['bi-chevron-left', 'Halaman sebelumnya', $paginator->previousPageUrl(), $paginator->onFirstPage()],
        ['bi-chevron-right', 'Halaman berikutnya', $paginator->nextPageUrl(), !$paginator->hasMorePages()],
        ['bi-chevron-double-right', 'Halaman terakhir', $paginator->url($paginator->lastPage()), !$paginator->hasMorePages()],
    ];
@endphp
<div class="d-flex align-items-center justify-content-between flex-wrap gap-3 mt-3 px-1 mb-4" style="font-size: 0.82rem; font-weight: 700; color: #0F172A;">
    <div>TOTAL DATA: {{ $paginator->total() }}</div>
    <div class="d-flex align-items-center flex-wrap gap-3">
        <div class="d-flex align-items-center gap-2">
            <span>ROWS PER PAGE</span>
            <div class="dropdown d-inline-block">
                <button type="button" class="btn btn-sm bg-white d-flex align-items-center gap-2 px-2 py-1" data-bs-toggle="dropdown" aria-expanded="false"
                        style="border: 1px solid #94A3B8; border-radius: 6px; font-size: 0.82rem; font-weight: 700; color: #0F172A;">
                    <span>{{ $paginator->perPage() }}</span><i class="bi bi-chevron-down" style="font-size: 0.8rem;"></i>
                </button>
                <ul class="dropdown-menu dropdown-menu-end shadow-sm border py-1" style="min-width: 70px;">
                    @foreach([5, 10, 20, 50] as $size)
                        <li><a class="dropdown-item px-2 py-1 text-center" href="{{ request()->fullUrlWithQuery(['per_page' => $size, 'page' => 1]) }}">{{ $size }}</a></li>
                    @endforeach
                </ul>
            </div>
        </div>
        <div>PAGE {{ $paginator->currentPage() }} OF {{ max(1, $paginator->lastPage()) }}</div>
        <nav class="d-flex align-items-center gap-1" aria-label="Navigasi halaman">
            @foreach($links as [$icon, $label, $url, $isDisabled])
                <a @if(!$isDisabled) href="{{ $url }}" @else aria-disabled="true" @endif title="{{ $label }}" aria-label="{{ $label }}"
                   class="d-flex align-items-center justify-content-center text-decoration-none"
                   style="width: 32px; height: 32px; border-radius: 6px; font-size: 0.8rem; {{ $isDisabled ? 'border: 1px solid #E2E8F0; background: #F1F5F9; color: #64748B; cursor: not-allowed;' : 'border: 1px solid #0369A1; background: #FFFFFF; color: #0369A1;' }}">
                    <i class="bi {{ $icon }}"></i>
                </a>
            @endforeach
        </nav>
    </div>
</div>
