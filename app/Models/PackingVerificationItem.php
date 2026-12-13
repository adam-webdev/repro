<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Satu baris (satu box) di Form Verifikasi Quantity Hasil Packing.
 * Qty = shaft A–E + unset + pinggir; satu shaft penuh = row × column (column berselang-seling "29/28" dihitung per baris).
 */
class PackingVerificationItem extends Model
{
    public $timestamps = false;

    public const SHAFTS = ['A' => 'shaft_a', 'B' => 'shaft_b', 'C' => 'shaft_c', 'D' => 'shaft_d', 'E' => 'shaft_e'];

    /** Batas angka isian row / column dan isi per shaft, supaya salah ketik (mis. 1600 bukan 16) tertahan. */
    public const MAX_ROWS = 200;

    public const MAX_COLUMNS = 200;

    protected $guarded = [];

    protected $casts = ['thickness_mm' => 'float', 'length_mm' => 'float'];

    public function form()
    {
        return $this->belongsTo(PackingVerification::class, 'packing_verification_id');
    }

    public function customer()
    {
        return $this->belongsTo(Customer::class);
    }

    /** Foto box: kondisi packaging, label & susunan packing. */
    public function attachments()
    {
        return $this->morphMany(Attachment::class, 'attachable')->orderBy('id');
    }

    /**
     * Isian column: satu angka ("16") atau dua angka berselang-seling ("29/28", "29 / 28").
     * Hasil rapi ("29/28"), atau null bila tidak valid.
     */
    public static function normalizeColumns(mixed $raw): ?string
    {
        if (! is_string($raw) && ! is_int($raw)) {
            return null;
        }
        if (! preg_match('/^\s*(\d{1,3})\s*(?:\/\s*(\d{1,3})\s*)?$/', (string) $raw, $m)) {
            return null;
        }
        $parts = array_map('intval', array_filter([$m[1], $m[2] ?? null], fn ($v) => $v !== null && $v !== ''));
        foreach ($parts as $n) {
            if ($n < 1 || $n > self::MAX_COLUMNS) {
                return null;
            }
        }

        return implode('/', $parts);
    }

    /**
     * Isi satu shaft penuh. Column "29/28": baris ganjil 29 pipa, baris genap 28 (susunan selang-seling),
     * mis. 14 row → 7 × 29 + 7 × 28 = 399.
     */
    public static function perShaft(int $rows, string $columns): int
    {
        [$odd, $even] = array_map('intval', explode('/', $columns)) + [1 => null];
        $even ??= $odd;

        return (int) (ceil($rows / 2) * $odd + floor($rows / 2) * $even);
    }

    /** @return array<string, ?int> isi shaft A–E */
    public function shafts(): array
    {
        return array_map(fn (string $col) => $this->{$col} === null ? null : (int) $this->{$col}, self::SHAFTS);
    }

    /** Ukuran, mis. "42,7 × 1,6 × 406" atau "40/20 × 1,6 × 866". */
    public function sizeText(): string
    {
        $n = fn ($v) => $v === null ? null : str_replace('.', ',', rtrim(rtrim(number_format((float) $v, 2, '.', ''), '0'), '.'));

        return collect([str_replace('.', ',', (string) $this->dia), $n($this->thickness_mm), $n($this->length_mm)])->filter()->join(' × ');
    }
}
