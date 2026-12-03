<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Import mana yang menggantikan (soft delete) baris lama: dipakai untuk membatalkan import & memulihkan data lama. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('production_reports', function (Blueprint $table) {
            $table->foreignId('replaced_by_batch_id')->nullable()->after('import_batch_id')->constrained('import_batches')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('production_reports', function (Blueprint $table) {
            $table->dropConstrainedForeignId('replaced_by_batch_id');
        });
    }
};
