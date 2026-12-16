<?php

namespace App\Http\Controllers;

use App\Models\Area;
use App\Models\Machine;
use App\Models\User;
use App\Services\DashboardService;
use App\Services\KpiReproService;
use App\Services\MonitoringDailyService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class DashboardController extends Controller
{
    /** Halaman dashboard: production | quality | downtime (menu Dashboard punya 3 child). */
    public const PAGES = ['production' => 'Production', 'quality' => 'Quality', 'downtime' => 'Downtime'];

    /** Dashboard › Production: hasil, yield, shift, area, performa mesin, customer, KPI Repro. */
    public function index(Request $request, DashboardService $service)
    {
        return $this->page($request, $service, 'production');
    }

    /** Dashboard › Quality: NC, reject, yield. */
    public function quality(Request $request, DashboardService $service)
    {
        return $this->page($request, $service, 'quality');
    }

    /** Dashboard › Downtime: Set Up & Downtime untuk evaluasi (jam, frekuensi, penyebab, mesin). */
    public function downtime(Request $request, DashboardService $service)
    {
        return $this->page($request, $service, 'downtime');
    }

    private function page(Request $request, DashboardService $service, string $page)
    {
        return view('dashboard', $this->filterOptions() + [
            'page' => $page,
            'pageTitle' => self::PAGES[$page],
            'filters' => $service->filters($request->all()),
            'range' => DB::table('daily_machine_summaries')->selectRaw('MIN(production_date) min, MAX(production_date) max')->first(),
            'lastImport' => DB::table('import_batches')->where('status', 'done')->max('committed_at'),
        ]);
    }

    public function data(Request $request, DashboardService $service)
    {
        return response()->json($service->data($service->filters($request->all())));
    }

    /** Rincian Set Up / Downtime saat batang atau donat diklik. */
    public function downtimeDetail(Request $request, DashboardService $service): JsonResponse
    {
        $request->validate([
            'category' => ['required', Rule::in(array_keys(config('production.downtime_categories')))],
            'bucket' => 'nullable|date',
            'reason' => 'nullable|string|max:191',
        ]);

        return response()->json($service->downtimeDetail(
            $service->filters($request->all()), $request->string('category'), $request->input('bucket'), $request->input('reason'),
        ));
    }

    /** Tren hasil produksi / yield dengan filter area & mesin milik grafik itu sendiri. */
    public function trend(Request $request, DashboardService $service): JsonResponse
    {
        return response()->json($service->trendData($service->filters($request->all())));
    }

    /** KPI Repro per bulan: KPI Dept (data import, per area) atau KPI Individu (Form Rekapan satu karu). */
    public function kpi(Request $request, KpiReproService $service): JsonResponse
    {
        $data = $request->validate([
            'type' => ['required', Rule::in(['dept', 'individu'])],
            'month' => ['required', 'date_format:Y-m'],
            'area_id' => ['nullable', 'integer', 'exists:areas,id'],
            'user_id' => ['required_if:type,individu', 'nullable', 'integer', Rule::exists('users', 'id')->where('role', 'karu')],
        ], ['user_id.required_if' => 'Pilih nama karu.']);

        return response()->json($service->data([
            'type' => $data['type'],
            'month' => $data['month'],
            'area_id' => isset($data['area_id']) ? (int) $data['area_id'] : null,
            'user_id' => isset($data['user_id']) ? (int) $data['user_id'] : null,
        ]));
    }

    /** Monitoring Karu (layout Monitoring Daily): murni dari Form Produksi karu. */
    public function karu(Request $request, MonitoringDailyService $service)
    {
        return view('forms.monitoring', [
            'filters' => $service->filters($request->all()),
            'groups' => $service->groups(),
            'areas' => $service->areas(),
        ]);
    }

    public function karuData(Request $request, MonitoringDailyService $service)
    {
        return response()->json($service->data($service->filters($request->all()), $request->user()->role !== 'karu'));
    }

    private function filterOptions(): array
    {
        return [
            'areas' => Area::orderBy('name')->get(['id', 'name']),
            'machines' => Machine::orderBy('code')->get(['id', 'code', 'type', 'area_id', 'building']),
            'buildings' => Machine::whereNotNull('building')->distinct()->orderBy('building')->pluck('building'),
            'processes' => $this->processOptions(),
            'karus' => auth()->user()->hasRole('produksi')
                ? User::where('role', 'karu')->orderBy('name')->get(['id', 'name', 'area_id'])
                : collect(),
        ];
    }

    /**
     * Pilihan filter Proses (Haven, Circle, ...) beserta jenis mesinnya; proses yang belum punya mesin tidak ditampilkan.
     *
     * @return list<array{key: string, label: string, types: list<string>}>
     */
    private function processOptions(): array
    {
        $existing = Machine::whereNotNull('type')->distinct()->pluck('type')->all();

        return collect(config('production.processes'))
            ->map(fn ($types, $name) => ['key' => $name, 'label' => $name, 'types' => array_values(array_intersect($types, $existing))])
            ->filter(fn ($p) => $p['types'])->values()->all();
    }
}
