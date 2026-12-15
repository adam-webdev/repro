<?php

namespace App\Models;

use App\Models\Concerns\HasSubstitute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Laporan Hasil Sortir / Rework / Repair (QCC/QM/29), kartu "Repair" di Form Rekapan.
 * job_type = satu atau lebih dari sortir | rework | repair | lain (dipisah koma); source ("Dari") = tubing | reprocessing | warehouse | customer | lain.
 */
class RepairReport extends Model
{
    use HasSubstitute, SoftDeletes;

    public const JOB_TYPES = ['sortir' => 'Sortir', 'rework' => 'Rework', 'repair' => 'Repair', 'lain' => 'Lain-lain'];

    public const SOURCES = ['tubing' => 'Tubing', 'reprocessing' => 'Reprocessing', 'warehouse' => 'Warehouse', 'customer' => 'Customer', 'lain' => 'Lainnya'];

    /** attachments.purpose untuk foto laporan (opsional), mis. foto lembar / hasil pekerjaan. */
    public const REPORT_PHOTO = 'report';

    protected $guarded = [];

    protected $casts = ['form_date' => 'date', 'by_substitute' => 'boolean'];

    public function items()
    {
        return $this->hasMany(RepairReportItem::class)->orderBy('seq');
    }

    /** Foto laporan (opsional). Foto MP sudah tidak dipakai; foto lama tetap tampil di sini. */
    public function attachments()
    {
        return $this->morphMany(Attachment::class, 'attachable')->orderBy('id');
    }

    public function machine()
    {
        return $this->belongsTo(Machine::class);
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

    /**
     * Kunci jenis pekerjaan yang dicentang, urut sesuai JOB_TYPES.
     *
     * @return array<int, string>
     */
    public function jobTypes(): array
    {
        $keys = array_filter(array_map('trim', explode(',', (string) $this->job_type)));

        return array_values(array_unique([...array_intersect(array_keys(self::JOB_TYPES), $keys), ...array_diff($keys, array_keys(self::JOB_TYPES))]));
    }

    /** Jenis pekerjaan, mis. "Sortir, Repair" atau "Lain-lain: Buffing". */
    public function jobTypeText(): string
    {
        return collect($this->jobTypes())
            ->map(fn (string $k) => $k === 'lain' ? trim('Lain-lain: '.$this->job_type_other, ': ') : (self::JOB_TYPES[$k] ?? $k))
            ->join(', ');
    }

    /** Asal barang ("Dari"), mis. "Tubing" atau isian bebas untuk Lainnya. */
    public function sourceText(): string
    {
        return $this->source === 'lain' ? ($this->source_other ?: 'Lainnya') : (self::SOURCES[$this->source] ?? (string) $this->source);
    }

    /** No. NCR (bisa lebih dari satu), masing-masing dengan waktu kerja & uraian pekerjaan. */
    public function ncrs()
    {
        return $this->hasMany(RepairReportNcr::class)->orderBy('seq');
    }

    /** Waktu kerja semua NCR, mis. "07:00 – 09:00, 10:00 – 12:00". */
    public function workTimeText(): string
    {
        return $this->ncrs->map->workTimeText()->join(', ');
    }

    /** No. NCR yang diisi, mis. "156/NCR-SEF/XI/2026, 157/NCR-SEF/XI/2026"; kosong bila tidak ada. */
    public function ncrText(): string
    {
        return $this->ncrs->pluck('ncr_no')->filter()->join(', ');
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
        $this->load(['items.customer', 'attachments', 'ncrs', 'machine']);
        $out = [
            'Tanggal' => $this->form_date->format('d/m/Y'),
            'Shift' => $this->shift,
            'Mesin' => $this->machine?->code,
            'Jenis pekerjaan' => $this->jobTypeText(),
            'Dari' => $this->sourceText(),
            'Foto laporan' => $this->attachments->count().' foto',
        ] + $this->substituteSnapshot();
        foreach ($this->ncrs as $n) {
            $p = 'NCR #'.$n->seq.' ';
            $out += [$p.'No. NCR' => $n->ncr_no, $p.'waktu kerja' => $n->workTimeText(), $p.'uraian' => $n->description];
        }
        $num = fn ($v) => $v !== null ? (float) $v : null;
        foreach ($this->items as $it) {
            $p = 'Baris #'.$it->seq.' ';
            $out += [
                $p.'customer' => $it->customer?->name,
                $p.'No. order' => $it->order_no,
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
