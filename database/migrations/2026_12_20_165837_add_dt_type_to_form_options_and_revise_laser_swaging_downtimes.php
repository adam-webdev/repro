<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Revisi 20 Des 2026:
 *  - Pilihan Downtime punya kategori Planned DT / Unplanned DT (form_options.dt_type). Pilihan yang terhubung ke kolom DT Excel
 *    mengikuti tipe kolom itu; Briefing & Ganti Pahat Flank = Planned DT.
 *  - Mesin Laser & Swaging (EXS) memakai daftar downtime sendiri (pilihan "Mesin lainnya" tidak lagi muncul di mesin itu):
 *    daftar & kategori sesuai tabel revisi. Pilihan laser yang tidak ada di tabel dibiarkan tanpa kategori (diisi di Data master).
 *    Database baru (belum ada pilihan Laser / EXS) mendapat daftar ini dari DatabaseSeeder (config production.form_options).
 */
return new class extends Migration
{
    /** @var array<string, list<array{0: string, 1: string, 2?: string}>> [label, dt_type, label lama yang diganti] */
    private const LISTS = [
        'laser' => [
            ['Ganti Gas', 'planned'],
            ['Marking LT', 'planned'],
            ['Packing', 'planned'],
            ['Charge Cekam', 'planned'],
            ['Bersihkan Nozzle', 'planned'],
            ['Seting Parameter', 'planned'],
            ['Loader Error', 'unplanned'],
            ['Repair / Setting Burry', 'unplanned', 'Repair Burry'],
            ['Pembersihan Lensa', 'planned'],
        ],
        'exs' => [
            ['Seting Coaxial Ekpand', 'unplanned'],
            ['Seting Coaxial Swaging', 'unplanned'],
            ['Bongkar/Pasang Dies', 'unplanned'],
            ['Seting Ulang Panjang', 'unplanned'],
            ['Pembersihan Dies', 'unplanned'],
            ['Repair Gosok Dies', 'unplanned'],
            ['Pipa Nyangkut', 'unplanned'],
        ],
    ];

    public function up(): void
    {
        Schema::table('form_options', function (Blueprint $table) {
            $table->string('dt_type', 10)->nullable()->after('machine_type');
        });

        // Mesin lainnya: ikut tipe kolom DT Excel yang terhubung
        $reasonTypes = DB::table('downtime_reasons')->whereIn('dt_type', ['planned', 'unplanned'])->pluck('dt_type', 'id');
        foreach (DB::table('form_options')->where('group', 'dt')->whereNull('machine_type')->get(['id', 'label', 'downtime_reason_id']) as $o) {
            $type = in_array($o->label, ['Briefing', 'Ganti Pahat Flank'], true) ? 'planned' : ($reasonTypes[$o->downtime_reason_id] ?? 'unplanned');
            DB::table('form_options')->where('id', $o->id)->update(['dt_type' => $type]);
        }

        foreach (self::LISTS as $machineType => $rows) {
            $existing = DB::table('form_options')->where('group', 'dt')->where('machine_type', $machineType);
            if (! (clone $existing)->exists()) {
                continue;
            }
            $shift = count($rows);
            // pilihan lama yang tidak ada di tabel revisi tetap aktif, pindah ke bawah daftar
            (clone $existing)->whereNotIn('label', collect($rows)->flatMap(fn ($r) => [$r[0], $r[2] ?? $r[0]])->all())
                ->orderBy('sort')->get(['id'])->each(function ($o) use (&$shift) {
                    DB::table('form_options')->where('id', $o->id)->update(['sort' => ++$shift]);
                });
            foreach ($rows as $i => $row) {
                [$label, $type] = $row;
                $found = (clone $existing)->whereIn('label', array_filter([$label, $row[2] ?? null]))->orderByRaw('label = ? DESC', [$label])->first();
                $values = ['label' => $label, 'dt_type' => $type, 'sort' => $i + 1, 'updated_at' => now()];
                if ($found) {
                    DB::table('form_options')->where('id', $found->id)->update($values);
                } else {
                    DB::table('form_options')->insert($values + ['group' => 'dt', 'machine_type' => $machineType, 'is_active' => true, 'created_at' => now()]);
                }
            }
        }
    }

    public function down(): void
    {
        DB::table('form_options')->where('group', 'dt')->where('machine_type', 'laser')->where('label', 'Repair / Setting Burry')->update(['label' => 'Repair Burry']);
        Schema::table('form_options', function (Blueprint $table) {
            $table->dropColumn('dt_type');
        });
    }
};
