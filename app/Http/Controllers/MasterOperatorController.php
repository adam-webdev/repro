<?php

namespace App\Http\Controllers;

use App\Models\Operator;
use App\Services\MasterDataLog;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Data master › Operator (hanya Admin Master): tambah, ubah, aktif / nonaktif. Tidak ada hapus.
 * Operator aktif muncul sebagai pilihan "Nama operator" di form karu (nama yang belum terdaftar tetap bisa diketik).
 */
class MasterOperatorController extends Controller
{
    /** Tabel form karu yang menyimpan nama operator (dihitung untuk kolom "Dipakai"). */
    private const FORM_TABLES = ['production_forms', 'evaluation_forms', 'packing_forms', 'repair_reports'];

    public function index(Request $request): View
    {
        $status = $request->input('status', 'aktif');
        $operators = Operator::query()
            ->when($request->filled('q'), fn ($q) => $q->where('name', 'like', '%'.trim($request->input('q')).'%'))
            ->when($status !== 'semua', fn ($q) => $q->where('is_active', $status === 'aktif'))
            ->orderBy('name')
            ->paginate(50)->withQueryString();

        return view('master.operators', [
            'operators' => $operators,
            'status' => $status,
            'counts' => Operator::query()->selectRaw('is_active, COUNT(*) c')->groupBy('is_active')->pluck('c', 'is_active'),
            'usage' => $this->usage($operators->pluck('name')->all()),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $this->validated($request, null);
        $operator = Operator::create($data + ['is_active' => true]);
        MasterDataLog::created('operator', $operator->id, 'Operator '.$operator->name, $this->logValues($operator));
        session()->flash('success', 'Operator '.$operator->name.' ditambahkan.');

        return response()->json(['ok' => true, 'id' => $operator->id]);
    }

    public function update(Request $request, Operator $operator): JsonResponse
    {
        $data = $this->validated($request, $operator);
        $before = $this->logValues($operator);
        $operator->update($data);
        MasterDataLog::updated('operator', $operator->id, 'Operator '.$operator->name, $before, $this->logValues($operator));
        session()->flash('success', 'Operator '.$operator->name.' disimpan.');

        return response()->json(['ok' => true]);
    }

    /** Nonaktif = hilang dari pilihan nama operator di form; form lama tetap menampilkan namanya. */
    public function toggle(Operator $operator): RedirectResponse
    {
        $before = $this->logValues($operator);
        $operator->update(['is_active' => ! $operator->is_active]);
        MasterDataLog::updated('operator', $operator->id, 'Operator '.$operator->name, $before, $this->logValues($operator));

        return back()->with('success', 'Operator '.$operator->name.($operator->is_active
            ? ' diaktifkan, muncul lagi di pilihan form.'
            : ' dinonaktifkan: tidak muncul di pilihan form baru, form lama tetap ada.'));
    }

    /** @return array{name: string} */
    private function validated(Request $request, ?Operator $operator): array
    {
        $request->merge(['name' => Operator::normalizeName($request->input('name'))]);

        return $request->validate([
            'name' => ['required', 'string', 'max:100', Rule::unique('operators', 'name')->ignore($operator?->id)],
        ], [
            'name.required' => 'Nama operator wajib diisi.',
            'name.max' => 'Nama operator maksimal 100 karakter.',
            'name.unique' => 'Operator dengan nama ini sudah ada.',
        ]);
    }

    /**
     * Berapa form karu (belum dihapus) yang memakai nama operator ini, tanpa beda huruf besar / kecil.
     *
     * @param  list<string>  $names
     * @return array<string, int> nama huruf kecil => jumlah form
     */
    private function usage(array $names): array
    {
        if (! $names) {
            return [];
        }
        $out = [];
        foreach (self::FORM_TABLES as $table) {
            $rows = DB::table($table)->whereNull('deleted_at')->whereIn('operator_name', $names)
                ->selectRaw('LOWER(operator_name) n, COUNT(*) c')->groupByRaw('LOWER(operator_name)')->get();
            foreach ($rows as $r) {
                $out[$r->n] = ($out[$r->n] ?? 0) + (int) $r->c;
            }
        }

        return $out;
    }

    /** @return array<string, ?string> */
    private function logValues(Operator $operator): array
    {
        return ['Nama' => $operator->name, 'Status' => $operator->is_active ? 'Aktif' : 'Nonaktif'];
    }
}
