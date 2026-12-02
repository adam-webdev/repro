<?php

namespace App\Models;

use App\Models\Concerns\HasSubstitute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Form Daily Supervisory Control Kepala Regu Marking Packing / Repair (PDR/PP/14).
 * kind = packing | repair; packing_area = eksisting | ekspansi.
 */
class PackingForm extends Model
{
    use HasSubstitute, SoftDeletes;

    public const KINDS = ['packing' => 'Packing', 'repair' => 'Repair'];

    public const AREAS = ['eksisting' => 'Eksisting', 'ekspansi' => 'Ekspansi'];

    /** Jumlah nama MP maksimal per pengecekan. */
    public const MAX_MANPOWER = ['packing' => 1, 'repair' => 6];

    protected $guarded = [];

    protected $casts = ['form_date' => 'date', 'by_substitute' => 'boolean'];

    public function checks()
    {
        return $this->hasMany(PackingCheck::class)->orderBy('seq');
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

    public function kindLabel(): string
    {
        return self::KINDS[$this->kind] ?? ucfirst((string) $this->kind);
    }

    public function areaLabel(): string
    {
        return self::AREAS[$this->packing_area] ?? ucfirst((string) $this->packing_area);
    }

    public function isRepair(): bool
    {
        return $this->kind === 'repair';
    }

    public function auditType(): string
    {
        return 'packing_form';
    }

    public function auditLabel(): string
    {
        return 'Form '.$this->kindLabel().' '.$this->form_date->format('d/m/Y').' · Shift '.$this->shift.' · '.$this->areaLabel().' · '.$this->user?->name;
    }

    public function snapshot(): array
    {
        $this->load(['checks.customer', 'checks.packaging', 'checks.repairType', 'checks.repairTool', 'checks.options', 'checks.attachments', 'checks.pipePhotos', 'checks.optionPhotos']);
        $out = [
            'Jenis' => $this->kindLabel(),
            'Tanggal' => $this->form_date->format('d/m/Y'),
            'Shift' => $this->shift,
            'Area packing' => $this->areaLabel(),
        ] + $this->substituteSnapshot();
        $num = fn ($v) => $v !== null ? (float) $v : null;
        foreach ($this->checks as $c) {
            $p = 'Pengecekan #'.$c->seq.' ';
            $out += [
                $p.'jam' => $c->check_time ? substr($c->check_time, 0, 5) : null,
                $p.'MP' => $c->manpowerText(),
                $p.'No. PRO' => $c->order_no,
                $p.'No. NCR' => $c->ncr_no,
                $p.'customer' => $c->customer?->name,
                $p.'size' => $c->dimension,
                $p.'OD' => $num($c->od_mm),
                $p.'tebal' => $num($c->thickness_mm),
                $p.'tinggi IB' => $num($c->ib_height_mm),
                $p.'Ln1' => $num($c->l1),
                $p.'Ln2' => $num($c->l2),
                $p.'Ln3' => $num($c->l3),
                $p.($this->isRepair() ? 'hasil repair' : 'hasil pack') => $c->output_qty,
                $p.'jenis packaging' => FormOption::display($c->packaging, $c->packaging_other),
                $p.'kondisi packaging' => $c->packagingConditionText(),
                $p.'jenis packing' => $c->packingTypeText(),
                $p.'jenis problem / defect' => $c->defectText(),
                $p.'alat bantu / bahan' => $c->toolText(),
                $p.'requesting departemen' => $c->departmentText(),
                $p.'IK' => $c->conformityText($c->ik_ok),
                $p.'PS' => $c->conformityText($c->ps_ok),
                $p.'kepatuhan' => $c->complianceText(),
                $p.'keterangan' => $c->problem,
                $p.'foto' => $c->attachments->count(),
                $p.'foto visual pipa' => $c->pipePhotos->count() ?: null,
                $p.'link visual pipa' => $c->pipe_photo_url,
                $p.'foto kepatuhan lain' => $c->optionPhotos->count() ?: null,
            ];
        }

        return array_filter($out, fn ($v) => $v !== null && $v !== '');
    }
}
