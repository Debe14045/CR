<?php

namespace Tests\Feature;

use App\Models\ChangeRequest;
use App\Models\Notification;
use App\Models\Pegawai;
use App\Services\DashboardMetricsService;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\Concerns\CreatesCrFixtures;
use Tests\TestCase;

/** Constraint, transaksi, dan kueri daftar pada PostgreSQL. */
class DatabaseIntegrityTest extends TestCase
{
    use RefreshDatabase, CreatesCrFixtures;

    private function assertRejected(string $constraint, callable $callback): void
    {
        try {
            DB::transaction($callback);
        } catch (QueryException $e) {
            $this->assertStringContainsString($constraint, $e->getMessage());

            return;
        }

        $this->fail("Seharusnya ditolak oleh {$constraint}.");
    }

    #[DataProvider('negativeValues')]
    public function test_check_constraints_reject_invalid_amounts(string $table, string $column, string $constraint, int $value = -1): void
    {
        $this->makeInvoice($this->makeCr());

        $this->assertRejected($constraint, fn () => DB::table($table)->update([$column => $value]));
    }

    public static function negativeValues(): array
    {
        return [
            ['change_requests', 'mindesk_analisis', 'change_requests_mandays_check'],
            ['change_requests', 'mindesk_development', 'change_requests_mandays_check'],
            ['change_requests', 'mindesk_testing', 'change_requests_mandays_check'],
            ['change_requests', 'harga_penawaran', 'change_requests_harga_check'],
            ['change_requests', 'biaya_pengerjaan', 'change_requests_harga_check'],
            ['invoices', 'nominal', 'invoices_nominal_check'],
            ['invoices', 'percentage', 'invoices_percentage_check'],
            ['invoices', 'percentage', 'invoices_percentage_check', 101],
        ];
    }

    public function test_migration_reports_existing_invalid_data(): void
    {
        $cr = $this->makeCr();
        DB::statement('ALTER TABLE change_requests DROP CONSTRAINT change_requests_harga_check');
        DB::table('change_requests')->update(['harga_penawaran' => -5]);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage("change_requests id {$cr->id}");
        (require database_path('migrations/0001_01_01_000016_protect_transactions_and_add_check_constraints.php'))->up();
    }

    public function test_unique_constraints_and_history_index_exist(): void
    {
        $this->assertTrue(Schema::hasIndex('change_requests', ['kode_cr'], 'unique'));
        $this->assertTrue(Schema::hasIndex('projects', ['kode_proyek'], 'unique'));
        $this->assertTrue(Schema::hasIndex('invoices', ['invoice_number'], 'unique'));
        $this->assertTrue(Schema::hasIndex('project_pm', ['project_id', 'pm_id'], 'unique'));
        $this->assertTrue(Schema::hasIndex('change_request_pm', ['change_request_id', 'pm_id'], 'unique'));
        $this->assertTrue(Schema::hasIndex('change_request_status_histories', ['kode_cr']));
    }

    public function test_database_refuses_to_cascade_into_transactions(): void
    {
        $cr = $this->makeCr();
        $this->makeInvoice($cr);

        $this->assertRejected('invoices_change_request_id_foreign', fn () => DB::table('change_requests')->delete());
        $this->assertRejected('change_requests_project_id_foreign', fn () => DB::table('projects')->delete());
        $this->assertRejected('change_requests_user_id_foreign', fn () => DB::table('users')->where('id', $cr->user_id)->delete());
        $this->assertRejected('_client_id_foreign', fn () => DB::table('clients')->delete());
        $this->assertDatabaseCount('invoices', 1);
    }

    public function test_deleting_records_with_invoices_is_refused_with_message(): void
    {
        $admin = $this->makeUser('admin');
        $cr = $this->makeCr();
        $this->makeInvoice($cr);

        $this->actingAs($admin)->delete(route('change-requests.destroy', $cr))->assertSessionHas('error');
        $this->actingAs($admin)->delete(route('admin.clients.destroy', $cr->client_id))->assertSessionHas('error');
        $this->assertModelExists($cr);
        $this->assertDatabaseCount('invoices', 1);
    }

    public function test_employee_who_created_cr_cannot_be_deleted(): void
    {
        $pm = $this->makeUser('pm');
        $pegawai = Pegawai::create(['user_id' => $pm->id, 'nip' => 'P-1', 'name' => $pm->name, 'role' => 'pm']);
        $cr = $this->makeCr([], null, $pm);

        $this->actingAs($this->makeUser('admin'))->delete(route('admin.pegawai.destroy', $pegawai))->assertSessionHas('error');
        $this->assertModelExists($cr);
        $this->assertModelExists($pm);
    }

    public function test_project_client_cannot_change_once_it_has_change_requests(): void
    {
        $pm = $this->makeUser('pm');
        $admin = $this->makeUser('admin');
        $project = $this->makeProject($this->makeClient(), $pm);
        $second = $this->makeClient();
        $third = $this->makeClient();
        $save = fn (int $clientId) => $this->actingAs($admin)->put(route('admin.projects.update', $project), [
            'client_id' => $clientId, 'pm_id' => $pm->id, 'kode_proyek' => $project->kode_proyek, 'nama_proyek' => 'Nama Baru',
        ]);

        $save($second->id)->assertSessionHasNoErrors();
        $cr = $this->makeCr([], $project->fresh());

        $save($third->id)->assertSessionHasErrors('client_id');
        $save($second->id)->assertSessionHasNoErrors();
        $this->assertSame($second->id, $project->fresh()->client_id);
        $this->assertSame($second->id, $cr->fresh()->client_id);
    }

    public function test_failed_notification_rolls_back_whole_decision(): void
    {
        $cr = $this->makeCr(['status' => 'awaiting_pmh'], $this->makeProject($this->makeClient(), $this->makeUser('pm')));
        Notification::creating(fn () => throw new RuntimeException('gagal'));

        $this->actingAs($this->makeUser('pmh'))->post(route('pmh.decision', $cr), ['action' => 'approve'])->assertStatus(500);

        $this->assertSame('awaiting_pmh', $cr->fresh()->status);
        $this->assertSame(1, $cr->statusHistories()->count());
    }

    public function test_deleted_cr_code_is_never_reused(): void
    {
        $client = $this->makeClientUser();
        $project = $this->makeProject($client->clientPic->client);
        $payload = ['project_id' => $project->id, 'judul' => 'Uji kode', 'deskripsi' => 'isi', 'action' => 'draft'];

        $this->actingAs($client)->post(route('change-requests.store'), $payload);
        $first = ChangeRequest::firstOrFail();
        $first->delete();
        $this->actingAs($client)->post(route('change-requests.store'), $payload);

        $this->assertNotSame($first->kode_cr, ChangeRequest::firstOrFail()->kode_cr);
    }

    public function test_resaving_quotation_keeps_paid_terms(): void
    {
        $cr = $this->makeCr(['status' => 'development', 'harga_penawaran' => 1000]);
        $paid = $this->makeInvoice($cr, ['nominal' => 400, 'percentage' => 40, 'payment_status' => 'paid']);
        $pending = $this->makeInvoice($cr, ['nominal' => 600, 'percentage' => 60]);
        $save = fn (array $termins) => $this->actingAs($this->makeUser('presales'))
            ->post(route('change-requests.quotation', $cr), ['harga_penawaran' => 1000, 'termins_json' => json_encode($termins)]);

        $save([
            ['id' => $paid->id, 'badge' => '40%', 'nominal' => 1],
            ['id' => $pending->id, 'badge' => '50%', 'nominal' => 500, 'deliverable' => 'UAT'],
            ['badge' => '10%', 'nominal' => 100, 'deliverable' => 'Go-Live'],
        ])->assertSessionHas('success');

        $this->assertSame(3, $cr->invoices()->count());
        $this->assertSame('400.00', $paid->fresh()->nominal);
        $this->assertSame('500.00', $pending->fresh()->nominal);
        $this->assertSame($pending->invoice_number, $pending->fresh()->invoice_number);

        $save([['badge' => '10%', 'nominal' => 100]])->assertSessionHasErrors('termins_json');
        $save([['id' => $paid->id, 'nominal' => 400], ['badge' => '90%', 'nominal' => 900]])->assertSessionHasErrors('termins_json');
        $save([['id' => $paid->id, 'nominal' => 400], ['nominal' => -1]])->assertSessionHasErrors('termins_json');
        $this->assertSame(3, $cr->invoices()->count());
    }

    public function test_search_ignores_case_and_treats_wildcards_as_text(): void
    {
        $client = $this->makeClient('PT Nusantara');
        $project = $this->makeProject($client, null, ['nama_proyek' => 'Portal HRIS']);
        $this->makeCr(['judul' => 'Diskon 50% Member'], $project);
        $this->makeCr(['judul' => 'Laporan Bulanan'], $project);
        $admin = $this->makeUser('admin');

        $total = fn (string $search) => $this->actingAs($admin)
            ->get(route('change-requests.index', ['search' => $search]))->assertOk()->viewData('changeRequests')->total();

        $this->assertSame(1, $total('DISKON'));
        $this->assertSame(1, $total('laporan bulanan'));
        $this->assertSame(2, $total('portal hris'));
        $this->assertSame(1, $total('50%'));
        $this->assertSame(1, $total('%'));

        foreach (['admin.clients.index' => ['clients', 'NUSANTARA'], 'admin.projects.index' => ['projects', 'portal hris']] as $route => [$key, $term]) {
            $this->assertSame(1, $this->get(route($route, ['search' => $term]))->assertOk()->viewData($key)->total());
        }
    }

    public function test_cr_list_is_sorted_and_paginated_by_database(): void
    {
        $project = $this->makeProject($this->makeClient());
        foreach (['Beta', 'Alfa', 'Cakra'] as $judul) {
            $this->makeCr(['judul' => $judul], $project);
        }
        $admin = $this->makeUser('admin');
        $titles = fn (array $query) => $this->actingAs($admin)
            ->get(route('change-requests.index', $query))->assertOk()->viewData('changeRequests')->pluck('judul')->all();

        $this->assertSame(['Alfa', 'Beta', 'Cakra'], $titles(['sort' => 'judul']));
        $this->assertSame(['Cakra', 'Beta', 'Alfa'], $titles(['sort' => 'judul', 'dir' => 'desc']));
        $this->assertSame(['Beta'], $titles(['sort' => 'judul', 'per_page' => 1, 'page' => 2]));
        $this->assertSame(['Cakra', 'Alfa', 'Beta'], $titles(['sort' => 'password; drop table users', 'per_page' => -5]));
        foreach (['klien', 'kode_cr', 'status', 'prioritas', 'tanggal_pengajuan'] as $sort) {
            $this->assertCount(3, $titles(['sort' => $sort]));
        }
    }

    public function test_outstanding_payment_is_sorted_and_paginated_by_database(): void
    {
        $cr = $this->makeCr();
        foreach ([300, 100, 200] as $nominal) {
            $this->makeInvoice($cr, ['nominal' => $nominal]);
        }
        $pmh = $this->makeUser('pmh');
        $page = fn (array $query) => $this->actingAs($pmh)->get(route('pmh.outstanding-payment', $query))->assertOk();
        $amounts = fn (array $query) => array_column($page($query)->viewData('payments'), 'nilai');

        $this->assertSame([100.0, 200.0, 300.0], $amounts(['sort' => 'nilai']));
        $this->assertSame([300.0, 200.0], $amounts(['sort' => 'nilai', 'dir' => 'desc', 'per_page' => 2]));

        $second = $page(['sort' => 'nilai', 'per_page' => 2, 'page' => 2]);
        $this->assertSame(3, $second->viewData('payments')[0]['no']);
        $this->assertSame(3, $second->viewData('totalData'));
        $second->assertSee('PAGE 2 OF 2');
        foreach (['pemohon', 'judul', 'golive', 'target', 'invoice', 'status'] as $sort) {
            $this->assertCount(3, $amounts(['sort' => $sort]));
        }
    }

    public function test_dashboard_counts_are_grouped_by_database(): void
    {
        $project = $this->makeProject($this->makeClient());
        $this->makeCr(['status' => 'draft'], $project);
        $this->makeCr(['status' => 'uat', 'tanggal_pengajuan' => now()->subDay()], $project);
        $this->makeCr(['status' => 'golive', 'tanggal_pengajuan' => now()->subYear(), 'berita_acara_date' => now()], $project);
        $this->makeCr(['status' => 'ditolak'], $project);

        $metrics = app(DashboardMetricsService::class)->getMetrics($this->makeUser('pmh'), 'pmh');
        $month = end($metrics['pmMonthlyTrend']);

        $this->assertSame(3, $metrics['figmaTotalCr']);
        $this->assertSame(1, $metrics['figmaUatCr']);
        $this->assertSame(1, $metrics['roleMetrics']['rejected']);
        $this->assertSame([1, 1], [$month['keluar'], $month['batal']]);
        $this->assertSame([1, 1], [$metrics['pmRequestsToday'], $metrics['pmRequestsYesterday']]);
    }

    public function test_status_update_saves_golive_date(): void
    {
        $cr = $this->makeCr(['status' => 'training']);

        $this->actingAs($this->makeUser('admin'))->post(route('change-requests.update-status', $cr), [
            'status' => 'golive', 'berita_acara_no' => 'BA/1', 'berita_acara_date' => '2026-12-01',
        ])->assertSessionHas('success');

        $this->assertSame('2026-12-01', $cr->fresh()->berita_acara_date->toDateString());
    }

    public function test_non_numeric_ids_return_not_found_instead_of_database_error(): void
    {
        $admin = $this->makeUser('admin');

        $this->actingAs($admin)->get('/change-requests/abc')->assertNotFound();
        $this->get('/admin/projects?client_id=abc&pm_id=x')->assertOk();
    }
}
