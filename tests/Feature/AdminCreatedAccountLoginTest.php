<?php

namespace Tests\Feature;

use App\Models\Pegawai;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\Concerns\CreatesCrFixtures;
use Tests\TestCase;

/**
 * Email yang dimasukkan admin (pegawai maupun PIC klien) harus langsung bisa dipakai login,
 * apa pun kapitalisasi / spasi yang diketik.
 */
class AdminCreatedAccountLoginTest extends TestCase
{
    use RefreshDatabase, CreatesCrFixtures;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = $this->makeUser('admin');
    }

    private function assertCanLogin(string $email, string $password, string $dashboardRoute): void
    {
        $this->post('/login', ['email' => $email, 'password' => $password])->assertRedirect(route('dashboard'));
        $this->assertAuthenticated();
        $this->get(route('dashboard'))->assertRedirect(route($dashboardRoute));
        $this->post('/logout');
    }

    /** Password awal acak ditampilkan sekali ke admin lewat pesan sukses. */
    private function generatedPasswordFor(string $email): string
    {
        $this->assertSame(1, preg_match('/' . preg_quote($email, '/') . ': ([A-Za-z0-9]{12})/', (string) session('success'), $m));

        return $m[1];
    }

    private function pegawaiPayload(array $overrides = []): array
    {
        return array_merge([
            'nip' => 'NIP-001',
            'name' => 'Budi Santoso',
            'divisi' => 'IT',
            'phone' => '08123456789',
            'email' => '  Budi.Santoso@ITPI.co.id ',
            'role' => 'pm',
        ], $overrides);
    }

    public function test_new_pegawai_email_can_login_immediately_with_generated_password(): void
    {
        $this->actingAs($this->admin)->post(route('admin.pegawai.store'), $this->pegawaiPayload())
            ->assertRedirect(route('admin.pegawai.index'))
            ->assertSessionHas('success');
        $password = $this->generatedPasswordFor('budi.santoso@itpi.co.id');
        $this->post('/logout');

        $this->assertDatabaseHas('users', ['email' => 'budi.santoso@itpi.co.id', 'role' => 'pm']);

        $this->assertCanLogin('budi.santoso@itpi.co.id', $password, 'pm.dashboard');
        $this->assertCanLogin('BUDI.SANTOSO@itpi.CO.ID', $password, 'pm.dashboard');
    }

    public function test_new_pegawai_with_custom_password_can_login(): void
    {
        $this->actingAs($this->admin)->post(route('admin.pegawai.store'), $this->pegawaiPayload([
            'role' => 'presales',
            'password' => 'rahasia123',
        ]))->assertSessionHas('success');
        $this->post('/logout');

        $this->assertCanLogin('budi.santoso@itpi.co.id', 'rahasia123', 'presales.dashboard');
    }

    public function test_changed_pegawai_email_is_used_for_login(): void
    {
        $this->actingAs($this->admin)->post(route('admin.pegawai.store'), $this->pegawaiPayload())->assertSessionHas('success');
        $password = $this->generatedPasswordFor('budi.santoso@itpi.co.id');
        $pegawai = Pegawai::where('nip', 'NIP-001')->firstOrFail();

        $this->actingAs($this->admin)->put(route('admin.pegawai.update', $pegawai), $this->pegawaiPayload([
            'email' => 'Budi.Baru@ITPI.co.id',
        ]))->assertSessionHas('success');
        $this->post('/logout');

        $this->assertCanLogin('budi.baru@itpi.co.id', $password, 'pm.dashboard');

        $this->post('/login', ['email' => 'budi.santoso@itpi.co.id', 'password' => $password]);
        $this->assertGuest();
    }

    public function test_pegawai_without_account_gets_login_when_role_is_assigned(): void
    {
        $this->actingAs($this->admin)->post(route('admin.pegawai.store'), $this->pegawaiPayload(['role' => null]))
            ->assertSessionHas('success');
        $pegawai = Pegawai::where('nip', 'NIP-001')->firstOrFail();
        $this->assertNull($pegawai->user_id);

        $this->actingAs($this->admin)->put(route('admin.pegawai.update', $pegawai), $this->pegawaiPayload(['role' => 'pmh']))
            ->assertSessionHas('success');
        $password = $this->generatedPasswordFor('budi.santoso@itpi.co.id');
        $this->post('/logout');

        $this->assertCanLogin('budi.santoso@itpi.co.id', $password, 'pmh.dashboard');
    }

    public function test_pegawai_email_must_be_unique_regardless_of_case(): void
    {
        $this->makeUser('pm', ['email' => 'budi.santoso@itpi.co.id']);

        $this->actingAs($this->admin)->post(route('admin.pegawai.store'), $this->pegawaiPayload())
            ->assertSessionHasErrors(['email' => 'Email ini sudah terdaftar di sistem. Gunakan email lain.']);
    }

    public function test_new_client_pic_emails_can_login_immediately(): void
    {
        $this->actingAs($this->admin)->post(route('admin.clients.store'), [
            'company' => 'PT Maju Bersama',
            'pics' => [
                ['role_type' => 'marketing', 'name' => 'Rina', 'email' => ' Rina@MajuBersama.co.id', 'phone' => '0811'],
                ['role_type' => 'procurement', 'name' => 'Tono', 'email' => 'tono@majubersama.co.id', 'phone' => '0812', 'password' => 'tono12345'],
                ['role_type' => 'it', 'name' => 'Sari', 'email' => 'SARI@majubersama.co.id', 'phone' => '0813'],
            ],
        ])->assertRedirect(route('admin.clients.index'))->assertSessionHas('success');
        $rina = $this->generatedPasswordFor('rina@majubersama.co.id');
        $sari = $this->generatedPasswordFor('sari@majubersama.co.id');
        $this->assertNotSame($rina, $sari);
        $this->assertStringNotContainsString('tono12345', session('success'));
        $this->post('/logout');

        $this->assertCanLogin('rina@majubersama.co.id', $rina, 'client.dashboard');
        $this->assertCanLogin('tono@majubersama.co.id', 'tono12345', 'client.dashboard');
        $this->assertCanLogin('Sari@MajuBersama.co.id', $sari, 'client.dashboard');
    }

    public function test_client_pic_emails_must_be_distinct_and_unused(): void
    {
        $this->makeUser('pm', ['email' => 'dipakai@maju.co.id']);

        $this->actingAs($this->admin)->post(route('admin.clients.store'), [
            'company' => 'PT Maju',
            'pics' => [
                ['role_type' => 'marketing', 'name' => 'A', 'email' => 'sama@maju.co.id', 'phone' => '0811'],
                ['role_type' => 'procurement', 'name' => 'B', 'email' => 'SAMA@maju.co.id', 'phone' => '0812'],
                ['role_type' => 'it', 'name' => 'C', 'email' => 'Dipakai@Maju.co.id', 'phone' => '0813'],
            ],
        ])->assertSessionHasErrors(['pics.1.email', 'pics.2.email']);

        $this->assertDatabaseMissing('clients', ['company' => 'PT Maju']);
    }

    public function test_legacy_mixed_case_email_still_logs_in(): void
    {
        $user = $this->makeUser('presales');
        DB::table('users')->where('id', $user->id)->update([
            'email' => 'Legacy.User@ITPI.co.id',
            'password' => Hash::make('password'),
        ]);

        $this->assertCanLogin('legacy.user@itpi.co.id', 'password', 'presales.dashboard');
    }
}
