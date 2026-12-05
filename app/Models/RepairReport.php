<?php

namespace App\Models;

use App\Models\Concerns\HasSubstitute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Laporan Hasil Sortir / Rework / Repair (QCC/QM/29), kartu "Repair" di Form Rekapan.
 * job_type = sortir | rework | repair | lain; source ("Dari") = tubing | reprocessing | warehouse | customer | lain.
 */
class RepairReport extends Model
{
    use HasSubstitute, SoftDeletes;

    public const JOB_TYPES = ['sortir' => 'Sortir', 'rework' => 'Rework', 'repair' => 'Repair', 'lain' => 'Lain-lain'];

    public const SOURCES = ['tubing' => 'Tubing', 'reprocessing' => 'Reprocessing', 'warehouse' => 'Warehouse', 'customer' => 'Customer', 'lain' => 'Lainnya'];

    protected $guarded = [];

    protected $casts = ['form_date' => 'date', 'by_substitute' => 'boolean'];

    public function items()
    {
        return $this->hasMany(RepairReportItem::class)->orderBy('seq');
    }

    public function user()
    {
        return $this->belongsTo(User::class)->withTrashed();
    }

    public function employee()
    {
        return $this->belongsTo(Employee::class)->withTrashed();
    }

    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by')->withTrashed();
    }

    public function updater()
    {
        return $this->belongsTo(User::class, 'updated_by')->withTrashed();
    }

    /** Jenis pekerjaan, mis. "Repair" atau "Lain-lain: Buffing". */
    public function jobTypeText(): string
    {
        return $this->job_type === 'lain' ? trim('Lain-lain: '.$this->job_type_other, ': ') : (self::JOB_TYPES[$this->job_type] ?? (string) $this->job_type);
    }

    /** Asal barang ("Dari"), mis. "Tubing" atau isian bebas untuk Lainnya. */
    public function sourceText(): string
    {
        return $this->source === 'lain' ? ($this->source_other ?: 'Lainnya') : (self::SOURCES[$this->source] ?? (string) $this->source);
    }

    /** Waktu kerja, mis. "18:00 – 22:00". */
    public function workTimeText(): string
    {
        return substr((string) $this->start_time, 0, 5).' – '.substr((string) $this->end_time, 0, 5);
    }

    public function auditType(): string
    {
        return 'repair_report';
    }

    public function auditLabel(): string
    {
        return 'Laporan '.$this->jobTypeText().' '.$this->form_date->format('d/m/Y').' · Shift '.$this->shift.' · '.$this->user?->name;
    }

    public function snapshot(): array
    {
        $this->load('items.customer');
        $out = [
            'Tanggal' => $this->form_date->format('d/m/Y'),
            'Shift' => $this->shift,
            'Waktu kerja' => $this->workTimeText(),
            'Jenis pekerjaan' => $this->jobTypeText(),
            'No. NCR' => $this->ncr_no,
            'Uraian' => $this->description,
            'Dari' => $this->sourceText(),
        ] + $this->substituteSnapshot();
        $num = fn ($v) => $v !== null ? (float) $v : null;
        foreach ($this->items as $it) {
            $p = 'Baris #'.$it->seq.' ';
            $out += [
                $p.'customer' => $it->customer?->name,
                $p.'No. order' => $it->order_no,
                $p.'spec' => $it->spec,
                $p.'kode material' => $it->material_code,
                $p.'No. batch' => $it->batch_no,
                $p.'dia' => $num($it->dia),
                $p.'tebal' => $num($it->thickness_mm),
                $p.'panjang' => $num($it->length_mm),
                $p.'OK' => $it->ok_qty,
                $p.'NG' => $it->ng_qty,
                $p.'keterangan' => $it->note,
            ];
        }

        return array_filter($out, fn ($v) => $v !== null && $v !== '');
    }
}
