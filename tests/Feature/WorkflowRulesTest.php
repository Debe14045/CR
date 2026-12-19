<?php

namespace Tests\Feature;

use App\Models\ChangeRequest;
use App\Models\Notification;
use App\Models\Project;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesCrFixtures;
use Tests\TestCase;

/** Aturan bisnis per peran: pengajuan, urutan status, keputusan PM Head, termin, dan invoice. */
class WorkflowRulesTest extends TestCase
{
    use CreatesCrFixtures;
    use RefreshDatabase;

    // ── Klien ──
    public function test_draft_needs_only_project_and_title_but_submit_needs_every_required_field(): void
    {
        $client = $this->makeClientUser();
        $project = $this->makeProject($client->clientPic->client);
        $base = ['project_id' => $project->id, 'judul' => 'CR Aturan'];

        $this->actingAs($client)->post(route('change-requests.store'), $base + ['action' => 'draft'])->assertSessionHasNoErrors();
        $this->assertSame('draft', ChangeRequest::sole()->status);

        $this->post(route('change-requests.store'), $base + ['action' => 'submit', 'deskripsi' => '<p>&nbsp;<br></p>'])
            ->assertSessionHasErrors(['deskripsi', 'cr_owner', 'request_date']);
        $this->post(route('change-requests.store'), ['action' => 'draft'])->assertSessionHasErrors(['project_id', 'judul']);
        $this->assertSame(1, ChangeRequest::count());
    }

    public function test_request_date_accepts_indonesian_months_and_cannot_precede_submission(): void
    {
        $client = $this->makeClientUser();
        $project = $this->makeProject($client->clientPic->client);
        $post = fn (string $target, string $link = '') => $this->actingAs($client)->post(route('change-requests.store'), [
            'project_id' => $project->id, 'judul' => 'CR Tanggal', 'deskripsi' => 'Isi', 'cr_owner' => 'Rina',
            'date' => '01 Des 2026', 'request_date' => $target, 'dokumen_link' => $link,
        ]);

        $post('30 Nov 2026')->assertSessionHasErrors('request_date');
        $post('10 Mei 2027', 'https://contoh.com/berkas')->assertSessionHasErrors('dokumen_link');
        $post('10 Mei 2027', 'https://drive.google.com/file/d/abc/view')->assertSessionHasNoErrors();

        $cr = ChangeRequest::sole();
        $this->assertSame('2026-12-01', $cr->tanggal_pengajuan->toDateString());
        $this->assertSame('2027-05-10', $cr->target_selesai->toDateString());
        $this->get(route('change-requests.show', $cr))->assertSee('https://drive.google.com/file/d/abc/view');
    }

    public function test_unknown_project_is_rejected_instead_of_created(): void
    {
        $this->makeProject($this->makeClient());

        $this->actingAs($this->makeUser('pm'))->post(route('change-requests.store'), [
            'nama_project' => 'Proyek Tidak Ada', 'judul' => 'CR', 'action' => 'draft',
        ])->assertSessionHasErrors('project_id');

        $this->assertSame(1, Project::count());
        $this->assertSame(0, ChangeRequest::count());
    }

    // ── PM & PM Head ──
    public function test_technical_status_moves_one_step_at_a_time(): void
    {
        $pm = $this->makeUser('pm');
        $cr = $this->makeCr(['status' => 'development', 'pmh_approved_at' => now()]);
        $move = fn (string $status) => $this->actingAs($pm)->post(route('change-requests.update-status', $cr), ['status' => $status]);

        $move('uat')->assertSessionHas('error');
        $move('golive')->assertSessionHas('error');
        $this->assertSame('development', $cr->fresh()->status);

        foreach (['sit', 'uat', 'training', 'golive'] as $status) {
            $move($status)->assertSessionHas('success');
        }
        $move('sit')->assertSessionHas('error');

        $this->assertSame('golive', $cr->fresh()->status);
        $this->assertSame(today()->toDateString(), $cr->fresh()->berita_acara_date->toDateString());
    }

    public function test_decision_must_be_explicit_and_status_rejection_needs_a_reason(): void
    {
        $cr = $this->makeCr(['status' => 'awaiting_pmh']);
        $this->actingAs($this->makeUser('pmh'))->post(route('pmh.decision', $cr), [])->assertSessionHas('error');
        $this->assertSame('awaiting_pmh', $cr->fresh()->status);

        $reviewed = $this->makeCr(['status' => 'analisa']);
        $this->actingAs($this->makeUser('pm'))->post(route('change-requests.update-status', $reviewed), ['status' => 'ditolak'])
            ->assertSessionHasErrors('reject_reason');
        $this->assertSame('analisa', $reviewed->fresh()->status);
    }

    public function test_client_and_presales_are_notified_of_status_changes(): void
    {
        $client = $this->makeClientUser();
        $presales = $this->makeUser('presales');
        $pmh = $this->makeUser('pmh');
        $cr = $this->makeCr(['status' => 'awaiting_pmh'], $this->makeProject($client->clientPic->client), $client);

        $this->actingAs($pmh)->post(route('pmh.decision', $cr), ['action' => 'reject', 'catatan_approval' => 'Lingkup belum jelas']);
        $message = Notification::where('user_id', $client->id)->where('category', 'Status CR')->sole()->message;
        $this->assertStringContainsString('Lingkup belum jelas', $message);

        $cr->refresh()->update(['status' => 'awaiting_pmh']);
        $this->actingAs($pmh)->post(route('pmh.decision', $cr), ['action' => 'approve']);
        $this->assertDatabaseHas('notifications', ['user_id' => $presales->id, 'target_role' => 'presales', 'category' => 'Quotation']);
    }

    // ── Presales ──
    public function test_term_total_must_equal_the_quotation_and_is_recalculated_on_the_server(): void
    {
        $cr = $this->makeCr(['status' => 'validated', 'pmh_approved_at' => now()]);
        $save = fn (array $termins) => $this->actingAs($this->makeUser('presales'))->post(route('change-requests.quotation.save', $cr), [
            'harga_penawaran' => 1000, 'biaya_pengerjaan' => 1, 'termins_json' => json_encode($termins),
        ]);

        $save([])->assertSessionHasErrors('termins_json');
        $save([['nominal' => 400], ['nominal' => 500]])->assertSessionHasErrors('termins_json');
        $save([['nominal' => 600], ['nominal' => 500]])->assertSessionHasErrors('termins_json');
        $this->assertSame('validated', $cr->fresh()->status);
        $this->assertSame(0, $cr->invoices()->count());

        $save([['nominal' => 400, 'badge' => '99%'], ['nominal' => 600]])->assertSessionHas('success');
        $this->assertSame(['40.00', '60.00'], $cr->invoices()->pluck('percentage')->all());
        $this->assertSame('1000.00', $cr->fresh()->biaya_pengerjaan);
        $this->assertSame(2, $cr->invoices()->distinct()->count('invoice_number'));
    }

    public function test_invoice_is_issued_once_after_golive_and_then_protected(): void
    {
        $client = $this->makeClientUser();
        $presales = $this->makeUser('presales');
        $cr = $this->makeCr(['status' => 'uat', 'harga_penawaran' => 1000, 'pmh_approved_at' => now()], $this->makeProject($client->clientPic->client), $client);
        $invoice = $this->makeInvoice($cr, ['nominal' => 1000, 'percentage' => 100]);
        $dates = ['invoice_date' => '2026-12-16', 'planned_payment_date' => '2027-01-15'];
        $issue = fn () => $this->actingAs($presales)->post(route('invoices.issue', $invoice), $dates);

        $issue()->assertSessionHas('error');
        $this->post(route('invoices.documents.upload', $invoice), ['gr_number' => 'GR'])->assertSessionHas('error');

        $cr->update(['status' => 'golive']);
        $this->actingAs($client)->get(route('invoices.pdf', $invoice))->assertNotFound();
        $this->actingAs($client)->post(route('invoices.issue', $invoice), $dates)->assertForbidden();
        $issue()->assertSessionHas('success');
        $issue()->assertSessionHas('error');
        $this->assertDatabaseHas('notifications', ['user_id' => $client->id, 'category' => 'Invoice']);
        $this->actingAs($client)->get(route('invoices.pdf', $invoice))->assertOk()->assertHeader('content-type', 'application/pdf');

        $this->actingAs($presales)->post(route('change-requests.quotation.save', $cr), [
            'harga_penawaran' => 1000, 'termins_json' => json_encode([['nominal' => 1000]]),
        ])->assertSessionHasErrors('termins_json');
        $this->assertSame($invoice->id, $cr->invoices()->sole()->id);
    }

    public function test_only_admin_can_reopen_a_paid_invoice(): void
    {
        $invoice = $this->makeInvoice($this->makeCr(['status' => 'golive']), ['payment_status' => 'paid']);
        $reopen = fn (string $role) => $this->actingAs($this->makeUser($role))
            ->post(route('invoices.documents.upload', $invoice), ['payment_status' => 'pending']);

        $reopen('presales')->assertSessionHas('error');
        $this->assertSame('paid', $invoice->fresh()->payment_status);
        $reopen('admin')->assertSessionHas('success');
        $this->assertSame('pending', $invoice->fresh()->payment_status);
    }

    public function test_role_switch_message_survives_the_dashboard_redirect(): void
    {
        $this->actingAs($this->makeUser('pmh', ['can_act_as_pm' => true]))
            ->followingRedirects()->post(route('switch.role'))
            ->assertOk()->assertSee('Berhasil beralih mode ke: Project Manager (PM)');
    }

    public function test_pmh_dashboard_queue_only_lists_crs_awaiting_decision(): void
    {
        $project = $this->makeProject($this->makeClient(), $this->makeUser('pm', ['name' => 'PM Penanggung Jawab']));
        $this->makeCr(['judul' => 'CR Menunggu Keputusan', 'status' => 'awaiting_pmh'], $project);
        $this->makeCr(['judul' => 'CR Sudah Golive', 'status' => 'golive'], $project);

        $this->actingAs($this->makeUser('pmh'))->get(route('pmh.dashboard'))->assertOk()
            ->assertSee('CR Menunggu Keputusan')->assertSee('PM Penanggung Jawab')->assertDontSee('CR Sudah Golive');
    }
}
