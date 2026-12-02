<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Repair: alat bantu / bahan repair boleh dicentang lebih dari satu (lewat packing_check_options, group repair_tool)
 * + Lain-lain (repair_tool_other). Pilihan tunggal lama dipindahkan ke tabel centang lalu kolomnya dihapus.
 */
return new class extends Migration
{
    public function up(): void
    {
        $rows = DB::table('packing_checks')->whereNotNull('repair_tool_option_id')->get(['id', 'repair_tool_option_id']);
        foreach ($rows as $row) {
            DB::table('packing_check_options')->insertOrIgnore(['packing_check_id' => $row->id, 'form_option_id' => $row->repair_tool_option_id]);
        }

        Schema::table('packing_checks', function (Blueprint $table) {
            $table->dropConstrainedForeignId('repair_tool_option_id');
        });
    }

    public function down(): void
    {
        Schema::table('packing_checks', function (Blueprint $table) {
            $table->foreignId('repair_tool_option_id')->nullable()->after('repair_other')->constrained('form_options')->nullOnDelete();
        });

        $toolIds = DB::table('form_options')->where('group', 'repair_tool')->pluck('id');
        $picked = DB::table('packing_check_options')->whereIn('form_option_id', $toolIds)
            ->selectRaw('packing_check_id, MIN(form_option_id) as tool_id')->groupBy('packing_check_id')->get();
        foreach ($picked as $row) {
            DB::table('packing_checks')->where('id', $row->packing_check_id)->update(['repair_tool_option_id' => $row->tool_id]);
        }
        DB::table('packing_check_options')->whereIn('form_option_id', $toolIds)->delete();
    }
};
