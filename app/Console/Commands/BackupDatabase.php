<?php

namespace App\Console\Commands;

use App\Services\DatabaseBackup;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use RuntimeException;

#[Signature('db:backup')]
#[Description('Backup seluruh database (.sql.gz) ke disk BACKUP_DISK (mis. Cloudflare R2) dan hapus backup lama')]
class BackupDatabase extends Command
{
    public function handle(DatabaseBackup $backups): int
    {
        try {
            $result = $backups->run();
        } catch (RuntimeException $e) {
            $this->error($e->getMessage());
            report($e);

            return self::FAILURE;
        }
        if (! $result) {
            $this->warn('Backup otomatis hanya untuk MySQL; dilewati.');

            return self::SUCCESS;
        }
        $this->info("Backup tersimpan di {$result['disk']}: {$result['path']} (".round($result['size'] / 1048576, 2).' MB). '
            ."Backup lama dihapus: {$result['pruned']}.");

        return self::SUCCESS;
    }
}
