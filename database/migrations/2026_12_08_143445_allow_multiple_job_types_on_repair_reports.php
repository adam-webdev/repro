<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Laporan Repair: jenis pekerjaan boleh dicentang lebih dari satu (revisi Selasa).
 * Disimpan sebagai daftar kunci dipisah koma, mis. "sortir,repair"; isi lama (satu kunci) tetap valid.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('repair_reports', function (Blueprint $table) {
            $table->string('job_type', 100)->change();
        });
    }

    public function down(): void
    {
        Schema::table('repair_reports', function (Blueprint $table) {
            $table->string('job_type', 20)->change();
        });
    }
};
