<?php

namespace App\Console\Commands;

use App\Models\Attachment;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * Salin foto bukti dari storage/app/private ke disk lain (mis. Cloudflare R2). Path di tabel attachments tidak berubah,
 * jadi database tidak perlu diubah. Aman dijalankan berulang: file yang sudah ada di tujuan dilewati.
 */
#[Signature('evidence:copy {disk : Disk tujuan, mis. r2} {--from=local : Disk asal} {--delete : Hapus file asal setelah tersalin}')]
#[Description('Salin foto bukti (attachments) ke disk lain, mis. Cloudflare R2')]
class CopyEvidence extends Command
{
    public function handle(): int
    {
        $target = (string) $this->argument('disk');
        $source = (string) $this->option('from');
        if ($target === $source) {
            $this->error('Disk tujuan sama dengan disk asal.');

            return self::FAILURE;
        }
        if (! array_key_exists($target, config('filesystems.disks')) || ! array_key_exists($source, config('filesystems.disks'))) {
            $this->error('Disk tidak dikenal. Cek config/filesystems.php.');

            return self::FAILURE;
        }

        $from = Storage::disk($source);
        $to = Storage::disk($target);
        $copied = $skipped = $missing = $failed = 0;

        Attachment::query()->whereNotNull('path')->select(['id', 'path'])->lazyById(200)
            ->each(function (Attachment $attachment) use ($from, $to, &$copied, &$skipped, &$missing, &$failed): void {
                $path = $attachment->path;
                try {
                    if ($to->exists($path)) {
                        $skipped++;
                    } elseif (! $from->exists($path)) {
                        $missing++;
                    } elseif ($to->writeStream($path, $from->readStream($path))) {
                        $copied++;
                    } else {
                        $failed++;
                        $this->warn("Gagal menyalin #{$attachment->id} {$path}");

                        return;
                    }
                    if ($this->option('delete') && $to->exists($path)) {
                        $from->delete($path);
                    }
                } catch (Throwable $e) {
                    $failed++;
                    $this->warn("Gagal menyalin #{$attachment->id} {$path}: {$e->getMessage()}");
                }
            });

        $this->info("Tersalin {$copied}, sudah ada {$skipped}, file asal tidak ada {$missing}, gagal {$failed}.");

        return $failed ? self::FAILURE : self::SUCCESS;
    }
}
