<?php

namespace Tests\Feature;

use App\Models\ChangeRequest;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\CreatesCrFixtures;
use Tests\TestCase;

/**
 * Alur lengkap CR: Draft → Diajukan → Review PM → Approval PMH → Quotation → Development → SIT → UAT → Go-Live → Pembayaran.
 */
class TenStepWorkflowTest extends TestCase
{
    use RefreshDatabase, CreatesCrFixtures;

    public function test_complete_ten_step_change_request_workflow(): void
    {
        Storage::fake('public');

        $company = $this->makeClient('PT Bank Digital');
        $client = $this->makeClientUser($company, ['name' => 'PIC Bank']);
        $pm = $this->makeUser('pm', ['name' => 'PM Proyek']);
        $pmh = $this->makeUser('pmh', ['name' => 'PM Head']);
        $presales = $this->makeUser('presales', ['name' => 'Presales']);
        $project = $this->makeProject($company, $pm, ['nama_proyek' => 'Core Banking Portal v2']);

        // 1. Klien menyimpan draft
        $this->actingAs($client)->post(route('change-requests.store'), [
            'project_id' => $project->id,
            'judul' => 'CR Integrasi Payment Gateway',
            'cr_owner' => 'PIC Bank',
            'action' => 'draft',
        ])->assertRedirect(route('change-requests.index', ['view' => 'draft']));
        $cr = ChangeRequest::where('judul', 'CR Integrasi Payment Gateway')->firstOrFail();
        $this->assertSame('draft', $cr->status);

        // 2. Klien merevisi draft lalu mengajukan
        $this->actingAs($client)->put(route('change-requests.update', $cr), [
            'project_id' => $project->id,
            'judul' => 'CR Integrasi Payment Gateway Revisi',
            'deskripsi' => 'Integrasi dengan payment gateway nasional',
            'cr_owner' => 'PIC Bank',
            'request_date' => now()->addMonth()->toDateString(),
            'dokumen_cr' => UploadedFile::fake()->create('fsd.pdf', 100, 'application/pdf'),
        ])->assertRedirect(route('change-requests.index'));
        $cr->refresh();
        $this->assertSame('diajukan', $cr->status);
        $this->assertSame('Core Banking Portal v2', $cr->project->nama_proyek);
        $this->assertDatabaseHas('notifications', ['change_request_id' => $cr->id, 'user_id' => $pm->id, 'category' => 'Pengajuan']);

        // Setelah diajukan, klien tidak bisa lagi mengubah CR
        $this->actingAs($client)->get(route('change-requests.edit', $cr))->assertForbidden();

        // 3. PM mereview & mengisi estimasi mandays
        $this->actingAs($pm)->get(route('change-requests.show', $cr))->assertOk()->assertSee('Core Banking Portal v2');
        $this->actingAs($pm)->post(route('change-requests.analysis', $cr), [
            'mindesk_analisis' => 3,
            'mindesk_development' => 10,
            'mindesk_testing' => 4,
            'solution_paper_required' => 1,
            'solution_paper_file' => UploadedFile::fake()->create('sp.pdf', 80, 'application/pdf'),
        ])->assertSessionHas('success');
        $this->assertSame('awaiting_pmh', $cr->fresh()->status);

        // 4. Presales belum boleh membuat quotation sebelum approval PMH
        $this->actingAs($presales)->post(route('change-requests.quotation.save', $cr), ['harga_penawaran' => 1000])
            ->assertSessionHas('error');
        $this->assertSame('awaiting_pmh', $cr->fresh()->status);

        // 5. PM Head menyetujui
        $this->actingAs($pmh)->get(route('pmh.review', $cr))->assertOk();
        $this->actingAs($pmh)->post(route('pmh.decision', $cr), ['action' => 'approve'])
            ->assertRedirect(route('change-requests.show', $cr));
        $this->assertSame('validated', $cr->fresh()->status);

        // 6. Presales menyimpan quotation & termin pembayaran
        $this->actingAs($presales)->get(route('presales.review', $cr))->assertOk();
        $this->actingAs($presales)->post(route('change-requests.quotation.save', $cr), [
            'harga_penawaran' => 25500000,
            'quotation_date' => now()->toDateString(),
            'quotation_valid_until' => now()->addDays(30)->toDateString(),
            'quotation_delivery_method' => 'email',
            'quotation_delivery_target' => 'pic@bankdigital.co.id',
            'termins_json' => json_encode([
                ['badge' => '50%', 'nominal' => 12750000, 'deliverable' => 'DP'],
                ['badge' => '50%', 'nominal' => 12750000, 'deliverable' => 'Go-Live'],
            ]),
        ])->assertSessionHas('success');
        $cr->refresh();
        $this->assertSame('development', $cr->status);
        $this->assertSame('25500000.00', (string) $cr->biaya_pengerjaan);
        $this->assertSame(2, $cr->invoices()->count());

        // 7-9. PM memajukan status teknis: SIT → UAT → Go-Live
        foreach (['sit', 'uat', 'golive'] as $next) {
            $this->actingAs($pm)->post(route('change-requests.sequential-status', $cr), ['status' => $next])
                ->assertSessionHas('success');
            $this->assertSame($next, $cr->fresh()->status);
        }

        // 10. Presales mencatat pembayaran termin; PM Head memantau outstanding payment
        $invoice = $cr->invoices()->orderBy('id')->first();
        $this->actingAs($presales)->post(route('invoices.documents.upload', $invoice), [
            'payment_proof_file' => UploadedFile::fake()->create('bukti.pdf', 40, 'application/pdf'),
            'gr_number' => 'GR-2026-01',
        ])->assertRedirect(route('change-requests.show', ['changeRequest' => $cr->id, 'tab' => 'payment']));
        $invoice->refresh();
        $this->assertSame('paid', $invoice->payment_status);
        $this->assertSame('GR-2026-01', $invoice->gr_number);

        $this->actingAs($client)->get(route('invoices.documents.view', [$invoice, 'payment_proof']))->assertOk();

        $outstanding = $this->actingAs($pmh)->get(route('pmh.outstanding-payment'));
        $outstanding->assertOk()->assertSee('PT Bank Digital');
        $this->assertSame(2, $outstanding->viewData('totalData'));
        $this->assertSame('Rp. 12.750.000', $outstanding->viewData('metrics')['total_tagihan']);

        // Cetak PDF detail CR
        $this->actingAs($client)->get(route('change-requests.export.pdf', ['id' => $cr->id]))
            ->assertOk()
            ->assertHeader('content-type', 'application/pdf');
    }

    public function test_draft_can_be_deleted_and_pmh_rejection_returns_cr(): void
    {
        $company = $this->makeClient();
        $client = $this->makeClientUser($company);
        $pmh = $this->makeUser('pmh');
        $project = $this->makeProject($company, $this->makeUser('pm'));

        $tempDraft = $this->makeCr(['status' => 'draft'], $project, $client);
        $this->actingAs($client)->delete(route('change-requests.destroy', $tempDraft))->assertRedirect();
        $this->assertDatabaseMissing('change_requests', ['id' => $tempDraft->id]);

        $cr = $this->makeCr(['status' => 'awaiting_pmh'], $project, $client);
        $this->actingAs($pmh)->post(route('pmh.decision', $cr), [
            'action' => 'reject',
            'catatan_approval' => 'Estimasi mandays perlu direvisi',
        ])->assertSessionHas('warning');

        $this->assertSame('ditolak', $cr->fresh()->status);
        $this->assertSame('Estimasi mandays perlu direvisi', $cr->fresh()->reject_reason);
    }
}
