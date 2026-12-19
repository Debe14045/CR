<?php

namespace Database\Seeders;

use App\Models\ChangeRequest;
use App\Models\Client;
use App\Models\ClientPic;
use App\Models\Project;
use App\Models\User;
use Illuminate\Database\Seeder;

/**
 * Data contoh untuk demo: satu perusahaan klien, satu proyek, dan satu CR di setiap tahap alur.
 * Jalankan setelah UserSeeder: php artisan db:seed --class=DemoDataSeeder
 */
class DemoDataSeeder extends Seeder
{
    public function run(): void
    {
        $clientUser = User::where('email', 'client@itpi.test')->firstOrFail();
        $pm = User::where('email', 'pm@itpi.test')->firstOrFail();
        $pmh = User::where('email', 'pmh@itpi.test')->firstOrFail();

        $company = Client::firstOrCreate(
            ['company' => 'PT Nusantara Logistik'],
            ['nickname' => 'NL', 'address' => 'Jl. Raya Darmo No. 10, Surabaya'],
        );
        ClientPic::firstOrCreate(
            ['client_id' => $company->id, 'user_id' => $clientUser->id],
            ['role_type' => 'it', 'name' => $clientUser->name, 'email' => $clientUser->email, 'phone' => '081234567890'],
        );

        $project = Project::firstOrCreate(
            ['kode_proyek' => 'PRJ-DEMO-01'],
            ['client_id' => $company->id, 'pm_id' => $pm->id, 'nama_proyek' => 'Portal Pengiriman Barang'],
        );
        $project->pms()->syncWithoutDetaching([$pm->id]);

        $verified = ['mindesk_analisis' => 3, 'mindesk_development' => 10, 'mindesk_testing' => 4, 'solution_paper_required' => false];
        $approved = $verified + ['pmh_approved_at' => now()->subDays(5), 'pmh_approved_by' => $pmh->id, 'catatan_approval' => 'Disetujui, lanjutkan.'];
        $quoted = $approved + ['harga_penawaran' => 25500000, 'biaya_pengerjaan' => 25500000, 'quotation_date' => now()->subDays(4)];

        $samples = [
            ['Draft Ekspor Laporan Bulanan', 'draft', 'normal', []],
            ['Login SSO untuk Karyawan Gudang', 'diajukan', 'urgent', []],
            ['Notifikasi Email Barang Terlambat', 'awaiting_pmh', 'normal', $verified],
            ['Ubah Format Cetak Surat Jalan', 'ditolak', 'normal', $verified + ['reject_reason' => 'Estimasi mandays belum memuat pengujian printer di gudang.']],
            ['Integrasi Payment Gateway', 'validated', 'urgent', $approved],
            ['Dashboard Pelacakan Armada', 'sit', 'normal', $quoted],
            ['Modul Retur Barang', 'golive', 'normal', $quoted + ['berita_acara_date' => now()->subDay(), 'berita_acara_no' => 'BA/NL/2026/001']],
        ];

        foreach ($samples as [$judul, $status, $prioritas, $extra]) {
            if (ChangeRequest::where('project_id', $project->id)->where('judul', $judul)->exists()) {
                continue;
            }

            $cr = ChangeRequest::createWithKode($extra + [
                'user_id' => $clientUser->id,
                'client_id' => $company->id,
                'project_id' => $project->id,
                'judul' => $judul,
                'prioritas' => $prioritas,
                'deskripsi' => '<p>Kebutuhan perubahan: <strong>' . $judul . '</strong>.</p><ul><li>Sesuai alur kerja operasional saat ini.</li><li>Dapat dipakai dari ponsel.</li></ul>',
                'catatan_pengajuan' => 'Mohon dikoordinasikan dengan tim operasional.',
                'cr_owner' => 'Rina Operasional',
                'tanggal_pengajuan' => now()->subDays(7),
                'target_selesai' => now()->addMonth(),
                'status' => $status,
            ]);

            if ((float) $cr->harga_penawaran > 0) {
                foreach ([1 => ['Kick-off', 40], 2 => ['Go-Live', 60]] as $no => [$milestone, $percent]) {
                    $cr->invoices()->firstOrCreate(
                        ['invoice_number' => sprintf('INV-%s-%03d-%d', now()->format('Ymd'), $cr->id, $no)],
                        [
                            'term_name' => "Termin {$no}",
                            'percentage' => $percent,
                            'nominal' => $cr->harga_penawaran * $percent / 100,
                            'job_description' => $milestone,
                            'payment_status' => 'pending',
                        ],
                    );
                }
            }
        }
    }
}
