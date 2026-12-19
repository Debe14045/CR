<?php

namespace Tests\Feature;

use App\Models\ChangeRequest;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesCrFixtures;
use Tests\TestCase;

/**
 * Audit seluruh halaman per role: tidak boleh ada HTTP 500 / SQL error.
 */
class AllPagesAuditTest extends TestCase
{
    use RefreshDatabase, CreatesCrFixtures;

    private User $client;
    private User $pm;
    private User $pmh;
    private User $presales;
    private User $admin;
    private ChangeRequest $cr;

    protected function setUp(): void
    {
        parent::setUp();

        $company = $this->makeClient('PT Demo Mitra');
        $this->client = $this->makeClientUser($company, ['name' => 'Klien Demo']);
        $this->pm = $this->makeUser('pm', ['name' => 'PM Demo']);
        $this->pmh = $this->makeUser('pmh', ['name' => 'PM Head Demo']);
        $this->presales = $this->makeUser('presales', ['name' => 'Presales Demo']);
        $this->admin = $this->makeUser('admin', ['name' => 'Admin Demo']);

        $project = $this->makeProject($company, $this->pm, ['nama_proyek' => 'Core Portal']);

        // Satu CR untuk setiap tahap utama alur kerja
        foreach (['draft', 'diajukan', 'awaiting_pmh', 'validated', 'development', 'uat', 'golive'] as $status) {
            $cr = $this->makeCr([
                'judul' => 'CR Audit ' . $status,
                'status' => $status,
                'pmh_approved_at' => in_array($status, ['validated', 'development', 'uat', 'golive']) ? now() : null,
                'harga_penawaran' => 25000000,
                'biaya_pengerjaan' => 25000000,
            ], $project, $this->client);
            if ($status === 'golive') {
                $this->makeInvoice($cr);
            }
        }

        $this->cr = ChangeRequest::where('status', 'development')->firstOrFail();
    }

    public function test_guest_can_access_public_pages(): void
    {
        $this->get('/')->assertOk();
        $this->get('/login')->assertOk();
    }

    public function test_client_pages_load_without_errors(): void
    {
        foreach (['/change-requests', '/change-requests?view=total', '/change-requests?view=draft', '/change-requests/create', '/profile', '/notifications', '/client/dashboard'] as $url) {
            $this->actingAs($this->client)->get($url)->assertOk();
        }
        $this->actingAs($this->client)->get(route('change-requests.show', $this->cr))->assertOk();
    }

    public function test_pm_pages_load_without_errors(): void
    {
        foreach (['/pm/dashboard', '/change-requests', '/change-requests?view=dashboard', '/change-requests?view=total', '/change-requests?view=draft', '/change-requests/create', '/dev-board', '/profile', '/notifications'] as $url) {
            $this->actingAs($this->pm)->get($url)->assertOk();
        }
        // Draft milik orang lain memang tidak bisa dibuka PM.
        foreach (ChangeRequest::where('status', '!=', 'draft')->get() as $cr) {
            $this->actingAs($this->pm)->get(route('change-requests.show', $cr))->assertOk();
        }
    }

    public function test_pmh_pages_load_without_errors(): void
    {
        foreach (['/pmh/dashboard', '/pmh/change-requests', '/pmh/persetujuan', '/pmh/development', '/pmh/golive', '/pmh/outstanding-payment', '/profile', '/notifications', '/dev-board'] as $url) {
            $this->actingAs($this->pmh)->get($url)->assertOk();
        }
        $this->actingAs($this->pmh)->get('/pmh/notifications')->assertRedirect(route('notifications.index'));
        $this->actingAs($this->pmh)->get('/pmh/outstanding-payment/export')->assertOk();
        foreach (ChangeRequest::where('status', '!=', 'draft')->get() as $cr) {
            $this->actingAs($this->pmh)->get(route('pmh.review', $cr))->assertOk();
        }
    }

    public function test_presales_pages_load_without_errors(): void
    {
        foreach (['/presales/dashboard', '/presales/change-requests', '/presales/persetujuan', '/presales/development', '/presales/golive', '/profile', '/notifications'] as $url) {
            $this->actingAs($this->presales)->get($url)->assertOk();
        }
        $this->actingAs($this->presales)->get('/presales/notifications')->assertRedirect(route('notifications.index'));
        foreach (ChangeRequest::where('status', '!=', 'draft')->get() as $cr) {
            $this->actingAs($this->presales)->get(route('presales.review', $cr))->assertOk();
        }
    }

    public function test_admin_pages_load_without_errors(): void
    {
        foreach (['/admin/dashboard', '/admin/clients', '/admin/pegawai', '/admin/projects', '/master/clients', '/master/pegawai', '/master/projects', '/dev-board', '/change-requests', '/profile'] as $url) {
            $this->actingAs($this->admin)->get($url)->assertOk();
        }
        $this->actingAs($this->admin)->get(route('change-requests.export.excel'))->assertOk();
        $this->actingAs($this->admin)->get(route('change-requests.export.pdf'))->assertOk();
    }
}
