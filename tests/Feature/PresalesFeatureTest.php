<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesCrFixtures;
use Tests\TestCase;

class PresalesFeatureTest extends TestCase
{
    use RefreshDatabase, CreatesCrFixtures;

    private User $presales;

    protected function setUp(): void
    {
        parent::setUp();
        $this->presales = $this->makeUser('presales', ['name' => 'Presales Demo']);
    }

    public function test_presales_pages_load(): void
    {
        $this->makeCr(['judul' => 'CR Siap Quotation', 'status' => 'validated', 'pmh_approved_at' => now()]);

        $this->actingAs($this->presales)->get(route('presales.dashboard'))->assertOk();
        $this->actingAs($this->presales)->get(route('presales.change-requests'))->assertOk()->assertSee('CR Siap Quotation');
        $this->actingAs($this->presales)->get(route('presales.persetujuan'))->assertOk();
        $this->actingAs($this->presales)->get(route('presales.development'))->assertOk();
        $this->actingAs($this->presales)->get(route('presales.golive'))->assertOk();
        $this->actingAs($this->presales)->get(route('presales.notifications'))->assertRedirect(route('notifications.index'));
    }

    public function test_status_filter_titles(): void
    {
        $titles = [
            'diajukan' => 'Pantau seluruh permintaan perubahan berstatus',
            'analisa' => 'Pantau seluruh permintaan perubahan berstatus',
            'development' => 'Pantau seluruh permintaan perubahan berstatus Develop',
            'golive' => 'Pantau seluruh permintaan perubahan berstatus Go-Live',
        ];

        foreach ($titles as $status => $text) {
            $this->actingAs($this->presales)->get(route('presales.change-requests', ['status' => $status]))
                ->assertOk()
                ->assertSee($text);
        }
    }

    public function test_presales_review_and_detail_page(): void
    {
        $cr = $this->makeCr(['judul' => 'CR Review Presales', 'status' => 'validated', 'pmh_approved_at' => now(), 'cr_owner' => 'Owner Presales']);

        $this->actingAs($this->presales)->get(route('presales.review', $cr))
            ->assertOk()
            ->assertSee('CR Review Presales')
            ->assertSee('Owner Presales')
            ->assertSee('name="quotation_date"', false)
            ->assertSee('name="quotation_valid_until"', false)
            ->assertSee('name="quotation_delivery_method"', false)
            ->assertSee('name="quotation_delivery_target"', false);

        $this->actingAs($this->presales)->get(route('change-requests.show', $cr))->assertOk();
    }

    public function test_presales_cannot_quote_before_pmh_approval(): void
    {
        $cr = $this->makeCr(['status' => 'awaiting_pmh']);

        $this->actingAs($this->presales)->post(route('change-requests.quotation.save', $cr), [
            'harga_penawaran' => 15000000,
            'biaya_pengerjaan' => 15000000,
        ])->assertSessionHas('error');

        $fresh = $cr->fresh();
        $this->assertSame('awaiting_pmh', $fresh->status);
        $this->assertSame('0.00', (string) $fresh->harga_penawaran);
        $this->assertSame(0, $fresh->invoices()->count());
    }

    public function test_presales_saves_quotation_with_metadata_and_termins(): void
    {
        $pm = $this->makeUser('pm');
        $cr = $this->makeCr(['status' => 'validated', 'pmh_approved_at' => now()], $this->makeProject($this->makeClient(), $pm));

        $this->actingAs($this->presales)->post(route('change-requests.quotation.save', $cr), [
            'harga_penawaran' => 20000000,
            'quotation_date' => '2026-12-14',
            'quotation_valid_until' => '2027-01-13',
            'quotation_delivery_method' => 'email',
            'quotation_delivery_target' => 'pic@klien.co.id',
            'termins_json' => json_encode([
                ['badge' => '60%', 'nominal' => 12000000, 'deliverable' => 'Kick-off'],
                ['badge' => '40%', 'nominal' => 8000000, 'deliverable' => 'Go-Live'],
            ]),
            'status' => 'selesai', // harus diabaikan
        ])->assertSessionHas('success');

        $fresh = $cr->fresh();
        $this->assertSame('development', $fresh->status);
        $this->assertSame('20000000.00', (string) $fresh->harga_penawaran);
        // biaya_pengerjaan otomatis mengikuti harga_penawaran bila tidak dikirim
        $this->assertSame('20000000.00', (string) $fresh->biaya_pengerjaan);
        $this->assertSame('2026-12-14', $fresh->quotation_date->toDateString());
        $this->assertSame('2027-01-13', $fresh->quotation_valid_until->toDateString());
        $this->assertSame('email', $fresh->quotation_delivery_method);
        $this->assertSame('pic@klien.co.id', $fresh->quotation_delivery_target);

        $this->assertSame(2, $fresh->invoices()->count());
        $this->assertEquals(60.0, (float) $fresh->invoices()->orderBy('id')->first()->percentage);
        $this->assertDatabaseHas('notifications', ['change_request_id' => $cr->id, 'user_id' => $pm->id, 'category' => 'Development CR']);
    }

    public function test_quotation_validation(): void
    {
        $cr = $this->makeCr(['status' => 'validated', 'pmh_approved_at' => now()]);

        $this->actingAs($this->presales)->post(route('change-requests.quotation.save', $cr), [
            'harga_penawaran' => 1000,
            'quotation_date' => '2026-12-14',
            'quotation_valid_until' => '2026-12-01',
            'quotation_delivery_method' => 'pos',
        ])->assertSessionHasErrors(['quotation_valid_until', 'quotation_delivery_method']);

        $this->actingAs($this->presales)->post(route('change-requests.quotation.save', $cr), [])
            ->assertSessionHasErrors('harga_penawaran');
    }

    public function test_saved_quotation_metadata_is_prefilled(): void
    {
        $cr = $this->makeCr([
            'status' => 'development',
            'pmh_approved_at' => now(),
            'harga_penawaran' => 5000000,
            'quotation_delivery_method' => 'portal',
            'quotation_delivery_target' => 'procurement@klien.co.id',
        ]);

        $this->actingAs($this->presales)->get(route('presales.review', $cr))
            ->assertOk()
            ->assertSee('value="procurement@klien.co.id"', false)
            ->assertSee('<option value="portal" selected>', false)
            ->assertSee('id="formHargaPenawaran" value="5000000"', false);
    }

    public function test_client_cannot_access_presales_area(): void
    {
        $this->actingAs($this->makeClientUser())->get(route('presales.dashboard'))->assertForbidden();
    }
}
