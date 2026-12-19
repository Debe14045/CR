<?php

namespace Tests\Concerns;

use App\Models\ChangeRequest;
use App\Models\Client;
use App\Models\ClientPic;
use App\Models\Invoice;
use App\Models\Project;
use App\Models\User;
use Illuminate\Support\Str;

/**
 * Helper pembuat data uji yang selaras dengan skema terbaru
 * (client_id, project_id & user_id wajib pada change_requests).
 */
trait CreatesCrFixtures
{
    protected function makeUser(string $role, array $attributes = []): User
    {
        return User::factory()->create(array_merge(['role' => $role], $attributes));
    }

    protected function makeClient(string $company = null): Client
    {
        $company ??= 'PT ' . Str::title(fake()->unique()->words(2, true));

        return Client::create([
            'company' => $company,
            'nickname' => strtoupper(substr(preg_replace('/[^A-Za-z]/', '', str_replace('PT ', '', $company)), 0, 2)),
        ]);
    }

    /**
     * User klien yang terhubung ke perusahaan lewat tabel client_pics.
     */
    protected function makeClientUser(?Client $client = null, array $attributes = []): User
    {
        $client ??= $this->makeClient();
        $user = $this->makeUser('client', $attributes);

        ClientPic::create([
            'client_id' => $client->id,
            'user_id' => $user->id,
            'role_type' => 'it',
            'name' => $user->name,
            'email' => $user->email,
        ]);

        return $user->fresh();
    }

    protected function makeProject(Client $client, ?User $pm = null, array $attributes = []): Project
    {
        $project = Project::create(array_merge([
            'client_id' => $client->id,
            'pm_id' => $pm?->id,
            'kode_proyek' => 'PRJ-' . strtoupper(Str::random(6)),
            'nama_proyek' => 'Proyek ' . Str::title(fake()->unique()->word()),
        ], $attributes));

        if ($pm) {
            $project->pms()->sync([$pm->id]);
        }

        return $project->fresh();
    }

    /**
     * Change Request valid: otomatis membuat klien/proyek/pemohon bila tidak diberikan.
     */
    protected function makeCr(array $attributes = [], ?Project $project = null, ?User $requester = null): ChangeRequest
    {
        if (!$project) {
            $client = isset($attributes['client_id']) ? Client::findOrFail($attributes['client_id']) : $this->makeClient();
            $project = $this->makeProject($client);
        }

        $requester ??= User::where('role', 'client')->first() ?? $this->makeUser('client');

        return ChangeRequest::create(array_merge([
            'kode_cr' => 'CR-T-' . strtoupper(Str::random(6)),
            'user_id' => $requester->id,
            'client_id' => $project->client_id,
            'project_id' => $project->id,
            'judul' => 'CR Uji ' . Str::title(fake()->words(2, true)),
            'prioritas' => 'normal',
            'deskripsi' => 'Deskripsi pengujian change request.',
            'tanggal_pengajuan' => now(),
            'status' => 'diajukan',
        ], $attributes, ['project_id' => $project->id, 'client_id' => $project->client_id]))->fresh();
    }

    protected function makeInvoice(ChangeRequest $cr, array $attributes = []): Invoice
    {
        return Invoice::create(array_merge([
            'change_request_id' => $cr->id,
            'invoice_number' => 'INV-T-' . strtoupper(Str::random(8)),
            'term_name' => 'Termin 1',
            'percentage' => 50,
            'nominal' => 10000000,
            'payment_status' => 'pending',
        ], $attributes));
    }
}
