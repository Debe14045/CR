<?php

namespace Tests\Feature;

use App\Models\ChangeRequest;
use App\Models\Client;
use App\Models\Pegawai;
use App\Models\Project;
use App\Models\User;
use App\Support\Attachments;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification as Mailer;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\CreatesCrFixtures;
use Tests\TestCase;

/** 37 skenario di docs/testing/TEST_CASE.md. Nama test memuat ID skenarionya. */
class BlackBoxScenarioTest extends TestCase
{
    use CreatesCrFixtures;
    use RefreshDatabase;

    private const DASHBOARDS = [
        'admin' => '/admin/dashboard', 'client' => '/client/dashboard', 'pm' => '/pm/dashboard',
        'pmh' => '/pmh/dashboard', 'presales' => '/presales/dashboard',
    ];

    private Client $company;
    private User $client;
    private User $pm;
    private User $pmh;
    private User $presales;
    private User $admin;
    private Project $project;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake(Attachments::DISK);
        Storage::fake(Attachments::LEGACY_DISK);

        $this->company = $this->makeClient('PT Alfa');
        $this->client = $this->makeClientUser($this->company);
        $this->pm = $this->makeUser('pm');
        $this->pmh = $this->makeUser('pmh');
        $this->presales = $this->makeUser('presales');
        $this->admin = $this->makeUser('admin');
        $this->project = $this->makeProject($this->company, $this->pm);
    }

    private function cr(string $status, array $attributes = []): ChangeRequest
    {
        return $this->makeCr($attributes + ['status' => $status], $this->project, $this->client);
    }

    private function approvedCr(string $status = 'validated', array $attributes = []): ChangeRequest
    {
        return $this->cr($status, $attributes + ['pmh_approved_at' => now()]);
    }

    private function submit(array $changes = [])
    {
        return $this->actingAs($this->client)->post('/change-requests', $changes + [
            'project_id' => $this->project->id, 'judul' => 'CR Uji', 'deskripsi' => '<p>Isi</p>', 'cr_owner' => 'Rina',
            'date' => '2026-12-16', 'request_date' => '2027-01-16', 'action' => 'submit',
        ]);
    }

    private function analyze(ChangeRequest $cr, array $changes = [], ?User $pm = null)
    {
        return $this->actingAs($pm ?? $this->pm)->post("/change-requests/{$cr->id}/analysis", $changes + [
            'mindesk_analisis' => 2, 'mindesk_development' => 5, 'mindesk_testing' => 1, 'solution_paper_required' => 0,
        ]);
    }

    private function decide(ChangeRequest $cr, string $action, ?string $note = null)
    {
        return $this->actingAs($this->pmh)->post("/pmh/review/{$cr->id}/decision", ['action' => $action, 'catatan_approval' => $note]);
    }

    private function quote(ChangeRequest $cr, int|string $price, array $terms)
    {
        return $this->actingAs($this->presales)->post("/change-requests/{$cr->id}/quotation", [
            'harga_penawaran' => $price, 'termins_json' => json_encode(array_map(fn ($nominal) => ['nominal' => $nominal], $terms)),
        ]);
    }

    private function moveTo(ChangeRequest $cr, string $status, array $extra = [])
    {
        return $this->actingAs($this->pm)->post("/change-requests/{$cr->id}/status", $extra + ['status' => $status]);
    }

    private function employee(User $user, string $nip, bool $active = true): Pegawai
    {
        return Pegawai::create([
            'user_id' => $user->id, 'nip' => $nip, 'name' => $user->name, 'email' => $user->email,
            'phone' => '081', 'role' => $user->role, 'is_active' => $active,
        ]);
    }

    // ── Autentikasi dan RBAC ──
    public function test_auth_01_each_role_logs_in_to_its_own_dashboard(): void
    {
        foreach (self::DASHBOARDS as $role => $dashboard) {
            $this->post('/login', ['email' => $this->{$role}->email, 'password' => 'password'])->assertRedirect('/dashboard');
            $this->get('/dashboard')->assertRedirect($dashboard);
            $this->get($dashboard)->assertOk();
            $this->post('/logout');
        }
    }

    public function test_auth_02_wrong_password_is_rejected(): void
    {
        $this->post('/login', ['email' => $this->pm->email, 'password' => 'salah-sekali'])
            ->assertSessionHasErrors(['email' => 'Email atau password yang Anda masukkan salah.']);
        $this->assertGuest();
    }

    public function test_auth_03_sixth_attempt_is_locked_even_with_correct_password(): void
    {
        for ($i = 0; $i < 5; $i++) {
            $this->post('/login', ['email' => $this->pm->email, 'password' => 'salah-sekali']);
        }
        $this->post('/login', ['email' => $this->pm->email, 'password' => 'password'])->assertSessionHasErrors('email');
        $this->assertStringContainsString('Terlalu banyak percobaan login', session('errors')->first('email'));
        $this->assertGuest();
    }

    public function test_auth_04_deactivated_employee_cannot_log_in(): void
    {
        $this->employee($this->pm, 'P1', active: false);

        $this->post('/login', ['email' => $this->pm->email, 'password' => 'password'])
            ->assertSessionHasErrors(['email' => 'Akun pegawai Anda sedang dinonaktifkan.']);
        $this->assertGuest();
    }

    public function test_auth_05_pages_require_login(): void
    {
        foreach ([...array_values(self::DASHBOARDS), '/change-requests', '/change-requests/create', '/pmh/outstanding-payment', '/admin/clients', '/profile'] as $url) {
            $this->get($url)->assertRedirect('/login');
        }
    }

    public function test_auth_06_roles_cannot_open_each_others_area(): void
    {
        foreach (self::DASHBOARDS as $role => $own) {
            foreach (self::DASHBOARDS as $dashboard) {
                $this->actingAs($this->{$role})->get($dashboard)->assertStatus($dashboard === $own ? 200 : 403);
            }
        }
        $this->actingAs($this->client)->get('/admin/pegawai')->assertForbidden();
        $this->actingAs($this->pm)->get('/pmh/outstanding-payment')->assertForbidden();
    }

    public function test_auth_07_password_reset_link_works_once(): void
    {
        Mailer::fake();
        $this->post('/forgot-password', ['email' => $this->client->email])->assertSessionHas('status');
        $token = null;
        Mailer::assertSentTo($this->client, ResetPassword::class, function ($mail) use (&$token) {
            $token = $mail->token;

            return true;
        });
        $data = ['token' => $token, 'email' => $this->client->email, 'password' => 'PasswordBaru1', 'password_confirmation' => 'PasswordBaru1'];

        $this->post('/reset-password', $data)->assertRedirect('/login');
        $this->post('/reset-password', $data)->assertSessionHasErrors('email');
        $this->post('/login', ['email' => $this->client->email, 'password' => 'PasswordBaru1'])->assertRedirect('/dashboard');
    }

    public function test_auth_08_logout_ends_the_session(): void
    {
        $this->post('/login', ['email' => $this->client->email, 'password' => 'password']);
        $this->get('/client/dashboard')->assertOk();
        $this->post('/logout')->assertRedirect('/login');
        $this->get('/client/dashboard')->assertRedirect('/login');
    }

    // ── Pengajuan dan Monitoring CR ──
    public function test_cr_01_client_submits_a_complete_request(): void
    {
        $this->submit(['dokumen_cr' => UploadedFile::fake()->create('cr.pdf', 200, 'application/pdf')])
            ->assertSessionHas('success', 'Change Request berhasil diajukan.');

        $cr = ChangeRequest::sole();
        $this->assertSame('diajukan', $cr->status);
        $this->assertMatchesRegularExpression('/^CR-\d{4}-\d{4,}$/', $cr->kode_cr);
        $this->assertDatabaseHas('notifications', ['user_id' => $this->pm->id, 'change_request_id' => $cr->id, 'category' => 'Pengajuan']);
        $this->get('/change-requests')->assertSee('CR Uji');
        $this->get("/change-requests/{$cr->id}")->assertOk()->assertSee($cr->kode_cr);
    }

    public function test_cr_02_draft_needs_only_project_and_title(): void
    {
        $this->actingAs($this->client)
            ->post('/change-requests', ['project_id' => $this->project->id, 'judul' => 'Masih Konsep', 'action' => 'draft'])
            ->assertSessionHasNoErrors();

        $this->assertSame('draft', ChangeRequest::sole()->status);
        $this->get('/change-requests?view=draft')->assertSee('Masih Konsep');
        $this->get('/change-requests')->assertDontSee('Masih Konsep');
        $this->assertDatabaseCount('notifications', 0);
    }

    public function test_cr_03_title_and_owner_length_limits(): void
    {
        $this->submit(['judul' => str_repeat('a', 156)])->assertSessionHasErrors(['judul' => 'Judul CR maksimal 155 karakter.']);
        $this->submit(['cr_owner' => str_repeat('a', 51)])->assertSessionHasErrors(['cr_owner' => 'CR Owner maksimal 50 karakter.']);
        $this->assertSame(0, ChangeRequest::count());

        $this->submit(['judul' => str_repeat('a', 155), 'cr_owner' => str_repeat('b', 50)])->assertSessionHasNoErrors();
        $this->assertSame(155, strlen(ChangeRequest::sole()->judul));
    }

    public function test_cr_04_detail_and_note_length_limits(): void
    {
        $this->submit(['deskripsi' => '<p>' . str_repeat('a', 25001) . '</p>'])->assertSessionHasErrors('deskripsi');
        $this->submit(['catatan_pengajuan' => str_repeat('a', 25001)])->assertSessionHasErrors('catatan_pengajuan');
        $this->assertSame(0, ChangeRequest::count());

        $this->submit(['deskripsi' => '<p>' . str_repeat('a', 25000) . '</p>', 'catatan_pengajuan' => str_repeat('b', 25000)])
            ->assertSessionHasNoErrors();
        $this->assertSame(1, ChangeRequest::count());
    }

    public function test_cr_05_target_cannot_precede_submission_date(): void
    {
        $this->submit(['request_date' => '2026-12-15'])
            ->assertSessionHasErrors(['request_date' => 'Target Go-Live tidak boleh sebelum tanggal pengajuan.']);
        $this->submit(['request_date' => '2026-12-16'])->assertSessionHasNoErrors();
    }

    public function test_cr_06_document_must_be_pdf_up_to_5_mb(): void
    {
        $this->submit(['dokumen_cr' => UploadedFile::fake()->create('cr.docx', 100)])->assertSessionHasErrors('dokumen_cr');
        $this->submit(['dokumen_cr' => UploadedFile::fake()->create('cr.pdf', 5121, 'application/pdf')])->assertSessionHasErrors('dokumen_cr');
        $this->submit(['dokumen_cr' => UploadedFile::fake()->create('cr.pdf', 5120, 'application/pdf')])->assertSessionHasNoErrors();
        $this->assertSame(1, ChangeRequest::count());
    }

    public function test_cr_07_client_cannot_reach_another_companys_data(): void
    {
        $other = $this->makeCr(['judul' => 'Rahasia Beta', 'status' => 'golive'], $this->makeProject($this->makeClient('PT Beta')), $this->makeUser('pm'));
        $invoice = $this->makeInvoice($other, ['invoice_date' => now()]);
        $this->actingAs($this->client);

        foreach (["/change-requests/{$other->id}", "/change-requests/{$other->id}/edit", "/change-requests/export/pdf?id={$other->id}", "/invoices/{$invoice->id}/pdf"] as $url) {
            $this->get($url)->assertForbidden();
        }
        $this->delete("/change-requests/{$other->id}")->assertForbidden();
        $this->get('/change-requests?search=Rahasia')->assertDontSee('Rahasia Beta');
        $this->assertStringNotContainsString('Rahasia Beta', $this->get('/change-requests/export/excel')->streamedContent());
        $this->submit(['project_id' => $other->project_id])->assertSessionHasErrors('project_id');
    }

    // ── Verifikasi dan Status PM ──
    public function test_pm_01_estimate_moves_request_to_pm_head(): void
    {
        $cr = $this->cr('diajukan');
        $this->analyze($cr, ['catatan_analisis' => 'Perlu API baru'])->assertSessionHas('success');

        $this->assertSame('awaiting_pmh', $cr->fresh()->status);
        $this->assertSame(8, $cr->fresh()->totalMindesk());
        $this->assertDatabaseHas('notifications', ['target_role' => 'pmh', 'change_request_id' => $cr->id]);
    }

    public function test_pm_02_mandays_must_be_whole_numbers_from_0_to_99999(): void
    {
        $cr = $this->cr('diajukan');
        foreach ([-1, 100000, '1.5', 'abc', ''] as $value) {
            $this->analyze($cr, ['mindesk_analisis' => $value])->assertSessionHasErrors('mindesk_analisis');
        }
        $this->assertSame('diajukan', $cr->fresh()->status);

        $this->analyze($cr, ['mindesk_analisis' => 0, 'mindesk_development' => 99999])->assertSessionHasNoErrors();
        $this->assertSame('awaiting_pmh', $cr->fresh()->status);
    }

    public function test_pm_03_solution_paper_is_mandatory_when_marked_as_needed(): void
    {
        $cr = $this->cr('diajukan');
        $this->analyze($cr, ['solution_paper_required' => 1])->assertSessionHasErrors('solution_paper_file');
        $this->assertSame('diajukan', $cr->fresh()->status);

        $this->analyze($cr, ['solution_paper_required' => 1, 'solution_paper_file' => UploadedFile::fake()->create('sp.pdf', 50, 'application/pdf')])
            ->assertSessionHasNoErrors();
        $this->assertNotNull($cr->fresh()->solution_paper_file);
    }

    public function test_pm_04_unassigned_pm_cannot_process_the_request(): void
    {
        $cr = $this->cr('diajukan');
        $this->analyze($cr, [], $this->makeUser('pm'))->assertForbidden();
        $this->post("/change-requests/{$cr->id}/status", ['status' => 'analisa'])->assertForbidden();
        $this->assertSame('diajukan', $cr->fresh()->status);
    }

    public function test_pm_05_status_advances_step_by_step_to_golive(): void
    {
        $cr = $this->approvedCr('development');
        foreach (['sit', 'uat', 'training', 'golive'] as $status) {
            $this->moveTo($cr, $status, ['catatan_status' => "Masuk {$status}"])->assertSessionHas('success');
            $this->assertSame($status, $cr->fresh()->status);
        }
        $this->assertSame(today()->toDateString(), $cr->fresh()->berita_acara_date->toDateString());
        $this->assertSame(4, $cr->statusHistories()->where('note', 'like', 'Masuk%')->count());
    }

    public function test_pm_06_status_cannot_skip_go_back_or_be_rejected_without_reason(): void
    {
        $cr = $this->approvedCr('sit');
        $this->moveTo($cr, 'golive')->assertSessionHas('error');
        $this->moveTo($cr, 'development')->assertSessionHas('error', 'Status Change Request tidak dapat dimundurkan ke tahap sebelumnya.');
        $this->assertSame('sit', $cr->fresh()->status);

        $review = $this->cr('analisa');
        $this->moveTo($review, 'ditolak')->assertSessionHasErrors(['reject_reason' => 'Alasan penolakan wajib diisi.']);
        $this->assertSame('analisa', $review->fresh()->status);
    }

    // ── Validasi dan Penagihan PM Head ──
    public function test_pmh_01_approval_passes_the_request_to_presales(): void
    {
        $cr = $this->cr('awaiting_pmh');
        $this->decide($cr, 'approve', 'Lanjutkan')->assertSessionHas('success');

        $this->assertSame('validated', $cr->fresh()->status);
        $this->assertSame($this->pmh->id, $cr->fresh()->pmh_approved_by);
        $this->assertDatabaseHas('notifications', ['target_role' => 'presales', 'change_request_id' => $cr->id, 'category' => 'Quotation']);
    }

    public function test_pmh_02_rejection_without_note_is_refused(): void
    {
        $cr = $this->cr('awaiting_pmh');
        foreach ([null, '', '   '] as $note) {
            $this->decide($cr, 'reject', $note)->assertSessionHas('error', 'Alasan penolakan / pembatalan wajib diisi pada catatan CR Notes!');
        }
        $this->assertSame('awaiting_pmh', $cr->fresh()->status);
    }

    public function test_pmh_03_rejected_request_returns_to_pm_with_the_note(): void
    {
        $cr = $this->cr('awaiting_pmh');
        $this->decide($cr, 'reject', str_repeat('a', 2001))->assertSessionHas('error', 'Catatan maksimal 2.000 karakter.');
        $this->decide($cr, 'reject', str_repeat('a', 2000))->assertSessionHas('warning');
        $this->assertSame('ditolak', $cr->fresh()->status);
        $this->assertSame(2000, strlen($cr->fresh()->reject_reason));

        $this->analyze($cr)->assertSessionHas('success');
        $this->assertSame('awaiting_pmh', $cr->fresh()->status);
    }

    public function test_pmh_04_a_decision_cannot_be_made_twice(): void
    {
        $cr = $this->cr('awaiting_pmh');
        $this->decide($cr, 'approve');
        foreach (['approve', 'reject'] as $action) {
            $this->decide($cr, $action, 'Ulang')->assertSessionHas('error', 'Change Request ini tidak sedang menunggu keputusan PM Head.');
        }
        $this->assertSame('validated', $cr->fresh()->status);
    }

    public function test_pmh_05_outstanding_payment_totals_filter_and_export(): void
    {
        $cr = $this->approvedCr('golive', ['judul' => 'Modul Retur']);
        $this->makeInvoice($cr, ['nominal' => 4000000, 'planned_payment_date' => today()->subDay()]);
        $this->makeInvoice($cr, ['nominal' => 6000000, 'term_name' => 'Termin 2', 'payment_status' => 'paid', 'actual_payment_date' => today()]);
        $this->makeInvoice($cr, ['nominal' => 9000000, 'term_name' => 'Termin 3', 'payment_status' => 'cancelled']);
        $this->actingAs($this->pmh);

        $page = $this->get('/pmh/outstanding-payment')->assertOk();
        $this->assertSame(2, $page->viewData('totalData'));
        $this->assertSame('Rp. 4.000.000', $page->viewData('metrics')['total_tagihan']);
        $this->assertSame(1, $page->viewData('metrics')['lewat_jatuh_tempo']);
        $this->assertSame(1, $this->get('/pmh/outstanding-payment?status=LUNAS')->viewData('totalData'));
        $this->assertStringContainsString('Modul Retur', $this->get('/pmh/outstanding-payment/export')->streamedContent());
    }

    // ── Quotation dan Invoice Presales ──
    public function test_pre_01_quotation_needs_pm_head_approval(): void
    {
        $cr = $this->cr('awaiting_pmh');
        $this->quote($cr, 1000000, [1000000])->assertSessionHas('error');
        $this->assertSame('awaiting_pmh', $cr->fresh()->status);
        $this->assertSame(0, $cr->invoices()->count());
    }

    public function test_pre_02_complete_quotation_starts_development(): void
    {
        $cr = $this->approvedCr();
        $this->quote($cr, 25500000, [10200000, 15300000])->assertSessionHas('success');

        $this->assertSame('development', $cr->fresh()->status);
        $this->assertSame(['40.00', '60.00'], $cr->invoices()->pluck('percentage')->all());
        $this->assertSame(2, $cr->invoices()->distinct()->count('invoice_number'));
    }

    public function test_pre_03_price_and_term_must_be_positive(): void
    {
        $cr = $this->approvedCr();
        foreach ([-1, 0] as $price) {
            $this->quote($cr, $price, [1])->assertSessionHasErrors(['harga_penawaran' => 'Harga penawaran harus lebih besar dari Rp 0.']);
        }
        $this->quote($cr, 1000, [-500, 1500])->assertSessionHasErrors(['termins_json' => 'Nominal Termin 1 harus lebih besar dari Rp 0.']);
        $this->quote($cr, '99999999999999', [1])->assertSessionHasErrors('harga_penawaran');
        $this->assertSame('validated', $cr->fresh()->status);
        $this->assertSame(0, $cr->invoices()->count());
    }

    public function test_pre_04_terms_must_add_up_to_the_price(): void
    {
        $cr = $this->approvedCr();
        $this->quote($cr, 1000000, [400000, 500000])->assertSessionHasErrors('termins_json');
        $this->assertStringContainsString('Kurang Rp 100.000', session('errors')->first('termins_json'));
        $this->quote($cr, 1000000, [600000, 500000])->assertSessionHasErrors('termins_json');
        $this->assertStringContainsString('Kelebihan Rp 100.000', session('errors')->first('termins_json'));
        $this->assertSame(0, $cr->invoices()->count());
    }

    public function test_pre_05_invoice_is_issued_only_after_golive(): void
    {
        $cr = $this->approvedCr('uat', ['harga_penawaran' => 1000000]);
        $invoice = $this->makeInvoice($cr, ['nominal' => 1000000, 'percentage' => 100]);
        $issue = fn (string $due) => $this->actingAs($this->presales)
            ->post("/invoices/{$invoice->id}/issue", ['invoice_date' => '2026-12-16', 'planned_payment_date' => $due]);

        $issue('2027-01-15')->assertSessionHas('error', 'Invoice dan pembayaran baru dapat diproses setelah Change Request go-live.');
        $cr->update(['status' => 'golive']);
        $issue('2026-12-15')->assertSessionHasErrors('planned_payment_date');
        $issue('2027-01-15')->assertSessionHas('success');

        $pdf = $this->actingAs($this->client)->get("/invoices/{$invoice->id}/pdf")->assertOk();
        $this->assertStringStartsWith('%PDF', $pdf->getContent());
    }

    public function test_pre_06_invoices_are_never_duplicated(): void
    {
        $cr = $this->approvedCr();
        $this->quote($cr, 1000000, [1000000]);
        $cr->refresh()->update(['status' => 'golive']);
        $invoice = $cr->invoices()->sole();
        $dates = ['invoice_date' => '2026-12-16', 'planned_payment_date' => '2027-01-15'];

        $this->post("/invoices/{$invoice->id}/issue", $dates)->assertSessionHas('success');
        $this->post("/invoices/{$invoice->id}/issue", $dates)
            ->assertSessionHas('error', "Invoice {$invoice->invoice_number} sudah pernah diterbitkan.");
        $this->quote($cr, 1000000, [1000000])->assertSessionHasErrors('termins_json');
        $this->assertSame($invoice->id, $cr->invoices()->sole()->id);
    }

    // ── Akun dan Proyek Admin ──
    public function test_adm_01_new_employee_can_log_in(): void
    {
        $this->actingAs($this->admin)->post('/admin/pegawai', [
            'nip' => 'itpi-77', 'name' => 'Budi', 'divisi' => 'IT', 'phone' => '0812', 'email' => 'Budi@ITPI.test',
            'role' => 'presales', 'password' => 'RahasiaBudi1',
        ])->assertSessionHas('success');
        $this->post('/logout');

        $this->post('/login', ['email' => 'budi@itpi.test', 'password' => 'RahasiaBudi1'])->assertRedirect('/dashboard');
        $this->get('/dashboard')->assertRedirect('/presales/dashboard');
    }

    public function test_adm_02_duplicate_email_and_nip_are_rejected(): void
    {
        $data = ['nip' => 'ITPI-1', 'name' => 'Budi', 'divisi' => 'IT', 'phone' => '0812', 'email' => 'budi@itpi.test', 'role' => 'pm'];
        $this->actingAs($this->admin)->post('/admin/pegawai', $data)->assertSessionHas('success');

        $this->post('/admin/pegawai', ['nip' => 'itpi-1', 'email' => 'lain@itpi.test'] + $data)->assertSessionHasErrors('nip');
        $this->post('/admin/pegawai', ['nip' => 'ITPI-2', 'email' => 'BUDI@itpi.test'] + $data)->assertSessionHasErrors('email');
        $this->assertSame(1, Pegawai::count());
    }

    public function test_adm_03_client_registration_with_pic_project_and_length_limits(): void
    {
        $data = [
            'company' => str_repeat('a', 50), 'nickname' => str_repeat('b', 10), 'address' => str_repeat('c', 255), 'nama_proyek' => str_repeat('d', 150),
            'pics' => [['name' => str_repeat('e', 50), 'email' => 'pic@gamma.test', 'role_type' => 'it', 'phone' => '0812', 'password' => 'RahasiaPic1']],
        ];
        $this->actingAs($this->admin);
        foreach (['company' => 51, 'nickname' => 11, 'address' => 256, 'nama_proyek' => 151] as $field => $length) {
            $this->post('/admin/clients', [$field => str_repeat('x', $length)] + $data)->assertSessionHasErrors($field);
        }
        $this->post('/admin/clients', $data)->assertSessionHas('success');
        $this->post('/logout');

        $this->post('/login', ['email' => 'pic@gamma.test', 'password' => 'RahasiaPic1'])->assertRedirect('/dashboard');
        $this->get('/change-requests/create')->assertOk()->assertSee(str_repeat('d', 150));
    }

    public function test_adm_04_project_has_up_to_two_different_pms_and_a_unique_code(): void
    {
        $second = $this->makeUser('pm');
        $data = ['client_id' => $this->company->id, 'pm_id' => $this->pm->id, 'nama_proyek' => 'Portal', 'kode_proyek' => 'PRJ-X'];
        $this->actingAs($this->admin);

        $this->post('/admin/projects', $data + ['pm_id_2' => $this->pm->id])->assertSessionHasErrors('pm_id_2');
        $this->post('/admin/projects', $data + ['pm_id_2' => $second->id])->assertSessionHas('success');
        $this->assertSame(2, Project::where('kode_proyek', 'PRJ-X')->sole()->pms()->count());
        $this->post('/admin/projects', ['kode_proyek' => 'prj-x'] + $data)->assertSessionHasErrors('kode_proyek');
    }

    public function test_adm_05_data_in_use_and_own_account_are_protected(): void
    {
        $this->cr('diajukan');
        $self = $this->employee($this->admin, 'A1');
        $pm = $this->employee($this->pm, 'P1');
        $this->actingAs($this->admin);

        $this->delete("/admin/projects/{$this->project->id}")->assertSessionHas('error');
        $this->delete("/admin/pegawai/{$pm->id}")->assertSessionHas('error');
        $this->delete("/admin/pegawai/{$self->id}")->assertSessionHas('error');
        $this->post("/admin/pegawai/{$self->id}/toggle-status")->assertSessionHas('error');

        $this->assertNotNull($this->project->fresh());
        $this->assertNotNull($pm->fresh());
        $this->assertTrue($self->fresh()->is_active);
    }
}
