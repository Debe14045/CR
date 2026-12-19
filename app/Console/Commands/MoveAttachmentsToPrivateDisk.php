<?php

namespace App\Console\Commands;

use App\Support\Attachments;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

/**
 * Pindahkan lampiran lama dari storage/app/public ke storage/app/private dengan path yang sama,
 * sehingga isi kolom di database tidak berubah. Aman dijalankan berulang.
 */
class MoveAttachmentsToPrivateDisk extends Command
{
    protected $signature = 'lampiran:pindah-privat {--jalankan : Benar-benar memindahkan. Tanpa opsi ini hanya menampilkan rencana.}';

    protected $description = 'Pindahkan lampiran lama dari disk publik ke disk privat';

    public function handle(): int
    {
        $from = Storage::disk(Attachments::LEGACY_DISK);
        $to = Storage::disk(Attachments::DISK);
        $files = array_values(array_filter($from->allFiles(), fn ($path) => basename($path) !== '.gitignore'));
        $execute = (bool) $this->option('jalankan');
        $failed = 0;

        foreach ($files as $path) {
            if (!$execute) {
                $this->line("akan dipindah: {$path}");
                continue;
            }

            // Berkas asal baru dihapus setelah salinannya terbukti sama persis.
            $hash = $from->checksum($path, ['checksum_algo' => 'sha256']);
            if (!$to->exists($path)) {
                $to->writeStream($path, $stream = $from->readStream($path));
                is_resource($stream) && fclose($stream);
            }
            if (!$to->exists($path) || $to->checksum($path, ['checksum_algo' => 'sha256']) !== $hash) {
                $this->error("gagal, berkas asal dipertahankan: {$path}");
                $failed++;
                continue;
            }
            $from->delete($path);
            $this->line("dipindah: {$path}");
        }

        $this->info(sprintf('%d berkas %s.', count($files) - $failed, $execute ? 'dipindahkan' : 'akan dipindahkan. Tambahkan --jalankan untuk melaksanakan'));

        return $failed ? self::FAILURE : self::SUCCESS;
    }
}
