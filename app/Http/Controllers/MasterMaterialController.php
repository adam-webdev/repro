<?php

namespace App\Http\Controllers;

use App\Models\Material;
use App\Services\MasterDataLog;
use App\Services\MasterUsageRanking;
use App\Services\SummaryBuilder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Data master › Material (hanya Admin Master): tambah & ubah ukuran (OD, tebal, panjang). Tidak ada hapus.
 * Kode material dikunci setelah dibuat karena import Excel mencocokkan material lewat kode.
 */
class MasterMaterialController extends Controller
{
    public function index(Request $request): View
    {
        $materials = Material::query()
            ->when($request->filled('q'), fn ($q) => $q->where('code', 'like', '%'.trim($request->input('q')).'%'))
            ->addSelect(['pro_count' => DB::table('production_orders')->selectRaw('COUNT(*)')->whereColumn('material_id', 'materials.id')])
            ->when($request->input('sort') === 'dipakai', fn ($q) => $q->orderByDesc('pro_count'), fn ($q) => $q->orderBy('code'))
            ->paginate(50)->withQueryString();

        return view('master.materials', ['materials' => $materials, 'total' => Material::count(), 'top' => $this->top($request)]);
    }

    /**
     * Top 10 material yang paling sering dipakai (jumlah PRO terbanyak).
     *
     * @return array{period: string, lastDate: ?string, rows: list<array<string, mixed>>}
     */
    private function top(Request $request): array
    {
        $period = MasterUsageRanking::period($request->input('top'));
        $ranking = MasterUsageRanking::materials($period);
        $materials = Material::whereIn('id', $ranking->pluck('id'))->get()->keyBy('id');

        return [
            'period' => $period,
            'lastDate' => MasterUsageRanking::lastDate(),
            'rows' => $ranking->filter(fn ($r) => $materials->has($r->id))->map(fn ($r) => [
                'label' => $materials[$r->id]->code,
                'sub' => $materials[$r->id]->size_label ?: null,
                'href' => route('master.materials.index', ['q' => $materials[$r->id]->code, 'top' => $period]),
                'value' => $r->orders,
                'valueText' => MasterUsageRanking::number($r->orders).' PRO',
                'meta' => MasterUsageRanking::number($r->ok).' pcs baik · '.MasterUsageRanking::number($r->days).' hari produksi',
            ])->values()->all(),
        ];
    }

    public function store(Request $request): JsonResponse
    {
        $request->merge(['code' => strtoupper(trim((string) $request->input('code')))]);
        $data = $request->validate([
            'code' => ['required', 'string', 'max:40', 'regex:/^[A-Z0-9+\-.\/]+$/', Rule::unique('materials', 'code')],
        ] + $this->rules(), $this->messages());

        // ukuran kosong diisi dari kode material bila formatnya dikenali (mis. X1B13AIA0100+08620)
        $parsed = Material::parseCode($data['code']);
        $material = Material::create([
            'code' => $data['code'],
            'od_mm' => $data['od_mm'] ?? $parsed['od_mm'] ?? null,
            'thickness_mm' => $data['thickness_mm'] ?? $parsed['thickness_mm'] ?? null,
            'length_mm' => $data['length_mm'] ?? $parsed['length_mm'] ?? null,
        ]);
        MasterDataLog::created('material', $material->id, 'Material '.$material->code, $this->logValues($material));
        session()->flash('success', 'Material '.$material->code.' ditambahkan.');

        return response()->json(['ok' => true, 'id' => $material->id]);
    }

    public function update(Request $request, Material $material): JsonResponse
    {
        $data = $request->validate($this->rules(), $this->messages());
        $before = $this->logValues($material);
        $material->update([
            'od_mm' => $data['od_mm'] ?? null,
            'thickness_mm' => $data['thickness_mm'] ?? null,
            'length_mm' => $data['length_mm'] ?? null,
        ]);
        if (MasterDataLog::updated('material', $material->id, 'Material '.$material->code, $before, $this->logValues($material))) {
            SummaryBuilder::bumpCache();
        }
        session()->flash('success', 'Material '.$material->code.' disimpan.');

        return response()->json(['ok' => true]);
    }

    /** @return array<string, mixed> */
    private function rules(): array
    {
        return [
            'od_mm' => ['nullable', 'numeric', 'gt:0', 'max:5000'],
            'thickness_mm' => ['nullable', 'numeric', 'gt:0', 'max:500'],
            'length_mm' => ['nullable', 'numeric', 'gt:0', 'max:100000'],
        ];
    }

    /** @return array<string, string> */
    private function messages(): array
    {
        return [
            'code.required' => 'Kode material wajib diisi.',
            'code.regex' => 'Kode material hanya boleh huruf, angka dan tanda + - . /',
            'code.unique' => 'Kode material ini sudah ada.',
            '*.numeric' => 'Harus angka (pakai titik atau koma untuk desimal).',
            '*.gt' => 'Harus lebih dari 0.',
            'od_mm.max' => 'OD maksimal 5.000 mm.',
            'thickness_mm.max' => 'Tebal maksimal 500 mm.',
            'length_mm.max' => 'Panjang maksimal 100.000 mm.',
        ];
    }

    /** @return array<string, ?string> */
    private function logValues(Material $material): array
    {
        return [
            'Kode' => $material->code,
            'OD (mm)' => MasterDataLog::number($material->od_mm),
            'Tebal (mm)' => MasterDataLog::number($material->thickness_mm),
            'Panjang (mm)' => MasterDataLog::number($material->length_mm),
        ];
    }
}
