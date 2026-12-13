<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Schedule dari PPIC kadang belum punya No. PRO / mesin: baris tetap diimport (bisa dicari lewat customer / kode material)
 * dan dilengkapi belakangan lewat Edit.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('production_schedules', function (Blueprint $table) {
            $table->string('order_no', 20)->nullable()->change();
            $table->foreignId('machine_id')->nullable()->change();
        });
    }

    public function down(): void
    {
        DB::table('production_schedules')->whereNull('order_no')->orWhereNull('machine_id')->delete();
        Schema::table('production_schedules', function (Blueprint $table) {
            $table->string('order_no', 20)->nullable(false)->change();
            $table->foreignId('machine_id')->nullable(false)->change();
        });
    }
};
