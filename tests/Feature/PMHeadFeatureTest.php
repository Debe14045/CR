<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesCrFixtures;
use Tests\TestCase;

class PMHeadFeatureTest extends TestCase
{
    use RefreshDatabase, CreatesCrFixtures;

    private User $pmh;

    protected function setUp(): void
    {
        parent::setUp();
        $this->pmh = $this->makeUser('pmh', ['name' => 'Kepala PM']);
    }

    public function test_pmh_pages_load(): void
    {
        $this->makeCr(['judul' => 'CR Menunggu PMH', 'status' => 'awaiting_pmh']);
        $this->makeCr(['judul' => 'CR Development PMH', 'status' => 'development']);

        $this->actingAs($this->pmh)->get(route('pmh.dashboard'))->assertOk();
        $this->actingAs($this->pmh)->get(route('pmh.change-requests'))->assertOk()->assertSee('CR Menunggu PMH');
        $this->actingAs($this->pmh)->get(route('pmh.persetujuan'))->assertOk();
        $this->actingAs($this->pmh)->get(route('pmh.development', ['view' => 'development']))->assertOk()->assertSee('CR Development PMH');
        $this->actingAs($this->pmh)->get(route('pmh.golive'))->assertOk();
        $this->actingAs($this->pmh)->get(route('pmh.notifications'))->assertRedirect(route('notifications.index'));
        $this->actingAs($this->pmh)->get(route('profile'))->assertOk();
    }

    public function test_outstanding_payment_uses_real_invoice_data(): void
    {
        $client = $this->makeClient('PT Nusantara Digital');
        $project = $this->makeProject($client, null, ['nama_proyek' => 'Portal HRIS']);
        $cr = $this->makeCr(['judul' => 'Modul Absensi Mobile', 'status' => 'golive'], $project);

        $this->makeInvoice($cr, [
            'term_name' => 'Termin 1',
            'nominal' => 30000000,
            'payment_status' => 'pending',
            'planned_payment_date' => now()->subDays(3)->toDateString(),
        ]);
        $this->makeInvoice($cr, [
            'term_name' => 'Termin 2',
            'nominal' => 20000000,
            'payment_status' => 'paid',
            'actual_payment_date' => now()->toDateString(),
        ]);
        $this->makeInvoice($cr, [
            'term_name' => 'Termin Batal',
            'nominal' => 5000000,
            'payment_status' => 'cancelled',
        ]);

        $res = $this->actingAs($this->pmh)->get(route('pmh.outstanding-payment'));
        $res->assertOk();
        $res->assertSee('PT Nusantara Digital');
        $res->assertSee('Modul Absensi Mobile');
        $res->assertSee('Portal HRIS');
        $res->assertDontSee('PT Delta Solusi'); // data mock lama
        $res->assertDontSee('Termin Batal');

        $metrics = $res->viewData('metrics');
        $this->assertSame('Rp. 30.000.000', $metrics['total_tagihan']);
        $this->assertSame(1, $metrics['lewat_jatuh_tempo']);
        $this->assertSame(1, $metrics['terbayar_bulan_ini']);
        $this->assertSame(2, $res->viewData('totalData'));

        // Filter status & pencarian
        $unpaid = $this->actingAs($this->pmh)->get(route('pmh.outstanding-payment', ['status' => 'belum bayar']));
        $this->assertSame(1, $unpaid->viewData('totalData'));
        $this->assertSame('BELUM BAYAR', $unpaid->viewData('payments')[0]['status']);

        $paid = $this->actingAs($this->pmh)->get(route('pmh.outstanding-payment', ['status' => 'lunas']));
        $this->assertSame(1, $paid->viewData('totalData'));

        $search = $this->actingAs($this->pmh)->get(route('pmh.outstanding-payment', ['search' => 'nusantara']));
        $this->assertSame(2, $search->viewData('totalData'));
        $none = $this->actingAs($this->pmh)->get(route('pmh.outstanding-payment', ['search' => 'tidak-ada']));
        $this->assertSame(0, $none->viewData('totalData'));
    }

    public function test_outstanding_payment_export_contains_database_rows(): void
    {
        $cr = $this->makeCr(['judul' => 'Integrasi Payment Gateway'], $this->makeProject($this->makeClient('PT Teknologi Andal')));
        $this->makeInvoice($cr, ['nominal' => 12500000]);

        $res = $this->actingAs($this->pmh)->get(route('pmh.outstanding-payment.export'));
        $res->assertOk();
        $res->assertHeader('Content-Type', 'text/csv; charset=UTF-8');

        $csv = $res->streamedContent();
        $this->assertStringContainsString('PT Teknologi Andal', $csv);
        $this->assertStringContainsString('Integrasi Payment Gateway', $csv);
        $this->assertStringContainsString('12.500.000', $csv);
        $this->assertStringNotContainsString('PT Delta Solusi', $csv);
    }

    public function test_pmh_can_view_review_sheet(): void
    {
        $cr = $this->makeCr(['judul' => 'CR Review Sheet', 'status' => 'awaiting_pmh', 'cr_owner' => 'Rina Owner']);

        $this->actingAs($this->pmh)->get(route('pmh.review', $cr))
            ->assertOk()
            ->assertSee('CR Review Sheet')
            ->assertSee('Rina Owner');

        $this->actingAs($this->pmh)->get(route('change-requests.show', $cr))->assertOk()->assertSee('CR Review Sheet');
    }

    public function test_pmh_can_approve_change_request(): void
    {
        $pm = $this->makeUser('pm');
        $cr = $this->makeCr(['status' => 'awaiting_pmh'], $this->makeProject($this->makeClient(), $pm));

        $this->actingAs($this->pmh)->post(route('pmh.decision', $cr), [
            'action' => 'approve',
            'catatan_approval' => 'Lanjutkan',
        ])->assertRedirect(route('change-requests.show', $cr));

        $fresh = $cr->fresh();
        $this->assertSame('validated', $fresh->status);
        $this->assertSame($this->pmh->id, (int) $fresh->pmh_approved_by);
        $this->assertNotNull($fresh->pmh_approved_at);
        $this->assertTrue($fresh->isPmhApproved());
        $this->assertDatabaseHas('notifications', ['change_request_id' => $cr->id, 'user_id' => $pm->id, 'category' => 'Approval PM Head']);
    }

    public function test_pmh_reject_requires_reason(): void
    {
        $cr = $this->makeCr(['status' => 'awaiting_pmh']);

        $this->actingAs($this->pmh)->post(route('pmh.decision', $cr), ['action' => 'reject', 'catatan_approval' => '   '])
            ->assertSessionHas('error');
        $this->assertSame('awaiting_pmh', $cr->fresh()->status);

        $this->actingAs($this->pmh)->post(route('pmh.decision', $cr), ['action' => 'reject', 'catatan_approval' => 'Scope belum jelas'])
            ->assertSessionHas('warning');
        $fresh = $cr->fresh();
        $this->assertSame('ditolak', $fresh->status);
        $this->assertSame('Scope belum jelas', $fresh->reject_reason);
    }

    public function test_approve_pmh_endpoint(): void
    {
        $cr = $this->makeCr(['status' => 'awaiting_pmh']);

        $this->actingAs($this->pmh)->post(route('change-requests.approve-pmh', $cr), ['catatan_approval' => 'OK'])
            ->assertSessionHas('success');
        $this->assertSame('validated', $cr->fresh()->status);
    }

    public function test_non_pmh_cannot_access_pmh_area(): void
    {
        $this->actingAs($this->makeClientUser())->get(route('pmh.persetujuan'))->assertForbidden();
        $this->actingAs($this->makeUser('presales'))->get(route('pmh.outstanding-payment'))->assertForbidden();
        $this->actingAs($this->makeUser('pm'))->get(route('pmh.outstanding-payment.export'))->assertForbidden();
    }
}
