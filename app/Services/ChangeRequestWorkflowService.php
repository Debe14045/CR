<?php

namespace App\Services;

use App\Exceptions\WorkflowException;
use App\Models\ChangeRequest;
use App\Models\ChangeRequestStatusHistory;
use App\Models\User;
use App\Support\Attachments;
use Illuminate\Http\UploadedFile;

/**
 * Perpindahan status CR setelah diajukan: verifikasi PM, keputusan PM Head,
 * pengerjaan teknis, sampai go-live. Setiap langkah mengunci baris CR lebih dulu.
 */
class ChangeRequestWorkflowService
{
    public function __construct(private ChangeRequestNotifier $notifier)
    {
    }

    public function ensureAnalyzable(ChangeRequest $cr): void
    {
        if (!$cr->canBeAnalyzed()) {
            throw new WorkflowException('Verifikasi tidak dapat diubah karena Change Request sudah melewati tahap ini.');
        }
    }

    /** PM menyimpan estimasi mandays lalu meneruskan CR ke PM Head. */
    public function submitAnalysis(ChangeRequest $cr, array $analysis, ?UploadedFile $solutionPaper): void
    {
        $cr->lockedTransaction(function (ChangeRequest $cr) use ($analysis, $solutionPaper) {
            $this->ensureAnalyzable($cr);

            if ($solutionPaper) {
                $analysis['solution_paper_file'] = Attachments::store($solutionPaper, 'change-requests/solution-papers');
            }

            $this->transition($cr, $analysis + [
                'status' => 'awaiting_pmh',
                'pmh_approved_at' => null,
                'pmh_approved_by' => null,
                'catatan_approval' => null,
            ]);
            $this->notifier->analysisReady($cr);
        });
    }

    public function approve(ChangeRequest $cr, User $pmHead, ?string $note): void
    {
        $cr->lockedTransaction(function (ChangeRequest $cr) use ($pmHead, $note) {
            $this->ensureAwaitingDecision($cr);
            $this->transition($cr, [
                'status' => 'validated',
                'catatan_approval' => $note ?: 'Disetujui oleh PM Head',
                'pmh_approved_by' => $pmHead->id,
                'pmh_approved_at' => now(),
                'reject_reason' => null,
            ]);
            $this->notifier->approved($cr);
        });
    }

    public function reject(ChangeRequest $cr, string $reason): void
    {
        $cr->lockedTransaction(function (ChangeRequest $cr) use ($reason) {
            $this->ensureAwaitingDecision($cr);
            $this->transition($cr, [
                'status' => 'ditolak',
                'reject_reason' => $reason,
                'catatan_revisi' => $reason,
                'catatan_approval' => null,
                'pmh_approved_at' => null,
                'pmh_approved_by' => null,
            ]);
            $this->notifier->rejected($cr);
        });
    }

    /** Klien menyetujui penawaran harga. */
    public function acceptQuotation(ChangeRequest $cr): void
    {
        $cr->lockedTransaction(function (ChangeRequest $cr) {
            if (!$cr->isPmhApproved()) {
                throw new WorkflowException('Penawaran harga belum dapat disetujui karena Change Request belum disetujui oleh PM Head.');
            }
            if (!$cr->canAcceptQuotation()) {
                throw new WorkflowException('Tidak ada penawaran harga yang menunggu persetujuan pada Change Request ini.');
            }
            $this->transition($cr, ['status' => 'development']);
        });
    }

    /** Pembaruan status dari form Status CR dan DevBoard. */
    public function updateStatus(ChangeRequest $cr, string $status, array $details, ?string $note, ?UploadedFile $beritaAcara): void
    {
        $cr->lockedTransaction(function (ChangeRequest $cr) use ($status, $details, $note, $beritaAcara) {
            if (!$cr->canMoveTo($status)) {
                throw new WorkflowException($cr->isBackwardMove($status)
                    ? 'Status Change Request tidak dapat dimundurkan ke tahap sebelumnya.'
                    : 'Perubahan status dari "' . $cr->statusLabel() . '" ke tahap tersebut tidak diizinkan. Status harus maju satu tahap sesuai urutan.');
            }

            if ($beritaAcara) {
                $details['berita_acara_file'] = Attachments::store($beritaAcara, 'change-requests/berita-acara');
            }

            // Tanggal berita acara dipakai sebagai tanggal Go-Live di outstanding payment dan dashboard.
            if ($status === 'golive' && empty($details['berita_acara_date']) && !$cr->berita_acara_date) {
                $details['berita_acara_date'] = today();
            }

            $this->transition($cr, ['status' => $status] + $details, $note);
        });
    }

    private function ensureAwaitingDecision(ChangeRequest $cr): void
    {
        if (!$cr->isAwaitingPmhDecision()) {
            throw new WorkflowException('Change Request ini tidak sedang menunggu keputusan PM Head.');
        }
    }

    /** Simpan perubahan, catat riwayatnya, dan beri tahu klien. Dipanggil di dalam lockedTransaction. */
    public function transition(ChangeRequest $cr, array $attributes, ?string $note = null): void
    {
        $cr->statusNote = $note;
        $cr->update($attributes);

        if (!$cr->wasChanged('status')) {
            // Catatan progres tanpa perpindahan tahap tetap diarsipkan.
            if ($note) {
                ChangeRequestStatusHistory::record($cr, $cr->status, $cr->status, $note);
            }

            return;
        }

        $this->notifier->statusChanged($cr);
        if ($cr->status === 'golive') {
            $this->notifier->wentLive($cr);
        }
    }
}
