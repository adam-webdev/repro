<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Revisi Form Packing / Repair (PDR/PP/14).
 *  - Packing: kondisi packaging OK / NG; kontrol kepatuhan tambah "Validasi awal ST" & "Periodikal cek" (foto opsional).
 *  - Repair: No. NCR, jenis problem / defect (repair_option_id), alat bantu / bahan repair, requesting departemen
 *    (centang, lewat packing_check_options), kontrol kepatuhan sendiri (Penggunaan APD, 5R Area + Instruksi kerja, Kedisiplinan, Pengecekan visual pipa).
 */
return new class extends Migration
{
    /** @var array<string, list<string>> */
    private const OPTIONS = [
        'packing_compliance' => ['Validasi awal ST', 'Periodikal cek'],
        'repair_compliance' => ['Penggunaan APD', '5R Area', 'Instruksi kerja', 'Kedisiplinan', 'Pengecekan visual pipa'],
        'repair_type' => [
            'Karat luar', 'Karat dalam', 'Karat luar & dalam', 'Baret, scratch & dent', 'Dent smaco', 'Diameter over',
            'Panjang over', 'Panjang minus', 'IB tinggi', 'Cacat material', 'Welding ngetril',
        ],
        'repair_tool' => ['Sender', 'Reamer', 'Gerinda', 'Scottbrite', 'Majun', 'RPO'],
        'repair_department' => ['Tubing', 'Reprocessing', 'Warehouse', 'Return customer', 'Subcont'],
    ];

    public function up(): void
    {
        Schema::table('packing_checks', function (Blueprint $table) {
            $table->string('ncr_no', 30)->nullable()->after('order_no');
            $table->boolean('packaging_ok')->nullable()->after('packaging_other');
            $table->foreignId('repair_tool_option_id')->nullable()->after('repair_other')->constrained('form_options')->nullOnDelete();
            $table->string('repair_tool_other', 150)->nullable()->after('repair_tool_option_id');
            $table->string('department_other', 150)->nullable()->after('repair_tool_other');
        });

        $now = now();
        foreach (self::OPTIONS as $group => $labels) {
            $sort = (int) DB::table('form_options')->where('group', $group)->max('sort');
            foreach ($labels as $label) {
                if (! DB::table('form_options')->where('group', $group)->where('label', $label)->exists()) {
                    DB::table('form_options')->insert([
                        'group' => $group, 'label' => $label, 'sort' => ++$sort, 'is_active' => true, 'created_at' => $now, 'updated_at' => $now,
                    ]);
                }
            }
        }
    }

    public function down(): void
    {
        Schema::table('packing_checks', function (Blueprint $table) {
            $table->dropConstrainedForeignId('repair_tool_option_id');
            $table->dropColumn(['ncr_no', 'packaging_ok', 'repair_tool_other', 'department_other']);
        });
        foreach (self::OPTIONS as $group => $labels) {
            DB::table('form_options')->where('group', $group)->whereIn('label', $labels)->delete();
        }
    }
};
