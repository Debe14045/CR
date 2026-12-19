{{-- Judul kolom yang bisa diklik untuk mengurutkan data di server. Parameter: $column, $label --}}
@php
    $isSorted = request('sort') === $column;
    $isDesc = request('dir') === 'desc';
@endphp
<a href="{{ request()->fullUrlWithQuery(['sort' => $column, 'dir' => $isSorted && !$isDesc ? 'desc' : 'asc', 'page' => 1]) }}" class="text-decoration-none text-nowrap" style="color: inherit;">{{ $label }} <i class="bi {{ $isSorted ? ($isDesc ? 'bi-caret-down-fill' : 'bi-caret-up-fill') : 'bi-chevron-expand' }}" style="font-size: 0.8rem; {{ $isSorted ? '' : 'opacity: 0.45;' }}"></i></a>
