<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesCrFixtures;
use Tests\TestCase;

class AuthScreensTest extends TestCase
{
    use RefreshDatabase, CreatesCrFixtures;

    public function test_login_screen_renders_form(): void
    {
        $this->get('/login')
            ->assertOk()
            ->assertSee('Login - PT. ITPI Technology')
            ->assertSee('itpi_logo')
            ->assertSee('action="' . route('login') . '"', false)
            ->assertSee('name="email"', false)
            ->assertSee('name="password"', false);
    }

    public function test_invalid_credentials_are_rejected(): void
    {
        $user = $this->makeUser('pm');

        $this->from('/login')->post('/login', ['email' => $user->email, 'password' => 'keliru'])
            ->assertRedirect('/login')
            ->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    public function test_inactive_employee_cannot_login(): void
    {
        $user = $this->makeUser('pm');
        \App\Models\Pegawai::create([
            'user_id' => $user->id,
            'nip' => 'NIP-INACTIVE',
            'name' => $user->name,
            'position' => 'Project Manager',
            'role' => 'pm',
            'is_active' => false,
        ]);

        $this->post('/login', ['email' => $user->email, 'password' => 'password'])
            ->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    public function test_authenticated_user_is_redirected_to_role_dashboard(): void
    {
        $user = $this->makeUser('presales');

        $this->post('/login', ['email' => $user->email, 'password' => 'password'])
            ->assertRedirect(route('dashboard'));
        $this->get(route('dashboard'))->assertRedirect(route('presales.dashboard'));
    }
}
