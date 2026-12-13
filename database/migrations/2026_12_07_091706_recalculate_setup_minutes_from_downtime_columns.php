<?php

use App\Services\SummaryBuilder;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Total menit Set Up per laporan tersimpan 0 karena bug lookup kelompok kolom DT saat import.
     * Diisi ulang dari menit per kolom DT yang sudah tersimpan (Seting Awal, Ganti Panjang, Ganti Tebal), tanpa import ulang.
     * Kolom lain tidak berubah.
     */
    public function up(): void
    {
        DB::update("
            UPDATE production_reports SET setup_minutes = (
                SELECT COALESCE(SUM(d.minutes), 0)
                FROM production_downtimes d
                JOIN downtime_reasons r ON r.id = d.downtime_reason_id
                JOIN downtime_categories c ON c.id = r.downtime_category_id
                WHERE d.production_report_id = production_reports.id AND c.key = 'setup'
            )
        ");

        DB::update('
            UPDATE daily_machine_summaries SET setup_minutes = (
                SELECT COALESCE(SUM(p.setup_minutes), 0)
                FROM production_reports p
                WHERE p.production_date = daily_machine_summaries.production_date
                  AND p.shift = daily_machine_summaries.shift
                  AND p.machine_id = daily_machine_summaries.machine_id
                  AND p.deleted_at IS NULL
            )
        ');

        SummaryBuilder::bumpCache();
    }

    /** Tidak dikembalikan ke 0: angka 0 sebelumnya adalah hasil bug. */
    public function down(): void
    {
        //
    }
};
