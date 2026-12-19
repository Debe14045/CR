<?php

namespace Tests\Feature;

use App\Models\Project;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesCrFixtures;
use Tests\TestCase;

/**
 * Halaman-halaman klien (Draft, Ajukan CR, Semua CR) dirender dengan data skema terbaru.
 */
class ClientFigmaAlignmentTest extends TestCase
{
    use RefreshDatabase, CreatesCrFixtures;

    private User $client;
    private Project $project;

    protected function setUp(): void
    {
        parent::setUp();

        $company = $this->makeClient('PT Mitra Figma');
        $this->client = $this->makeClientUser($company, ['name' => 'Klien Figma']);
        $this->project = $this->makeProject($company, null, ['nama_proyek' => 'Aplikasi Mobile Banking']);
    }

    public function test_draft_cr_view_lists_client_drafts(): void
    {
        $this->makeCr(['judul' => 'Draft Fitur SSO', 'status' => 'draft'], $this->project, $this->client);
        $this->makeCr(['judul' => 'CR Sudah Diajukan', 'status' => 'diajukan'], $this->project, $this->client);

        $this->actingAs($this->client)->get('/change-requests?view=draft')
            ->assertOk()
            ->assertSee('Draft Fitur SSO')
            ->assertDontSee('CR Sudah Diajukan');
    }

    public function test_ajukan_cr_view_shows_client_company_and_projects(): void
    {
        $this->actingAs($this->client)->get('/change-requests/create')
            ->assertOk()
            ->assertSee('PT Mitra Figma')
            ->assertSee('Aplikasi Mobile Banking')
            ->assertSee('name="cr_owner"', false);
    }

    public function test_client_semua_cr_view_shows_project_name(): void
    {
        $this->makeCr(['judul' => 'CR Notifikasi Push', 'status' => 'uat'], $this->project, $this->client);

        $this->actingAs($this->client)->get('/change-requests?view=total')
            ->assertOk()
            ->assertSee('CR Notifikasi Push')
            ->assertSee('Aplikasi Mobile Banking');
    }

    public function test_client_title_changes_dynamically_with_status_filter(): void
    {
        $this->actingAs($this->client)->get('/change-requests?view=total')
            ->assertOk()
            ->assertSee('Pantau seluruh permintaan perubahan Anda');

        $expected = [
            'development' => 'Develop',
            'uat' => 'UAT',
            'golive' => 'Go-Live',
        ];

        foreach ($expected as $status => $title) {
            $this->actingAs($this->client)->get('/change-requests?view=total&status=' . $status)
                ->assertOk()
                ->assertSee('Pantau seluruh permintaan perubahan berstatus ' . $title);
        }
    }
}
