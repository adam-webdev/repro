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
