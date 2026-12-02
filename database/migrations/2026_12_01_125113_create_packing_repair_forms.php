<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Form Daily Supervisory Control Kepala Regu Marking Packing & Repair (PDR/PP/14).
 *  - packing_forms: satu form = satu karu, tanggal, shift, jenis (packing / repair) dan area packing (Eksisting / Ekspansi).
 *  - packing_checks: baris pengecekan (jam cek, MP, PRO, customer & size, dimensi aktual, hasil, IK / PS, keterangan).
 *  - packing_check_options: centang jenis packing & kontrol kepatuhan (boleh lebih dari satu).
 *  - form_options: pilihan jenis packaging, jenis packing, kontrol kepatuhan packing; jenis repair menyusul.
 */
return new class extends Migration
{
    /** @var array<string, list<string>> */
    private const OPTIONS = [
        'packaging' => ['Steelbox', 'Kardus', 'Polybox', 'Karung', 'Hexa'],
        'packing_type' => ['Item cek 100%', 'Packing Offline', 'Packing Inline'],
        'packing_compliance' => ['Penggunaan APD', '5R Area', 'Pengecekan visual pipa'],
    ];

    public function up(): void
    {
        Schema::create('packing_forms', function (Blueprint $table) {
            $table->id();
            $table->string('kind', 10); // packing | repair
            $table->date('form_date');
            $table->unsignedTinyInteger('shift');
            $table->string('packing_area', 20); // eksisting | ekspansi
            $table->foreignId('user_id')->constrained();
            $table->foreignId('employee_id')->nullable()->constrained()->nullOnDelete();
            $table->boolean('by_substitute')->default(false);
            $table->foreignId('substitute_for_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('deleted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();
            $table->index(['kind', 'form_date', 'packing_area']);
        });

        Schema::create('packing_checks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('packing_form_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('seq');
            $table->time('check_time')->nullable();
            $table->json('manpower')->nullable(); // nama MP: packing 1 orang, repair 1–6 orang
            $table->string('order_no', 20)->nullable();
            $table->foreignId('customer_id')->nullable()->constrained()->nullOnDelete();
            $table->string('dimension', 60)->nullable();
            $table->decimal('od_mm', 8, 2)->nullable();
            $table->decimal('thickness_mm', 6, 2)->nullable();
            $table->decimal('ib_height_mm', 8, 2)->nullable();
            $table->decimal('l1', 8, 2)->nullable();
            $table->decimal('l2', 8, 2)->nullable();
            $table->decimal('l3', 8, 2)->nullable();
            $table->unsignedInteger('output_qty')->nullable();
            $table->foreignId('packaging_option_id')->nullable()->constrained('form_options')->nullOnDelete();
            $table->string('packaging_other', 150)->nullable();
            $table->foreignId('repair_option_id')->nullable()->constrained('form_options')->nullOnDelete();
            $table->string('repair_other', 150)->nullable();
            $table->boolean('ik_ok')->nullable(); // kesesuaian proses terhadap Instruksi Kerja
            $table->boolean('ps_ok')->nullable(); // kesesuaian proses terhadap Packing Standard
            $table->string('compliance_other', 150)->nullable();
            $table->string('pipe_photo_url', 500)->nullable();
            $table->text('problem')->nullable();
        });

        Schema::create('packing_check_options', function (Blueprint $table) {
            $table->foreignId('packing_check_id')->constrained()->cascadeOnDelete();
            $table->foreignId('form_option_id')->constrained()->cascadeOnDelete();
            $table->primary(['packing_check_id', 'form_option_id']);
        });

        $now = now();
        foreach (self::OPTIONS as $group => $labels) {
            foreach ($labels as $i => $label) {
                if (! DB::table('form_options')->where('group', $group)->where('label', $label)->exists()) {
                    DB::table('form_options')->insert([
                        'group' => $group, 'label' => $label, 'sort' => $i + 1, 'is_active' => true, 'created_at' => $now, 'updated_at' => $now,
                    ]);
                }
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('packing_check_options');
        Schema::dropIfExists('packing_checks');
        Schema::dropIfExists('packing_forms');
        DB::table('form_options')->whereIn('group', [...array_keys(self::OPTIONS), 'repair_type'])->delete();
    }
};
