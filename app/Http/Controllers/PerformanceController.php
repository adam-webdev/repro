<?php

namespace App\Http\Controllers;

use App\Services\PerformanceService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Dashboard › Performance Mesin: satu halaman per jenis mesin (sheet Excel GRF PERFORMANCE REPRO). */
class PerformanceController extends Controller
{
    public function index(): RedirectResponse
    {
        return redirect()->route('performance.show', array_key_first(PerformanceService::processes()));
    }

    public function show(Request $request, string $process, PerformanceService $service): View
    {
        $processes = PerformanceService::processes();
        abort_unless(isset($processes[$process]), 404);

        $years = $service->years();
        $year = in_array((int) $request->input('year'), $years, true) ? (int) $request->input('year') : $years[0];
        $month = (int) $request->input('month');
        $month = $month >= 1 && $month <= 12 ? $month : null;
        [$label, $types] = $processes[$process];

        return view('dashboard.performance', [
            'process' => $process,
            'label' => $label,
            'types' => $types,
            'processes' => collect($processes)->map(fn ($p) => $p[0])->all(),
            'years' => $years,
            'data' => $service->data($types, $year, $month),
        ]);
    }
}
