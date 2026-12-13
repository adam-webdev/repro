<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Check sheet CS MTM (mesin EXSW): hasil ukur 1–5 + judge per titik, disimpan per pengecekan sebagai JSON.
     */
    public function up(): void
    {
        Schema::table('evaluation_checks', function (Blueprint $table) {
            $table->json('check_sheet')->nullable()->after('p3');
        });
    }

    public function down(): void
    {
        Schema::table('evaluation_checks', function (Blueprint $table) {
            $table->dropColumn('check_sheet');
        });
    }
};
