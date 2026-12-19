<?php

namespace Tests\Feature;

use App\Models\ChangeRequest;
use App\Models\Project;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesCrFixtures;
use Tests\TestCase;

/** Status proyek (TC-CR-04) dan bantuan penagihan PM Head (TC-COL-01). */
class ProjectStatusAndCollectionTest extends TestCase
{
    use CreatesCrFixtures;
    use RefreshDatabase;

    private User $client;
    private User $pm;
    private User $pmh;
    private User $admin;
    private Project $project;

    protected function setUp(): void
    {
        parent::setUp();
        $company = $this->makeClient('PT Alfa');
        $this->client = $this->makeClientUser($company);
        $this->pm = $this->makeUser('pm');
        $this->pmh = $this->makeUser('pmh');
        $this->admin = $this->makeUser('admin');
        $this->project = $this->makeProject($company, $this->pm, ['nama_proyek' => 'Sistem Gudang Lama']);
    }

    private function payload(array $changes = []): array
    {
        return $changes + [
            'project_id' => $this->project->id, 'judul' => 'CR Uji', 'deskripsi' => '<p>Isi</p>', 'cr_owner' => 'Rina',
            'date' => '2026-12-16', 'request_date' => '2027-01-16', 'action' => 'submit',
        ];
    }

    private function finishProject(): void
    {
        $this->project->update(['status' => Project::STATUS_DONE]);
    }

    public function test_new_project_is_active_and_accepts_requests(): void
    {
        $this->assertTrue($this->project->isActive());
        $this->actingAs($this->client)->post('/change-requests', $this->payload())->assertSessionHasNoErrors();
        $this->assertSame(1, ChangeRequest::count());
    }

    public function test_finished_project_rejects_new_requests_and_drafts(): void
    {
        $this->finishProject();
        foreach ([$this->client, $this->pm] as $user) {
            foreach (['submit', 'draft'] as $action) {
                $this->actingAs($user)->post('/change-requests', $this->payload(['action' => $action]))->assertSessionHasErrors('project_id');
            }
            $this->get('/change-requests/create')->assertOk()->assertDontSee('Sistem Gudang Lama');
        }
        $this->assertSame(0, ChangeRequest::count());
    }

    public function test_draft_cannot_be_submitted_after_project_finished_but_running_cr_can_be_corrected(): void
    {
        $draft = $this->makeCr(['status' => 'draft'], $this->project, $this->client);
        $running = $this->makeCr(['status' => 'development'], $this->project, $this->client);
        $this->finishProject();

        $this->actingAs($this->client)->put("/change-requests/{$draft->id}", $this->payload())->assertSessionHasErrors('project_id');
        $this->assertSame('draft', $draft->fresh()->status);

        $this->actingAs($this->admin)->put("/change-requests/{$running->id}", $this->payload(['judul' => 'Judul Baru']))->assertSessionHasNoErrors();
        $this->assertSame(['Judul Baru', 'development'], [$running->fresh()->judul, $running->fresh()->status]);
    }

    public function test_admin_changes_project_status(): void
    {
        $data = ['client_id' => $this->project->client_id, 'pm_id' => $this->pm->id, 'kode_proyek' => $this->project->kode_proyek, 'nama_proyek' => 'Sistem Gudang Lama'];
        $this->actingAs($this->admin)->put("/admin/projects/{$this->project->id}", $data + ['status' => 'ditunda'])->assertSessionHasErrors('status');
        $this->put("/admin/projects/{$this->project->id}", $data + ['status' => 'selesai'])->assertSessionHasNoErrors();
        $this->assertFalse($this->project->fresh()->isActive());
        $this->get("/admin/projects/{$this->project->id}/edit")->assertOk()->assertSee('Status Proyek');
        $this->get('/admin/projects')->assertOk()->assertSee('Selesai');
    }

    public function test_pm_head_records_collection_assistance(): void
    {
        $invoice = $this->makeInvoice($this->makeCr(['status' => 'golive'], $this->project), ['invoice_date' => today()]);
        $this->actingAs($this->pmh)->post("/pmh/outstanding-payment/{$invoice->id}/assist", ['catatan_penagihan' => 'Klien berjanji membayar Jumat.'])
            ->assertSessionHas('success');

        $invoice->refresh();
        $this->assertSame($this->pmh->id, (int) $invoice->assisted_by);
        $this->assertNotNull($invoice->assisted_at);
        $this->assertSame('pending', $invoice->payment_status);
        $this->get('/pmh/outstanding-payment')->assertOk()->assertSee('Klien berjanji membayar Jumat.');
        $this->assertStringContainsString('Klien berjanji membayar Jumat.', $this->get('/pmh/outstanding-payment/export')->streamedContent());
    }

    public function test_collection_assistance_is_refused_for_invalid_cases(): void
    {
        $cr = $this->makeCr(['status' => 'golive'], $this->project);
        $issued = $this->makeInvoice($cr, ['invoice_date' => today()]);
        $unissued = $this->makeInvoice($cr, ['term_name' => 'Termin 2']);
        $paid = $this->makeInvoice($cr, ['term_name' => 'Termin 3', 'invoice_date' => today(), 'payment_status' => 'paid']);
        $note = ['catatan_penagihan' => 'Catatan'];

        $this->actingAs($this->pmh)->post("/pmh/outstanding-payment/{$issued->id}/assist", ['catatan_penagihan' => ' '])->assertSessionHasErrors('catatan_penagihan');
        foreach ([$unissued, $paid] as $invoice) {
            $this->post("/pmh/outstanding-payment/{$invoice->id}/assist", $note)->assertSessionHas('error');
        }
        foreach ([$this->client, $this->pm, $this->admin, $this->makeUser('presales')] as $user) {
            $this->actingAs($user)->post("/pmh/outstanding-payment/{$issued->id}/assist", $note)->assertForbidden();
        }
        foreach ([$issued, $unissued, $paid] as $invoice) {
            $this->assertNull($invoice->fresh()->catatan_penagihan);
        }
    }
}
