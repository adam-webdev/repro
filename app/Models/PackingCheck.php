<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

/** Satu baris pengecekan Form Packing / Repair. */
class PackingCheck extends Model
{
    public $timestamps = false;

    protected $guarded = [];

    protected $casts = ['manpower' => 'array', 'ik_ok' => 'boolean', 'ps_ok' => 'boolean', 'packaging_ok' => 'boolean'];

    /** attachments.purpose untuk foto kontrol kepatuhan opsional (Validasi awal ST / Periodikal cek), mis. "opt:12". */
    public static function optionPhotoPurpose(int $optionId): string
    {
        return 'opt:'.$optionId;
    }

    public function form()
    {
        return $this->belongsTo(PackingForm::class, 'packing_form_id');
    }

    public function customer()
    {
        return $this->belongsTo(Customer::class);
    }

    public function packaging()
    {
        return $this->belongsTo(FormOption::class, 'packaging_option_id');
    }

    /** Repair: jenis problem / defect. */
    public function repairType()
    {
        return $this->belongsTo(FormOption::class, 'repair_option_id');
    }

    /** Repair: alat bantu / bahan repair. */
    public function repairTool()
    {
        return $this->belongsTo(FormOption::class, 'repair_tool_option_id');
    }

    /** Jenis packing, kontrol kepatuhan & requesting departemen yang dicentang (dibedakan lewat form_options.group). */
    public function options()
    {
        return $this->belongsToMany(FormOption::class, 'packing_check_options', 'packing_check_id', 'form_option_id')->orderBy('sort');
    }

    /** Evidence foto umum (opsional). */
    public function attachments()
    {
        return $this->morphMany(Attachment::class, 'attachable')->whereNull('purpose');
    }

    /** Foto pengecekan visual pipa (wajib bila kontrol kepatuhan "Pengecekan visual pipa" dicentang). */
    public function pipePhotos()
    {
        return $this->morphMany(Attachment::class, 'attachable')->where('purpose', Attachment::VISUAL_PIPE);
    }

    /** Foto kontrol kepatuhan opsional (Validasi awal ST / Periodikal cek), relasi `optionPhotos.purpose` = "opt:{id}". */
    public function optionPhotos()
    {
        return $this->morphMany(Attachment::class, 'attachable')->where('purpose', 'like', 'opt:%');
    }

    /**
     * Foto kontrol kepatuhan opsional, dikelompokkan per label opsi.
     *
     * @return Collection<string, Collection<int, Attachment>>
     */
    public function optionPhotoGroups()
    {
        $labels = $this->options->pluck('label', 'id');

        return $this->optionPhotos->groupBy(fn (Attachment $a) => $labels[(int) substr($a->purpose, 4)] ?? 'Foto kepatuhan');
    }

    /** @return list<string> */
    public function manpowerNames(): array
    {
        return array_values(array_filter(array_map('trim', $this->manpower ?? [])));
    }

    public function manpowerText(): ?string
    {
        return implode(', ', $this->manpowerNames()) ?: null;
    }

    public function packingTypes()
    {
        return $this->options->where('group', 'packing_type')->values();
    }

    public function compliances()
    {
        return $this->options->whereIn('group', ['packing_compliance', 'repair_compliance'])->values();
    }

    public function departments()
    {
        return $this->options->where('group', 'repair_department')->values();
    }

    /** Requesting departemen / original problem, mis. "Tubing, Warehouse, Lainnya: QC". */
    public function departmentText(): ?string
    {
        $labels = $this->departments()->pluck('label');
        if ($this->department_other) {
            $labels->push('Lainnya: '.$this->department_other);
        }

        return $labels->isNotEmpty() ? $labels->implode(', ') : null;
    }

    public function defectText(): ?string
    {
        return $this->repairType?->label ?? $this->repair_other;
    }

    public function toolText(): ?string
    {
        return $this->repairTool?->label ?? $this->repair_tool_other;
    }

    public function packagingText(): ?string
    {
        return $this->packaging?->label ?? ($this->packaging_other ? 'Lain-lain: '.$this->packaging_other : null);
    }

    public function packagingConditionText(): ?string
    {
        return $this->packaging_ok === null ? null : ($this->packaging_ok ? 'OK' : 'NG');
    }

    public function packingTypeText(): ?string
    {
        return $this->packingTypes()->pluck('label')->implode(', ') ?: null;
    }

    /** Teks kepatuhan untuk tampilan / log / export, mis. "Penggunaan APD, 5R Area, Lainnya: ...". */
    public function complianceText(): ?string
    {
        $labels = $this->compliances()->pluck('label');
        if ($this->compliance_other) {
            $labels->push('Lainnya: '.$this->compliance_other);
        }

        return $labels->isNotEmpty() ? $labels->implode(', ') : null;
    }

    public function conformityText(?bool $ok): ?string
    {
        return $ok === null ? null : ($ok ? 'Sesuai' : 'Tidak sesuai');
    }

    /** Ada proses yang tidak sesuai IK / PS atau kondisi packaging NG (ditandai merah). */
    public function hasNonconformity(): bool
    {
        return $this->ik_ok === false || $this->ps_ok === false || $this->packaging_ok === false;
    }

    /** Panjang Ln1 / Ln2 / Ln3 dengan koma desimal. */
    public static function decimal(mixed $v): ?string
    {
        return $v === null ? null : rtrim(rtrim(number_format((float) $v, 2, ',', '.'), '0'), ',');
    }

    /** @return list<string> */
    public function photoLinks(): array
    {
        return $this->attachments->map->url()->all();
    }

    /** @return list<string> */
    public function pipePhotoLinks(): array
    {
        return array_values(array_filter([...$this->pipePhotos->map->url()->all(), $this->pipe_photo_url]));
    }
}
