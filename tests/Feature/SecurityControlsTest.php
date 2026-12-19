<?php

namespace Tests\Feature;

use App\Models\ChangeRequest;
use App\Models\ChangeRequestStatusHistory;
use App\Models\User;
use App\Providers\AppServiceProvider;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Env;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\CreatesCrFixtures;
use Tests\TestCase;

/**
 * Kontrol autentikasi, validasi, konfigurasi, dan accounting. Melengkapi SecurityHardeningTest
 * (brute-force, reset password, XSS, CSRF, HTTPS) dan SecurityAccessControlTest (hak akses).
 */
class SecurityControlsTest extends TestCase
{
    use RefreshDatabase, CreatesCrFixtures;

    // ── Autentikasi ──

    public function test_password_is_hashed_however_it_is_assigned(): void
    {
        foreach (['RahasiaBiasa1', Hash::make('RahasiaBiasa1')] as $value) {
            $stored = DB::table('users')->where('id', $this->makeUser('pm', ['password' => $value])->id)->value('password');
            $this->assertNotSame('RahasiaBiasa1', $stored);
            $this->assertTrue(Hash::check('RahasiaBiasa1', $stored));
        }
        $this->assertArrayNotHasKey('password', $this->makeUser('pm')->toArray());
    }

    public function test_session_id_changes_on_login_and_session_is_destroyed_on_logout(): void
    {
        $user = $this->makeUser('pm');
        $this->get('/login');
        $before = session()->getId();

        $this->post('/login', ['email' => $user->email, 'password' => 'password'])->assertRedirect(route('dashboard'));
        $loggedIn = session()->getId();
        $this->assertNotSame($before, $loggedIn);

        session(['data_sesi' => 'x']);
        $token = csrf_token();
        $this->post('/logout')->assertRedirect(route('login'));
        $this->assertGuest();
        $this->assertNotSame($loggedIn, session()->getId());
        $this->assertNotSame($token, csrf_token());
        $this->assertNull(session('data_sesi'));
    }

    public function test_deactivated_employee_cannot_log_in(): void
    {
        $user = $this->makeUser('pm');
        \App\Models\Pegawai::create([
            'user_id' => $user->id, 'nip' => 'NIP-1', 'name' => $user->name, 'position' => 'PM', 'role' => 'pm', 'is_active' => false,
        ]);

        $this->post('/login', ['email' => $user->email, 'password' => 'password'])->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    public function test_non_text_credentials_are_rejected(): void
    {
        $user = $this->makeUser('pm');
        $this->post('/login', ['email' => $user->email, 'password' => ['password']])->assertSessionHasErrors('password');
        $this->post('/login', ['email' => [$user->email], 'password' => 'password'])->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    public function test_passwords_never_reach_the_log(): void
    {
        $path = storage_path('framework/testing/keamanan.log');
        File::delete($path);
        config(['logging.default' => 'single', 'logging.channels.single.path' => $path]);
        Log::forgetChannel('single');

        $user = $this->makeUser('pm');
        $admin = $this->makeUser('admin');
        $this->post('/login', ['email' => $user->email, 'password' => 'SalahRahasia1']);

        // Kegagalan database saat akun dibuat: pesan error-nya memuat hash password.
        $failing = fn () => throw new \RuntimeException('Simulasi gangguan');
        User::created($failing);
        $this->actingAs($admin)->post(route('admin.pegawai.store'), $this->pegawaiPayload(['password' => 'RahasiaBaru1']))->assertSessionHas('error');
        try {
            DB::table('users')->insert(['name' => 'x', 'email' => $user->email, 'role' => 'pm', 'password' => $hash = Hash::make('RahasiaLain1')]);
        } catch (QueryException $e) {
            report($e);
        }

        $log = File::get($path);
        File::delete($path);
        $this->assertStringContainsString('Simulasi gangguan', $log);
        $this->assertStringContainsString('[disamarkan]', $log);
        foreach (['SalahRahasia1', 'RahasiaBaru1', 'RahasiaLain1', $hash] as $secret) {
            $this->assertStringNotContainsString($secret, $log);
        }
    }

    public function test_failed_forms_do_not_keep_passwords_in_the_session(): void
    {
        $admin = $this->makeUser('admin');

        $this->actingAs($admin)->post(route('admin.clients.store'), [
            'company' => 'PT Uji', 'pics' => [['name' => 'PIC Uji', 'email' => 'bukan-email', 'password' => 'RahasiaPic1']],
        ])->assertSessionHasErrors();
        $this->assertSame('PIC Uji', session('_old_input.pics.0.name'));
        $this->assertStringNotContainsString('RahasiaPic1', serialize(session()->all()));

        $this->post(route('profile.password'), ['old_password' => 'RahasiaLama1', 'password' => 'x'])->assertSessionHasErrors();
        $this->assertStringNotContainsString('RahasiaLama1', serialize(session()->all()));
    }

    public function test_database_errors_are_not_shown_to_the_user(): void
    {
        User::created(fn () => throw new \RuntimeException('SQLSTATE rahasia internal'));

        $this->actingAs(User::withoutEvents(fn () => $this->makeUser('admin')))
            ->post(route('admin.pegawai.store'), $this->pegawaiPayload())->assertSessionHas('error');
        $this->assertStringNotContainsString('SQLSTATE', session('error'));
    }

    private function pegawaiPayload(array $extra = []): array
    {
        return $extra + [
            'nip' => 'NIP-9', 'name' => 'Pegawai Uji', 'email' => 'pegawai.uji@contoh.test', 'phone' => '0812',
            'divisi' => 'PMO', 'role' => 'pm',
        ];
    }

    public function test_reset_link_uses_app_url_even_when_the_host_header_is_forged(): void
    {
        Notification::fake();
        $user = $this->makeUser('pm');
        config(['app.url' => 'https://cr.contoh.test', 'security.force_https' => true]);
        $this->app['env'] = 'staging';
        (new AppServiceProvider($this->app))->boot();
        $this->app['env'] = 'testing';

        $this->post('https://jahat.test/forgot-password', ['email' => $user->email])->assertSessionHas('status');
        Notification::assertSentTo($user, ResetPassword::class, fn ($n) => str_starts_with($n->toMail($user)->actionUrl, 'https://cr.contoh.test/reset-password/'));
    }

    // ── Validasi ──

    public function test_sort_column_outside_the_allowlist_is_ignored(): void
    {
        $this->makeCr();
        foreach (['password', 'judul; DROP TABLE users', '(SELECT 1)', ['judul']] as $sort) {
            DB::enableQueryLog();
            $this->actingAs($this->makeUser('pm'))->get(route('change-requests.index', ['sort' => $sort, 'dir' => 'desc; --']))->assertOk();
            $this->actingAs($this->makeUser('pmh'))->get(route('pmh.outstanding-payment', ['sort' => $sort, 'dir' => 'x']))->assertOk();
            $sql = strtolower(implode("\n", array_column(DB::getQueryLog(), 'query')));
            DB::flushQueryLog();
            $this->assertStringNotContainsString('drop table', $sql);
            $this->assertStringNotContainsString('order by "password"', $sql);
        }
    }

    public function test_unescaped_blade_output_always_passes_a_sanitizer(): void
    {
        foreach ($this->bladeFiles() as $name => $source) {
            preg_match_all('/\{!!(.*?)!!\}/s', $source, $matches);
            foreach ($matches[1] as $expression) {
                $this->assertMatchesRegularExpression('/^\s*(\\\\?App\\\\Support\\\\SafeHtml::render\(|nl2br\(e\()/', $expression, $name);
            }
        }
    }

    public function test_every_modifying_form_has_a_csrf_token(): void
    {
        $forms = 0;
        foreach ($this->bladeFiles() as $name => $source) {
            preg_match_all('/<form\b(?:[^>"\']|"[^"]*"|\'[^\']*\')*>.*?<\/form>/is', $source, $matches);
            foreach ($matches[0] as $form) {
                if (preg_match('/method\s*=\s*["\']?post/i', $form)) {
                    $forms++;
                    $this->assertMatchesRegularExpression('/@csrf|csrf_field\(|name="_token"/', $form, $name);
                }
            }
        }
        $this->assertGreaterThan(10, $forms);
        $this->assertSame([], app(ValidateCsrfToken::class)->getExcludedPaths());
    }

    /** @return array<string, string> */
    private function bladeFiles(): array
    {
        $files = [];
        foreach (File::allFiles(resource_path('views')) as $file) {
            $files[$file->getRelativePathname()] = $file->getContents();
        }

        return $files;
    }

    public static function badFiles(): array
    {
        return [
            'PHP bernama .pdf' => ['dokumen.pdf', '<?php echo 1; ?>'],
            'HTML bernama .pdf' => ['dokumen.pdf', '<html><script>alert(1)</script></html>'],
            'PDF bernama .php' => ['shell.php', "%PDF-1.4\n%%EOF"],
            'lebih dari 5 MB' => ['besar.pdf', "%PDF-1.4\n" . 'BESAR'],
        ];
    }

    /** Isi berkas diperiksa dari byte aslinya, jadi berkas dibuat sungguhan (bukan UploadedFile::fake). */
    #[DataProvider('badFiles')]
    public function test_dangerous_or_oversized_uploads_are_rejected(string $name, string $content): void
    {
        $path = tempnam(sys_get_temp_dir(), 'uji');
        file_put_contents($path, str_ends_with($content, 'BESAR') ? str_pad($content, 5 * 1024 * 1024 + 2048, 'x') : $content);
        $client = $this->makeClientUser();
        $project = $this->makeProject($client->clientPic->client);

        $this->actingAs($client)->post(route('change-requests.store'), [
            'project_id' => $project->id, 'judul' => 'CR Berkas', 'action' => 'draft',
            'dokumen_cr' => new UploadedFile($path, $name, 'application/pdf', null, true),
        ])->assertSessionHasErrors('dokumen_cr');
        $this->assertDatabaseMissing('change_requests', ['judul' => 'CR Berkas']);
        @unlink($path);
    }

    // ── Konfigurasi ──

    public function test_staging_and_production_configuration_is_secure_by_default(): void
    {
        $load = function (string $environment, string $file): array {
            $keys = ['APP_ENV' => $environment, 'APP_DEBUG' => 'true'];
            $saved = [];
            foreach ($keys as $key => $value) {
                $saved[$key] = [$_SERVER[$key] ?? null, $_ENV[$key] ?? null, getenv($key)];
                $_SERVER[$key] = $_ENV[$key] = $value;
                putenv("{$key}={$value}");
            }
            Env::enablePutenv();
            try {
                return require config_path($file . '.php');
            } finally {
                foreach ($saved as $key => [$server, $env, $process]) {
                    if ($server === null) { unset($_SERVER[$key]); } else { $_SERVER[$key] = $server; }
                    if ($env === null) { unset($_ENV[$key]); } else { $_ENV[$key] = $env; }
                    putenv($process === false ? $key : "{$key}={$process}");
                }
                Env::enablePutenv();
            }
        };

        foreach (['staging', 'production'] as $environment) {
            $this->assertFalse($load($environment, 'app')['debug']);
            $this->assertTrue($load($environment, 'security')['force_https']);
            $session = $load($environment, 'session');
            $this->assertTrue($session['secure']);
            $this->assertTrue($session['http_only']);
            $this->assertSame('lax', $session['same_site']);
        }
        $this->assertTrue($load('local', 'app')['debug']);
        $this->assertFalse($load('local', 'security')['force_https']);
    }

    public function test_session_cookie_and_security_headers_on_https(): void
    {
        config(['security.force_https' => true, 'session.secure' => true]);

        $response = $this->get('https://localhost/login')->assertOk()
            ->assertHeader('X-Frame-Options', 'SAMEORIGIN')
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin')
            ->assertHeader('Strict-Transport-Security', 'max-age=31536000');
        $cookie = collect($response->headers->getCookies())->first(fn ($c) => $c->getName() === config('session.cookie'));
        $this->assertTrue($cookie->isSecure());
        $this->assertTrue($cookie->isHttpOnly());
    }

    // ── Accounting ──

    public function test_status_change_records_role_ip_and_time(): void
    {
        $dual = $this->makeUser('pmh', ['can_act_as_pm' => true]);
        $cr = $this->makeCr(['status' => 'development'], $this->makeProject($this->makeClient(), $dual));

        $this->actingAs($dual)->withSession(['active_role' => 'pm'])->withServerVariables(['REMOTE_ADDR' => '10.1.2.3'])
            ->post(route('change-requests.update-status', $cr), ['status' => 'sit', 'catatan_status' => 'Siap SIT']);

        $row = $cr->statusHistories()->get()->last();
        $this->assertSame(['development', 'sit', $dual->id, 'pm', 'Siap SIT', '10.1.2.3'], [
            $row->from_status, $row->to_status, (int) $row->user_id, $row->user_role, $row->note, $row->ip_address,
        ]);
        $this->assertEqualsWithDelta(now()->timestamp, $row->created_at->timestamp, 60);
    }

    public function test_status_rolls_back_when_history_cannot_be_written(): void
    {
        $cr = $this->makeCr(['status' => 'development']);
        ChangeRequestStatusHistory::creating(fn () => throw new \RuntimeException('Riwayat gagal'));

        try {
            $cr->update(['status' => 'sit']);
            $this->fail('Seharusnya gagal.');
        } catch (\RuntimeException) {
            $this->assertSame('development', ChangeRequest::find($cr->id)->status);
        } finally {
            ChangeRequestStatusHistory::flushEventListeners();
            ChangeRequestStatusHistory::clearBootedModels();
        }
    }

    public static function tampering(): array
    {
        return [
            'update massal' => [fn () => ChangeRequestStatusHistory::query()->update(['note' => 'palsu'])],
            'delete massal' => [fn () => ChangeRequestStatusHistory::query()->delete()],
            'ganti pelaku' => [fn () => DB::table('change_request_status_histories')->update(['user_id' => null])],
            'saveQuietly' => [fn () => tap(ChangeRequestStatusHistory::first())->forceFill(['user_name' => 'palsu'])->saveQuietly()],
            'truncate' => [fn () => DB::statement('TRUNCATE change_request_status_histories')],
        ];
    }

    #[DataProvider('tampering')]
    public function test_history_cannot_be_changed_even_when_bypassing_the_model(\Closure $attack): void
    {
        $this->actingAs($this->makeUser('admin'));
        $this->makeCr();
        $before = DB::table('change_request_status_histories')->get()->toArray();

        try {
            DB::transaction($attack);
            $this->fail('Riwayat berhasil diubah.');
        } catch (QueryException $e) {
            $this->assertStringContainsString('tidak boleh diubah atau dihapus', $e->getMessage());
        }
        $this->assertEquals($before, DB::table('change_request_status_histories')->get()->toArray());
    }

    public function test_no_route_can_modify_status_history(): void
    {
        foreach (app('router')->getRoutes() as $route) {
            $this->assertDoesNotMatchRegularExpression('/histor|riwayat/i', $route->uri());
        }
    }
}
