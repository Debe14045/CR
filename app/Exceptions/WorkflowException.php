<?php

namespace App\Exceptions;

use Illuminate\Http\RedirectResponse;
use RuntimeException;

/**
 * Langkah alur kerja yang tidak diizinkan pada status CR saat ini.
 * Transaksi yang sedang berjalan dibatalkan dan pesannya tampil di halaman sebelumnya.
 */
class WorkflowException extends RuntimeException
{
    public function render(): RedirectResponse
    {
        return back()->withInput()->with('error', $this->getMessage());
    }

    /** Pelanggaran aturan bisnis biasa, bukan gangguan aplikasi yang perlu dicatat di log. */
    public function report(): void
    {
    }
}
