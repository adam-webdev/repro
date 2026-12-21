<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Satu baris schedule produksi: PRO yang direncanakan jalan di satu mesin pada satu tanggal.
 * source = import (dari Excel schedule) | manual (ditambah / diedit admin di aplikasi).
 */
class ProductionSchedule extends Model
{
    use Auditable;

    protected $guarded = [];

    /** Status PRO di file schedule PPIC (kolom STATUS); hanya info, status PRO aplikasi tetap ditutup supervisor. */
    public const PPIC_STATUSES = ['OPEN', 'CLOSE'];

    protected $casts = [
        'schedule_date' => 'date',
        'start_at' => 'datetime',
        'finish_at' => 'datetime',
        'thickness_mm' => 'float',
        'length_mm' => 'float',
        'planned_kg' => 'float',
        'setup_time' => 'float',
        'work_time' => 'float',
        'total_hours' => 'float',
        'running_hours' => 'float',
        'start_hour' => 'float',
        'stop_hour' => 'float',
    ];

    /** Disimpan tanggal saja (tanpa jam) supaya filter rentang tanggal tepat di semua database. */
    public function setScheduleDateAttribute(mixed $value): void
    {
        $this->attributes['schedule_date'] = $value === null ? null : Carbon::parse($value)->toDateString();
    }

    public function machine()
    {
        return $this->belongsTo(Machine::class);
    }

    public function area()
    {
        return $this->belongsTo(Area::class);
    }

    public function customer()
    {
        return $this->belongsTo(Customer::class);
    }

    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by')->withTrashed();
    }

    public function updater()
    {
        return $this->belongsTo(User::class, 'updated_by')->withTrashed();
    }

    /** Ukuran pipa seperti isian dimensi di form karu, mis. "Ø22,2 × 1,5 × 210" atau pipa kotak "32/32 × 1,2 × 600". */
    public function dimensionText(): string
    {
        $n = fn (?float $v) => $v === null ? null : str_replace('.', ',', self::trimNumber($v));
        $d = $this->diameter_mm === null ? null : str_replace('.', ',', $this->diameter_mm);

        return collect([$d === null ? null : (str_contains($d, '/') ? $d : 'Ø'.$d), $n($this->thickness_mm), $n($this->length_mm)])
            ->filter()->join(' × ');
    }

    /**
     * Isian D (import / input manual): angka (22,2) atau ukuran pipa kotak / persegi panjang (32/32, "40 x 20").
     * Hasil: teks rapi bertitik desimal ("22.2", "32/32", "40/20"), null bila kosong, false bila tidak valid.
     */
    public static function normalizeDiameter(mixed $raw): string|false|null
    {
        if ($raw instanceof DateTimeInterface || is_bool($raw)) {
            return false; // mis. 12/10 yang terbaca Excel sebagai tanggal
        }
        if (is_int($raw) || is_float($raw)) {
            return $raw < 0 || $raw > 100000 ? false : self::trimNumber((float) $raw);
        }
        $text = trim((string) $raw);
        if ($text === '' || $text === '-') {
            return null;
        }
        if (! preg_match('/^\d+(?:[.,]\d+)?(?:\s*[\/xX×*]\s*\d+(?:[.,]\d+)?)?$/u', $text)) {
            return false;
        }
        $parts = [];
        foreach (preg_split('/\s*[\/xX×*]\s*/u', $text) as $part) {
            $value = (float) str_replace(',', '.', $part);
            if ($value > 100000) {
                return false;
            }
            $parts[] = self::trimNumber($value);
        }

        return implode('/', $parts);
    }

    private static function trimNumber(float $value): string
    {
        return rtrim(rtrim(number_format($value, 2, '.', ''), '0'), '.');
    }

    /** Nama proses dari jenis mesin (CUTP = Haven, CUTC = Circle, ...). */
    public static function processName(?string $machineType): ?string
    {
        foreach (config('production.processes') as $name => $types) {
            if (in_array($machineType, $types, true)) {
                return $name;
            }
        }

        return $machineType;
    }

    public function auditType(): string
    {
        return 'production_schedule';
    }

    public function auditLabel(): string
    {
        return 'Schedule '.$this->schedule_date?->format('d/m/Y').' · '.$this->machine?->code.' · PRO '.$this->order_no;
    }
}
