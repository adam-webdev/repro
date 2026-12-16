<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

class Customer extends Model
{
    protected $guarded = [];

    protected $casts = ['is_active' => 'boolean'];

    /**
     * Nama customer aktif untuk pilihan di form karu (urut abjad). Nama berisi tag HTML (mis. hasil import teks uji "<IMG ...>")
     * tidak ditampilkan; datanya tetap ada untuk ditelusuri.
     *
     * @return Collection<int, string>
     */
    public static function pickList(): Collection
    {
        return static::where('is_active', true)->orderBy('name')->pluck('name')->reject(fn ($n) => preg_match('/[<>]/', (string) $n))->values();
    }

    /** "PT. RINNAI INDONESIA", "PT.RINNAI INDONESIA", " RINNAI INDONESIA" -> "RINNAI INDONESIA"; tag HTML & tanda < > dibuang (isian import / form). */
    public static function normalizeName(?string $name): ?string
    {
        $n = strtoupper(trim(str_replace(['<', '>'], '', strip_tags((string) $name))));
        $n = preg_replace('/^PT(\.\s*|\s+)/', '', $n);
        $n = str_replace(['.', ','], '', $n);
        $n = preg_replace('/\s+TBK$/', '', $n);
        $n = trim(preg_replace('/\s+/', ' ', $n));

        return $n === '' || $n === '#N/A' ? null : $n;
    }
}
