<?php

namespace App\Services;

use App\Http\Requests\SaveChangeRequestRequest;
use App\Models\ChangeRequest;
use App\Models\Project;
use App\Support\Attachments;
use Illuminate\Support\Facades\DB;

/** Menyimpan draft dan pengajuan CR. */
class SubmissionService
{
    public function __construct(private ChangeRequestNotifier $notifier)
    {
    }

    /** CR, riwayat status, PM, dan notifikasi disimpan bersama atau batal bersama. */
    public function save(SaveChangeRequestRequest $request): ChangeRequest
    {
        return DB::transaction(function () use ($request) {
            $cr = $request->changeRequest();
            $data = $request->attributesToSave();
            $data['client_id'] = Project::whereKey($data['project_id'])->value('client_id');

            foreach ($request->attachments() as $column => $file) {
                $data[$column] = Attachments::store($file, 'change-requests/' . str_replace('_', '-', $column));
            }

            $isSubmission = !$request->isDraft() && in_array($cr?->status, [null, 'draft'], true);
            if ($isSubmission) {
                $data['status'] = 'diajukan';
            }

            if ($cr) {
                $cr->update($data);
            } else {
                $cr = ChangeRequest::createWithKode($data + ['status' => 'draft', 'user_id' => $request->user()->id]);
            }

            if ($isSubmission) {
                $this->notifier->submitted($cr);
                $this->notifier->statusChanged($cr);
            }

            return $cr;
        });
    }
}
