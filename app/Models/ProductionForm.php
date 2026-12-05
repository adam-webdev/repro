<?php

namespace App\Models;

use App\Models\Concerns\HasSubstitute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/** Form Rekapan (dulu Form Produksi) yang diisi Karu: satu form = satu tanggal+shift, banyak PRO / mesin, termasuk planning. */
class ProductionForm extends Model
{
    use HasSubstitute, SoftDeletes;

    protected $guarded = [];

    protected $casts = ['form_date' => 'date'];

    public function items()
    {
        return $this->hasMany(ProductionFormItem::class)->orderBy('sort');
    }

    public function user()
    {
        return $this->belongsTo(User::class)->withTrashed();
    }

    public function employee()
    {
        return $this->belongsTo(Employee::class)->withTrashed();
    }

    public function area()
    {
        return $this->belongsTo(Area::class);
    }

    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by')->withTrashed();
    }

    public function updater()
    {
        return $this->belongsTo(User::class, 'updated_by')->withTrashed();
    }

    /** Kolom DT berwarna & filter DT: label dari level hijau / kuning / merah. */
    public const DT_LEVELS = ['good' => 'Hijau', 'warn' => 'Kuning', 'crit' => 'Merah'];

    /** Kelas badge per level (DT & cutting time), sama dengan badge Cutting time di tabel Performa per mesin dashboard. */
    public const LEVEL_CHIPS = ['good' => 'chip-ok', 'warn' => 'chip-warn', 'crit' => 'chip-crit'];

    /** Level warna DT (menit): good = hijau, warn = kuning, crit = merah (batas di config production.dt_levels). */
    public static function dtLevel(int $minutes): string
    {
        $levels = config('production.dt_levels');

        return match (true) {
            $minutes <= $levels['good_max'] => 'good',
            $minutes < $levels['crit_min'] => 'warn',
            default => 'crit',
        };
    }

    /** Cutting time % satu form: total menit cutting / total waktu kerja semua PRO (1 desimal). Null bila waktu kerja kosong. */
    public function cuttingTimePercent(): ?float
    {
        $working = (int) $this->items->sum('working_minutes');

        return $working > 0 ? round($this->items->sum('cutting_minutes') / $working * 100, 1) : null;
    }

    /** NG rate % satu form: reject / total cutting (OK + reject + NC) semua PRO (1 desimal). Null bila belum ada hasil. */
    public function ngRatePercent(): ?float
    {
        $total = (int) $this->items->sum(fn ($it) => (int) $it->ok_qty + (int) $it->second_grade_qty + (int) $it->nc_qty);

        return $total > 0 ? round($this->items->sum('second_grade_qty') / $total * 100, 1) : null;
    }

    /** Level warna cutting time %: good = hijau, warn = kuning, crit = merah (batas di config production.cutting_levels). */
    public static function cuttingLevel(float $percent): string
    {
        $levels = config('production.cutting_levels');

        return match (true) {
            $percent >= $levels['good_min'] => 'good',
            $percent >= $levels['warn_min'] => 'warn',
            default => 'crit',
        };
    }

    /** Subquery total menit DT (bukan set up / bongkar) satu form, untuk filter & ringkasan per area. */
    public static function dtMinutesQuery(): Builder
    {
        return DB::table('production_form_problems as p')
            ->join('production_form_items as i', 'i.id', '=', 'p.production_form_item_id')
            ->whereColumn('i.production_form_id', 'production_forms.id')
            ->where('p.kind', 'dt')
            ->selectRaw('COALESCE(SUM(p.minutes), 0)');
    }

    public function auditType(): string
    {
        return 'production_form';
    }

    public function auditLabel(): string
    {
        return 'Form Rekapan '.$this->form_date->format('d/m/Y').' · Shift '.$this->shift.' · '.$this->user?->name;
    }

    /** Isi form dalam bentuk datar untuk membandingkan sebelum / sesudah edit. */
    public function snapshot(): array
    {
        $this->load(['area', 'items.machine', 'items.problems.option', 'items.attachments']);
        $out = [
            'Tanggal' => $this->form_date->format('d/m/Y'),
            'Shift' => $this->shift,
            'Area' => $this->area?->name,
        ] + $this->substituteSnapshot();
        foreach ($this->items as $i => $it) {
            $p = 'Mesin #'.($i + 1).' ';
            $out += [
                $p.'mesin' => $it->machine?->code,
                $p.'no. PRO' => $it->order_no,
                $p.'dimensi' => $it->dimension,
                $p.'start planning' => $it->planned_start ? substr($it->planned_start, 0, 5) : null,
                $p.'qty planning' => $it->planned_qty,
                $p.'waktu kerja' => $it->working_minutes,
                $p.'cutting time' => $it->cutting_minutes,
                $p.'std output' => $it->std_output !== null ? (float) $it->std_output : null,
                $p.'act output' => $it->act_output !== null ? (float) $it->act_output : null,
                $p.'OK' => $it->ok_qty,
                $p.'reject' => $it->second_grade_qty,
                $p.'keterangan reject' => $it->reject_reason,
                $p.'NC' => $it->nc_qty,
                $p.'keterangan NC' => $it->nc_reason,
                $p.'keterangan' => $it->note,
                $p.'foto' => $it->attachments->count(),
            ];
            foreach ($it->problems as $j => $pr) {
                $out[$p.'problem '.($j + 1)] = (['setup' => 'Set Up', 'bongkar' => 'Bongkar'][$pr->kind] ?? 'DT').': '
                    .FormOption::display($pr->option, $pr->other_text).' · '.($pr->minutes ?? 0).' mnt';
            }
        }

        return $out;
    }
}
