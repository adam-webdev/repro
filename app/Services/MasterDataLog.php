<?php

namespace App\Services;

use App\Models\ActivityLog;

/**
 * Catatan Log aktivitas untuk halaman Data master. Nilai dicatat dengan label yang mudah dibaca
 * (mis. "Area" => "Area 02", bukan area_id), hanya kolom yang benar-benar berubah.
 */
class MasterDataLog
{
    /** @param  array<string, ?string>  $values  label kolom => nilai tampil */
    public static function created(string $type, int $id, string $label, array $values): void
    {
        ActivityLog::record('create', [$type, $id, $label], ['new' => $values]);
    }

    /**
     * @param  array<string, ?string>  $before  label kolom => nilai tampil sebelum disimpan
     * @param  array<string, ?string>  $after  label kolom => nilai tampil sesudah disimpan
     */
    public static function updated(string $type, int $id, string $label, array $before, array $after): bool
    {
        $new = array_filter($after, fn ($v, $k) => ($before[$k] ?? null) !== $v, ARRAY_FILTER_USE_BOTH);
        if (! $new) {
            return false;
        }
        ActivityLog::record('update', [$type, $id, $label], ['old' => array_intersect_key($before, $new), 'new' => $new]);

        return true;
    }

    /** Angka untuk tampilan log, mis. 26.5 -> "26,5"; null -> null. */
    public static function number(mixed $v): ?string
    {
        return $v === null || $v === '' ? null : rtrim(rtrim(number_format((float) $v, 2, ',', ''), '0'), ',');
    }
}
