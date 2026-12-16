<?php

namespace App\Http\Controllers;

use App\Models\Area;
use App\Models\Machine;
use App\Services\MasterDataLog;
use App\Services\MasterUsageRanking;
use App\Services\SummaryBuilder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Data master › Mesin (hanya Admin Master): tambah, ubah area / gedung / jumlah operator, aktif / nonaktif.
 * Tidak ada hapus. Kode mesin dikunci setelah dibuat karena import Excel mencocokkan mesin lewat kode.
 */
class MasterMachineController extends Controller
{
    public function index(Request $request): View
    {
        $status = $request->input('status', 'aktif');
        $machines = Machine::query()->with('area')
            ->when($request->filled('q'), fn ($q) => $q->where('code', 'like', '%'.trim($request->input('q')).'%'))
            ->when($request->filled('area_id'), fn ($q) => $request->input('area_id') === 'none' ? $q->whereNull('area_id') : $q->where('area_id', $request->integer('area_id')))
            ->when($request->filled('type'), fn ($q) => $q->where('type', $request->input('type')))
            ->when($status !== 'semua', fn ($q) => $q->where('is_active', $status === 'aktif'))
            ->orderBy('code')->get();
        $usage = DB::table('daily_machine_summaries')->whereIn('machine_id', $machines->pluck('id'))
            ->selectRaw('machine_id, MAX(production_date) last_date, COUNT(DISTINCT production_date) days')->groupBy('machine_id')->get()->keyBy('machine_id');

        return view('master.machines', [
            'machines' => $machines,
            'usage' => $usage,
            'status' => $status,
            'areas' => Area::orderBy('name')->get(['id', 'name']),
            'types' => Machine::query()->distinct()->orderBy('type')->pluck('type'),
            'buildings' => Machine::query()->whereNotNull('building')->distinct()->orderBy('building')->pluck('building'),
            'counts' => Machine::query()->selectRaw('is_active, COUNT(*) c')->groupBy('is_active')->pluck('c', 'is_active'),
            'top' => $this->top($request),
        ]);
    }

    /**
     * Top 10 mesin paling banyak dipakai (jam kerja terbanyak).
     *
     * @return array{period: string, lastDate: ?string, rows: list<array<string, mixed>>}
     */
    private function top(Request $request): array
    {
        $period = MasterUsageRanking::period($request->input('top'));
        $ranking = MasterUsageRanking::machines($period);
        $machines = Machine::with('area')->whereIn('id', $ranking->pluck('id'))->get()->keyBy('id');

        return [
            'period' => $period,
            'lastDate' => MasterUsageRanking::lastDate(),
            'rows' => $ranking->filter(fn ($r) => $machines->has($r->id))->map(fn ($r) => [
                'label' => $machines[$r->id]->code,
                'sub' => $machines[$r->id]->area?->name,
                'href' => route('master.machines.index', ['q' => $machines[$r->id]->code, 'status' => 'semua', 'top' => $period]),
                'value' => $r->hours,
                'valueText' => MasterUsageRanking::number($r->hours).' jam',
                'meta' => MasterUsageRanking::number($r->days).' hari produksi · '.MasterUsageRanking::number($r->ok).' pcs baik',
            ])->values()->all(),
        ];
    }

    public function store(Request $request): JsonResponse
    {
        $request->merge(['code' => strtoupper(trim((string) $request->input('code')))]);
        $data = $request->validate([
            'code' => ['required', 'string', 'max:30', 'regex:/^[A-Z&]{2,10}-[0-9A-Z]{1,10}$/', Rule::unique('machines', 'code')],
        ] + $this->rules(), $this->messages());

        $machine = Machine::create([
            'code' => $data['code'],
            'type' => strtok($data['code'], '-'),
            'area_id' => $data['area_id'] ?? null,
            'building' => $data['building'] ?? null,
            'operator_count' => $data['operator_count'],
            'is_active' => true,
        ]);
        MasterDataLog::created('machine', $machine->id, 'Mesin '.$machine->code, $this->logValues($machine));
        SummaryBuilder::bumpCache();
        session()->flash('success', 'Mesin '.$machine->code.' ditambahkan.');

        return response()->json(['ok' => true, 'id' => $machine->id]);
    }

    public function update(Request $request, Machine $machine): JsonResponse
    {
        $data = $request->validate($this->rules(), $this->messages());
        $before = $this->logValues($machine);
        $machine->update([
            'area_id' => $data['area_id'] ?? null,
            'building' => $data['building'] ?? null,
            'operator_count' => $data['operator_count'],
        ]);
        if (MasterDataLog::updated('machine', $machine->id, 'Mesin '.$machine->code, $before, $this->logValues($machine->fresh('area')))) {
            SummaryBuilder::bumpCache();
        }
        session()->flash('success', 'Mesin '.$machine->code.' disimpan.');

        return response()->json(['ok' => true]);
    }

    /** Nonaktif = hilang dari pilihan form karu, schedule & template import; data lama tetap. */
    public function toggle(Machine $machine): RedirectResponse
    {
        $before = $this->logValues($machine);
        $machine->update(['is_active' => ! $machine->is_active]);
        MasterDataLog::updated('machine', $machine->id, 'Mesin '.$machine->code, $before, $this->logValues($machine));

        return back()->with('success', 'Mesin '.$machine->code.($machine->is_active
            ? ' diaktifkan, muncul lagi di pilihan form.'
            : ' dinonaktifkan: tidak muncul di pilihan form baru, data lama tetap ada.'));
    }

    /** @return array<string, mixed> */
    private function rules(): array
    {
        return [
            'area_id' => ['nullable', 'integer', 'exists:areas,id'],
            'building' => ['nullable', 'string', 'max:30'],
            'operator_count' => ['required', 'integer', 'min:1', 'max:20'],
        ];
    }

    /** @return array<string, string> */
    private function messages(): array
    {
        return [
            'code.required' => 'Kode mesin wajib diisi.',
            'code.regex' => 'Format kode mesin: awalan huruf, tanda minus, lalu nomor. Contoh CUTP-513 atau M&P-503.',
            'code.unique' => 'Kode mesin ini sudah ada.',
            'area_id.exists' => 'Area tidak ditemukan.',
            'operator_count.required' => 'Jumlah operator wajib diisi.',
            'operator_count.min' => 'Jumlah operator minimal 1.',
            'operator_count.max' => 'Jumlah operator maksimal 20.',
        ];
    }

    /** @return array<string, ?string> */
    private function logValues(Machine $machine): array
    {
        return [
            'Kode' => $machine->code,
            'Area' => $machine->area_id ? Area::whereKey($machine->area_id)->value('name') : null,
            'Gedung' => $machine->building,
            'Jumlah operator' => (string) $machine->operator_count,
            'Status' => $machine->is_active ? 'Aktif' : 'Nonaktif',
        ];
    }
}
