<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Koreksi area master mesin: EBR-511 & EBR-515 ke Area 02, CUTC-517 ke Area 01.
 * Form lama tetap memakai mesinnya (mesin yang sudah ada di form boleh tetap saat diedit).
 */
return new class extends Migration
{
    /** @var array<string, array{0: string, 1: string}> kode mesin => [area lama, area baru] */
    private const MOVES = [
        'EBR-511' => ['Area 03', 'Area 02'],
        'EBR-515' => ['Area 03', 'Area 02'],
        'CUTC-517' => ['Area 02', 'Area 01'],
    ];

    public function up(): void
    {
        $this->move(1);
    }

    public function down(): void
    {
        $this->move(0);
    }

    /** Pindahkan tiap mesin ke area lama (0) atau baru (1); area yang belum ada dilewati. */
    private function move(int $target): void
    {
        foreach (self::MOVES as $code => $areas) {
            $areaId = DB::table('areas')->where('name', $areas[$target])->value('id');
            if ($areaId) {
                DB::table('machines')->where('code', $code)->update(['area_id' => $areaId, 'updated_at' => now()]);
            }
        }
    }
};
