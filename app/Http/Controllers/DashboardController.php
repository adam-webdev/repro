<?php

namespace App\Http\Controllers;

use App\Models\Area;
use App\Models\Machine;
use App\Models\User;
use App\Services\DashboardService;
use App\Services\KpiReproService;
use App\Services\MonitoringDailyService;
use App\Services\PerformanceService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class DashboardController extends Controller
{
    /** Halaman dashboard berdata: production | downtime (menu Dashboard juga punya child Quality Issue). */
    public const PAGES = ['production' => 'Production', 'downtime' => 'Downtime'];

    /** Dashboard › Production: hasil, cutting time, kualitas (NC, reject, yield), shift, area, mesin, customer, KPI Repro. */
    public function index(Request $request, DashboardService $service)
    {
        return $this->page($request, $service, 'production');
    }

    /** Dashboard › Quality Issue (dulu QIR): halaman disiapkan, datanya belum ada; grafik kualitas sementara di Production. */
    public function qir()
    {
        return view('dashboard.qir');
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
            'perfProcesses' => collect(PerformanceService::processes())->map(fn ($p) => $p[0])->all(),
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

    /** Planned vs Unplanned DT: filter utama + pilihan jenis mesin milik grafik (Haven, Laser, ...). */
    public function downtimeType(Request $request, DashboardService $service): JsonResponse
    {
        $request->validate(['type_process' => ['nullable', Rule::in(array_keys(PerformanceService::processes()))]]);
        $f = $service->filters($request->all());
        if ($request->filled('type_process')) {
            $f['processes'] = [];
            $f['machine_types'] = PerformanceService::processes()[$request->input('type_process')][1];
        }

        return response()->json($service->downtimeTypeData($f));
    }

    /** Total jam downtime tertinggi satu jenis mesin per bulan (maks. 12 bulan); default 5 bulan terakhir yang ada datanya. */
    public function downtimeTop(Request $request, DashboardService $service): JsonResponse
    {
        $data = $request->validate([
            'process' => ['required', Rule::in(array_keys(PerformanceService::processes()))],
            'from' => ['nullable', 'date_format:Y-m'],
            'to' => ['nullable', 'date_format:Y-m'],
        ]);
        $to = Carbon::parse(($data['to'] ?? substr((string) (DB::table('daily_downtime_summaries')->max('production_date') ?? now()->toDateString()), 0, 7)).'-01');
        $from = isset($data['from']) ? Carbon::parse($data['from'].'-01') : $to->copy()->subMonths(4);
        if ($from->gt($to)) {
            [$from, $to] = [$to, $from];
        }
        if ($from->diffInMonths($to) > 11) {
            $from = $to->copy()->subMonths(11);
        }
        [$label, $types] = PerformanceService::processes()[$data['process']];

        return response()->json(['label' => $label, 'from' => $from->format('Y-m'), 'to' => $to->format('Y-m')]
            + $service->downtimeTop($types, $from->format('Y-m'), $to->format('Y-m')));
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
            'range' => ['nullable', 'integer', Rule::in(KpiReproService::RANGES)],
            'area_id' => ['nullable', 'integer', 'exists:areas,id'],
            'user_ids' => ['required_if:type,individu', 'nullable', 'array', 'max:'.KpiReproService::MAX_KARUS],
            'user_ids.*' => ['integer', 'distinct', Rule::exists('users', 'id')->where('role', 'karu')],
        ], [
            'user_ids.required_if' => 'Pilih nama karu.',
            'user_ids.max' => 'Maksimal '.KpiReproService::MAX_KARUS.' karu dibandingkan sekaligus.',
            'user_ids.*.exists' => 'Karu yang dipilih tidak ditemukan.',
        ]);

        return response()->json($service->data([
            'type' => $data['type'],
            'month' => $data['month'],
            'range' => isset($data['range']) ? (int) $data['range'] : 6,
            'area_id' => isset($data['area_id']) ? (int) $data['area_id'] : null,
            'user_ids' => array_map('intval', $data['user_ids'] ?? []),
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
