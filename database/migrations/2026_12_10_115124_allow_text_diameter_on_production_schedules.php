<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Kolom D schedule bisa berisi angka (22.2) atau ukuran pipa kotak / persegi panjang (32/32, 40/20),
 * jadi disimpan sebagai teks. Angka lama tetap terbaca (12.70 → "12.7").
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('production_schedules', function (Blueprint $table) {
            $table->string('diameter_mm', 20)->nullable()->change();
        });
        foreach (DB::table('production_schedules')->whereNotNull('diameter_mm')->get(['id', 'diameter_mm']) as $row) {
            if (is_numeric($row->diameter_mm)) {
                DB::table('production_schedules')->where('id', $row->id)
                    ->update(['diameter_mm' => rtrim(rtrim(number_format((float) $row->diameter_mm, 2, '.', ''), '0'), '.')]);
            }
        }
    }

    public function down(): void
    {
        // ukuran kotak (32/32) tidak muat di kolom angka: dikosongkan
        foreach (DB::table('production_schedules')->whereNotNull('diameter_mm')->get(['id', 'diameter_mm']) as $row) {
            if (! is_numeric($row->diameter_mm)) {
                DB::table('production_schedules')->where('id', $row->id)->update(['diameter_mm' => null]);
            }
        }
        Schema::table('production_schedules', function (Blueprint $table) {
            $table->decimal('diameter_mm', 8, 2)->nullable()->change();
        });
    }
};
