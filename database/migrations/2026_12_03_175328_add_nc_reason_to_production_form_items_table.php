<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Form Rekapan: keterangan NC (wajib bila ada hasil NC), di samping keterangan reject. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('production_form_items', function (Blueprint $table) {
            $table->string('nc_reason', 255)->nullable()->after('nc_qty');
        });
    }

    public function down(): void
    {
        Schema::table('production_form_items', function (Blueprint $table) {
            $table->dropColumn('nc_reason');
        });
    }
};
