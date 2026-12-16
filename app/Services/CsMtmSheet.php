<?php

namespace App\Services;

use App\Models\Machine;

/**
 * Check sheet incoming CS MTM (01/CS/MTM/I/2023, lembar "CONTOH CHECK SHEET (6)" di resources/templates/cs-mtm.xlsx)
 * untuk mesin EXSW: STEM, STEERING K0JA. Karu mengisi kolom J–U kertas: satu hasil ukur (angka desimal, kolom "1") + judge OK / NG
 * untuk setiap titik item 1–10 (wajib; judge otomatis dari batas toleransi), dan judge item appearance 11–15 (opsional).
 *
 * Disimpan di evaluation_checks.check_sheet:
 * ['dimension' => ['1ac' => ['values' => [26.5], 'judge' => 'OK'], …], 'appearance' => ['11' => 'OK' | 'NG' | null, …]]
 */
class CsMtmSheet
{
    /** Jenis mesin (config production.machine_types) yang memakai check sheet ini. */
    public const MACHINE_TYPE = 'exs';

    /** Jumlah hasil ukur per titik (kertas menyediakan 5 kolom, pabrik cukup mengisi 1). */
    public const SAMPLES = 1;

    public const JUDGES = ['OK', 'NG'];

    public const MAX_VALUE = 10000;

    /**
     * Item dimensi sesuai kertas. min / max = batas toleransi (inklusif, null = tanpa batas) untuk judge otomatis.
     * points: [label titik, baris Excel]; titik tanpa label = satu baris gabungan di kertas.
     *
     * @var list<array{no: string, item: string, nominal: string, tolerance: string, instrument: string, min: ?float, max: ?float, points: list<array{0: string, 1: int}>}>
     */
    private const DIMENSIONS = [
        ['no' => '1', 'item' => 'OD Swaging', 'nominal' => '26,5', 'tolerance' => '± 0,5', 'instrument' => 'Caliper', 'min' => 26.0, 'max' => 27.0, 'points' => [['a-c', 8], ['b-d', 9]]],
        ['no' => '2', 'item' => 'OD Center', 'nominal' => '32', 'tolerance' => '± 0,25', 'instrument' => 'Caliper', 'min' => 31.75, 'max' => 32.25, 'points' => [['a-c', 10], ['b-d', 11]]],
        ['no' => '3', 'item' => 'OD Expand', 'nominal' => '34,8', 'tolerance' => '+0,5 / 0', 'instrument' => 'Caliper', 'min' => 34.8, 'max' => 35.3, 'points' => [['a-c', 12], ['b-d', 13]]],
        ['no' => '4', 'item' => 'Panjang Expand', 'nominal' => '45', 'tolerance' => '+3 / 0', 'instrument' => 'Caliper', 'min' => 45.0, 'max' => 48.0, 'points' => [['', 14]]],
        ['no' => '5', 'item' => 'Panjang Swaging', 'nominal' => '85', 'tolerance' => '+1 / 0', 'instrument' => 'Caliper', 'min' => 85.0, 'max' => 86.0, 'points' => [['', 16]]],
        ['no' => '6a', 'item' => 'Panjang Total', 'nominal' => '292', 'tolerance' => '+1 / -0,5', 'instrument' => 'Caliper', 'min' => 291.5, 'max' => 293.0, 'points' => [['', 18]]],
        ['no' => '6b', 'item' => 'Panjang Area Welding', 'nominal' => '291', 'tolerance' => 'Min', 'instrument' => 'Caliper', 'min' => 291.0, 'max' => null, 'points' => [['', 20]]],
        ['no' => '7', 'item' => 'Tebal Area Swaging', 'nominal' => '5,4', 'tolerance' => 'Min', 'instrument' => 'Micrometer', 'min' => 5.4, 'max' => null, 'points' => [['a', 22], ['b', 23], ['c', 24], ['d', 25]]],
        ['no' => '8', 'item' => 'Tebal Area Expand', 'nominal' => '4,7', 'tolerance' => 'Min', 'instrument' => 'Micrometer', 'min' => 4.7, 'max' => null, 'points' => [['a', 26], ['b', 27], ['c', 28], ['d', 29]]],
        ['no' => '9', 'item' => 'Coaxialitas Area Swaging', 'nominal' => '0,2', 'tolerance' => 'Max', 'instrument' => 'Dial', 'min' => null, 'max' => 0.2, 'points' => [['', 30]]],
        ['no' => '10', 'item' => 'Coaxialitas Area Expand', 'nominal' => '0,25', 'tolerance' => 'Max', 'instrument' => 'Dial', 'min' => null, 'max' => 0.25, 'points' => [['', 32]]],
    ];

    /** @var list<array{no: string, item: string, standard: string, row: int}> */
    private const APPEARANCE = [
        ['no' => '11', 'item' => 'Crack or Flaws', 'standard' => 'No Harmfull Crack or Flaws', 'row' => 35],
        ['no' => '12', 'item' => 'Rust', 'standard' => 'No Rust', 'row' => 36],
        ['no' => '13', 'item' => 'Burrs', 'standard' => 'No Burrs', 'row' => 37],
        ['no' => '14', 'item' => 'Scratch', 'standard' => 'No Scratch', 'row' => 38],
        ['no' => '15', 'item' => 'Dent', 'standard' => 'No Dent', 'row' => 39],
    ];

    public const PART_NAME = 'STEM, STEERING K0JA';

    /** Apakah pengecekan di mesin ini memakai check sheet CS MTM (mesin EXSW). */
    public static function appliesTo(?string $machineCode): bool
    {
        return $machineCode !== null && Machine::formType($machineCode) === self::MACHINE_TYPE;
    }

    /**
     * Titik ukur dimensi (satu baris input): kunci unik, nomor item, nama item, titik, baris Excel,
     * first = baris pertama item (untuk rowspan), span = jumlah titik item.
     *
     * @return list<array{key: string, no: string, item: string, nominal: string, tolerance: string, instrument: string, min: ?float, max: ?float, point: string, row: int, first: bool, span: int}>
     */
    public static function rows(): array
    {
        $rows = [];
        foreach (self::DIMENSIONS as $d) {
            foreach ($d['points'] as $i => [$point, $row]) {
                $rows[] = [
                    'key' => $d['no'].str_replace('-', '', $point),
                    'no' => $d['no'], 'item' => $d['item'], 'nominal' => $d['nominal'], 'tolerance' => $d['tolerance'], 'instrument' => $d['instrument'],
                    'min' => $d['min'], 'max' => $d['max'],
                    'point' => $point, 'row' => $row, 'first' => $i === 0, 'span' => count($d['points']),
                ];
            }
        }

        return $rows;
    }

    /** @return list<array{no: string, item: string, standard: string, row: int}> */
    public static function appearance(): array
    {
        return self::APPEARANCE;
    }

    /** Definisi untuk form (Alpine). */
    public static function config(): array
    {
        return ['type' => self::MACHINE_TYPE, 'rows' => self::rows(), 'appearance' => self::APPEARANCE, 'samples' => self::SAMPLES, 'part' => self::PART_NAME];
    }

    /**
     * Judge otomatis satu titik: OK bila semua hasil ukur di dalam batas toleransi (inklusif), selain itu NG.
     *
     * @param  array{min: ?float, max: ?float}  $row
     * @param  list<float>  $values
     */
    public static function judge(array $row, array $values): string
    {
        foreach ($values as $v) {
            $v = round((float) $v, 2);
            if (($row['min'] !== null && $v < $row['min']) || ($row['max'] !== null && $v > $row['max'])) {
                return 'NG';
            }
        }

        return 'OK';
    }

    /** Label titik untuk pesan / tampilan, mis. "1 OD Swaging a-c". */
    public static function rowLabel(array $row): string
    {
        return trim($row['no'].' '.$row['item'].' '.$row['point']);
    }

    /** Label satu hasil ukur, mis. "1 OD Swaging a-c" (atau "… no. 2" bila lebih dari satu sampel). */
    private static function sampleLabel(array $row, int $n): string
    {
        return self::rowLabel($row).(self::SAMPLES > 1 ? ' no. '.($n + 1) : '');
    }

    /**
     * Periksa isian check sheet; kunci error relatif ke $prefix (mis. "checks.0.check_sheet").
     * Item 1–10: hasil ukur wajib angka desimal ≥ 0 (maks. 2 angka di belakang koma); judge dihitung otomatis.
     * Appearance 11–15: judge opsional, bila diisi harus OK / NG.
     *
     * @return array<string, string>
     */
    public static function errors(mixed $sheet, string $prefix): array
    {
        if (! is_array($sheet)) {
            return [$prefix => 'Check sheet CS MTM wajib diisi untuk mesin EXSW.'];
        }
        $errors = [];
        foreach (self::rows() as $row) {
            $entry = $sheet['dimension'][$row['key']] ?? null;
            $values = is_array($entry['values'] ?? null) ? array_values($entry['values']) : [];
            for ($n = 0; $n < self::SAMPLES; $n++) {
                $key = "$prefix.dimension.{$row['key']}.values.$n";
                $v = $values[$n] ?? null;
                $v = is_string($v) ? str_replace(',', '.', trim($v)) : $v;
                if ($v === null || $v === '') {
                    $errors[$key] = self::sampleLabel($row, $n).' wajib diisi.';
                } elseif (! is_numeric($v) || ! preg_match('/^\d+(\.\d{1,2})?$/', (string) $v)) {
                    $errors[$key] = self::sampleLabel($row, $n).' harus angka desimal ≥ 0, maks. 2 angka di belakang koma (mis. 26,45).';
                } elseif ((float) $v > self::MAX_VALUE) {
                    $errors[$key] = self::sampleLabel($row, $n).' maksimal '.self::MAX_VALUE.'.';
                }
            }
        }
        foreach (self::APPEARANCE as $a) {
            $judge = $sheet['appearance'][$a['no']] ?? null;
            if ($judge !== null && $judge !== '' && ! in_array($judge, self::JUDGES, true)) {
                $errors["$prefix.appearance.{$a['no']}"] = 'Judge '.$a['no'].' '.$a['item'].' harus OK / NG.';
            }
        }

        return $errors;
    }

    /**
     * Bentuk bersih untuk disimpan (hanya kunci yang dikenal, angka sebagai float, judge dihitung dari batas toleransi,
     * isian judge dari form diabaikan). Panggil setelah errors() kosong.
     *
     * @return array{dimension: array<string, array{values: list<float>, judge: string}>, appearance: array<string, ?string>}
     */
    public static function normalize(array $sheet): array
    {
        $out = ['dimension' => [], 'appearance' => []];
        foreach (self::rows() as $row) {
            $entry = $sheet['dimension'][$row['key']];
            $values = array_map(fn ($v) => (float) str_replace(',', '.', (string) $v), array_slice(array_values($entry['values']), 0, self::SAMPLES));
            $out['dimension'][$row['key']] = ['values' => $values, 'judge' => self::judge($row, $values)];
        }
        foreach (self::APPEARANCE as $a) {
            $judge = $sheet['appearance'][$a['no']] ?? null;
            $out['appearance'][$a['no']] = in_array($judge, self::JUDGES, true) ? $judge : null;
        }

        return $out;
    }

    /** Titik / item yang dinilai NG, mis. ["1 OD Swaging a-c", "12 Rust"]. */
    public static function ngPoints(?array $sheet): array
    {
        if (! $sheet) {
            return [];
        }
        $ng = [];
        foreach (self::rows() as $row) {
            if (($sheet['dimension'][$row['key']]['judge'] ?? null) === 'NG') {
                $ng[] = self::rowLabel($row);
            }
        }
        foreach (self::APPEARANCE as $a) {
            if (($sheet['appearance'][$a['no']] ?? null) === 'NG') {
                $ng[] = $a['no'].' '.$a['item'];
            }
        }

        return $ng;
    }

    /** Ringkasan satu baris untuk riwayat / export lain, mis. "OK semua" atau "NG: 1 OD Swaging a-c". */
    public static function summary(?array $sheet): ?string
    {
        if (! $sheet) {
            return null;
        }
        $ng = self::ngPoints($sheet);

        return $ng ? 'NG: '.implode(', ', $ng) : 'OK semua';
    }

    /** Semua isian dalam satu teks (untuk riwayat perubahan), mis. "1 OD Swaging a-c: 26,5 OK; …". */
    public static function auditText(?array $sheet): ?string
    {
        if (! $sheet) {
            return null;
        }
        $parts = [];
        foreach (self::rows() as $row) {
            $e = $sheet['dimension'][$row['key']] ?? null;
            $parts[] = self::rowLabel($row).': '.implode('/', array_map([self::class, 'number'], $e['values'] ?? [])).' '.($e['judge'] ?? '–');
        }
        foreach (self::APPEARANCE as $a) {
            if ($judge = $sheet['appearance'][$a['no']] ?? null) {
                $parts[] = $a['no'].' '.$a['item'].': '.$judge;
            }
        }

        return implode('; ', $parts);
    }

    /** Angka hasil ukur untuk tampilan (koma desimal, tanpa nol di belakang). */
    public static function number(mixed $v): string
    {
        return $v === null ? '–' : rtrim(rtrim(number_format((float) $v, 2, ',', ''), '0'), ',');
    }
}
