<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class FormOption extends Model
{
    protected $guarded = [];

    protected $casts = ['is_active' => 'boolean'];

    public const GROUPS = [
        'setup' => 'Set Up', 'bongkar' => 'Bongkar', 'dt' => 'Downtime', 'compliance' => 'Kontrol Kepatuhan', 'visual' => 'Visual', 'jig' => 'JIG',
        'packaging' => 'Jenis Packaging', 'packing_type' => 'Jenis Packing', 'packing_compliance' => 'Kontrol Kepatuhan Packing / Repair',
        'repair_compliance' => 'Kontrol Kepatuhan Repair', 'repair_type' => 'Jenis Problem / Defect Repair', 'repair_tool' => 'Alat Bantu / Bahan Repair',
        'repair_department' => 'Requesting Departemen / Original Problem',
    ];

    /** Pilihan "Lain-lain" pada jenis problem / defect repair (diikuti isian teks). */
    public const OTHER = 'Lain-lain';

    /** Kontrol kepatuhan yang wajib disertai foto / link gambar pipa. */
    public const VISUAL_PIPE = 'Pengecekan visual pipa';

    /** Jig yang wajib disertai ukuran jig. */
    public const JIG_WITH_SIZE = ['JIG In', 'JIG Out'];

    /**
     * Id opsi jig yang wajib disertai ukuran (JIG In / JIG Out).
     *
     * @return list<int>
     */
    public static function jigSizeIds(): array
    {
        return static::where('group', 'jig')->whereIn('label', self::JIG_WITH_SIZE)->pluck('id')->map(fn ($id) => (int) $id)->all();
    }

    /** Opsi jig "Tanpa JIG": tidak boleh digabung dengan jig lain. */
    public const NO_JIG = 'Tanpa JIG';

    /** Id opsi jig "Tanpa JIG" (null jika belum ada). */
    public static function noJigId(): ?int
    {
        return static::where('group', 'jig')->whereNull('machine_type')->where('label', self::NO_JIG)->value('id');
    }

    /** Id opsi kontrol kepatuhan "Pengecekan visual pipa" (null jika belum ada). $group = compliance | packing_compliance | repair_compliance. */
    public static function visualPipeId(string $group = 'compliance'): ?int
    {
        return static::where('group', $group)->where('label', self::VISUAL_PIPE)->value('id');
    }

    /**
     * Kelompok pilihan per form (halaman Data master › Pilihan form karu). Set Up, Bongkar & Downtime = menit hilang
     * di Form Rekapan (terhubung ke kolom DT Excel); kelompok lain hanya ceklis.
     *
     * @var array<string, array{label: string, groups: list<string>}>
     */
    public const FORMS = [
        'rekapan' => ['label' => 'Form Rekapan', 'groups' => ['setup', 'bongkar', 'dt']],
        'supervisor' => ['label' => 'Form Daily Supervisor', 'groups' => ['jig', 'visual', 'compliance']],
        'packing' => ['label' => 'Daily Supervisor Packing', 'groups' => ['packaging', 'packing_type', 'packing_compliance']],
        'repair' => ['label' => 'Repair', 'groups' => ['repair_type', 'repair_tool', 'repair_department', 'repair_compliance']],
    ];

    /** Kelompok yang menit-nya dihitung (Set Up / Downtime) dan terhubung ke kolom DT Excel. */
    public const TIME_GROUPS = ['setup', 'bongkar', 'dt'];

    /** Kategori pilihan Downtime (kolom dt_type). */
    public const DT_TYPES = ['planned' => 'Planned DT', 'unplanned' => 'Unplanned DT'];

    /**
     * Jenis mesin pilihan Downtime: null = "Mesin lainnya" saja. Mesin Laser & EXS (Swaging) hanya memakai daftarnya sendiri.
     * Set Up & Bongkar berlaku untuk semua mesin (jenis mesin tidak dipakai).
     */
    public function fitsMachineType(?string $machineType): bool
    {
        return $this->group !== 'dt' || ($this->machine_type ?? 'umum') === ($machineType ?: 'umum');
    }

    /** Label kategori: Set Up / Bongkar / Planned DT / Unplanned DT / "Kategori belum ditentukan". */
    public function categoryLabel(): string
    {
        return match ($this->group) {
            'setup' => 'Set Up',
            'bongkar' => 'Bongkar',
            default => self::DT_TYPES[$this->dt_type] ?? 'Kategori belum ditentukan',
        };
    }

    /**
     * Label yang dipakai logika aplikasi (ukuran jig, tanpa jig, foto visual pipa, isian "Lain-lain"):
     * labelnya tidak boleh diubah dan pilihannya tidak boleh dinonaktifkan.
     *
     * @return list<string>
     */
    public static function systemLabels(string $group): array
    {
        return match ($group) {
            'jig' => [...self::JIG_WITH_SIZE, self::NO_JIG],
            'compliance', 'packing_compliance', 'repair_compliance' => [self::VISUAL_PIPE],
            'repair_type' => [self::OTHER],
            default => [],
        };
    }

    public function isSystem(): bool
    {
        return in_array($this->label, self::systemLabels($this->group), true);
    }

    public function downtimeReason()
    {
        return $this->belongsTo(DowntimeReason::class);
    }

    /** Label pilihan atau teks manual "Lainnya". */
    public static function display(?self $option, ?string $other): ?string
    {
        if ($option) {
            return $option->label;
        }

        return $other ? 'Lainnya: '.$other : null;
    }
}
