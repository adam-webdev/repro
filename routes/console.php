<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Backup database tiap BACKUP_EVERY_HOURS jam (24 = sekali sehari jam 00:00 WIB). Butuh satu cron "schedule:run" tiap menit di server.
Schedule::command('db:backup')
    ->cron('0 */'.min(24, max(1, (int) config('production.backup.every_hours'))).' * * *')
    ->withoutOverlapping(120);

// Foto bukti yang diunggah tapi formnya tidak jadi disimpan dihapus tiap hari jam 02:00 WIB.
Schedule::command('evidence:prune')->dailyAt('02:00')->withoutOverlapping(60);
