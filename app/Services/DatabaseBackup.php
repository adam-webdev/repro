<?php

namespace App\Services;

use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Throwable;

/**
 * Backup database MySQL dengan mysqldump. Dipakai backup terjadwal (`php artisan db:backup`, dikirim ke disk BACKUP_DISK,
 * mis. Cloudflare R2) dan backup sebelum "Kosongkan data produksi".
 */
class DatabaseBackup
{
    /** Folder backup terjadwal di disk tujuan. */
    public const FOLDER = 'backups/db';

    /**
     * Dump seluruh database ke $file (.sql). False bila database bukan MySQL.
     *
     * @throws RuntimeException bila mysqldump gagal
     */
    public function dump(string $file): bool
    {
        $c = config('database.connections.'.config('database.default'));
        if (($c['driver'] ?? null) !== 'mysql') {
            return false;
        }
        is_dir(dirname($file)) || mkdir(dirname($file), 0775, true);

        try {
            $result = Process::env(['MYSQL_PWD' => (string) $c['password']])->timeout(1800)->run([
                config('production.mysqldump_path') ?: 'mysqldump', '--single-transaction', '--quick', '--no-tablespaces',
                '--routines', '--triggers', '-h', $c['host'], '-P', (string) $c['port'], '-u', $c['username'],
                '--result-file='.$file, $c['database'],
            ]);
        } catch (Throwable $e) {
            // mis. aaPanel: proc_open ada di "Disabled functions" PHP
            @unlink($file);
            throw new RuntimeException('Backup gagal: server tidak mengizinkan menjalankan mysqldump ('.$e->getMessage().'). '
                .'Hapus proc_open dari Disabled functions PHP di aaPanel.');
        }
        if (! $result->successful() || ! is_file($file) || filesize($file) === 0) {
            @unlink($file);
            throw new RuntimeException('Backup gagal: '.trim($result->errorOutput() ?: 'mysqldump tidak ditemukan (isi MYSQLDUMP_PATH di .env).'));
        }

        return true;
    }

    /**
     * Backup terjadwal: dump, kompres .sql.gz, simpan di disk BACKUP_DISK, lalu hapus backup yang lebih tua dari BACKUP_KEEP_DAYS.
     * File sementara di server langsung dihapus, jadi bila disk-nya R2 server tidak menyimpan backup.
     *
     * @return array{path: string, size: int, disk: string, pruned: int}|null null bila database bukan MySQL
     *
     * @throws RuntimeException bila dump / upload gagal
     */
    public function run(): ?array
    {
        $diskName = (string) config('production.backup.disk');
        $name = config('database.connections.'.config('database.default').'.database').'_'.now()->format('Ymd_His');
        $sql = storage_path('backups/tmp/'.$name.'.sql');
        $gz = $sql.'.gz';

        try {
            if (! $this->dump($sql)) {
                return null;
            }
            $this->gzip($sql, $gz);
            $path = self::FOLDER.'/'.$name.'.sql.gz';
            $stream = fopen($gz, 'rb');
            $stored = static::disk()->writeStream($path, $stream);
            is_resource($stream) && fclose($stream);
            if (! $stored) {
                throw new RuntimeException("Backup gagal diunggah ke disk {$diskName}. Cek pengaturan R2 (R2_BACKUP_BUCKET) di .env.");
            }

            return ['path' => $path, 'size' => (int) filesize($gz), 'disk' => $diskName, 'pruned' => $this->prune()];
        } finally {
            @unlink($sql);
            @unlink($gz);
        }
    }

    /** Hapus backup terjadwal yang lebih tua dari BACKUP_KEEP_DAYS. Mengembalikan jumlah file yang dihapus. */
    public function prune(): int
    {
        $disk = static::disk();
        $cutoff = now()->subDays(max(1, (int) config('production.backup.keep_days')))->getTimestamp();
        $old = collect($disk->files(self::FOLDER))
            ->filter(fn (string $path) => str_ends_with($path, '.sql.gz') && $this->takenAt($path) < $cutoff)
            ->values()->all();
        $old && $disk->delete($old);

        return count($old);
    }

    public static function disk(): Filesystem
    {
        return Storage::disk(config('production.backup.disk'));
    }

    /** Waktu backup dari nama file (..._Ymd_His.sql.gz), supaya tidak bergantung pada tanggal file di storage. */
    private function takenAt(string $path): int
    {
        if (preg_match('/_(\d{8}_\d{6})\.sql\.gz$/', $path, $m)) {
            return Carbon::createFromFormat('Ymd_His', $m[1])->getTimestamp();
        }

        return PHP_INT_MAX;
    }

    private function gzip(string $from, string $to): void
    {
        $in = fopen($from, 'rb');
        $out = gzopen($to, 'wb6');
        if (! $in || ! $out) {
            throw new RuntimeException('Backup gagal: tidak bisa mengompres file backup.');
        }
        while (! feof($in)) {
            gzwrite($out, (string) fread($in, 1048576));
        }
        fclose($in);
        gzclose($out);
    }
}
