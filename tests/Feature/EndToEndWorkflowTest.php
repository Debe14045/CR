<?php

namespace Tests\Feature;

use App\Models\ChangeRequest;
use App\Models\User;
use App\Support\Attachments;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\CreatesCrFixtures;
use Tests\TestCase;

/**
 * Satu CR dari awal sampai akhir: admin menyiapkan akun dan proyek, klien mengajukan, PM Head sempat menolak,
 * lalu quotation, go-live, invoice, pembayaran, dan ekspor PDF. Semua peran masuk lewat form login.
 */
class EndToEndWorkflowTest extends TestCase
{
    use CreatesCrFixtures;
    use RefreshDatabase;

    private const PASSWORD = 'RahasiaUji1';

    private function loginAs(string $name): void
    {
        $this->post('/logout');
        $this->post('/login', ['email' => "{$name}@uji.test", 'password' => self::PASSWORD])->assertRedirect('/dashboard');
        $this->assertSame("{$name}@uji.test", auth()->user()->email);
    }

    public function test_change_request_from_submission_to_paid_invoice_and_pdf(): void
    {
        Storage::fake(Attachments::DISK);
        Storage::fake(Attachments::LEGACY_DISK);
        $pdf = fn (string $name) => UploadedFile::fake()->create($name, 100, 'application/pdf');

        // Admin: akun pegawai, klien beserta PIC, dan proyek
        $this->makeUser('admin', ['email' => 'admin@uji.test', 'password' => self::PASSWORD]);
        $this->loginAs('admin');
        foreach (['pm', 'pmh', 'presales'] as $role) {
            $this->post('/admin/pegawai', [
                'nip' => "NIP-{$role}", 'name' => "Pegawai {$role}", 'divisi' => 'IT', 'phone' => '0812',
                'email' => "{$role}@uji.test", 'role' => $role, 'password' => self::PASSWORD,
            ])->assertSessionHas('success');
        }
        $this->post('/admin/clients', [
            'company' => 'PT Nusantara', 'nickname' => 'NST',
            'pics' => [['name' => 'Rina', 'email' => 'rina@uji.test', 'role_type' => 'it', 'phone' => '0812', 'password' => self::PASSWORD]],
        ])->assertSessionHas('success');
        $company = User::findByEmail('rina@uji.test')->clientPic->client;
        $this->post('/admin/projects', [
            'client_id' => $company->id, 'pm_id' => User::findByEmail('pm@uji.test')->id, 'nama_proyek' => 'Portal Gudang',
        ])->assertSessionHas('success');
        $projectId = $company->projects()->sole()->id;

        // Klien: simpan draft, lalu ajukan
        $this->loginAs('rina');
        $this->post('/change-requests', ['project_id' => $projectId, 'judul' => 'Modul Retur', 'action' => 'draft'])->assertSessionHasNoErrors();
        $cr = ChangeRequest::sole();
        $this->put("/change-requests/{$cr->id}", [
            'project_id' => $projectId, 'judul' => 'Modul Retur Barang', 'deskripsi' => '<p>Retur dari gudang</p>', 'cr_owner' => 'Rina',
            'request_date' => today()->addMonth()->toDateString(), 'dokumen_cr' => $pdf('cr.pdf'), 'action' => 'submit',
        ])->assertSessionHasNoErrors();
        $this->assertSame('diajukan', $cr->fresh()->status);

        // PM memverifikasi, PM Head menolak, PM merevisi, PM Head menyetujui
        $analysis = ['mindesk_analisis' => 2, 'mindesk_development' => 10, 'mindesk_testing' => 3, 'solution_paper_required' => 1];
        $this->loginAs('pm');
        $this->get('/notifications')->assertSee('Modul Retur Barang');
        $this->post("/change-requests/{$cr->id}/analysis", $analysis + ['solution_paper_file' => $pdf('sp.pdf')])->assertSessionHas('success');

        $this->loginAs('pmh');
        $this->post("/pmh/review/{$cr->id}/decision", ['action' => 'reject', 'catatan_approval' => 'Pengujian terlalu singkat'])->assertSessionHas('warning');

        $this->loginAs('pm');
        $this->get("/change-requests/{$cr->id}")->assertSee('Pengujian terlalu singkat');
        $this->post("/change-requests/{$cr->id}/analysis", ['mindesk_testing' => 5] + $analysis)->assertSessionHas('success');

        $this->loginAs('pmh');
        $this->post("/pmh/review/{$cr->id}/decision", ['action' => 'approve', 'catatan_approval' => 'Lanjut'])->assertSessionHas('success');

        // Presales: quotation dengan dua termin
        $this->loginAs('presales');
        $this->post("/change-requests/{$cr->id}/quotation", [
            'harga_penawaran' => 25500000, 'quotation_file' => $pdf('quotation.pdf'),
            'termins_json' => json_encode([['nominal' => 10200000, 'deliverable' => 'Kick-off'], ['nominal' => 15300000, 'deliverable' => 'Go-Live']]),
        ])->assertSessionHas('success');
        [$first, $second] = $cr->invoices()->get()->all();

        // PM: pengerjaan sampai go-live
        $this->loginAs('pm');
        foreach (['sit', 'uat', 'training'] as $status) {
            $this->post("/change-requests/{$cr->id}/status", ['status' => $status])->assertSessionHas('success');
        }
        $this->post("/change-requests/{$cr->id}/status", [
            'status' => 'golive', 'berita_acara_no' => 'BA/001', 'berita_acara_file' => $pdf('ba.pdf'),
        ])->assertSessionHas('success');

        // Presales: terbitkan kedua invoice, catat pembayaran termin pertama
        $this->loginAs('presales');
        foreach ([$first, $second] as $invoice) {
            $this->post("/invoices/{$invoice->id}/issue", [
                'invoice_date' => today()->toDateString(), 'planned_payment_date' => today()->addMonth()->toDateString(),
            ])->assertSessionHas('success');
        }
        $this->post("/invoices/{$first->id}/documents", ['payment_proof_file' => $pdf('bukti.pdf'), 'gr_number' => 'GR-1'])->assertSessionHas('success');
        $this->assertSame('paid', $first->fresh()->payment_status);

        // PM Head: yang belum dibayar hanya termin kedua
        $this->loginAs('pmh');
        $this->assertSame('Rp. 15.300.000', $this->get('/pmh/outstanding-payment')->viewData('metrics')['total_tagihan']);
        $this->get('/change-requests/export/pdf')->assertOk()->assertHeader('content-type', 'application/pdf');

        // Klien: unduh invoice dan detail CR dalam bentuk PDF
        $this->loginAs('rina');
        $this->get('/notifications')->assertSee($first->invoice_number);
        foreach (["/invoices/{$first->id}/pdf", "/invoices/{$second->id}/pdf", "/change-requests/export/pdf?id={$cr->id}"] as $url) {
            $this->assertStringStartsWith('%PDF', $this->get($url)->assertOk()->getContent());
        }

        $this->assertSame(
            ['draft', 'diajukan', 'awaiting_pmh', 'ditolak', 'awaiting_pmh', 'validated', 'development', 'sit', 'uat', 'training', 'golive'],
            $cr->statusHistories()->pluck('to_status')->all()
        );
    }
}
