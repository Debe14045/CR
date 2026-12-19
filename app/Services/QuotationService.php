<?php

namespace App\Services;

use App\Exceptions\WorkflowException;
use App\Models\ChangeRequest;
use App\Models\Invoice;
use App\Support\Attachments;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;

/**
 * Quotation dan termin pembayaran. Persentase dan total selalu dihitung ulang di sini;
 * angka hasil hitungan browser tidak dipakai.
 */
class QuotationService
{
    /** Batas kolom decimal(15,2). */
    public const MAX_AMOUNT = 9999999999999;

    public function __construct(
        private ChangeRequestWorkflowService $workflow,
        private ChangeRequestNotifier $notifier,
    ) {
    }

    public function ensureQuotable(ChangeRequest $cr): void
    {
        if (!$cr->isPmhApproved()) {
            throw new WorkflowException('Quotation belum dapat disimpan karena Change Request belum disetujui oleh PM Head.');
        }
    }

    /** Harga, status, termin, dan notifikasi disimpan bersama atau batal bersama. */
    public function save(ChangeRequest $cr, array $quotation, ?array $termins, ?UploadedFile $file): void
    {
        $cr->lockedTransaction(function (ChangeRequest $cr) use ($quotation, $termins, $file) {
            $this->ensureQuotable($cr);

            $quotation['biaya_pengerjaan'] = $quotation['harga_penawaran'];
            // Revisi quotation pada CR yang sudah berjalan tidak memundurkan statusnya.
            if ($cr->isAwaitingQuotation()) {
                $quotation['status'] = 'development';
            }
            if ($file) {
                $quotation['quotation_file'] = Attachments::store($file, 'change-requests/quotations');
            }

            $this->workflow->transition($cr, $quotation);

            if ($termins !== null) {
                $this->syncTermins($cr, $termins);
            }
            $this->ensureFullyBilled($cr);

            $this->notifier->quotationReady($cr);
        });
    }

    /**
     * Samakan invoice CR dengan daftar termin dari form. Termin lama dikenali dari `id`:
     * yang belum dibayar diperbarui di tempat (nomor, tanggal, dan dokumennya tetap),
     * yang sudah lunas tidak pernah diubah, dihapus, atau dibuat ulang.
     */
    private function syncTermins(ChangeRequest $cr, array $termins): void
    {
        $existing = $cr->invoices()->get()->keyBy('id');
        $idOf = fn ($termin) => is_array($termin) ? (int) ($termin['id'] ?? 0) : 0;

        foreach ($existing->except(array_filter(array_map($idOf, $termins))) as $removed) {
            if ($removed->payment_status === 'cancelled') {
                continue;
            }
            if ($removed->isProtected()) {
                $this->fail($removed->term_name . ' tidak dapat dihapus karena invoice-nya sudah diterbitkan, dibayar, atau memiliki dokumen penagihan. Muat ulang halaman lalu coba lagi.');
            }
            $removed->delete();
        }

        foreach ($termins as $index => $termin) {
            $name = 'Termin ' . ($index + 1);
            $invoice = $existing->get($idOf($termin));
            if ($invoice && $invoice->payment_status !== 'pending') {
                continue;
            }

            $nominal = is_array($termin) ? ($termin['nominal'] ?? null) : null;
            // Dibulatkan ke sen seperti di database, agar 0,001 tidak tersimpan sebagai termin Rp 0.
            $nominal = is_numeric($nominal) ? round((float) $nominal, 2) : null;
            if (!$nominal || $nominal < 0 || $nominal > self::MAX_AMOUNT) {
                $this->fail("Nominal {$name} harus lebih besar dari Rp 0.");
            }
            if ($nominal > (float) $cr->harga_penawaran) {
                $this->fail("Nominal {$name} melebihi harga penawaran ({$this->rupiah((float) $cr->harga_penawaran)}).");
            }

            $values = [
                'term_name' => $name,
                'percentage' => round($nominal / (float) $cr->harga_penawaran * 100, 2),
                'nominal' => $nominal,
                'job_description' => is_string($termin['deliverable'] ?? null) ? $termin['deliverable'] : null,
            ];

            if ($invoice?->invoice_date && round((float) $invoice->nominal, 2) !== round((float) $nominal, 2)) {
                $this->fail("Nominal {$name} tidak dapat diubah karena invoice {$invoice->invoice_number} sudah diterbitkan.");
            }

            $invoice
                ? $invoice->update($values)
                : $cr->invoices()->create($values + [
                    'invoice_number' => $this->nextInvoiceNumber($cr, $index + 1),
                    'payment_status' => 'pending',
                ]);
        }
    }

    /** Jumlah seluruh termin aktif harus sama persis dengan harga penawaran. */
    private function ensureFullyBilled(ChangeRequest $cr): void
    {
        $active = $cr->invoices()->where('payment_status', '!=', 'cancelled');
        if (!$active->exists()) {
            $this->fail('Tambahkan minimal satu termin pembayaran.');
        }

        $difference = round((float) $active->sum('nominal') - (float) $cr->harga_penawaran, 2);
        if ($difference != 0) {
            $this->fail(sprintf(
                'Total termin (%s) harus sama dengan harga penawaran (%s). %s %s.',
                $this->rupiah((float) $cr->harga_penawaran + $difference),
                $this->rupiah((float) $cr->harga_penawaran),
                $difference > 0 ? 'Kelebihan' : 'Kurang',
                $this->rupiah(abs($difference)),
            ));
        }
    }

    /** Baris CR terkunci saat nomor dibuat dan kolomnya unik di database, jadi nomor tidak bisa kembar. */
    private function nextInvoiceNumber(ChangeRequest $cr, int $sequence): string
    {
        $prefix = 'INV-' . date('Ymd') . '-' . str_pad((string) $cr->id, 3, '0', STR_PAD_LEFT) . '-';
        while (Invoice::where('invoice_number', $prefix . $sequence)->exists()) {
            $sequence++;
        }

        return $prefix . $sequence;
    }

    private function rupiah(float $amount): string
    {
        return 'Rp ' . number_format($amount, 0, ',', '.');
    }

    private function fail(string $message): never
    {
        throw ValidationException::withMessages(['termins_json' => $message]);
    }
}
