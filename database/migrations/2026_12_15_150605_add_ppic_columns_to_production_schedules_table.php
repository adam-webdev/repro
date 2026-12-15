<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Kolom baru template schedule PPIC (sheet DATA, kolom N–U): PLANNING KG, SET UP, JAM KERJA, REMARKS, TOTAL JAM.
 * PLANNING PCS & PCS / JAM memakai kolom lama planned_qty & std_per_hour. Angka disimpan apa adanya seperti di Excel PPIC.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('production_schedules', function (Blueprint $table) {
            $table->decimal('planned_kg', 12, 2)->nullable()->after('planned_qty');
            $table->decimal('setup_time', 10, 2)->nullable()->after('planned_kg');
            $table->decimal('work_time', 10, 2)->nullable()->after('setup_time');
            $table->string('remarks', 191)->nullable()->after('work_time');
            $table->decimal('total_hours', 10, 2)->nullable()->after('remarks');
        });
    }

    public function down(): void
    {
        Schema::table('production_schedules', function (Blueprint $table) {
            $table->dropColumn(['planned_kg', 'setup_time', 'work_time', 'remarks', 'total_hours']);
        });
    }
};
