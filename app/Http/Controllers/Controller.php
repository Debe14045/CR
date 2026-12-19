<?php

namespace App\Http\Controllers;

use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\Request;

abstract class Controller
{
    use AuthorizesRequests;

    /** Kata kunci dari parameter `search` (tanda % dan _ dianggap teks biasa), atau null bila kosong. */
    protected function searchTerm(Request $request): ?string
    {
        $search = $request->input('search');
        $search = is_string($search) ? trim(str_replace("\0", '', $search)) : '';

        return $search !== '' ? addcslashes($search, '\\%_') : null;
    }

    /** Jumlah baris per halaman dari URL, dibatasi agar satu request tidak memuat seluruh tabel. */
    protected function perPage(Request $request, int $default = 10): int
    {
        $perPage = (int) $request->input('per_page', $default);

        return $perPage < 1 ? $default : min($perPage, 100);
    }
}
