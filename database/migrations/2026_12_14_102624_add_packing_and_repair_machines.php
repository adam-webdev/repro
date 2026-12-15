<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /** Mesin packing & repair yang belum ada di master mesin. Tanpa area produksi: dipilih di form Verifikasi Packing / Laporan Repair. */
    private const MACHINES = [
        ['code' => 'M&P-502', 'type' => 'M&P'],
        ['code' => 'REP-501', 'type' => 'REP'],
    ];

    public function up(): void
    {
        foreach (self::MACHINES as $machine) {
            if (DB::table('machines')->where('code', $machine['code'])->exists()) {
                continue;
            }
            DB::table('machines')->insert($machine + ['area_id' => null, 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
        }
    }

    public function down(): void
    {
        $codes = array_column(self::MACHINES, 'code');
        // mesin yang sudah dipakai di form / data produksi tidak dihapus
        DB::table('machines')->whereIn('code', $codes)
            ->whereNotExists(fn ($q) => $q->from('production_form_items')->whereColumn('production_form_items.machine_id', 'machines.id'))
            ->whereNotExists(fn ($q) => $q->from('evaluation_checks')->whereColumn('evaluation_checks.machine_id', 'machines.id'))
            ->whereNotExists(fn ($q) => $q->from('production_reports')->whereColumn('production_reports.machine_id', 'machines.id'))
            ->delete();
    }
};
