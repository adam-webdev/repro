<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Tipe DT per kolom downtime: setup (kelompok Set Up), planned (Planned DT) atau unplanned (Unplanned DT).
 * Daftar Planned DT ada di config production.planned_downtimes.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('downtime_reasons', function (Blueprint $table) {
            $table->string('dt_type', 10)->default('unplanned')->after('downtime_category_id');
        });

        $setupCategory = DB::table('downtime_categories')->where('key', 'setup')->value('id');
        DB::table('downtime_reasons')->where('downtime_category_id', $setupCategory)->update(['dt_type' => 'setup']);
        DB::table('downtime_reasons')->where('downtime_category_id', '!=', $setupCategory)
            ->whereIn('key', config('production.planned_downtimes'))->update(['dt_type' => 'planned']);
    }

    public function down(): void
    {
        Schema::table('downtime_reasons', function (Blueprint $table) {
            $table->dropColumn('dt_type');
        });
    }
};
