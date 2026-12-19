<?php

namespace App\Policies;

use App\Models\ChangeRequest;
use App\Models\User;

/**
 * Otorisasi aksi pada Change Request (mencegah IDOR antar-klien & antar-role).
 */
class ChangeRequestPolicy
{
    private const INTERNAL_ROLES = [User::ROLE_ADMIN, User::ROLE_PM, User::ROLE_PMH, User::ROLE_PRESALES];

    public function view(User $user, ChangeRequest $changeRequest): bool
    {
        if ($user->isClient()) {
            return $user->ownsChangeRequest($changeRequest);
        }

        // Draft belum diajukan: di sisi internal hanya pembuatnya dan admin yang boleh melihat.
        if (strtolower((string) $changeRequest->status) === 'draft' && !$user->isAdmin()) {
            return $this->isInternal($user) && (int) $changeRequest->user_id === (int) $user->id;
        }

        return $this->isInternal($user);
    }

    private function isInternal(User $user): bool
    {
        return in_array($user->activeRole(), self::INTERNAL_ROLES, true);
    }

    public function create(User $user): bool
    {
        return $user->isClient() || $user->isRole('pm') || $user->isAdmin();
    }

    /**
     * Edit/update data pengajuan: admin, atau pembuat/klien pemilik selama CR masih draft.
     */
    public function update(User $user, ChangeRequest $changeRequest): bool
    {
        if ($user->isAdmin()) {
            return true;
        }

        if (strtolower((string) $changeRequest->status) !== 'draft') {
            return false;
        }

        if ($user->isClient()) {
            return $user->ownsChangeRequest($changeRequest);
        }

        return $user->isRole('pm') && (int) $changeRequest->user_id === (int) $user->id;
    }

    public function delete(User $user, ChangeRequest $changeRequest): bool
    {
        return $this->update($user, $changeRequest);
    }

    /** PM penanggung jawab mengisi verifikasi, mandays & solution paper. */
    public function analyze(User $user, ChangeRequest $changeRequest): bool
    {
        return $user->isAdmin() || $this->isResponsiblePm($user, $changeRequest);
    }

    /** PM yang ditugaskan di CR/proyek. Bila belum ada PM yang ditugaskan, semua PM boleh menangani. */
    private function isResponsiblePm(User $user, ChangeRequest $changeRequest): bool
    {
        if (!$user->isRole('pm')) {
            return false;
        }

        $assigned = $changeRequest->assignedPms();

        return $assigned->isEmpty() || $assigned->contains('id', $user->id);
    }

    /** Approval / penolakan oleh PM Head. */
    public function approve(User $user, ChangeRequest $changeRequest): bool
    {
        return $user->isRole('pmh');
    }

    /** Presales mengisi quotation. */
    public function quote(User $user, ChangeRequest $changeRequest): bool
    {
        return $user->isAdmin() || $user->isRole('presales');
    }

    /** Klien menyetujui quotation. */
    public function acceptQuotation(User $user, ChangeRequest $changeRequest): bool
    {
        return $user->isAdmin() || $user->ownsChangeRequest($changeRequest);
    }

    /** Pembaruan status teknis (development, SIT, UAT, Go-Live, dst). */
    public function updateStatus(User $user, ChangeRequest $changeRequest): bool
    {
        return $user->isAdmin() || $user->isRole('pmh') || $this->isResponsiblePm($user, $changeRequest);
    }

    /** Unggah dokumen pembayaran / invoice / GR. */
    public function manageInvoices(User $user, ChangeRequest $changeRequest): bool
    {
        return $user->isAdmin() || $user->isRole('presales');
    }

    /** Ekspor laporan daftar CR (PDF). */
    public function exportReport(User $user): bool
    {
        return $this->isInternal($user);
    }
}
