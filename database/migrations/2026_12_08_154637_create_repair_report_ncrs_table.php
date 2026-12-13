<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Laporan Repair: satu laporan bisa berisi lebih dari satu No. NCR, masing-masing dengan waktu kerja (mulai – s/d)
 * dan uraian pekerjaan (opsional). Isi lama (satu NCR di kepala laporan) dipindah menjadi NCR pertama.
 * repair_reports.start_time / end_time tetap ada sebagai ringkasan (mulai paling awal – selesai NCR terakhir) untuk urutan daftar.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('repair_report_ncrs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('repair_report_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('seq');
            $table->string('ncr_no', 60)->nullable();
            $table->time('start_time');
            $table->time('end_time');
            $table->string('description', 500)->nullable();
        });

        DB::table('repair_reports')->orderBy('id')->each(function ($r) {
            DB::table('repair_report_ncrs')->insert([
                'repair_report_id' => $r->id, 'seq' => 1, 'ncr_no' => $r->ncr_no,
                'start_time' => $r->start_time, 'end_time' => $r->end_time, 'description' => $r->description,
            ]);
        });

        Schema::table('repair_reports', function (Blueprint $table) {
            $table->dropColumn(['ncr_no', 'description']);
        });
    }

    public function down(): void
    {
        Schema::table('repair_reports', function (Blueprint $table) {
            $table->string('ncr_no', 60)->nullable()->after('job_type_other');
            $table->string('description', 500)->nullable()->after('ncr_no');
        });
        foreach (DB::table('repair_report_ncrs')->where('seq', 1)->get() as $n) {
            DB::table('repair_reports')->where('id', $n->repair_report_id)->update(['ncr_no' => $n->ncr_no, 'description' => $n->description]);
        }
        Schema::dropIfExists('repair_report_ncrs');
    }
};
