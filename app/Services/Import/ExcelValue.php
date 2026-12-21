<?php

namespace App\Services\Import;

use DateTimeImmutable;
use DateTimeInterface;
use OpenSpout\Common\Entity\Cell;
use OpenSpout\Common\Entity\Cell\FormulaCell;
use OpenSpout\Common\Entity\Row;

/** Helper konversi nilai sel Excel. */
class ExcelValue
{
    /**
     * Nilai sel satu baris. Sel berisi rumus diambil hasil terakhir yang tersimpan di file (bukan teks rumusnya),
     * jadi file .xlsm yang tanggal/qty-nya berupa rumus tetap terbaca. Rumus tidak dihitung ulang di server
     * karena sering merujuk ke file lain.
     *
     * @return array<int, mixed>
     */
    public static function rowValues(Row $row): array
    {
        return array_map(
            fn (Cell $cell): mixed => $cell instanceof FormulaCell ? $cell->getComputedValue() : $cell->getValue(),
            $row->cells,
        );
    }

    public static function header(mixed $v): string
    {
        $s = strtolower(trim((string) $v));
        $s = trim(preg_replace('/[^a-z0-9]+/', ' ', $s));

        return $s === '' ? '-' : $s;
    }

    public static function str(mixed $v): ?string
    {
        if ($v === null) {
            return null;
        }
        if ($v instanceof DateTimeInterface) {
            return $v->format('Y-m-d');
        }
        if (is_float($v) && floor($v) == $v) {
            $v = (string) (int) $v;
        }
        $s = trim((string) $v);
        if ($s === '' || str_starts_with($s, '=') || in_array(strtoupper($s), ['#N/A', '#REF!', '#VALUE!'], true)) {
            return null;
        }

        return $s;
    }

    public static function num(mixed $v): float
    {
        if (is_int($v) || is_float($v)) {
            return (float) $v;
        }
        if (is_bool($v) || $v === null || is_object($v)) {
            return 0.0; // tanggal / jam di kolom angka: ditandai lewat isInvalidNumber()
        }
        $s = trim((string) $v);
        if ($s === '' || $s === '-') {
            return 0.0;
        }
        // 1.234,5 -> 1234.5 ; 1,5 -> 1.5
        if (preg_match('/^-?[\d.]+,\d+$/', $s)) {
            $s = str_replace(['.', ','], ['', '.'], $s);
        }

        return is_numeric($s) ? (float) $s : 0.0;
    }

    /** Sel kolom angka berisi teks yang bukan angka (mis. "banyak"); kosong / "-" bukan masalah. */
    public static function isInvalidNumber(mixed $v): bool
    {
        if ($v === null || is_int($v) || is_float($v) || is_bool($v)) {
            return false;
        }
        if (is_object($v)) {
            return true; // mis. tanggal / jam di kolom angka
        }
        $s = trim((string) $v);
        if ($s === '' || $s === '-') {
            return false;
        }
        if (preg_match('/^-?[\d.]+,\d+$/', $s)) {
            $s = str_replace(['.', ','], ['', '.'], $s);
        }

        return ! is_numeric($s);
    }

    public static function date(mixed $v): ?string
    {
        if ($v instanceof DateTimeInterface) {
            return $v->format('Y-m-d');
        }
        if (is_int($v) || is_float($v)) {
            if ($v > 20000 && $v < 80000) {
                return (new DateTimeImmutable('1899-12-30'))->modify('+'.(int) $v.' days')->format('Y-m-d');
            }

            return null;
        }
        $s = trim((string) $v);
        foreach (['d/m/Y', 'd-m-Y', 'Y-m-d', 'd.m.Y', 'j/n/Y', 'Y-m-d H:i:s'] as $f) {
            $d = DateTimeImmutable::createFromFormat('!'.$f, $s);
            if ($d && $d->format($f) === $s) {
                return $d->format('Y-m-d');
            }
        }

        return null;
    }

    public static function time(mixed $v): ?string
    {
        if ($v instanceof DateTimeInterface) {
            return $v->format('H:i:s');
        }
        if (is_int($v) || is_float($v)) {
            if ($v >= 0 && $v < 1.0001) {
                $sec = (int) round($v * 86400) % 86400;

                return sprintf('%02d:%02d:00', intdiv($sec, 3600), intdiv($sec % 3600, 60));
            }

            return null;
        }
        if (preg_match('/^(\d{1,2})[:.](\d{2})/', trim((string) $v), $m) && (int) $m[1] < 24) {
            return sprintf('%02d:%02d:00', $m[1], $m[2]);
        }

        return null;
    }

    public static function minutesBetween(?string $start, ?string $end): ?int
    {
        if (! $start || ! $end) {
            return null;
        }
        [$h1, $m1] = array_map('intval', explode(':', $start));
        [$h2, $m2] = array_map('intval', explode(':', $end));

        return (($h2 * 60 + $m2) - ($h1 * 60 + $m1) + 1440) % 1440;
    }
}
