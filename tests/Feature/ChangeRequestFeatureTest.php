<?php

namespace Tests\Feature;

use App\Models\ChangeRequest;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\CreatesCrFixtures;
use Tests\TestCase;

class ChangeRequestFeatureTest extends TestCase
{
    use RefreshDatabase, CreatesCrFixtures;

    public function test_guest_is_redirected_to_login(): void
    {
        $this->get('/change-requests')->assertRedirect(route('login'));
    }

    public function test_each_role_logs_in_and_lands_on_its_dashboard(): void
    {
        $expectations = [
            'client' => 'client.dashboard',
            'pm' => 'pm.dashboard',
            'pmh' => 'pmh.dashboard',
            'presales' => 'presales.dashboard',
            'admin' => 'admin.dashboard',
        ];

        foreach ($expectations as $role => $routeName) {
            $user = $role === 'client' ? $this->makeClientUser() : $this->makeUser($role);

            $this->post('/login', ['email' => $user->email, 'password' => 'password'])
                ->assertRedirect(route('dashboard'));
            $this->get(route('dashboard'))->assertRedirect(route($routeName));
            $this->get(route($routeName))->assertOk();

            $this->post('/logout');
            $this->assertGuest();
        }
    }

    public function test_client_can_submit_cr_and_cr_owner_is_persisted(): void
    {
        Storage::fake('public');
        $client = $this->makeClientUser();
        $project = $this->makeProject($client->clientPic->client, $this->makeUser('pm'));

        $this->actingAs($client)->post(route('change-requests.store'), [
            'project_id' => $project->id,
            'cr_name' => 'Integrasi SSO Karyawan',
            'prioritas' => 'Urgent',
            'detail_cr' => '<p>Detail kebutuhan SSO</p>',
            'cr_notes' => 'Catatan tambahan',
            'cr_owner' => 'Andi Pratama',
            'request_date' => now()->addMonth()->toDateString(),
            'dokumen_fsd' => UploadedFile::fake()->create('fsd.pdf', 100, 'application/pdf'),
        ])->assertRedirect(route('change-requests.index'));

        $cr = ChangeRequest::where('judul', 'Integrasi SSO Karyawan')->firstOrFail();
        $this->assertSame('diajukan', $cr->status);
        $this->assertSame('urgent', $cr->prioritas);
        $this->assertSame('Andi Pratama', $cr->cr_owner);
        $this->assertSame('Catatan tambahan', $cr->catatan_pengajuan);
        $this->assertSame($project->client_id, $cr->client_id);
        $this->assertNotNull($cr->dokumen_cr);
        Storage::disk('local')->assertExists($cr->dokumen_cr);
    }

    public function test_cr_owner_is_shown_on_edit_form_and_detail_and_can_be_updated(): void
    {
        $client = $this->makeClientUser();
        $project = $this->makeProject($client->clientPic->client);
        $cr = $this->makeCr(['status' => 'draft', 'cr_owner' => 'Budi Santoso'], $project, $client);

        $this->actingAs($client)->get(route('change-requests.edit', $cr))
            ->assertOk()
            ->assertSee('value="Budi Santoso"', false);

        $this->actingAs($client)->get(route('change-requests.show', $cr))
            ->assertOk()
            ->assertSee('Budi Santoso');

        $this->actingAs($client)->put(route('change-requests.update', $cr), [
            'project_id' => $project->id,
            'judul' => $cr->judul,
            'deskripsi' => 'Deskripsi revisi',
            'cr_owner' => 'Citra Lestari',
            'action' => 'draft',
        ])->assertRedirect(route('change-requests.index', ['view' => 'draft']));

        $this->assertSame('Citra Lestari', $cr->fresh()->cr_owner);
    }

    public function test_cr_owner_longer_than_50_characters_is_rejected(): void
    {
        $client = $this->makeClientUser();
        $project = $this->makeProject($client->clientPic->client);

        $this->actingAs($client)->post(route('change-requests.store'), [
            'project_id' => $project->id,
            'judul' => 'CR Owner Panjang',
            'deskripsi' => 'Deskripsi',
            'cr_owner' => str_repeat('A', 51),
        ])->assertSessionHasErrors('cr_owner');
    }

    public function test_detail_pages_use_project_and_uploaded_documents(): void
    {
        $client = $this->makeClientUser();
        $project = $this->makeProject($client->clientPic->client, null, ['nama_proyek' => 'Portal Core Banking']);
        $cr = $this->makeCr([
            'dokumen_cr' => 'change-requests/dokumen-cr/fsd-abc.pdf',
            'solution_paper_file' => 'change-requests/solution-papers/sp-xyz.pdf',
            'status' => 'validated',
            'pmh_approved_at' => now(),
        ], $project, $client);

        // Detail CR (klien / PM)
        $this->actingAs($client)->get(route('change-requests.show', $cr))
            ->assertOk()
            ->assertSee('Portal Core Banking')
            ->assertSee('fsd-abc.pdf')
            ->assertSee(route('change-requests.file', [$cr, 'dokumen_cr']), false);

        $this->actingAs($this->makeUser('pm'))->get(route('change-requests.show', $cr))
            ->assertOk()
            ->assertSee('sp-xyz.pdf')
            ->assertSee(route('change-requests.file', [$cr, 'solution_paper_file']), false);

        // Review Presales
        $this->actingAs($this->makeUser('presales'))->get(route('presales.review', $cr))
            ->assertOk()
            ->assertSee('Portal Core Banking')
            ->assertSee('fsd-abc.pdf')
            ->assertSee('sp-xyz.pdf');

        // Daftar CR tidak lagi memakai fallback statis 'Authentication'
        $this->actingAs($client)->get(route('change-requests.index', ['view' => 'total']))
            ->assertOk()
            ->assertSee('Portal Core Banking')
            ->assertDontSee('Authentication');
    }

    public function test_client_list_only_shows_own_company_change_requests(): void
    {
        $clientOne = $this->makeClientUser();
        $clientTwo = $this->makeClientUser();
        $this->makeCr(['judul' => 'CR Milik Klien Satu'], $this->makeProject($clientOne->clientPic->client), $clientOne);
        $this->makeCr(['judul' => 'CR Milik Klien Dua'], $this->makeProject($clientTwo->clientPic->client), $clientTwo);

        $this->actingAs($clientOne)->get(route('change-requests.index', ['view' => 'total']))
            ->assertOk()
            ->assertSee('CR Milik Klien Satu')
            ->assertDontSee('CR Milik Klien Dua');
    }

    public function test_draft_can_be_viewed_edited_and_deleted_by_owner(): void
    {
        $client = $this->makeClientUser();
        $draft = $this->makeCr(['judul' => 'Draft Portal Klien', 'status' => 'draft'], $this->makeProject($client->clientPic->client), $client);

        $this->actingAs($client)->get(route('change-requests.index', ['view' => 'draft']))
            ->assertOk()
            ->assertSee('Draft Portal Klien');
        $this->actingAs($client)->get(route('change-requests.show', $draft))->assertOk();
        $this->actingAs($client)->get(route('change-requests.edit', $draft))->assertOk();

        $this->actingAs($client)->delete(route('change-requests.destroy', $draft))
            ->assertRedirect(route('change-requests.index', ['view' => 'draft']));
        $this->assertDatabaseMissing('change_requests', ['id' => $draft->id]);
    }

    public function test_submitted_cr_can_no_longer_be_edited_by_client(): void
    {
        $client = $this->makeClientUser();
        $cr = $this->makeCr(['status' => 'diajukan'], $this->makeProject($client->clientPic->client), $client);

        $this->actingAs($client)->get(route('change-requests.edit', $cr))->assertForbidden();
        $this->actingAs($client)->delete(route('change-requests.destroy', $cr))->assertForbidden();
    }

    public function test_pdf_report_export_for_internal_roles_only(): void
    {
        $this->makeCr(['judul' => 'CR Laporan PDF']);

        foreach (['pm', 'pmh', 'presales', 'admin'] as $role) {
            $res = $this->actingAs($this->makeUser($role))->get(route('change-requests.export.pdf'));
            $res->assertOk();
            $res->assertHeader('content-type', 'application/pdf');
            $this->assertStringStartsWith('%PDF', $res->getContent());
        }

        $this->actingAs($this->makeClientUser())->get(route('change-requests.export.pdf'))->assertForbidden();
    }

    public function test_pdf_detail_export_respects_cr_visibility(): void
    {
        $owner = $this->makeClientUser();
        $stranger = $this->makeClientUser();
        $cr = $this->makeCr(['judul' => 'CR Cetak Detail', 'cr_owner' => 'Dewi'], $this->makeProject($owner->clientPic->client), $owner);

        $res = $this->actingAs($owner)->get(route('change-requests.export.pdf', ['id' => $cr->id]));
        $res->assertOk();
        $res->assertHeader('content-type', 'application/pdf');
        $this->assertStringStartsWith('%PDF', $res->getContent());

        $this->actingAs($stranger)->get(route('change-requests.export.pdf', ['id' => $cr->id]))->assertForbidden();
        $this->actingAs($this->makeUser('pm'))->get(route('change-requests.export.pdf', ['id' => $cr->id]))->assertOk();
    }

    public function test_excel_export_returns_csv(): void
    {
        $this->makeCr(['judul' => 'CR Ekspor Excel']);

        $res = $this->actingAs($this->makeUser('presales'))->get(route('change-requests.export.excel'));
        $res->assertOk();
        $res->assertHeader('Content-Type', 'text/csv; charset=UTF-8');
        $this->assertStringContainsString('CR Ekspor Excel', $res->streamedContent());
    }

    public function test_pm_can_store_analysis_and_cr_moves_to_pmh_approval(): void
    {
        Storage::fake('public');
        $pm = $this->makeUser('pm');
        $pmh = $this->makeUser('pmh');
        $cr = $this->makeCr(['status' => 'diajukan'], $this->makeProject($this->makeClient(), $pm));

        $this->actingAs($pm)->post(route('change-requests.analysis', $cr), [
            'mindesk_analisis' => 2,
            'mindesk_development' => 5,
            'mindesk_testing' => 3,
            'catatan_analisis' => 'Perlu integrasi API',
            'solution_paper_required' => 1,
            'solution_paper_file' => UploadedFile::fake()->create('sp.pdf', 50, 'application/pdf'),
            'status' => 'selesai', // harus diabaikan
        ])->assertRedirect();

        $fresh = $cr->fresh();
        $this->assertSame('awaiting_pmh', $fresh->status);
        $this->assertSame(5, (int) $fresh->mindesk_development);
        $this->assertNotNull($fresh->solution_paper_file);
        $this->assertDatabaseHas('notifications', ['change_request_id' => $cr->id, 'category' => 'Approval PM Head']);
    }

    public function test_update_status_cannot_move_backwards(): void
    {
        $pm = $this->makeUser('pm');
        $cr = $this->makeCr(['status' => 'uat']);

        $this->actingAs($pm)->post(route('change-requests.update-status', $cr), ['status' => 'development'])
            ->assertSessionHas('error');
        $this->assertSame('uat', $cr->fresh()->status);

        $this->actingAs($pm)->post(route('change-requests.sequential-status', $cr), ['status' => 'golive'])
            ->assertSessionHas('success');
        $this->assertSame('golive', $cr->fresh()->status);
    }

    public function test_client_accepts_quotation_only_after_pmh_approval(): void
    {
        $client = $this->makeClientUser();
        $cr = $this->makeCr(['status' => 'awaiting_pmh'], $this->makeProject($client->clientPic->client), $client);

        $this->actingAs($client)->post(route('change-requests.quotation.client', $cr))->assertSessionHas('error');
        $this->assertSame('awaiting_pmh', $cr->fresh()->status);

        $cr->update(['status' => 'quotation', 'pmh_approved_at' => now()]);
        $this->actingAs($client)->post(route('change-requests.quotation.client', $cr))->assertSessionHas('success');
        $this->assertSame('development', $cr->fresh()->status);
    }
}
