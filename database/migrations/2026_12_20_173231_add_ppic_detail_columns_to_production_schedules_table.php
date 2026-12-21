<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Kolom file schedule PPIC (sheet SCHEDULE) yang ikut disimpan & ditampilkan di tabel Jadwal Produksi:
 * STATUS (OPEN / CLOSE dari PPIC), Ukuran, Running (jam), Start & Stop (jam ke- sejak awal antrian mesin).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('production_schedules', function (Blueprint $table) {
            $table->string('ppic_status', 10)->nullable()->after('total_hours');
            $table->string('size_code', 30)->nullable()->after('ppic_status');
            $table->decimal('running_hours', 10, 2)->nullable()->after('size_code');
            $table->decimal('start_hour', 10, 2)->nullable()->after('running_hours');
            $table->decimal('stop_hour', 10, 2)->nullable()->after('start_hour');
        });
    }

    public function down(): void
    {
        Schema::table('production_schedules', function (Blueprint $table) {
            $table->dropColumn(['ppic_status', 'size_code', 'running_hours', 'start_hour', 'stop_hour']);
        });
    }
};
