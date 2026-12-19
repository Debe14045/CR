<?php

namespace App\Services;

use App\Models\ChangeRequest;
use App\Models\Invoice;
use App\Models\Notification;
use App\Models\User;
use Illuminate\Support\Collection;

/** Semua notifikasi yang lahir dari alur kerja CR. */
class ChangeRequestNotifier
{
    /** CR diajukan: PM penanggung jawab proyek diminta melakukan review. */
    public function submitted(ChangeRequest $cr): void
    {
        $this->sendTo($this->projectManagers($cr), $cr, [
            'category' => 'Pengajuan',
            'title' => 'Pengajuan CR Baru',
            'message' => "Pengajuan CR baru {$this->label($cr)} memerlukan review Anda.",
        ]);
    }

    /** Verifikasi PM selesai: PM Head diminta memutuskan. */
    public function analysisReady(ChangeRequest $cr): void
    {
        $this->sendToRole('pmh', $cr, [
            'category' => 'Approval PM Head',
            'title' => 'Verifikasi CR & Estimasi Mandays Selesai',
            'message' => "CR {$this->label($cr)} telah selesai diverifikasi oleh PM dan siap untuk diapprove.",
        ]);
    }

    public function approved(ChangeRequest $cr): void
    {
        $this->sendTo($this->projectManagers($cr), $cr, [
            'category' => 'Approval PM Head',
            'title' => 'Change Request Disetujui PM Head',
            'message' => "CR {$this->label($cr)} telah resmi disetujui oleh PM Head.",
            'type' => 'success',
        ]);
        $this->sendToRole('presales', $cr, [
            'category' => 'Quotation',
            'title' => 'CR Siap Dibuatkan Quotation',
            'message' => "CR {$this->label($cr)} sudah disetujui PM Head. Silakan siapkan quotation dan termin pembayaran.",
        ], 'quotation');
    }

    public function rejected(ChangeRequest $cr): void
    {
        $this->sendTo($this->projectManagers($cr), $cr, [
            'category' => 'Revisi PM Head',
            'title' => 'Change Request Dikembalikan untuk Revisi',
            'message' => "CR {$this->label($cr)} dikembalikan oleh PM Head untuk revisi. Alasan: {$cr->reject_reason}",
            'type' => 'warning',
        ]);
    }

    /** Quotation tersimpan: PM boleh memulai development. Revisi quotation tidak mengulang notifikasi. */
    public function quotationReady(ChangeRequest $cr): void
    {
        if ($cr->notifications()->where('category', 'Development CR')->exists()) {
            return;
        }

        $this->sendTo($this->projectManagers($cr), $cr, [
            'category' => 'Development CR',
            'title' => 'Quotation Selesai - CR Siap Dimulai Development',
            'message' => "Quotation untuk CR {$this->label($cr)} telah selesai disimpan oleh Presales. CR sudah bisa mulai di development.",
        ], 'status');
    }

    /** CR go-live: Presales dapat menerbitkan invoice. */
    public function wentLive(ChangeRequest $cr): void
    {
        $this->sendToRole('presales', $cr, [
            'category' => 'Invoice',
            'title' => 'CR Go-Live, Invoice Dapat Diterbitkan',
            'message' => "CR {$this->label($cr)} sudah go-live. Silakan terbitkan invoice termin pembayarannya.",
            'type' => 'success',
        ], 'payment');
    }

    /** Klien diberi tahu setiap kali status CR-nya berubah. */
    public function statusChanged(ChangeRequest $cr): void
    {
        $rejected = $cr->status === 'ditolak';

        $this->sendTo($this->clientUsers($cr), $cr, [
            'category' => 'Status CR',
            'title' => 'Status CR Berubah: ' . $cr->statusLabel(),
            'message' => "Status CR {$this->label($cr)} sekarang: {$cr->statusLabel()}."
                . ($rejected && $cr->reject_reason ? " Alasan: {$cr->reject_reason}" : ''),
            'type' => match ($cr->status) {
                'ditolak' => 'warning',
                'golive', 'selesai' => 'success',
                default => 'info',
            },
        ]);
    }

    public function invoiceIssued(Invoice $invoice): void
    {
        $cr = $invoice->changeRequest;

        $this->sendTo($this->clientUsers($cr), $cr, [
            'category' => 'Invoice',
            'title' => 'Invoice ' . $invoice->term_name . ' Diterbitkan',
            'message' => "Invoice {$invoice->invoice_number} untuk CR {$this->label($cr)} sebesar Rp "
                . number_format((float) $invoice->nominal, 0, ',', '.')
                . ' diterbitkan. Jatuh tempo ' . $invoice->planned_payment_date->translatedFormat('d M Y') . '.',
        ]);
    }

    private function label(ChangeRequest $cr): string
    {
        return '"' . $cr->judul . '" (' . $cr->kode_cr . ')';
    }

    /** PM pada CR/proyek; bila belum ditetapkan, PM pertama agar pengajuan tidak terlewat. */
    private function projectManagers(ChangeRequest $cr): Collection
    {
        $pms = $cr->assignedPms();

        return $pms->isNotEmpty() ? $pms : User::where('role', 'pm')->orderBy('id')->limit(1)->get();
    }

    /** Pemohon bila ia klien; bila CR dibuat pegawai, semua akun PIC perusahaan. */
    private function clientUsers(ChangeRequest $cr): Collection
    {
        if ($cr->user?->isClient()) {
            return collect([$cr->user]);
        }

        return User::whereIn('id', $cr->client?->pics()->whereNotNull('user_id')->pluck('user_id') ?? [])->get();
    }

    private function sendTo(Collection $users, ChangeRequest $cr, array $payload, ?string $tab = null): void
    {
        // Pelaku perubahan tidak perlu diberi tahu tentang tindakannya sendiri.
        foreach ($users->unique('id')->where('id', '!=', auth()->id()) as $user) {
            $this->create($user->id, null, $cr, $payload, $tab);
        }
    }

    /** Satu notifikasi bersama yang terlihat oleh semua akun dengan peran tersebut. */
    private function sendToRole(string $role, ChangeRequest $cr, array $payload, ?string $tab = null): void
    {
        $userId = User::where('role', $role)->orderBy('id')->value('id') ?? auth()->id();
        if ($userId) {
            $this->create($userId, $role, $cr, $payload, $tab);
        }
    }

    private function create(int $userId, ?string $role, ChangeRequest $cr, array $payload, ?string $tab): void
    {
        Notification::create($payload + [
            'user_id' => $userId,
            'target_role' => $role,
            'change_request_id' => $cr->id,
            'type' => 'info',
            'action_url' => route('change-requests.show', array_filter(['changeRequest' => $cr->id, 'tab' => $tab])),
            'is_read' => false,
        ]);
    }
}
