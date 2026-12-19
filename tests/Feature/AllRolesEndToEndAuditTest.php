<?php

namespace Tests\Feature;

use App\Models\ChangeRequest;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesCrFixtures;
use Tests\TestCase;

/**
 * Audit end-to-end per role (login → halaman utama → aksi khas role) memakai rute terbaru.
 */
class AllRolesEndToEndAuditTest extends TestCase
{
    use RefreshDatabase, CreatesCrFixtures;

    private User $clientUser;
    private User $pmUser;
    private User $pmhUser;
    private User $presalesUser;
    private User $adminUser;
    private ChangeRequest $cr;

    protected function setUp(): void
    {
        parent::setUp();

        $company = $this->makeClient('PT Audit Sejahtera');
        $this->clientUser = $this->makeClientUser($company, ['name' => 'Klien Audit']);
        $this->pmUser = $this->makeUser('pm', ['name' => 'PM Audit']);
        $this->pmhUser = $this->makeUser('pmh', ['name' => 'PMH Audit']);
        $this->presalesUser = $this->makeUser('presales', ['name' => 'Presales Audit']);
        $this->adminUser = $this->makeUser('admin', ['name' => 'Admin Audit']);

        $project = $this->makeProject($company, $this->pmUser, ['nama_proyek' => 'Sistem Audit']);
        $this->cr = $this->makeCr(['judul' => 'CR Audit End To End', 'status' => 'diajukan'], $project, $this->clientUser);
    }

    private function login(User $user): void
    {
        $this->post('/login', ['email' => $user->email, 'password' => 'password'])
            ->assertRedirect(route('dashboard'));
    }

    public function test_client_complete_flow(): void
    {
        $this->login($this->clientUser);
        $this->get(route('dashboard'))->assertRedirect(route('client.dashboard'));
        $this->get(route('change-requests.index', ['view' => 'total']))->assertOk()->assertSee('CR Audit End To End');
        $this->get(route('change-requests.show', $this->cr))->assertOk();
        $this->get(route('change-requests.create'))->assertOk();
        $this->get(route('notifications.index'))->assertOk();
        $this->get(route('profile'))->assertOk();
    }

    public function test_pm_complete_flow(): void
    {
        $this->login($this->pmUser);
        $this->get(route('dashboard'))->assertRedirect(route('pm.dashboard'));
        $this->get(route('change-requests.index'))->assertOk();
        $this->get(route('change-requests.devboard'))->assertOk();
        $this->get(route('change-requests.show', $this->cr))->assertOk()->assertSee('CR Audit End To End');

        $this->post(route('change-requests.analysis', $this->cr), [
            'mindesk_analisis' => 1,
            'mindesk_development' => 2,
            'mindesk_testing' => 1,
            'solution_paper_required' => 0,
        ])->assertSessionHas('success');
        $this->assertSame('awaiting_pmh', $this->cr->fresh()->status);
    }

    public function test_pmh_complete_flow(): void
    {
        $this->cr->update(['status' => 'awaiting_pmh']);

        $this->login($this->pmhUser);
        $this->get(route('dashboard'))->assertRedirect(route('pmh.dashboard'));
        $this->get(route('pmh.change-requests'))->assertOk();
        $this->get(route('pmh.persetujuan'))->assertOk();
        $this->get(route('pmh.outstanding-payment'))->assertOk();
        $this->get(route('pmh.outstanding-payment.export'))->assertOk();
        $this->get(route('pmh.review', $this->cr))->assertOk();

        $this->post(route('pmh.decision', $this->cr), ['action' => 'approve'])->assertRedirect();
        $this->assertSame('validated', $this->cr->fresh()->status);
    }

    public function test_presales_complete_flow(): void
    {
        $this->cr->update(['status' => 'validated', 'pmh_approved_at' => now()]);

        $this->login($this->presalesUser);
        $this->get(route('dashboard'))->assertRedirect(route('presales.dashboard'));
        $this->get(route('presales.change-requests'))->assertOk();
        $this->get(route('presales.review', $this->cr))->assertOk();

        $this->post(route('change-requests.quotation.save', $this->cr), [
            'harga_penawaran' => 10000000,
            'termins_json' => json_encode([['nominal' => 10000000]]),
        ])->assertSessionHas('success');
        $this->assertSame('development', $this->cr->fresh()->status);
        $this->get(route('change-requests.export.excel'))->assertOk();
    }

    public function test_admin_complete_flow(): void
    {
        $this->login($this->adminUser);
        $this->get(route('dashboard'))->assertRedirect(route('admin.dashboard'));
        $this->get(route('admin.clients.index'))->assertOk();
        $this->get(route('admin.pegawai.index'))->assertOk();
        $this->get(route('admin.projects.index'))->assertOk();
        $this->get(route('master.clients.index'))->assertOk();
        $this->get(route('change-requests.devboard'))->assertOk();
        $this->get(route('change-requests.export.excel'))->assertOk();
        $this->get(route('change-requests.export.pdf'))->assertOk();
    }

    public function test_access_restrictions(): void
    {
        $this->actingAs($this->clientUser)->get(route('master.clients.index'))->assertForbidden();
        $this->actingAs($this->clientUser)->get(route('change-requests.devboard'))->assertForbidden();
        $this->actingAs($this->clientUser)->get(route('presales.dashboard'))->assertForbidden();
        $this->actingAs($this->clientUser)->get(route('pmh.persetujuan'))->assertForbidden();
        $this->actingAs($this->clientUser)->get(route('admin.dashboard'))->assertForbidden();
        $this->actingAs($this->presalesUser)->get(route('change-requests.create'))->assertForbidden();
        $this->actingAs($this->pmhUser)->post(route('change-requests.store'), [])->assertForbidden();
        $this->actingAs($this->pmUser)->get(route('master.pegawai.index'))->assertForbidden();
    }
}
