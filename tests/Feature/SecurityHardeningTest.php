<?php

namespace Tests\Feature;

use App\Models\ChangeRequest;
use App\Models\ChangeRequestStatusHistory;
use App\Models\Pegawai;
use App\Models\Project;
use App\Models\User;
use App\Support\SafeHtml;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\CreatesCrFixtures;
use Tests\TestCase;

/**
 * Pengujian terhadap sembilan potensi ancaman pada dokumen keamanan.
 */
class SecurityHardeningTest extends TestCase
{
    use RefreshDatabase, CreatesCrFixtures;

    private function deactivate(User $user): void
    {
        Pegawai::create([
            'user_id' => $user->id, 'nip' => 'NIP-' . $user->id, 'name' => $user->name,
            'position' => 'PM', 'role' => $user->role, 'is_active' => false,
        ]);
    }

    // ── 1. Brute-force ──

    public function test_login_is_blocked_after_five_failed_attempts(): void
    {
        $user = $this->makeUser('pm');
        $other = $this->makeUser('pm');

        for ($i = 0; $i < 5; $i++) {
            $this->post('/login', ['email' => $user->email, 'password' => 'keliru']);
        }

        // Password benar pun ditolak selama masa blokir, termasuk dengan variasi huruf besar.
        $this->post('/login', ['email' => strtoupper($user->email), 'password' => 'password'])->assertSessionHasErrors('email');
        $this->assertGuest();
        $this->assertStringContainsString('Terlalu banyak percobaan', session('errors')->first('email'));

        $this->travel(61)->seconds();
        $this->post('/login', ['email' => $user->email, 'password' => 'password'])->assertRedirect(route('dashboard'));
        $this->post('/logout');

        $this->post('/login', ['email' => $other->email, 'password' => 'password'])->assertRedirect(route('dashboard'));
    }

    public function test_one_ip_cannot_spray_many_accounts(): void
    {
        for ($i = 0; $i < 30; $i++) {
            $this->post('/login', ['email' => "akun{$i}@contoh.test", 'password' => 'keliru']);
        }

        $this->post('/login', ['email' => $this->makeUser('pm')->email, 'password' => 'password'])->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    // ── 2. Pemulihan kata sandi ──

    public function test_password_can_be_reset_once_with_emailed_token(): void
    {
        Notification::fake();
        $user = $this->makeUser('pm');
        $this->get(route('password.request'))->assertOk();

        $this->post(route('password.email'), ['email' => strtoupper($user->email)])->assertSessionHas('status');

        $token = null;
        Notification::assertSentTo($user, ResetPassword::class, function ($n) use (&$token, $user) {
            $token = $n->token;

            return str_contains($n->toMail($user)->actionUrl, '/reset-password/' . $n->token);
        });
        $this->assertNotSame($token, DB::table('password_reset_tokens')->value('token'));
        $this->get(route('password.reset', ['token' => $token, 'email' => $user->email]))->assertOk()->assertSee($token);

        $payload = fn (string $password) => [
            'token' => $token, 'email' => $user->email, 'password' => $password, 'password_confirmation' => $password,
        ];
        $this->post(route('password.update'), $payload('PasswordBaru1'))->assertRedirect(route('login'));
        $this->assertTrue(Hash::check('PasswordBaru1', $user->fresh()->password));

        $this->post(route('password.update'), $payload('PasswordLain2'))->assertSessionHasErrors('email');
        $this->assertTrue(Hash::check('PasswordBaru1', $user->fresh()->password));
    }

    public function test_password_reset_does_not_reveal_accounts_and_rejects_bad_tokens(): void
    {
        Notification::fake();
        $user = $this->makeUser('pm');
        $inactive = $this->makeUser('pm');
        $this->deactivate($inactive);

        $this->post(route('password.email'), ['email' => $user->email]);
        $known = session('status');
        $this->post(route('password.email'), ['email' => 'tidakada@contoh.test']);
        $this->assertSame($known, session('status'));
        $this->post(route('password.email'), ['email' => $inactive->email]);
        Notification::assertNotSentTo($inactive, ResetPassword::class);

        $attempt = fn (string $token) => $this->post(route('password.update'), [
            'token' => $token, 'email' => $user->email,
            'password' => 'PasswordBaru1', 'password_confirmation' => 'PasswordBaru1',
        ])->assertSessionHasErrors('email');

        $attempt('token-palsu');
        $token = Password::createToken($user);
        $this->travel(61)->minutes();
        $attempt($token);
        $this->assertTrue(Hash::check('password', $user->fresh()->password));
    }

    public function test_password_reset_requests_are_throttled(): void
    {
        for ($i = 0; $i < 5; $i++) {
            $this->post(route('password.email'), ['email' => "a{$i}@contoh.test"])->assertSessionHasNoErrors();
        }
        $this->post(route('password.email'), ['email' => 'b@contoh.test'])->assertSessionHasErrors('email');
    }

    public function test_changing_password_ends_other_sessions(): void
    {
        config(['session.driver' => 'database']);
        $user = $this->makeUser('pm');
        $other = $this->makeUser('pm');
        foreach ([['a', $user], ['b', $other]] as [$id, $owner]) {
            DB::table('sessions')->insert(['id' => $id, 'user_id' => $owner->id, 'payload' => '', 'last_activity' => time()]);
        }
        $oldRemember = $user->remember_token;

        $user->update(['password' => 'PasswordBaru1']);

        $this->assertDatabaseMissing('sessions', ['id' => 'a']);
        $this->assertDatabaseHas('sessions', ['id' => 'b']);
        $this->assertNotSame($oldRemember, $user->fresh()->remember_token);
    }

    // ── 3. Kewenangan ──

    public function test_unassigned_pm_cannot_process_cr(): void
    {
        $cr = $this->makeCr(['status' => 'development'], $this->makeProject($this->makeClient(), $this->makeUser('pm')));
        $stranger = $this->makeUser('pm');

        $this->actingAs($stranger)->post(route('change-requests.update-status', $cr), ['status' => 'golive'])->assertForbidden();
        $this->actingAs($stranger)->post(route('change-requests.analysis', $cr), [])->assertForbidden();
        $this->actingAs($stranger)->get(route('change-requests.show', $cr))->assertOk()->assertSee('Hanya PM penanggung jawab');
        $this->assertSame('development', $cr->fresh()->status);
    }

    public function test_workflow_steps_cannot_be_bypassed(): void
    {
        $clientUser = $this->makeClientUser();
        $pm = $this->makeUser('pm');
        $pmh = $this->makeUser('pmh');
        $project = $this->makeProject($clientUser->clientPic->client, $pm);
        $make = fn (string $status, array $extra = []) => $this->makeCr(['status' => $status] + $extra, $project, $clientUser);
        $rejected = function (User $user, string $route, ChangeRequest $cr, array $data = []) {
            $before = $cr->status;
            $this->actingAs($user)->post(route($route, $cr), $data)->assertSessionHas('error');
            $this->assertSame($before, $cr->fresh()->status);
        };

        // PM tidak bisa menyetujui sendiri atau melompati PM Head / quotation.
        foreach (['validated', 'development', 'golive', 'awaiting_pmh'] as $target) {
            $rejected($pm, 'change-requests.update-status', $make('diajukan'), ['status' => $target]);
        }
        $rejected($pm, 'change-requests.update-status', $make('awaiting_pmh'), ['status' => 'validated']);
        $rejected($pm, 'change-requests.update-status', $make('validated'), ['status' => 'development']);
        $rejected($pm, 'change-requests.update-status', $make('golive'), ['status' => 'validated']);

        // Verifikasi ulang dan approval hanya pada tahapnya.
        $rejected($pm, 'change-requests.analysis', $make('golive'));
        $rejected($pmh, 'change-requests.approve-pmh', $make('golive'));
        $rejected($pmh, 'pmh.decision', $make('diajukan'), ['action' => 'approve']);

        // Klien tidak bisa menyetujui quotation kosong atau memundurkan CR.
        $rejected($clientUser, 'change-requests.quotation.client', $make('validated'));
        $rejected($clientUser, 'change-requests.quotation.client', $make('golive', ['harga_penawaran' => 1000]));
    }

    public function test_revising_quotation_does_not_move_status_back(): void
    {
        $cr = $this->makeCr(['status' => 'uat', 'pmh_approved_at' => now()]);

        $this->actingAs($this->makeUser('presales'))->post(route('change-requests.quotation.save', $cr), [
            'harga_penawaran' => 5000,
            'termins_json' => json_encode([['nominal' => 5000]]),
        ])->assertSessionHas('success');
        $this->assertSame('uat', $cr->fresh()->status);
    }

    public function test_client_cannot_switch_view_or_see_other_company_numbers_by_url(): void
    {
        $client = $this->makeClientUser();
        $cr = $this->makeCr([], $this->makeProject($client->clientPic->client), $client);
        $this->makeCr();

        foreach (['view_as', 'role'] as $param) {
            $res = $this->actingAs($client)->get(route('change-requests.index', ['view' => 'dashboard', $param => 'pmh']))->assertOk();
            $this->assertSame('client', $res->viewData('dashboardRole'));
            $this->assertSame(1, $res->viewData('figmaTotalCr'));
            foreach (['pmh', 'presales', 'pm'] as $role) {
                $this->get(route('change-requests.show', [$cr, $param => $role]))->assertOk()->assertViewIs('cr.show')->assertDontSee('tabPanel-verifikasi"', false);
            }
        }
    }

    public function test_client_cannot_create_projects_through_cr_form(): void
    {
        $this->makeProject($this->makeClient());
        $client = $this->makeClientUser();
        $before = Project::count();

        $this->actingAs($client)->post(route('change-requests.store'), [
            'nama_project' => 'Proyek Palsu', 'judul' => 'X', 'deskripsi' => 'Y',
        ])->assertSessionHasErrors('project_id');
        $this->assertSame($before, Project::count());
    }

    public function test_deactivated_employee_session_is_ended(): void
    {
        $pm = $this->makeUser('pm');
        $this->deactivate($pm);

        $this->actingAs($pm->fresh())->get(route('pm.dashboard'))->assertRedirect(route('login'));
        $this->assertGuest();
    }

    // ── 4. SQL Injection ──

    public function test_search_and_login_treat_sql_as_plain_text(): void
    {
        $this->makeCr(['judul' => 'CR Aman']);
        $payload = "' OR 1=1 --";

        $this->actingAs($this->makeUser('pm'))->get(route('change-requests.index', ['search' => $payload]))->assertOk()->assertDontSee('CR Aman');
        $this->get(route('change-requests.index', ['status' => $payload]))->assertOk()->assertDontSee('CR Aman');
        $this->actingAs($this->makeUser('pmh'))->get(route('pmh.outstanding-payment', ['search' => $payload]))->assertOk();
        $this->post('/logout');

        $this->post('/login', ['email' => 'a@b.test', 'password' => $payload])->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    // ── 5. XSS ──

    public static function xssPayloads(): array
    {
        return [
            'script' => ['<p>a</p><script>alert(1)</script>'],
            'onerror tanpa spasi' => ['<img src="x"onerror=alert(1)>'],
            'onerror dengan garis miring' => ['<img/src=x/onerror=alert(1)>'],
            'javascript tanpa kutip' => ['<a href=javascript:alert(1)>x</a>'],
            'javascript entity' => ['<a href="java&#115;cript:alert(1)">x</a>'],
            'javascript tab' => ["<a href=\"java\tscript:alert(1)\">x</a>"],
            'svg' => ['<svg onload=alert(1)></svg>'],
            'iframe' => ['<iframe srcdoc="<script>alert(1)</script>"></iframe>'],
            'entity tersimpan' => ['&lt;img src=x onerror=alert(1)&gt;'],
            'css url' => ['<p style="background:url(javascript:alert(1));position:fixed">x</p>'],
        ];
    }

    #[DataProvider('xssPayloads')]
    public function test_cr_detail_never_outputs_active_content(string $payload): void
    {
        $pattern = '/<script|<svg|<iframe|\son\w+\s*=|javascript:|script:alert|position:\s*fixed|url\(/i';
        $this->assertDoesNotMatchRegularExpression($pattern, SafeHtml::render($payload));
        $this->assertDoesNotMatchRegularExpression($pattern, SafeHtml::render(SafeHtml::clean($payload)));

        // Data lama yang tersimpan sebelum penyaringan juga harus aman di semua halaman.
        $active = '/<[^>]*\bon\w+\s*=[\s"\']*alert\(1\)|<[^>]*script:alert\(1\)|<script>alert\(1\)/i';
        $client = $this->makeClientUser();
        $cr = $this->makeCr(['status' => 'draft'], $this->makeProject($client->clientPic->client), $client);
        DB::table('change_requests')->where('id', $cr->id)->update(['deskripsi' => $payload]);

        foreach ([
            [$client, route('change-requests.edit', $cr)],
            [$client, route('change-requests.show', $cr)],
            [$this->makeUser('pmh'), route('pmh.review', $cr)],
            [$this->makeUser('presales'), route('presales.review', $cr)],
        ] as [$user, $url]) {
            // Draft hanya terlihat oleh klien; pihak internal melihatnya setelah diajukan.
            DB::table('change_requests')->where('id', $cr->id)->update(['status' => $user->isClient() ? 'draft' : 'diajukan']);
            $html = $this->actingAs($user)->get($url)->assertOk()->getContent();
            $this->assertDoesNotMatchRegularExpression($active, $html);
        }
    }

    public function test_editor_formatting_survives_sanitizing(): void
    {
        $html = '<h2>Judul</h2><p style="text-align: center">A <b>tebal</b> &amp; <u>garis</u></p><ul><li>satu</li></ul>'
            . '<table style="width:100%; border-collapse: collapse; margin: 10px 0;" border="1"><tbody><tr><td style="padding: 8px; border: 1px solid #CBD5E1;">Sel</td></tr></tbody></table>'
            . '<a href="https://contoh.test/a">tautan</a>';
        $clean = SafeHtml::clean($html);

        foreach (['<h2>Judul</h2>', 'text-align: center', '<b>tebal</b> &amp; <u>garis</u>', '<li>satu</li>', 'border-collapse: collapse', 'border: 1px solid #CBD5E1', 'href="https://contoh.test/a"'] as $expected) {
            $this->assertStringContainsString($expected, $clean);
        }
        $this->assertSame($clean, SafeHtml::clean($clean));
        $this->assertSame('5 &lt; 6 &amp; 7', SafeHtml::render('5 < 6 & 7'));
        $this->assertGreaterThan(50000, strlen(SafeHtml::clean('<p>' . str_repeat('kata ', 12000) . '</p>')));
    }

    // ── 6. CSRF ──

    public function test_csrf_protection_is_active_and_state_changes_need_post(): void
    {
        // Laravel melewati cek CSRF saat env "testing", jadi env diganti sementara.
        $user = $this->makeUser('pmh', ['can_act_as_pm' => true]);
        $this->app['env'] = 'local';
        $this->post('/login', ['email' => $user->email, 'password' => 'password'])->assertStatus(419);
        $this->actingAs($user)->post('/logout')->assertStatus(419);
        $this->app['env'] = 'testing';

        $this->get('/logout')->assertMethodNotAllowed();
        $this->get('/switch-role')->assertMethodNotAllowed();
        $this->assertAuthenticated();
    }

    // ── 7. Mass assignment ──

    public function test_profile_password_form_cannot_change_role(): void
    {
        $user = $this->makeUser('pm');

        $this->actingAs($user)->post(route('profile.password'), [
            'old_password' => 'password', 'password' => 'PasswordBaru1', 'role' => 'admin', 'can_act_as_pm' => 1,
        ])->assertSessionHasNoErrors();
        $this->assertSame('pm', $user->fresh()->role);
    }

    // ── 8. Penyadapan transmisi ──

    public function test_https_is_forced_when_enabled(): void
    {
        $this->get('http://localhost/login')->assertOk()
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('X-Frame-Options', 'SAMEORIGIN')
            ->assertHeaderMissing('Strict-Transport-Security');

        config(['security.force_https' => true]);
        $this->get('http://localhost/login?a=1')->assertRedirect('https://localhost/login?a=1');
        $this->get('https://localhost/login')->assertOk()->assertHeader('Strict-Transport-Security');
        $this->get('http://localhost/up')->assertOk();
    }

    // ── 9. Jejak perubahan status ──

    public function test_every_status_change_is_recorded_with_actor(): void
    {
        $client = $this->makeClientUser();
        $pm = $this->makeUser('pm', ['name' => 'PM Jejak']);
        $pmh = $this->makeUser('pmh', ['name' => 'Kepala Jejak']);
        $project = $this->makeProject($client->clientPic->client, $pm);

        $this->actingAs($client)->post(route('change-requests.store'), ['project_id' => $project->id, 'judul' => 'CR Jejak', 'deskripsi' => 'Isi', 'cr_owner' => 'PIC', 'request_date' => now()->addMonth()->toDateString()]);
        $cr = ChangeRequest::where('judul', 'CR Jejak')->firstOrFail();
        $analysis = ['mindesk_analisis' => 1, 'mindesk_development' => 1, 'mindesk_testing' => 1, 'solution_paper_required' => 0];
        $this->actingAs($pm)->post(route('change-requests.analysis', $cr), $analysis);
        $this->actingAs($pmh)->post(route('pmh.decision', $cr), ['action' => 'reject', 'catatan_approval' => 'Alasan internal']);
        $this->actingAs($pm)->post(route('change-requests.analysis', $cr), $analysis);
        $this->actingAs($pmh)->post(route('pmh.decision', $cr), ['action' => 'approve']);

        $rows = $cr->statusHistories()->get();
        $this->assertSame(
            [[null, 'diajukan'], ['diajukan', 'awaiting_pmh'], ['awaiting_pmh', 'ditolak'], ['ditolak', 'awaiting_pmh'], ['awaiting_pmh', 'validated']],
            $rows->map(fn ($r) => [$r->from_status, $r->to_status])->all()
        );
        $this->assertSame([$client->id, $pm->id, $pmh->id, $pm->id, $pmh->id], $rows->pluck('user_id')->map(fn ($id) => (int) $id)->all());
        $this->assertSame('Alasan internal', $rows[2]->note);
        $this->assertNotNull($rows[2]->created_at);
        $this->assertSame('127.0.0.1', $rows[2]->ip_address);

        $this->actingAs($pmh)->get(route('pmh.review', $cr))->assertSee('Riwayat Status CR')->assertSee('Alasan internal');
        $this->actingAs($client)->get(route('change-requests.show', $cr))->assertSee('Riwayat Status CR')->assertSee('Kepala Jejak');
    }

    public function test_progress_note_is_archived_and_unchanged_status_is_not(): void
    {
        $pm = $this->makeUser('pm');
        $cr = $this->makeCr(['status' => 'development'], $this->makeProject($this->makeClient(), $pm));
        $url = route('change-requests.sequential-status', $cr);

        $this->actingAs($pm)->post($url, ['status' => 'development']);
        $this->assertSame(1, $cr->statusHistories()->count());
        $this->post($url, ['status' => 'development', 'catatan_status' => 'Baru 40%']);
        $this->post($url, ['status' => 'sit', 'catatan_status' => 'Siap uji']);

        $this->assertSame([null, 'Baru 40%', 'Siap uji'], $cr->statusHistories()->pluck('note')->all());
    }

    public function test_history_survives_deletion_and_is_immutable(): void
    {
        $admin = $this->makeUser('admin');
        $client = $this->makeClientUser();
        $cr = $this->makeCr(['status' => 'draft'], $this->makeProject($client->clientPic->client), $client);
        $viaClient = $this->makeCr(['status' => 'uat'], $cr->project, $client);

        $this->actingAs($client)->delete(route('change-requests.destroy', $cr));
        $this->actingAs($admin)->delete(route('admin.clients.destroy', $client->clientPic->client_id))->assertSessionHas('success');

        foreach ([$cr, $viaClient] as $deleted) {
            $this->assertDatabaseMissing('change_requests', ['id' => $deleted->id]);
            $this->assertDatabaseHas('change_request_status_histories', ['kode_cr' => $deleted->kode_cr, 'to_status' => 'dihapus']);
        }

        $this->expectException(\LogicException::class);
        ChangeRequestStatusHistory::first()->update(['to_status' => 'golive']);
    }
}
