<?php

namespace App\Services;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Peringkat Top 10 di halaman Data master: mesin paling banyak dipakai, customer terbesar, material paling sering dipakai.
 * Dihitung dari data produksi hasil import (laporan yang sudah dihapus / diganti tidak ikut).
 * Periode dihitung mundur dari tanggal data produksi terakhir, bukan dari hari ini, supaya tidak kosong saat import terlambat.
 */
class MasterUsageRanking
{
    /** @var array<string, string> kunci ?top= => label tombol */
    public const PERIODS = ['30' => '30 hari', '90' => '3 bulan', 'all' => 'Semua'];

    public const LIMIT = 10;

    public static function period(?string $period): string
    {
        return array_key_exists((string) $period, self::PERIODS) ? (string) $period : 'all';
    }

    /** Tanggal data produksi terakhir (Y-m-d) atau null bila belum ada data. */
    public static function lastDate(): ?string
    {
        $date = DB::table('production_reports')->whereNull('deleted_at')->max('production_date');

        return $date ? substr((string) $date, 0, 10) : null;
    }

    /**
     * Mesin dengan jam kerja terbanyak.
     *
     * @return Collection<int, object{id: int, hours: float, days: int, ok: int}>
     */
    public static function machines(string $period): Collection
    {
        return DB::table('daily_machine_summaries')
            ->when(self::from($period), fn ($q, $from) => $q->where('production_date', '>=', $from))
            ->selectRaw('machine_id id, SUM(working_minutes) / 60 hours, COUNT(DISTINCT production_date) days, SUM(ok_qty) ok')
            ->groupBy('machine_id')->havingRaw('SUM(working_minutes) > 0')
            ->orderByDesc('hours')->limit(self::LIMIT)->get()
            ->map(fn ($r) => (object) ['id' => (int) $r->id, 'hours' => round((float) $r->hours, 1), 'days' => (int) $r->days, 'ok' => (int) $r->ok]);
    }

    /**
     * Customer dengan hasil baik (pcs) terbanyak.
     *
     * @return Collection<int, object{id: int, ok: int, orders: int, days: int}>
     */
    public static function customers(string $period): Collection
    {
        return self::fromReports('customer_id', $period)->orderByDesc('ok')->orderByDesc('orders')->limit(self::LIMIT)->get()->map(self::cast(...));
    }

    /**
     * Material yang paling sering dipakai (jumlah PRO terbanyak).
     *
     * @return Collection<int, object{id: int, ok: int, orders: int, days: int}>
     */
    public static function materials(string $period): Collection
    {
        return self::fromReports('material_id', $period)->orderByDesc('orders')->orderByDesc('ok')->limit(self::LIMIT)->get()->map(self::cast(...));
    }

    private static function fromReports(string $column, string $period): Builder
    {
        return DB::table('production_reports')->whereNull('deleted_at')->whereNotNull($column)
            ->when(self::from($period), fn ($q, $from) => $q->where('production_date', '>=', $from))
            ->selectRaw("$column id, SUM(ok_qty) ok, COUNT(DISTINCT order_no) orders, COUNT(DISTINCT production_date) days")
            ->groupBy($column);
    }

    private static function cast(object $r): object
    {
        return (object) ['id' => (int) $r->id, 'ok' => (int) $r->ok, 'orders' => (int) $r->orders, 'days' => (int) $r->days];
    }

    /** Angka format Indonesia untuk tampilan, mis. 409236 -> "409.236". */
    public static function number(int|float $value, int $decimals = 0): string
    {
        return number_format($value, $decimals, ',', '.');
    }

    /** Tanggal awal periode (inklusif), dihitung mundur dari data terakhir; null = semua data. */
    private static function from(string $period): ?string
    {
        $last = $period === 'all' ? null : self::lastDate();

        return $last ? Carbon::parse($last)->subDays((int) $period - 1)->toDateString() : null;
    }
}
