<?php

namespace App\Services;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * KPI Repro per bulan.
 * - KPI Dept    : data produksi hasil import Excel (per area atau seluruh departemen).
 * - KPI Individu: Form Rekapan yang diisi karu itu sendiri (data import tidak menyimpan nama karu).
 *
 * Produktivitas = output ÷ jam kerja, Defect ratio = NG ÷ total cutting × 100.
 * Cutting time (KPI Dept & Individu) = waktu kerja − cutting time (jam di luar cutting: set up, bongkar, downtime; makin kecil makin baik).
 * Output = pcs baik (OK), NG = pcs reject, total cutting = OK + NC + reject.
 */
class KpiReproService
{
    /**
     * @param  array{type: string, month: string, area_id: ?int, user_id: ?int}  $f
     * @return array{type: string, month: string, current: array<string, mixed>, previous: array<string, mixed>}
     */
    public function data(array $f): array
    {
        $month = Carbon::createFromFormat('Y-m-d', $f['month'].'-01')->startOfMonth();
        $sum = $f['type'] === 'individu' ? $this->individu(...) : $this->dept(...);

        return [
            'type' => $f['type'],
            'month' => $month->format('Y-m'),
            'current' => $this->metrics($sum($f, $month)),
            'previous' => $this->metrics($sum($f, $month->copy()->subMonthNoOverflow())),
        ];
    }

    /** @return array{output: int, ng: int, total: int, working: int, cutting: int, rows: int} */
    private function dept(array $f, Carbon $month): array
    {
        $r = DB::table('daily_machine_summaries')
            ->whereBetween('production_date', [$month->toDateString(), $month->copy()->endOfMonth()->toDateString()])
            ->when($f['area_id'], fn ($q, $area) => $q->where('area_id', $area))
            ->selectRaw('SUM(ok_qty) output, SUM(reject_qty) ng, SUM(total_cutting_qty) total, SUM(working_minutes) working, SUM(cutting_minutes) cutting, SUM(report_count) n')
            ->first();

        return ['output' => (int) $r->output, 'ng' => (int) $r->ng, 'total' => (int) $r->total,
            'working' => (int) $r->working, 'cutting' => (int) $r->cutting, 'rows' => (int) $r->n];
    }

    /** @return array{output: int, ng: int, total: int, working: int, cutting: int, rows: int} */
    private function individu(array $f, Carbon $month): array
    {
        $r = DB::table('production_form_items as i')
            ->join('production_forms as pf', 'pf.id', '=', 'i.production_form_id')
            ->whereNull('pf.deleted_at')
            ->where('pf.user_id', $f['user_id'])
            ->whereBetween('pf.form_date', [$month->toDateString(), $month->copy()->endOfMonth()->toDateString()])
            ->when($f['area_id'], fn ($q, $area) => $q->where('pf.area_id', $area))
            ->selectRaw('SUM(i.ok_qty) output, SUM(i.second_grade_qty) ng, SUM(COALESCE(i.ok_qty, 0) + COALESCE(i.second_grade_qty, 0) + COALESCE(i.nc_qty, 0)) total,
                SUM(i.working_minutes) working, SUM(i.cutting_minutes) cutting, COUNT(DISTINCT pf.id) n')
            ->first();

        return ['output' => (int) $r->output, 'ng' => (int) $r->ng, 'total' => (int) $r->total,
            'working' => (int) $r->working, 'cutting' => (int) $r->cutting, 'rows' => (int) $r->n];
    }

    /**
     * @param  array{output: int, ng: int, total: int, working: int, cutting: int, rows: int}  $s
     * @return array<string, mixed>
     */
    private function metrics(array $s): array
    {
        return $s + [
            'working_hours' => round($s['working'] / 60, 1),
            'cutting_hours' => round($s['cutting'] / 60, 1),
            'productivity' => $s['working'] > 0 ? round($s['output'] / ($s['working'] / 60), 1) : null,
            'cutting_gap_hours' => $s['rows'] > 0 ? round(($s['working'] - $s['cutting']) / 60, 1) : null,
            'defect_ratio' => $s['total'] > 0 ? round($s['ng'] / $s['total'] * 100, 2) : null,
        ];
    }
}
