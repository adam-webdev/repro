<?php

use App\Services\SummaryBuilder;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Mesin Pipe Cutting yang ternyata berada di Area 02 (revisi Selasa). */
    private const CODES = ['CUTP-504', 'CUTP-505'];

    /** Tabel yang menyimpan area per baris mesin: data hasil import, ringkasan harian dashboard & schedule produksi. */
    private const TABLES = ['production_reports', 'daily_machine_summaries', 'daily_downtime_summaries', 'daily_defect_summaries', 'production_schedules'];

    /**
     * Master mesin & seluruh data lamanya pindah ke Area 02, supaya filter area dashboard & KPI langsung benar tanpa import ulang.
     */
    public function up(): void
    {
        $this->moveTo('Area 02');
    }

    public function down(): void
    {
        $this->moveTo('Area 03');
    }

    private function moveTo(string $areaName): void
    {
        $machineIds = DB::table('machines')->whereIn('code', self::CODES)->pluck('id');
        if ($machineIds->isEmpty()) {
            return;
        }

        $areaId = DB::table('areas')->where('name', $areaName)->value('id')
            ?? DB::table('areas')->insertGetId(['name' => $areaName, 'created_at' => now(), 'updated_at' => now()]);

        DB::transaction(function () use ($machineIds, $areaId) {
            DB::table('machines')->whereIn('id', $machineIds)->update(['area_id' => $areaId]);
            foreach (self::TABLES as $table) {
                if (Schema::hasTable($table)) {
                    DB::table($table)->whereIn('machine_id', $machineIds)->update(['area_id' => $areaId]);
                }
            }
        });

        SummaryBuilder::bumpCache();
    }
};
