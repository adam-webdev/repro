<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Form Verifikasi Quantity Hasil Packing (PRD/PP/27), diisi Karu dari kartu "Packing" di Form Rekapan.
 *  - packing_verifications: satu form = tanggal & shift (maks. 25 baris, satu lembar kertas).
 *  - packing_verification_items: satu baris = satu box: customer, PRO (opsional), ukuran, susunan row × column,
 *    isi shaft A–E, unset (sisa shaft teratas), pinggir, qty (dihitung), No. box, operator & checker. Foto box di tabel attachments.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('packing_verifications', function (Blueprint $table) {
            $table->id();
            $table->date('form_date');
            $table->unsignedTinyInteger('shift');
            $table->foreignId('user_id')->constrained();
            $table->foreignId('employee_id')->nullable()->constrained()->nullOnDelete();
            $table->boolean('by_substitute')->default(false);
            $table->foreignId('substitute_for_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('deleted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();
            $table->index(['form_date', 'shift']);
        });

        Schema::create('packing_verification_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('packing_verification_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('seq');
            $table->foreignId('customer_id')->nullable()->constrained()->nullOnDelete();
            $table->string('order_no', 30)->nullable();
            $table->string('material_code', 60)->nullable();
            $table->string('dia', 20); // angka (42.7) atau pipa kotak (40/20)
            $table->decimal('thickness_mm', 6, 2);
            $table->decimal('length_mm', 8, 2);
            $table->unsignedSmallInteger('rows');
            $table->string('columns', 15); // "16" atau berselang-seling "29/28"
            $table->unsignedInteger('per_shaft'); // isi satu shaft penuh = row × column
            foreach (['a', 'b', 'c', 'd', 'e'] as $s) {
                $table->unsignedInteger('shaft_'.$s)->nullable();
            }
            $table->unsignedInteger('unset_qty')->nullable();
            $table->unsignedInteger('edge_qty')->nullable(); // pinggir
            $table->unsignedInteger('qty');
            $table->string('box_no', 30);
            $table->string('operator', 150);
            $table->string('checker', 100);
            $table->index('order_no');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('packing_verification_items');
        Schema::dropIfExists('packing_verifications');
    }
};
