<?php

namespace Tests\Feature;

use App\Models\ChangeRequest;
use App\Support\Csv;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\CreatesCrFixtures;
use Tests\TestCase;

/** Lampiran di disk privat, pemindahan berkas lama, dan ekspor CSV. */
class SecurityAttachmentTest extends TestCase
{
    use RefreshDatabase, CreatesCrFixtures;

    private const COLUMNS = ['dokumen_cr', 'dokumen_lainnya', 'solution_paper_file', 'quotation_file', 'berita_acara_file'];

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        Storage::fake('public');
    }

    public function test_uploads_are_stored_on_the_private_disk_only(): void
    {
        $client = $this->makeClientUser();
        $pm = $this->makeUser('pm');
        $project = $this->makeProject($client->clientPic->client, $pm);
        $pdf = fn () => UploadedFile::fake()->create('berkas.pdf', 10, 'application/pdf');

        $this->actingAs($client)->post(route('change-requests.store'), [
            'project_id' => $project->id, 'judul' => 'CR Lampiran', 'action' => 'draft', 'dokumen_cr' => $pdf(), 'dokumen_lainnya' => $pdf(),
        ])->assertSessionHasNoErrors();
        $cr = ChangeRequest::where('judul', 'CR Lampiran')->firstOrFail();

        $cr->update(['status' => 'diajukan']);
        $this->actingAs($pm)->post(route('change-requests.analysis', $cr), [
            'mindesk_analisis' => 1, 'mindesk_development' => 1, 'mindesk_testing' => 1, 'solution_paper_required' => 1, 'solution_paper_file' => $pdf(),
        ])->assertSessionHasNoErrors();

        $cr->refresh()->update(['status' => 'validated', 'pmh_approved_at' => now()]);
        $this->actingAs($this->makeUser('presales'))->post(route('change-requests.quotation', $cr), [
            'harga_penawaran' => 1000, 'quotation_file' => $pdf(), 'termins_json' => json_encode([['nominal' => 1000, 'deliverable' => 'x']]),
        ])->assertSessionHasNoErrors();

        $cr->refresh()->update(['status' => 'training']);
        $this->actingAs($pm)->post(route('change-requests.update-status', $cr), ['status' => 'golive', 'berita_acara_file' => $pdf()])->assertSessionHasNoErrors();

        $invoice = $this->makeInvoice($cr->refresh());
        $this->actingAs($this->makeUser('presales'))->post(route('invoices.documents.upload', $invoice), [
            'payment_proof_file' => $pdf(), 'invoice_file' => $pdf(), 'gr_file' => $pdf(),
        ])->assertSessionHasNoErrors();

        $paths = [...array_values($cr->fresh()->only(self::COLUMNS)), ...array_values($invoice->fresh()->only(['journal_file', 'ba_file', 'gr_file']))];
        $this->assertCount(8, array_filter($paths));
        foreach ($paths as $path) {
            Storage::disk('local')->assertExists($path);
        }
        $this->assertSame([], Storage::disk('public')->allFiles());
    }

    public function test_attachment_download_follows_the_cr_policy(): void
    {
        $client = $this->makeClientUser();
        $cr = $this->makeCr([], $this->makeProject($client->clientPic->client), $client);
        foreach (self::COLUMNS as $column) {
            Storage::disk('local')->put("uji/{$column}.pdf", $column);
            $cr->$column = "uji/{$column}.pdf";
        }
        $cr->save();

        foreach (self::COLUMNS as $column) {
            $url = route('change-requests.file', [$cr, $column]);
            $this->app['auth']->forgetGuards();
            $this->get($url)->assertRedirect(route('login'));
            $this->actingAs($this->makeClientUser())->get($url)->assertForbidden();
            $response = $this->actingAs($client)->get($url)->assertOk();
            $this->assertSame($column, $response->streamedContent());
            $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
        }

        // Hanya kolom lampiran yang dikenal; nama kolom atau path lain tidak bisa diminta.
        foreach (['kode_cr', '..%2F..%2F.env', 'password'] as $type) {
            $this->get('/change-requests/' . $cr->id . '/files/' . $type)->assertNotFound();
        }
    }

    public function test_pages_do_not_link_to_public_storage(): void
    {
        $client = $this->makeClientUser();
        $cr = $this->makeCr(['dokumen_cr' => 'a/cr.pdf', 'solution_paper_file' => 'a/sp.pdf'], $this->makeProject($client->clientPic->client), $client);

        foreach ([$client, $this->makeUser('pm'), $this->makeUser('pmh'), $this->makeUser('presales')] as $user) {
            $this->actingAs($user)->get(route('change-requests.show', $cr))->assertOk()
                ->assertSee(route('change-requests.file', [$cr, 'dokumen_cr']), false)
                ->assertSee(route('change-requests.file', [$cr, 'solution_paper_file']), false)
                ->assertDontSee('/storage/', false);
        }
    }

    public function test_source_code_never_uses_the_public_disk_for_attachments(): void
    {
        foreach ([app_path(), resource_path('views')] as $directory) {
            foreach (File::allFiles($directory) as $file) {
                if ($file->getFilename() === 'Attachments.php') {
                    continue;
                }
                $this->assertDoesNotMatchRegularExpression(
                    "/Storage::url\(|disk\('public'\)|store\([^;]*'public'\)/", $file->getContents(), $file->getRelativePathname()
                );
            }
        }
        $this->get('/storage/uji.pdf')->assertNotFound();
    }

    public function test_legacy_files_stay_readable_and_are_moved_only_on_request(): void
    {
        $client = $this->makeClientUser();
        $path = 'change-requests/dokumen-cr/lama.pdf';
        $cr = $this->makeCr(['dokumen_cr' => $path], $this->makeProject($client->clientPic->client), $client);
        Storage::disk('public')->put($path, 'isi lama');
        $url = route('change-requests.file', [$cr, 'dokumen_cr']);
        $this->assertSame('isi lama', $this->actingAs($client)->get($url)->assertOk()->streamedContent());

        $this->artisan('lampiran:pindah-privat')->expectsOutputToContain($path)->assertSuccessful();
        Storage::disk('public')->assertExists($path);
        Storage::disk('local')->assertMissing($path);

        $this->artisan('lampiran:pindah-privat', ['--jalankan' => true])->assertSuccessful();
        Storage::disk('public')->assertMissing($path);
        $this->assertSame('isi lama', $this->get($url)->assertOk()->streamedContent());
    }

    public function test_move_keeps_the_source_when_the_destination_differs(): void
    {
        Storage::disk('public')->put('a.pdf', 'asli');
        Storage::disk('local')->put('a.pdf', 'berbeda');

        $this->artisan('lampiran:pindah-privat', ['--jalankan' => true])->assertFailed();
        $this->assertSame('asli', Storage::disk('public')->get('a.pdf'));
        $this->assertSame('berbeda', Storage::disk('local')->get('a.pdf'));
    }

    // ── Formula injection ──

    public function test_csv_exports_neutralise_formulas(): void
    {
        $formula = '=HYPERLINK("http://jahat.test","klik")';
        $cr = $this->makeCr(['judul' => $formula, 'status' => 'golive']);
        $this->makeInvoice($cr);

        $exports = [
            $this->actingAs($this->makeUser('pm'))->get(route('change-requests.export.excel'))->streamedContent(),
            $this->actingAs($this->makeUser('pmh'))->get(route('pmh.outstanding-payment.export'))->streamedContent(),
        ];
        foreach ($exports as $csv) {
            $this->assertStringContainsString('HYPERLINK', $csv);
            foreach (array_filter(explode("\n", $csv)) as $line) {
                foreach (str_getcsv($line) as $cell) {
                    $this->assertDoesNotMatchRegularExpression('/^\s*[=+@]/', $cell);
                }
            }
        }
    }

    public function test_csv_helper_only_touches_dangerous_text(): void
    {
        $this->assertSame(
            ["'=1+1", '+62', "'-2+3", "'@SUM(A1)", "'\tx", "' =1", "'＝1", '-', '-5', 'CR aman', 10, null],
            Csv::safe(['=1+1', '+62', '-2+3', '@SUM(A1)', "\tx", ' =1', '＝1', '-', '-5', 'CR aman', 10, null])
        );
    }
}
