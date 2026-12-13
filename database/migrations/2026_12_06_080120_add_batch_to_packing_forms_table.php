<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Form Packing & Repair (Daily Supervisor) sekarang mengisi "Batch", bukan "Nama operator".
     * operator_name dibiarkan: form yang sudah terisi nama operator tetap menampilkannya.
     */
    public function up(): void
    {
        Schema::table('packing_forms', function (Blueprint $table) {
            $table->string('batch', 60)->nullable()->after('operator_name');
        });
    }

    public function down(): void
    {
        Schema::table('packing_forms', function (Blueprint $table) {
            $table->dropColumn('batch');
        });
    }
};
