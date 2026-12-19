<?php

namespace Tests\Feature;

use App\Models\Notification;
use App\Models\Pegawai;
use App\Models\Project;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Tests\Concerns\CreatesCrFixtures;
use Tests\TestCase;

/**
 * RBAC (OWASP A01): setiap route diuji terhadap lima peran. Route baru yang belum
 * didaftarkan di sini membuat test gagal, sehingga tidak ada yang terlewat.
 * Daftar ini juga sumber docs/keamanan/MATRIKS_HAK_AKSES.md.
 */
class SecurityAccessControlTest extends TestCase
{
    use RefreshDatabase, CreatesCrFixtures;

    private const ROLES = ['admin', 'client', 'pm', 'pmh', 'presales'];

    /** Bisa dibuka tanpa login. */
    private const PUBLIC_ROUTES = [
        'GET /', 'GET login', 'POST login', 'POST logout', 'GET up',
        'GET forgot-password', 'POST forgot-password', 'GET reset-password/{token}', 'POST reset-password',
    ];

    /**
     * Peran yang lolos pemeriksaan akses. Data uji: CR berstatus `validated` milik perusahaan klien,
     * dengan PM penanggung jawab. Awalan menutupi semua route di bawahnya.
     */
    private const PREFIXES = [
        'admin/' => ['admin'],
        'master/' => ['admin'],
        'client/' => ['client'],
        'pm/' => ['pm'],
        'pmh/' => ['pmh'],
        'presales/' => ['presales'],
    ];

    private const ROUTES = [
        'GET dashboard' => self::ROLES,
        'GET change-requests' => self::ROLES,
        'GET change-requests/create' => ['admin', 'client', 'pm'],
        'POST change-requests' => ['admin', 'client', 'pm'],
        'GET change-requests/export/excel' => self::ROLES,
        'GET change-requests/export/pdf' => ['admin', 'pm', 'pmh', 'presales'],
        'GET change-requests/{changeRequest}' => self::ROLES,
        'GET change-requests/{changeRequest}/edit' => ['admin'],
        'PUT change-requests/{changeRequest}' => ['admin'],
        'DELETE change-requests/{changeRequest}' => ['admin'],
        'GET change-requests/{changeRequest}/initial-file' => self::ROLES,
        'GET change-requests/{changeRequest}/files/{type}' => self::ROLES,
        'POST change-requests/{changeRequest}/analysis' => ['admin', 'pm'],
        'POST change-requests/{changeRequest}/quotation' => ['admin', 'presales'],
        'POST change-requests/{changeRequest}/quotation/save' => ['admin', 'presales'],
        'POST change-requests/{changeRequest}/quotation/client' => ['admin', 'client'],
        'POST change-requests/{changeRequest}/approve-pmh' => ['pmh'],
        'POST change-requests/{changeRequest}/status' => ['admin', 'pm', 'pmh'],
        'POST change-requests/{changeRequest}/sequential-status' => ['admin', 'pm', 'pmh'],
        'GET dev-board' => ['admin', 'pm', 'pmh'],
        'POST invoices/{invoice}/issue' => ['admin', 'presales'],
        'GET invoices/{invoice}/pdf' => self::ROLES,
        'POST invoices/{invoice}/documents' => ['admin', 'presales'],
        'GET invoices/{invoice}/documents/{type}' => self::ROLES,
        'POST switch-role' => [],
        'GET profile' => self::ROLES,
        'GET profile/view' => self::ROLES,
        'POST profile/password' => self::ROLES,
        'GET notifications' => self::ROLES,
        'GET notifications/{id}/go' => self::ROLES,
        'POST notifications/mark-all-read' => self::ROLES,
        'POST notifications/clear-read' => self::ROLES,
        'POST notifications/{id}/read' => self::ROLES,
        'DELETE notifications/{id}' => self::ROLES,
    ];

    /** @return array<string, \Illuminate\Routing\Route> */
    private static function registeredRoutes(): array
    {
        $routes = [];
        foreach (Route::getRoutes() as $route) {
            $routes[$route->methods()[0] . ' ' . $route->uri()] = $route;
        }

        return $routes;
    }

    private static function allowedRoles(string $key): ?array
    {
        $uri = explode(' ', $key, 2)[1];
        foreach (self::PREFIXES as $prefix => $roles) {
            if (str_starts_with($uri, $prefix)) {
                return $roles;
            }
        }

        return self::ROUTES[$key] ?? null;
    }

    public function test_every_route_is_registered_in_the_access_matrix(): void
    {
        $routes = self::registeredRoutes();

        foreach ($routes as $key => $route) {
            if (in_array($key, self::PUBLIC_ROUTES, true)) {
                continue;
            }
            $this->assertNotNull(self::allowedRoles($key), "Route [{$key}] belum punya aturan akses.");
            foreach (['auth', 'active'] as $middleware) {
                $this->assertContains($middleware, $route->gatherMiddleware(), "Route [{$key}] tanpa middleware {$middleware}.");
            }
            $this->assertNotEmpty(
                array_filter($route->gatherMiddleware(), fn ($m) => is_string($m) && str_starts_with($m, 'role:')),
                "Route [{$key}] tanpa middleware role."
            );
        }

        foreach ([...self::PUBLIC_ROUTES, ...array_keys(self::ROUTES)] as $key) {
            $this->assertArrayHasKey($key, $routes, "Route [{$key}] ada di matriks tetapi tidak terdaftar.");
        }
    }

    public function test_every_route_enforces_the_access_matrix_for_five_roles(): void
    {
        $company = $this->makeClient();
        $users = ['client' => $this->makeClientUser($company)];
        foreach (['admin', 'pm', 'pmh', 'presales'] as $role) {
            $users[$role] = $this->makeUser($role);
        }

        $wrong = [];
        $number = 0;
        foreach (self::registeredRoutes() as $key => $route) {
            if (in_array($key, self::PUBLIC_ROUTES, true)) {
                continue;
            }
            [$method, $uri] = explode(' ', $key, 2);

            foreach ([...self::ROLES, 'tamu'] as $role) {
                // Data baru untuk tiap percobaan karena beberapa route menghapus atau mengubahnya.
                $number++;
                $project = Project::create([
                    'client_id' => $company->id, 'pm_id' => $users['pm']->id, 'kode_proyek' => "PRJ-{$number}", 'nama_proyek' => "Proyek {$number}",
                ]);
                $cr = $this->makeCr(['status' => 'validated'], $project, $users['client']);
                $invoice = $this->makeInvoice($cr, ['invoice_date' => now()]);
                $notification = Notification::create([
                    'user_id' => ($users[$role] ?? $users['admin'])->id, 'change_request_id' => $cr->id,
                    'title' => 'Uji', 'message' => 'Uji', 'type' => 'info', 'is_read' => false,
                ]);
                $url = '/' . strtr($uri, [
                    '{changeRequest}' => $cr->id, '{invoice}' => $invoice->id, '{id}' => $notification->id,
                    '{project}' => $project->id, '{client}' => $this->makeClient("PT Uji {$number}")->id, '{pegawai}' => Pegawai::create(['nip' => "NIP-{$number}", 'name' => 'Uji', 'role' => 'non_login', 'is_active' => true])->id,
                    '{type}' => str_starts_with($uri, 'invoices') ? 'gr' : 'dokumen_cr',
                ]);

                $this->app['auth']->forgetGuards();
                $this->flushSession();
                if ($role !== 'tamu') {
                    $this->actingAs($users[$role]->fresh());
                }
                $response = $this->call($method, $url);

                if ($role === 'tamu') {
                    if (!$response->isRedirect(route('login'))) {
                        $wrong[] = "{$key} untuk tamu: {$response->getStatusCode()}";
                    }
                    continue;
                }
                $allowed = in_array($role, self::allowedRoles($key) ?? [], true);
                if ($allowed === ($response->getStatusCode() === 403) || $response->getStatusCode() >= 500) {
                    $wrong[] = "{$key} untuk {$role}: {$response->getStatusCode()}, seharusnya " . ($allowed ? 'boleh' : '403');
                }
            }
        }

        $this->assertSame([], $wrong, implode("\n", $wrong));
    }

    public function test_missing_records_answer_403_not_404_to_unauthorised_roles(): void
    {
        foreach (['client', 'pm', 'pmh', 'presales'] as $role) {
            $this->actingAs($this->makeUser($role))->get('/admin/pegawai/999999/edit')->assertForbidden();
        }
        $this->actingAs($this->makeUser('admin'))->get('/admin/pegawai/999999/edit')->assertNotFound();
    }

    public function test_unknown_role_is_denied_by_default(): void
    {
        $cr = $this->makeCr();
        $user = $this->makeUser('pm');
        $user->role = 'programmer';

        foreach ([route('change-requests.index'), route('change-requests.export.excel'), route('change-requests.show', $cr)] as $url) {
            $this->actingAs($user)->get($url)->assertForbidden();
        }
    }

    // ── Klien hanya melihat CR perusahaannya ──

    public function test_client_gets_403_on_every_cr_and_invoice_route_of_another_company(): void
    {
        $foreign = $this->makeCr(['status' => 'draft', 'judul' => 'CR Perusahaan Lain']);
        $invoice = $this->makeInvoice($foreign, ['invoice_date' => now()]);
        $client = $this->makeClientUser();

        $checked = 0;
        foreach (self::registeredRoutes() as $key => $route) {
            [$method, $uri] = explode(' ', $key, 2);
            if (!str_contains($uri, '{changeRequest}') && !str_contains($uri, '{invoice}')) {
                continue;
            }
            $url = '/' . strtr($uri, ['{changeRequest}' => $foreign->id, '{invoice}' => $invoice->id, '{type}' => str_starts_with($uri, 'invoices') ? 'gr' : 'dokumen_cr']);
            $this->assertSame(403, $this->actingAs($client)->call($method, $url)->getStatusCode(), $key);
            $checked++;
        }
        $this->assertGreaterThan(12, $checked);

        $this->get(route('change-requests.export.pdf', ['id' => $foreign->id]))->assertForbidden();
        $this->get(route('change-requests.index', ['view' => 'draft']))->assertDontSee('CR Perusahaan Lain');
        $this->assertStringNotContainsString('CR Perusahaan Lain', $this->get(route('change-requests.export.excel'))->streamedContent());
    }

    public function test_drafts_are_hidden_from_other_internal_users_on_direct_url_and_export(): void
    {
        $author = $this->makeUser('pm');
        $cr = $this->makeCr(['status' => 'draft', 'judul' => 'Draft Rahasia'], null, $author);

        foreach (['pm', 'pmh', 'presales'] as $role) {
            $this->actingAs($this->makeUser($role))->get(route('change-requests.show', $cr))->assertForbidden();
            $this->get(route('change-requests.export.pdf', ['id' => $cr->id]))->assertForbidden();
            $this->assertStringNotContainsString('Draft Rahasia', $this->get(route('change-requests.export.excel'))->streamedContent());
        }
        $this->actingAs($author)->get(route('change-requests.show', $cr))->assertOk();
        $this->assertStringContainsString('Draft Rahasia', $this->get(route('change-requests.export.excel'))->streamedContent());
        $this->actingAs($this->makeUser('admin'))->get(route('change-requests.show', $cr))->assertOk();
    }

    // ── Peran aktif ──

    public function test_permissions_follow_the_active_role(): void
    {
        $dual = $this->makeUser('pmh', ['can_act_as_pm' => true]);
        $cr = $this->makeCr(['status' => 'awaiting_pmh'], $this->makeProject($this->makeClient(), $dual));

        $this->actingAs($dual)->get(route('pm.dashboard'))->assertForbidden();
        $this->get(route('change-requests.create'))->assertForbidden();
        $this->get(route('pmh.dashboard'))->assertOk();

        $this->post(route('switch.role'))->assertRedirect(route('dashboard'));
        $this->get(route('dashboard'))->assertRedirect(route('pm.dashboard'));
        $this->get(route('pm.dashboard'))->assertOk();
        $this->get(route('pmh.dashboard'))->assertForbidden();
        $this->get(route('pmh.outstanding-payment.export'))->assertForbidden();
        $this->post(route('change-requests.approve-pmh', $cr))->assertForbidden();
        $this->post(route('pmh.decision', $cr), ['action' => 'approve'])->assertForbidden();
        $this->assertSame('awaiting_pmh', $cr->fresh()->status);

        $this->post(route('switch.role'))->assertRedirect(route('dashboard'));
        $this->get(route('pmh.dashboard'))->assertOk();
    }

    public function test_only_eligible_users_can_switch_role(): void
    {
        foreach (['admin', 'client', 'pm', 'pmh', 'presales'] as $role) {
            $this->actingAs($this->makeUser($role))->post(route('switch.role'))->assertForbidden();
            $this->assertNull(session('active_role'));
        }
    }

    public function test_forged_or_stale_active_role_gives_no_access(): void
    {
        Notification::create([
            'user_id' => $this->makeUser('pmh')->id, 'target_role' => 'pmh', 'title' => 'Notifikasi Internal PMH',
            'message' => 'x', 'type' => 'info', 'is_read' => false,
        ]);
        $client = $this->makeClientUser();

        $this->actingAs($client)->withSession(['active_role' => 'pmh'])
            ->get(route('notifications.index'))->assertOk()->assertDontSee('Notifikasi Internal PMH');
        $this->get(route('pmh.dashboard'))->assertForbidden();
        $this->get(route('dashboard'))->assertRedirect(route('client.dashboard'));

        // Izin merangkap PM dicabut admin saat sesi masih dalam mode PM.
        $dual = $this->makeUser('pmh', ['can_act_as_pm' => true]);
        $this->actingAs($dual)->withSession(['active_role' => 'pm'])->get(route('pm.dashboard'))->assertOk();
        $dual->update(['can_act_as_pm' => false]);
        $this->actingAs($dual->fresh())->get(route('pm.dashboard'))->assertForbidden();
    }

    public function test_active_role_is_reset_on_login(): void
    {
        $user = $this->makeUser('pmh', ['can_act_as_pm' => true]);

        $this->withSession(['active_role' => 'pm'])->post('/login', ['email' => $user->email, 'password' => 'password']);
        $this->assertNull(session('active_role'));
    }

    // ── Notifikasi ──

    public function test_notifications_of_other_users_cannot_be_read_changed_or_deleted(): void
    {
        $owner = $this->makeClientUser();
        $make = fn (?string $role = null) => Notification::create([
            'user_id' => $owner->id, 'target_role' => $role, 'title' => 'Pesan Pribadi',
            'message' => 'x', 'type' => 'info', 'is_read' => false,
        ]);
        $notifications = [$make(), $make('client')];
        $this->actingAs($this->makeClientUser());

        foreach ($notifications as $n) {
            $this->get(route('notifications.index'))->assertDontSee('Pesan Pribadi');
            $this->get(route('notifications.go', $n->id))->assertNotFound();
            $this->post(route('notifications.markAsRead', $n->id))->assertNotFound();
            $this->delete(route('notifications.destroy', $n->id))->assertNotFound();
            $this->post(route('notifications.markAllRead'));
            $this->post(route('notifications.clearRead'));
            $this->assertFalse($n->fresh()->is_read);
        }
    }

    public function test_notification_redirect_never_leaves_the_application(): void
    {
        $user = $this->makeUser('pm');
        foreach (['https://jahat.test/dev-board?x=1', '//jahat.test/dev-board?x=1', '/\\jahat.test/dev-board?x=1', 'javascript:alert(1)'] as $url) {
            $n = Notification::create(['user_id' => $user->id, 'title' => 'x', 'message' => 'x', 'type' => 'info', 'action_url' => $url]);
            $location = $this->actingAs($user)->get(route('notifications.go', $n->id))->headers->get('Location');
            $this->assertMatchesRegularExpression('~^(http://localhost(/|$)|/(?![/\\\\]))~', $location, $url);
        }
    }

    // ── Dokumentasi ──

    /** Tabel route di MATRIKS_HAK_AKSES.md harus sama persis dengan aturan yang diuji di atas. */
    public function test_access_matrix_document_matches_the_tested_rules(): void
    {
        $rows = [];
        foreach (array_keys(self::registeredRoutes()) as $key) {
            if (in_array($key, self::PUBLIC_ROUTES, true)) {
                continue;
            }
            [$method, $uri] = explode(' ', $key, 2);
            $cells = array_map(fn ($role) => in_array($role, self::allowedRoles($key) ?? [], true) ? '✅' : '❌', self::ROLES);
            $rows[] = "| {$method} | `/{$uri}` | " . implode(' | ', $cells) . ' |';
        }
        sort($rows);

        preg_match('/<!-- route:mulai -->\n.*?\n\|[ :|-]+\|\n(.*?)\n<!-- route:selesai -->/s', str_replace("\r\n", "\n", file_get_contents(base_path('docs/keamanan/MATRIKS_HAK_AKSES.md'))), $match);
        $this->assertSame(implode("\n", $rows), $match[1] ?? '', 'Perbarui tabel route di MATRIKS_HAK_AKSES.md.');
    }
}
