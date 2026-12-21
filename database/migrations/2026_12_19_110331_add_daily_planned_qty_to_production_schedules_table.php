<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Kolom QTY PLANNING HARI dari file schedule PPIC: qty planning PRO untuk hari itu, disimpan terpisah dari PLANNING PCS.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('production_schedules', function (Blueprint $table) {
            $table->unsignedInteger('daily_planned_qty')->nullable()->after('planned_qty');
        });
    }

    public function down(): void
    {
        Schema::table('production_schedules', function (Blueprint $table) {
            $table->dropColumn('daily_planned_qty');
        });
    }
};
