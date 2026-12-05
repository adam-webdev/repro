<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Laporan Hasil Sortir / Rework / Repair (QCC/QM/29), diisi Karu dari kartu "Repair" di Form Rekapan.
 *  - repair_reports: satu laporan = tanggal, shift, waktu kerja, jenis pekerjaan, No. NCR, uraian & asal barang ("Dari").
 *  - repair_report_items: baris pipa (customer, No. order, spec, kode material, No. batch, ukuran, jumlah OK / NG, keterangan).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('repair_reports', function (Blueprint $table) {
            $table->id();
            $table->date('form_date');
            $table->unsignedTinyInteger('shift');
            $table->time('start_time');
            $table->time('end_time');
            $table->string('job_type', 20); // sortir | rework | repair | lain
            $table->string('job_type_other', 100)->nullable();
            $table->string('ncr_no', 60)->nullable();
            $table->string('description', 500)->nullable();
            $table->string('source', 20); // tubing | reprocessing | warehouse | customer | lain
            $table->string('source_other', 100)->nullable();
            $table->foreignId('user_id')->constrained();
            $table->foreignId('employee_id')->nullable()->constrained()->nullOnDelete();
            $table->boolean('by_substitute')->default(false);
            $table->foreignId('substitute_for_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('operator_name', 100)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('deleted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();
            $table->index(['form_date', 'shift']);
        });

        Schema::create('repair_report_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('repair_report_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('seq');
            $table->foreignId('customer_id')->nullable()->constrained()->nullOnDelete();
            $table->string('order_no', 30)->nullable();
            $table->string('spec', 60)->nullable();
            $table->string('material_code', 60)->nullable();
            $table->string('batch_no', 60)->nullable();
            $table->decimal('dia', 8, 2);
            $table->decimal('thickness_mm', 6, 2);
            $table->decimal('length_mm', 8, 2);
            $table->unsignedInteger('ok_qty');
            $table->unsignedInteger('ng_qty')->default(0);
            $table->string('note', 255)->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('repair_report_items');
        Schema::dropIfExists('repair_reports');
    }
};
