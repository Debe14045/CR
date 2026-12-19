<?php

namespace Tests\Feature;

use App\Models\ChangeRequest;
use App\Models\Project;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\Concerns\CreatesCrFixtures;
use Tests\TestCase;

class ClientRoleFullTest extends TestCase
{
    use RefreshDatabase, CreatesCrFixtures;

    private User $client;
    private Project $project;

    protected function setUp(): void
    {
        parent::setUp();

        $company = $this->makeClient('PT Klien Utama');
        $this->client = $this->makeClientUser($company, ['name' => 'Klien Utama', 'password' => Hash::make('rahasia123')]);
        $this->project = $this->makeProject($company, $this->makeUser('pm'), ['nama_proyek' => 'Sistem E-Procurement']);
    }

    public function test_client_dashboard_route_resolves(): void
    {
        $this->actingAs($this->client)->get('/dashboard')->assertRedirect(route('client.dashboard'));
        $this->actingAs($this->client)->get(route('client.dashboard'))->assertOk();
    }

    public function test_client_can_view_all_cr_and_filter_tabs(): void
    {
        $this->makeCr(['judul' => 'Integrasi Payment Gateway', 'status' => 'development'], $this->project, $this->client);
        $this->makeCr(['judul' => 'Laporan Keuangan Bulanan', 'status' => 'diajukan'], $this->project, $this->client);

        $this->actingAs($this->client)->get(route('change-requests.index'))->assertOk();
        $this->actingAs($this->client)->get(route('change-requests.index', ['view' => 'total']))
            ->assertOk()
            ->assertSee('Integrasi Payment Gateway')
            ->assertSee('Laporan Keuangan Bulanan');

        $this->actingAs($this->client)->get(route('change-requests.index', ['view' => 'total', 'status' => 'development']))
            ->assertOk()
            ->assertSee('Integrasi Payment Gateway')
            ->assertDontSee('Laporan Keuangan Bulanan');

        $this->actingAs($this->client)->get(route('change-requests.index', ['search' => 'Integrasi']))
            ->assertOk()
            ->assertSee('Integrasi Payment Gateway')
            ->assertDontSee('Laporan Keuangan Bulanan');
    }

    public function test_client_can_view_create_form_and_submit_new_cr(): void
    {
        $this->actingAs($this->client)->get(route('change-requests.create'))
            ->assertOk()
            ->assertSee('Sistem E-Procurement');

        $this->actingAs($this->client)->post(route('change-requests.store'), [
            'project_id' => $this->project->id,
            'judul' => 'CR Dashboard Vendor',
            'prioritas' => 'normal',
            'deskripsi' => 'Penambahan dashboard vendor',
            'cr_owner' => 'Klien Utama',
            'request_date' => now()->addMonth()->toDateString(),
        ])->assertRedirect(route('change-requests.index'));

        $cr = ChangeRequest::where('judul', 'CR Dashboard Vendor')->firstOrFail();
        $this->assertSame('diajukan', $cr->status);
        $this->assertSame($this->client->id, (int) $cr->user_id);
        $this->assertSame('Klien Utama', $cr->cr_owner);
        $this->assertDatabaseHas('notifications', ['change_request_id' => $cr->id, 'category' => 'Pengajuan']);
    }

    public function test_client_can_save_edit_and_submit_draft(): void
    {
        $this->actingAs($this->client)->post(route('change-requests.store'), [
            'project_id' => $this->project->id,
            'judul' => 'Draft Modul Gudang',
            'action' => 'draft',
        ])->assertRedirect(route('change-requests.index', ['view' => 'draft']));

        $draft = ChangeRequest::where('judul', 'Draft Modul Gudang')->firstOrFail();
        $this->assertSame('draft', $draft->status);

        $this->actingAs($this->client)->get(route('change-requests.edit', $draft))->assertOk();

        $this->actingAs($this->client)->put(route('change-requests.update', $draft), [
            'project_id' => $this->project->id,
            'judul' => 'Draft Modul Gudang Revisi',
            'deskripsi' => 'Deskripsi lengkap',
            'cr_owner' => 'Klien Utama',
            'request_date' => now()->addMonth()->toDateString(),
        ])->assertRedirect(route('change-requests.index'));

        $draft->refresh();
        $this->assertSame('Draft Modul Gudang Revisi', $draft->judul);
        $this->assertSame('diajukan', $draft->status);
    }

    public function test_client_can_view_detail_of_own_cr(): void
    {
        $cr = $this->makeCr(['judul' => 'CR Detail Klien', 'status' => 'awaiting_pmh'], $this->project, $this->client);

        $this->actingAs($this->client)->get(route('change-requests.show', $cr))
            ->assertOk()
            ->assertSee('CR Detail Klien')
            ->assertSee('Sistem E-Procurement');
    }

    public function test_client_can_delete_draft(): void
    {
        $draft = $this->makeCr(['status' => 'draft'], $this->project, $this->client);

        $this->actingAs($this->client)->delete(route('change-requests.destroy', $draft))
            ->assertRedirect(route('change-requests.index', ['view' => 'draft']));
        $this->assertDatabaseMissing('change_requests', ['id' => $draft->id]);
    }

    public function test_client_can_view_profile_and_update_password(): void
    {
        $this->actingAs($this->client)->get(route('profile'))
            ->assertOk()
            ->assertSee('PT Klien Utama')
            ->assertSee('action="' . route('profile.password') . '"', false);

        $this->actingAs($this->client)->post(route('profile.password'), [
            'old_password' => 'rahasia123',
            'password' => 'passwordBaru99',
        ])->assertRedirect(route('profile'))
          ->assertSessionHas('success');

        $this->assertTrue(Hash::check('passwordBaru99', $this->client->fresh()->password));

        // Login ulang dengan password baru
        $this->post('/logout');
        $this->post('/login', ['email' => $this->client->email, 'password' => 'passwordBaru99'])
            ->assertRedirect(route('dashboard'));
        $this->assertAuthenticatedAs($this->client->fresh());
    }

    public function test_password_update_rejects_wrong_current_password(): void
    {
        $this->actingAs($this->client)->from(route('profile'))->post(route('profile.password'), [
            'old_password' => 'salah',
            'password' => 'passwordBaru99',
        ])->assertRedirect(route('profile'))
          ->assertSessionHasErrors('old_password');

        $this->assertTrue(Hash::check('rahasia123', $this->client->fresh()->password));
    }

    public function test_password_update_validates_new_password(): void
    {
        $this->actingAs($this->client)->post(route('profile.password'), [
            'old_password' => 'rahasia123',
            'password' => '123',
        ])->assertSessionHasErrors('password');

        $this->actingAs($this->client)->post(route('profile.password'), [
            'old_password' => 'rahasia123',
            'password' => 'rahasia123',
        ])->assertSessionHasErrors('password');

        $this->assertTrue(Hash::check('rahasia123', $this->client->fresh()->password));
    }

    public function test_internal_user_can_also_change_password(): void
    {
        $pm = $this->makeUser('pm', ['password' => Hash::make('lamaLama1')]);

        $this->actingAs($pm)->post(route('profile.password'), [
            'old_password' => 'lamaLama1',
            'password' => 'baruBaru2',
        ])->assertSessionHas('success');

        $this->assertTrue(Hash::check('baruBaru2', $pm->fresh()->password));
    }

    public function test_client_can_logout(): void
    {
        $this->actingAs($this->client)->post(route('logout'))->assertRedirect(route('login'));
        $this->assertGuest();
    }
}
