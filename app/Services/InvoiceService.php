<?php

namespace App\Services;

use App\Exceptions\WorkflowException;
use App\Models\ChangeRequest;
use App\Models\Invoice;
use App\Models\User;
use App\Support\Attachments;
use Illuminate\Http\UploadedFile;

/** Penerbitan invoice termin serta pencatatan pembayaran dan GR. */
class InvoiceService
{
    private const FOLDERS = [
        'journal_file' => 'invoices/bukti-pembayaran',
        'ba_file' => 'invoices/dokumen-invoice',
        'gr_file' => 'invoices/gr',
    ];

    public function __construct(private ChangeRequestNotifier $notifier)
    {
    }

    public function ensureBillable(ChangeRequest $cr): void
    {
        if (!$cr->isReadyForInvoicing()) {
            throw new WorkflowException('Invoice dan pembayaran baru dapat diproses setelah Change Request go-live.');
        }
    }

    /** Nomor invoice sudah dibuat bersama termin, jadi penerbitan hanya mengisi tanggalnya. */
    public function issue(Invoice $invoice, array $dates): void
    {
        $invoice->changeRequest->lockedTransaction(function (ChangeRequest $cr) use ($invoice, $dates) {
            $this->ensureBillable($cr);
            $invoice->refresh();

            if ($invoice->isIssued()) {
                throw new WorkflowException("Invoice {$invoice->invoice_number} sudah pernah diterbitkan.");
            }
            if ($invoice->payment_status !== 'pending') {
                throw new WorkflowException("Invoice {$invoice->invoice_number} sudah lunas atau dibatalkan.");
            }

            $invoice->update($dates);
            $this->notifier->invoiceIssued($invoice);
        });
    }

    /** @param array<string, UploadedFile> $documents */
    public function recordPayment(Invoice $invoice, User $user, array $documents, array $values): void
    {
        $oldFiles = $invoice->changeRequest->lockedTransaction(function (ChangeRequest $cr) use ($invoice, $user, $documents, $values) {
            $this->ensureBillable($cr);
            $invoice->refresh();

            $status = $values['payment_status'] ?? null;
            if (!$status && isset($documents['journal_file']) && $invoice->payment_status === 'pending') {
                $status = 'paid';
            }
            if ($invoice->payment_status === 'paid' && $status && $status !== 'paid' && !$user->isAdmin()) {
                throw new WorkflowException('Invoice yang sudah lunas hanya dapat dikoreksi oleh Admin.');
            }

            unset($values['payment_status']);
            if ($status) {
                $values['payment_status'] = $status;
                $values['actual_payment_date'] = $status === 'paid' ? ($invoice->actual_payment_date ?? now()) : null;
            }

            foreach ($documents as $column => $file) {
                $values[$column] = Attachments::store($file, self::FOLDERS[$column]);
            }

            $oldFiles = array_filter($invoice->only(array_keys($documents)));
            $invoice->update($values);

            return $oldFiles;
        });

        // File lama baru dihapus setelah database tersimpan, agar tidak hilang bila penyimpanan gagal.
        Attachments::delete(array_values($oldFiles));
    }
}
