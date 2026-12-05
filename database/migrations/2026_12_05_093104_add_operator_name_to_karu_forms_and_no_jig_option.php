<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Form karu: "Menggantikan karu" diganti "Nama operator" (wajib untuk isian baru; form lama boleh kosong),
 * dan opsi jig "Tanpa JIG" di Form Daily Supervisor.
 */
return new class extends Migration
{
    private const TABLES = ['production_forms', 'evaluation_forms', 'packing_forms'];

    public function up(): void
    {
        foreach (self::TABLES as $name) {
            Schema::table($name, function (Blueprint $table) {
                $table->string('operator_name', 100)->nullable()->after('substitute_for_id');
            });
        }

        $exists = DB::table('form_options')->where('group', 'jig')->whereNull('machine_type')->where('label', 'Tanpa JIG');
        if ($exists->exists()) {
            $exists->update(['is_active' => true, 'updated_at' => now()]);

            return;
        }
        DB::table('form_options')->insert([
            'group' => 'jig', 'machine_type' => null, 'label' => 'Tanpa JIG', 'is_active' => true,
            'sort' => (int) DB::table('form_options')->where('group', 'jig')->max('sort') + 1,
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        foreach (self::TABLES as $name) {
            Schema::table($name, function (Blueprint $table) {
                $table->dropColumn('operator_name');
            });
        }
        DB::table('form_options')->where('group', 'jig')->whereNull('machine_type')->where('label', 'Tanpa JIG')->update(['is_active' => false, 'updated_at' => now()]);
    }
};
