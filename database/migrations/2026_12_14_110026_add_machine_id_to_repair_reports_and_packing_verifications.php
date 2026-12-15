<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Mesin packing (M&P) dipilih di Verifikasi Packing, mesin repair (REP) di Laporan Repair; data lama tetap kosong. */
    public function up(): void
    {
        foreach (['repair_reports', 'packing_verifications'] as $table) {
            Schema::table($table, function (Blueprint $table) {
                $table->foreignId('machine_id')->nullable()->after('shift')->constrained()->nullOnDelete();
            });
        }
    }

    public function down(): void
    {
        foreach (['repair_reports', 'packing_verifications'] as $table) {
            Schema::table($table, function (Blueprint $table) {
                $table->dropConstrainedForeignId('machine_id');
            });
        }
    }
};
