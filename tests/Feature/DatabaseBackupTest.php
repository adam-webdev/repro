<?php

namespace Tests\Feature;

use Illuminate\Process\PendingProcess;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class DatabaseBackupTest extends TestCase
{
    /**
     * Konfigurasi koneksi dibuat seolah MySQL (koneksi SQLite tes yang sudah terbuka tidak terpengaruh) dan mysqldump dipalsukan:
     * menulis isi dump ke --result-file seperti mysqldump sungguhan.
     */
    private function fakeMysqlDump(bool $succeeds = true): void
    {
        $default = config('database.default');
        config(["database.connections.$default" => [
            'driver' => 'mysql', 'host' => '127.0.0.1', 'port' => 3306, 'database' => 'report_system', 'username' => 'root', 'password' => '',
        ]]);
        Process::fake(function (PendingProcess $process) use ($succeeds) {
            if (! $succeeds) {
                return Process::result(errorOutput: 'Access denied for user', exitCode: 2);
            }
            $file = substr(collect($process->command)->first(fn (string $arg) => str_starts_with($arg, '--result-file=')), 14);
            file_put_contents($file, "CREATE TABLE users (id int);\n");

            return Process::result();
        });
    }

    public function test_backup_is_compressed_uploaded_to_the_backup_disk_and_old_backups_are_pruned(): void
    {
        $this->travelTo('2026-12-10 12:00:00');
        Storage::fake('r2_backup');
        config(['production.backup.disk' => 'r2_backup', 'production.backup.keep_days' => 30]);
        $this->fakeMysqlDump();
        Storage::disk('r2_backup')->put('backups/db/report_system_20261109_060000.sql.gz', 'lama');
        Storage::disk('r2_backup')->put('backups/db/report_system_20261111_060000.sql.gz', 'masih disimpan');

        $this->artisan('db:backup')
            ->expectsOutput('Backup tersimpan di r2_backup: backups/db/report_system_20261210_120000.sql.gz (0 MB). Backup lama dihapus: 1.')
            ->assertSuccessful();

        $disk = Storage::disk('r2_backup');
        $this->assertSame("CREATE TABLE users (id int);\n", gzdecode($disk->get('backups/db/report_system_20261210_120000.sql.gz')));
        $disk->assertMissing('backups/db/report_system_20261109_060000.sql.gz');
        $disk->assertExists('backups/db/report_system_20261111_060000.sql.gz');
        $this->assertSame([], glob(storage_path('backups/tmp/*')), 'file sementara di server harus terhapus');
    }

    public function test_failed_dump_reports_the_error_and_uploads_nothing(): void
    {
        Storage::fake('r2_backup');
        config(['production.backup.disk' => 'r2_backup']);
        $this->fakeMysqlDump(succeeds: false);

        $this->artisan('db:backup')->expectsOutputToContain('Backup gagal: Access denied for user')->assertFailed();
        $this->assertSame([], Storage::disk('r2_backup')->allFiles());
    }

    public function test_backup_is_scheduled_every_six_hours_by_default(): void
    {
        $this->artisan('schedule:list')->expectsOutputToContain('0 */6 * * *  php artisan db:backup')->assertSuccessful();
    }
}
