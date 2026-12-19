<?php

namespace Tests\Feature;

use App\Models\ChangeRequest;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesCrFixtures;
use Tests\TestCase;

/**
 * BUG-002 — Otorisasi role & pencegahan IDOR.
 */
class AuthorizationTest extends TestCase
{
    use RefreshDatabase, CreatesCrFixtures;

    private User $clientA;
    private User $clientB;
    private User $pm;
    private User $pmh;
    private User $presales;
    private User $admin;
    private ChangeRequest $crA;
    private ChangeRequest $crB;

    protected function setUp(): void
    {
        parent::setUp();

        $companyA = $this->makeClient('PT Alpha Sejahtera');
        $companyB = $this->makeClient('PT Beta Makmur');

        $this->clientA = $this->makeClientUser($companyA);
        $this->clientB = $this->makeClientUser($companyB);
        $this->pm = $this->makeUser('pm');
        $this->pmh = $this->makeUser('pmh');
        $this->presales = $this->makeUser('presales');
        $this->admin = $this->makeUser('admin');

        $this->crA = $this->makeCr(['judul' => 'CR Rahasia Alpha', 'status' => 'draft'], $this->makeProject($companyA, $this->pm), $this->clientA);
        $this->crB = $this->makeCr(['judul' => 'CR Rahasia Beta', 'status' => 'draft'], $this->makeProject($companyB, $this->pm), $this->clientB);
    }

    public function test_role_route_groups_reject_other_roles(): void
    {
        $this->actingAs($this->clientA)->get(route('admin.dashboard'))->assertForbidden();
        $this->actingAs($this->clientA)->get(route('pmh.persetujuan'))->assertForbidden();
        $this->actingAs($this->clientA)->get(route('presales.dashboard'))->assertForbidden();
        $this->actingAs($this->clientA)->get(route('pm.dashboard'))->assertForbidden();
        $this->actingAs($this->clientA)->get(route('master.clients.index'))->assertForbidden();
        $this->actingAs($this->clientA)->get(route('change-requests.devboard'))->assertForbidden();

        $this->actingAs($this->pm)->get(route('admin.clients.index'))->assertForbidden();
        $this->actingAs($this->pm)->get(route('pmh.outstanding-payment'))->assertForbidden();
        $this->actingAs($this->presales)->get(route('pmh.dashboard'))->assertForbidden();
        $this->actingAs($this->pmh)->get(route('presales.dashboard'))->assertForbidden();
        $this->actingAs($this->presales)->get(route('client.dashboard'))->assertForbidden();

        $this->actingAs($this->admin)->get(route('admin.dashboard'))->assertOk();
        $this->actingAs($this->pmh)->get(route('pmh.persetujuan'))->assertOk();
        $this->actingAs($this->presales)->get(route('presales.dashboard'))->assertOk();
        $this->actingAs($this->pm)->get(route('pm.dashboard'))->assertOk();
    }

    public function test_pmh_that_can_act_as_pm_may_open_pm_area_after_switching(): void
    {
        $dual = $this->makeUser('pmh', ['can_act_as_pm' => true]);
        $this->actingAs($dual)->get(route('pm.dashboard'))->assertForbidden();
        $this->post(route('switch.role'));
        $this->get(route('pm.dashboard'))->assertOk();

        $pmhOnly = $this->makeUser('pmh', ['can_act_as_pm' => false]);
        $this->actingAs($pmhOnly)->get(route('pm.dashboard'))->assertForbidden();
    }

    public function test_client_cannot_view_edit_update_or_delete_other_clients_cr(): void
    {
        $this->actingAs($this->clientA)->get(route('change-requests.show', $this->crB))->assertForbidden();
        $this->actingAs($this->clientA)->get(route('change-requests.edit', $this->crB))->assertForbidden();
        $this->actingAs($this->clientA)->get(route('change-requests.initial-file', $this->crB))->assertForbidden();

        $this->actingAs($this->clientA)->put(route('change-requests.update', $this->crB), [
            'judul' => 'Diretas',
            'action' => 'draft',
        ])->assertForbidden();
        $this->assertSame('CR Rahasia Beta', $this->crB->fresh()->judul);

        $this->actingAs($this->clientA)->delete(route('change-requests.destroy', $this->crB))->assertForbidden();
        $this->assertDatabaseHas('change_requests', ['id' => $this->crB->id]);

        // Akses atas CR milik sendiri tetap diizinkan
        $this->actingAs($this->clientA)->get(route('change-requests.show', $this->crA))->assertOk();
        $this->actingAs($this->clientA)->get(route('change-requests.edit', $this->crA))->assertOk();
    }

    public function test_workflow_mutations_are_limited_to_the_right_role(): void
    {
        $cr = $this->crA;
        $cr->update(['status' => 'awaiting_pmh']);

        // Approval PM Head
        $this->actingAs($this->clientA)->post(route('change-requests.approve-pmh', $cr))->assertForbidden();
        $this->actingAs($this->pm)->post(route('change-requests.approve-pmh', $cr))->assertForbidden();
        $this->actingAs($this->presales)->post(route('pmh.decision', $cr), ['action' => 'approve'])->assertForbidden();
        $this->assertNull($cr->fresh()->pmh_approved_at);

        // Quotation
        $this->actingAs($this->clientA)->post(route('change-requests.quotation', $cr), ['harga_penawaran' => 1])->assertForbidden();
        $this->actingAs($this->pm)->post(route('change-requests.quotation.save', $cr), ['harga_penawaran' => 1])->assertForbidden();

        // Update status teknis
        $this->actingAs($this->clientA)->post(route('change-requests.update-status', $cr), ['status' => 'golive'])->assertForbidden();
        $this->actingAs($this->presales)->post(route('change-requests.update-status', $cr), ['status' => 'golive'])->assertForbidden();
        $this->assertSame('awaiting_pmh', $cr->fresh()->status);

        // Persetujuan quotation oleh klien lain
        $this->actingAs($this->clientB)->post(route('change-requests.quotation.client', $cr))->assertForbidden();

        // Analisa PM
        $this->actingAs($this->presales)->post(route('change-requests.analysis', $cr), [])->assertForbidden();
    }

    public function test_invoice_documents_cannot_be_uploaded_or_viewed_across_tenants(): void
    {
        $this->crB->update(['status' => 'golive']);
        $invoice = $this->makeInvoice($this->crB);

        $this->actingAs($this->clientA)->get(route('invoices.documents.view', [$invoice, 'invoice']))->assertForbidden();
        $this->actingAs($this->clientA)->post(route('invoices.documents.upload', $invoice), ['gr_number' => 'X'])->assertForbidden();
        $this->actingAs($this->pm)->post(route('invoices.documents.upload', $invoice), ['gr_number' => 'X'])->assertForbidden();
        $this->assertNull($invoice->fresh()->gr_number);

        $this->actingAs($this->presales)->post(route('invoices.documents.upload', $invoice), ['gr_number' => 'GR-001'])
            ->assertRedirect();
        $this->assertSame('GR-001', $invoice->fresh()->gr_number);
    }

    public function test_excel_export_is_scoped_to_client_company(): void
    {
        $this->crA->update(['status' => 'diajukan']);
        $this->crB->update(['status' => 'diajukan']);

        $csv = $this->actingAs($this->clientA)->get(route('change-requests.export.excel'));
        $csv->assertOk();
        $content = $csv->streamedContent();
        $this->assertStringContainsString('CR Rahasia Alpha', $content);
        $this->assertStringNotContainsString('CR Rahasia Beta', $content);

        $internal = $this->actingAs($this->pm)->get(route('change-requests.export.excel'))->streamedContent();
        $this->assertStringContainsString('CR Rahasia Alpha', $internal);
        $this->assertStringContainsString('CR Rahasia Beta', $internal);
    }

    public function test_client_cannot_escalate_status_via_mass_assignment(): void
    {
        $this->actingAs($this->clientA)->put(route('change-requests.update', $this->crA), [
            'project_id' => $this->crA->project_id,
            'judul' => 'CR Rahasia Alpha',
            'deskripsi' => 'Deskripsi',
            'action' => 'draft',
            'status' => 'validated',
            'harga_penawaran' => 999,
            'pmh_approved_at' => now()->toDateTimeString(),
        ])->assertRedirect();

        $fresh = $this->crA->fresh();
        $this->assertSame('draft', $fresh->status);
        $this->assertNull($fresh->pmh_approved_at);
        $this->assertSame('0.00', (string) $fresh->harga_penawaran);
    }

    public function test_client_cannot_submit_cr_for_another_companys_project(): void
    {
        $this->actingAs($this->clientA)->post(route('change-requests.store'), [
            'project_id' => $this->crB->project_id,
            'judul' => 'CR Salah Proyek',
            'prioritas' => 'normal',
            'deskripsi' => 'Mencoba memakai proyek klien lain',
        ])->assertSessionHasErrors('project_id');

        $this->assertDatabaseMissing('change_requests', ['judul' => 'CR Salah Proyek']);
    }

    public function test_internal_drafts_are_only_listed_for_their_author(): void
    {
        $otherPm = $this->makeUser('pm');
        $this->makeCr(['judul' => 'Draft Milik PM Lain', 'status' => 'draft'], null, $otherPm);
        $this->makeCr(['judul' => 'Draft Milik Saya', 'status' => 'draft'], null, $this->pm);

        $res = $this->actingAs($this->pm)->get(route('change-requests.index', ['view' => 'draft']));
        $res->assertOk();
        $res->assertSee('Draft Milik Saya');
        $res->assertDontSee('Draft Milik PM Lain');
        $res->assertDontSee('CR Rahasia Alpha');
    }
}
