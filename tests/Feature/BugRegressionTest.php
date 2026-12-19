<?php

namespace Tests\Feature;

use App\Models\ChangeRequest;
use App\Models\Pegawai;
use App\Models\Project;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\View;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\CreatesCrFixtures;
use Tests\TestCase;

/** Satu test untuk setiap bug di docs/testing/BUG_LOG.md. Nama test memuat nomor bug-nya. */
class BugRegressionTest extends TestCase
{
    use CreatesCrFixtures;
    use RefreshDatabase;

    private function makePegawai(User $user, string $nip, array $attributes = []): Pegawai
    {
        return Pegawai::create($attributes + [
            'user_id' => $user->id, 'nip' => $nip, 'name' => $user->name, 'email' => $user->email,
            'phone' => '081', 'position' => 'Staf', 'role' => $user->role, 'is_active' => true,
        ]);
    }

    /** @return array<string, array{string, string, string}> */
    public static function listPages(): array
    {
        return [
            'daftar CR' => ['pm', '/change-requests', 'status,view,search,per_page'],
            'ekspor PDF' => ['pm', '/change-requests/export/pdf', 'status'],
            'dev board' => ['pm', '/dev-board', 'status'],
            'outstanding payment' => ['pmh', '/pmh/outstanding-payment', 'search'],
            'klien' => ['admin', '/admin/clients', 'search,per_page'],
            'pegawai' => ['admin', '/admin/pegawai', 'search,per_page,role'],
            'proyek' => ['admin', '/admin/projects', 'search,per_page,client_id'],
            'notifikasi' => ['pm', '/notifications', 'search,tab'],
        ];
    }

    #[DataProvider('listPages')]
    public function test_bug_t01_array_in_url_filter_is_ignored(string $role, string $url, string $parameters): void
    {
        $this->actingAs($this->makeUser($role));

        foreach (explode(',', $parameters) as $parameter) {
            $this->assertSame(200, $this->get("{$url}?{$parameter}[]=x")->getStatusCode(), "{$url}?{$parameter}[]=x");
        }
    }

    public function test_bug_t02_invalid_utf8_is_a_bad_request(): void
    {
        $client = $this->makeClientUser();
        $project = $this->makeProject($client->clientPic->client);

        $this->actingAs($client)->get('/change-requests?search=%FF%FE')->assertStatus(400);
        $this->post('/change-requests', ['project_id' => $project->id, 'judul' => "\xff\xfe", 'action' => 'draft'])->assertStatus(400);
        $this->get('/change-requests?search=' . rawurlencode('Pengiriman é 漢字'))->assertOk();
    }

    public function test_bug_t03_project_code_is_unique_regardless_of_case(): void
    {
        $pm = $this->makeUser('pm');
        $client = $this->makeClient();
        $this->makeProject($client, $pm, ['kode_proyek' => 'PRJ-AAA']);
        $other = $this->makeProject($client, $pm, ['kode_proyek' => 'PRJ-BBB']);
        $data = ['client_id' => $client->id, 'pm_id' => $pm->id, 'nama_proyek' => 'Portal', 'kode_proyek' => ' prj-aaa '];

        $this->actingAs($this->makeUser('admin'));
        $this->put(route('admin.projects.update', $other), $data)->assertSessionHasErrors('kode_proyek');
        $this->post(route('admin.projects.store'), $data)->assertSessionHasErrors('kode_proyek');
        $this->assertSame(2, Project::count());
    }

    public function test_bug_t04_nip_is_unique_regardless_of_case(): void
    {
        $this->makePegawai($this->makeUser('pm'), 'ITPI-01');

        $this->actingAs($this->makeUser('admin'))->post(route('admin.pegawai.store'), [
            'nip' => ' itpi-01 ', 'name' => 'Budi', 'position' => 'Staf', 'phone' => '081', 'email' => 'budi@itpi.test',
        ])->assertSessionHasErrors('nip');
    }

    public function test_bug_t05_admin_cannot_lock_themselves_out(): void
    {
        $admin = $this->makeUser('admin');
        $pegawai = $this->makePegawai($admin, 'ADM-01');
        $data = ['nip' => 'ADM-01', 'name' => 'Admin', 'position' => 'Staf', 'phone' => '081', 'email' => $admin->email];
        $this->actingAs($admin);

        $this->post(route('admin.pegawai.toggle-status', $pegawai))->assertSessionHas('error');
        $this->put(route('admin.pegawai.update', $pegawai), $data + ['role' => 'pm'])->assertSessionHas('error');
        $this->delete(route('admin.pegawai.destroy', $pegawai))->assertSessionHas('error');

        $this->assertTrue($pegawai->fresh()->is_active);
        $this->assertSame('admin', $admin->fresh()->role);

        $this->put(route('admin.pegawai.update', $pegawai), $data + ['role' => 'admin'])->assertSessionHas('success');
    }

    public function test_bug_t06_employee_assigned_as_pm_cannot_be_deleted(): void
    {
        $pm = $this->makeUser('pm');
        $second = $this->makeUser('pm');
        $project = $this->makeProject($this->makeClient(), $pm);
        $project->pms()->attach($second->id);

        $this->actingAs($this->makeUser('admin'));
        foreach ([$pm, $second] as $index => $user) {
            $this->delete(route('admin.pegawai.destroy', $this->makePegawai($user, "PM-{$index}")))->assertSessionHas('error');
        }

        $this->assertSame($pm->id, $project->fresh()->pm_id);
        $this->assertSame(2, $project->pms()->count());

        $free = $this->makePegawai($this->makeUser('pm'), 'PM-9');
        $this->delete(route('admin.pegawai.destroy', $free))->assertSessionHas('success');
    }

    public function test_bug_t07_term_below_one_cent_is_rejected(): void
    {
        $cr = $this->makeCr(['status' => 'validated', 'pmh_approved_at' => now()]);
        $save = fn (string $price, array $terms) => $this->actingAs($this->makeUser('presales'))
            ->post(route('change-requests.quotation.save', $cr), [
                'harga_penawaran' => $price,
                'termins_json' => json_encode(array_map(fn ($nominal) => ['nominal' => $nominal], $terms)),
            ]);

        $save('1000', [0.001, 999.999])->assertSessionHasErrors('termins_json');
        $save('1000.005', [1000.005])->assertSessionHasErrors('harga_penawaran');
        $this->assertSame(0, $cr->invoices()->count());

        $save('100', [33.33, 33.33, 33.34])->assertSessionHasNoErrors();
        $this->assertSame(3, $cr->invoices()->count());
    }

    public function test_bug_t08_wrong_input_types_are_validation_errors(): void
    {
        $client = $this->makeClientUser();
        $project = $this->makeProject($client->clientPic->client);
        $submission = ['project_id' => $project->id, 'judul' => 'CR', 'deskripsi' => 'Isi', 'cr_owner' => 'Rina', 'request_date' => '2027-01-01'];
        $this->actingAs($client)->post(route('change-requests.store'), $submission + ['date' => ['x']])->assertSessionHasErrors('date');

        $golive = $this->makeCr(['status' => 'golive', 'pmh_approved_at' => now()], $project, $client);
        $invoice = $this->makeInvoice($golive);
        $this->actingAs($this->makeUser('presales'));
        $this->post(route('invoices.issue', $invoice), ['invoice_date' => ['x'], 'planned_payment_date' => '2027-01-01'])
            ->assertSessionHasErrors('invoice_date');
        $this->post(route('change-requests.quotation.save', $golive), ['harga_penawaran' => 1, 'termins_json' => ['x']])
            ->assertSessionHasErrors('termins');
        $this->post(route('change-requests.quotation.save', $golive), [
            'harga_penawaran' => 1, 'quotation_date' => ['x'], 'quotation_valid_until' => '2027-01-01',
        ])->assertSessionHasErrors('quotation_date');

        $this->actingAs($this->makeUser('admin'));
        $pm = $this->makeUser('pm');
        foreach (['abc', '99999999999999999999', [1]] as $clientId) {
            $this->post(route('admin.projects.store'), ['client_id' => $clientId, 'pm_id' => $pm->id, 'nama_proyek' => 'X'])
                ->assertSessionHasErrors('client_id');
        }
        $this->post(route('admin.pegawai.store'), [
            'nip' => 'N1', 'name' => 'A', 'position' => 'S', 'phone' => '1', 'role' => 'pm', 'email' => ['x'],
        ])->assertSessionHasErrors('email');
        $this->post(route('admin.clients.store'), [
            'company' => 'PT X', 'pics' => [['name' => 'A', 'email' => ['x'], 'role_type' => 'it', 'phone' => '1']],
        ])->assertSessionHasErrors('pics.0.email');
        $this->assertSame(1, ChangeRequest::count());
    }

    public function test_bug_t09_pdf_report_is_limited_so_memory_does_not_run_out(): void
    {
        $cr = $this->makeCr(['status' => 'uat']);
        $row = collect($cr->getAttributes())->except('id')->all();
        ChangeRequest::insert(array_map(fn ($i) => ['kode_cr' => "CR-X-{$i}"] + $row, range(1, 259)));
        $data = null;
        View::composer('exports.change-requests-pdf', function ($view) use (&$data) {
            $data = $view->getData();
        });

        $this->actingAs($this->makeUser('pm'))->get('/change-requests/export/pdf?status=uat')->assertOk();

        $this->assertCount(250, $data['changeRequests']);
        $this->assertSame(260, $data['total']);
        $this->assertStringContainsString('250 CR terbaru dari 260', view('exports.change-requests-pdf', $data)->render());
    }

    public function test_bug_t10_dates_follow_indonesian_time_just_after_midnight(): void
    {
        $this->travelTo(Carbon::parse('2026-12-17 00:30', 'Asia/Jakarta'));
        $client = $this->makeClientUser();
        $project = $this->makeProject($client->clientPic->client);

        $this->actingAs($client)->post(route('change-requests.store'), ['project_id' => $project->id, 'judul' => 'CR Malam', 'action' => 'draft']);
        $cr = ChangeRequest::sole();
        $this->assertSame('2026-12-17', $cr->tanggal_pengajuan->toDateString());

        $cr->update(['status' => 'uat', 'pmh_approved_at' => now()]);
        $this->actingAs($this->makeUser('pm'))->post(route('change-requests.update-status', $cr), ['status' => 'golive']);
        $this->assertSame('2026-12-17', $cr->fresh()->berita_acara_date->toDateString());
        $this->assertStringContainsString('17 Dec 2026 00:30', view('exports.change-requests-pdf', ['changeRequests' => collect(), 'total' => 0])->render());
    }

    public function test_bug_t11_sidebar_highlights_the_list_not_the_dashboard(): void
    {
        foreach (['client', 'pm', 'pmh', 'presales'] as $role) {
            $user = $role === 'client' ? $this->makeClientUser() : $this->makeUser($role);
            $html = $this->actingAs($user)->get('/change-requests')->assertOk()->getContent();

            preg_match_all('/class="sidebar-link [^"]*\bactive\b[^"]*".*?<\/a>/s', $html, $active);
            $this->assertCount(1, $active[0], $role);
            $this->assertStringNotContainsString('Dashboard', $active[0][0], $role);
        }
    }

    public function test_bug_t12_project_manager_role_cannot_be_removed_while_assigned(): void
    {
        $pm = $this->makeUser('pm');
        $project = $this->makeProject($this->makeClient(), $pm);
        $pegawai = $this->makePegawai($pm, 'PM-1');
        $change = fn (array $data) => $this->actingAs($this->makeUser('admin'))->put(route('admin.pegawai.update', $pegawai), $data + [
            'nip' => 'PM-1', 'name' => 'Andi', 'position' => 'Staf', 'phone' => '081', 'email' => $pm->email,
        ]);

        $change(['role' => 'presales'])->assertSessionHas('error');
        $change(['role' => 'pmh'])->assertSessionHas('error');
        $this->assertSame('pm', $pm->fresh()->role);
        $change(['role' => 'pmh', 'can_act_as_pm' => 1])->assertSessionHas('success');

        $project->pms()->detach();
        $project->update(['pm_id' => null]);
        $change(['role' => 'presales'])->assertSessionHas('success');
    }
}
