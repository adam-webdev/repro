<?php

use App\Services\SummaryBuilder;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /** Mesin Circle Gd Eksisting yang ternyata berada di Area 02 (revisi dashboard). */
    private const CODES = ['CUTC-504', 'CUTC-508', 'CUTC-511', 'CUTC-514', 'CUTC-518'];

    /** Tabel yang menyimpan area per baris mesin: data hasil import & ringkasan harian dashboard. */
    private const TABLES = ['production_reports', 'daily_machine_summaries', 'daily_downtime_summaries', 'daily_defect_summaries'];

    /**
     * Master mesin & seluruh data lamanya pindah ke Area 02, supaya filter area dashboard langsung benar tanpa import ulang.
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
                DB::table($table)->whereIn('machine_id', $machineIds)->update(['area_id' => $areaId]);
            }
        });

        SummaryBuilder::bumpCache();
    }
};
