<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Tanda PRO manual di Form Rekapan: true = PRO diketik karu dan tidak ada di Jadwal Produksi saat disimpan,
 * false = PRO ada di jadwal, null = form dibuat sebelum jadwal produksi pertama (tidak bisa dicek).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('production_form_items', function (Blueprint $table) {
            $table->boolean('pro_manual')->nullable()->after('order_no');
        });

        $firstSchedule = DB::table('production_schedules')->min('schedule_date');
        if (! $firstSchedule) {
            return;
        }

        $checkable = fn () => DB::table('production_form_items')->whereNotNull('order_no')
            ->whereIn('production_form_id', fn ($q) => $q->select('id')->from('production_forms')->where('form_date', '>=', $firstSchedule));
        $scheduled = fn ($q) => $q->select('order_no')->from('production_schedules')->whereNotNull('order_no');

        $checkable()->whereIn('order_no', $scheduled)->update(['pro_manual' => false]);
        $checkable()->whereNotIn('order_no', $scheduled)->update(['pro_manual' => true]);
    }

    public function down(): void
    {
        Schema::table('production_form_items', function (Blueprint $table) {
            $table->dropColumn('pro_manual');
        });
    }
};
