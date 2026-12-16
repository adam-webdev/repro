<?php

namespace App\Http\Controllers;

use App\Models\DowntimeReason;
use App\Models\FormOption;
use App\Services\MasterDataLog;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;
use Illuminate\View\View;

/**
 * Data master › Pilihan form karu (hanya Admin Master): Set Up, Bongkar, Downtime, JIG, Visual, Kepatuhan, Packing & Repair.
 * Tambah, ubah label / urutan / jenis mesin / kolom DT Excel, aktif / nonaktif. Tidak ada hapus.
 * Pilihan sistem (FormOption::systemLabels) dipakai logika form: labelnya dikunci dan tidak bisa dinonaktifkan.
 */
class MasterOptionController extends Controller
{
    public function index(Request $request): View
    {
        $group = array_key_exists($request->input('group'), FormOption::GROUPS) ? $request->input('group') : 'dt';
        $status = $request->input('status', 'semua');
        $options = FormOption::query()->with('downtimeReason')->where('group', $group)
            ->when($request->filled('q'), fn ($q) => $q->where('label', 'like', '%'.trim($request->input('q')).'%'))
            ->when($status !== 'semua', fn ($q) => $q->where('is_active', $status === 'aktif'))
            ->orderBy('sort')->orderBy('label')->get();

        return view('master.options', [
            'group' => $group,
            'status' => $status,
            'options' => $options,
            'usage' => $this->usage($options->pluck('id')),
            'groupCounts' => FormOption::query()->selectRaw('`group`, COUNT(*) c')->groupBy('group')->pluck('c', 'group'),
            'reasons' => DowntimeReason::with('category')->orderBy('sort')->get()
                ->map(fn ($r) => ['id' => $r->id, 'name' => $r->name, 'category' => $r->category?->key])->values(),
            'machineTypes' => collect(config('production.machine_types'))->map(fn ($d) => $d['label']),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $group = (string) $request->input('group');
        $data = $this->validated($request, $group, null);
        $option = FormOption::create([
            'group' => $group,
            'label' => $data['label'],
            'machine_type' => $data['machine_type'] ?? null,
            'downtime_reason_id' => $data['downtime_reason_id'] ?? null,
            'sort' => $data['sort'] ?? ((int) FormOption::where('group', $group)->max('sort') + 1),
            'is_active' => true,
        ]);
        MasterDataLog::created('form_option', $option->id, $this->subject($option), $this->logValues($option));
        session()->flash('success', 'Pilihan "'.$option->label.'" ditambahkan ke '.FormOption::GROUPS[$group].'.');

        return response()->json(['ok' => true, 'id' => $option->id]);
    }

    public function update(Request $request, FormOption $option): JsonResponse
    {
        $data = $this->validated($request, $option->group, $option);
        $before = $this->logValues($option);
        $option->update([
            'label' => $option->isSystem() ? $option->label : $data['label'],
            'machine_type' => $data['machine_type'] ?? null,
            'downtime_reason_id' => $data['downtime_reason_id'] ?? null,
            'sort' => $data['sort'] ?? $option->sort,
        ]);
        MasterDataLog::updated('form_option', $option->id, $this->subject($option), $before, $this->logValues($option->fresh('downtimeReason')));
        session()->flash('success', 'Pilihan "'.$option->label.'" disimpan.');

        return response()->json(['ok' => true]);
    }

    /** Nonaktif = tidak muncul di form baru; form lama yang memakainya tetap tampil. */
    public function toggle(FormOption $option): RedirectResponse
    {
        if ($option->isSystem()) {
            return back()->with('error', 'Pilihan "'.$option->label.'" dipakai aturan form, jadi tidak bisa dinonaktifkan.');
        }
        $before = $this->logValues($option);
        $option->update(['is_active' => ! $option->is_active]);
        MasterDataLog::updated('form_option', $option->id, $this->subject($option), $before, $this->logValues($option));

        return back()->with('success', 'Pilihan "'.$option->label.'"'.($option->is_active
            ? ' diaktifkan, muncul lagi di form.'
            : ' dinonaktifkan: tidak muncul di form baru, form lama tetap menampilkannya.'));
    }

    /** @return array{label: string, machine_type: ?string, downtime_reason_id: ?int, sort: ?int} */
    private function validated(Request $request, string $group, ?FormOption $option): array
    {
        $request->merge(['label' => trim(preg_replace('/\s+/', ' ', (string) $request->input('label')))]);
        $isTime = in_array($group, FormOption::TIME_GROUPS, true);

        $validator = validator($request->all() + ['group' => $group], [
            'group' => ['required', Rule::in(array_keys(FormOption::GROUPS))],
            'label' => ['required', 'string', 'max:120'],
            'machine_type' => ['nullable', Rule::in($isTime ? array_keys(config('production.machine_types')) : [])],
            'downtime_reason_id' => ['nullable', 'integer', Rule::exists('downtime_reasons', 'id'), Rule::prohibitedIf(! $isTime)],
            'sort' => ['nullable', 'integer', 'min:0', 'max:9999'],
        ], [
            'group.in' => 'Kelompok pilihan tidak dikenal.',
            'label.required' => 'Label pilihan wajib diisi.',
            'label.max' => 'Label maksimal 120 karakter.',
            'machine_type.in' => 'Jenis mesin tidak dikenal.',
            'downtime_reason_id.exists' => 'Kolom DT tidak ditemukan.',
            'downtime_reason_id.prohibited' => 'Kolom DT hanya untuk Set Up, Bongkar & Downtime.',
            'sort.integer' => 'Urutan harus angka bulat.',
            'sort.min' => 'Urutan minimal 0.',
            'sort.max' => 'Urutan maksimal 9999.',
        ]);
        $validator->after(function (Validator $v) use ($request, $group, $option) {
            if ($v->errors()->has('label') || ($option && $option->isSystem())) {
                return;
            }
            $duplicate = FormOption::where('group', $group)
                ->where('machine_type', $request->input('machine_type') ?: null)
                ->whereRaw('LOWER(label) = ?', [mb_strtolower($request->input('label'))])
                ->when($option, fn ($q) => $q->whereKeyNot($option->id))->exists();
            if ($duplicate) {
                $v->errors()->add('label', 'Pilihan dengan label ini sudah ada di kelompok yang sama.');
            }
        });

        return $validator->validate();
    }

    /**
     * Berapa kali tiap pilihan dipakai di form karu (semua form, termasuk yang sudah dihapus).
     *
     * @param  Collection<int, int>  $ids
     * @return array<int, int>
     */
    private function usage(Collection $ids): array
    {
        if ($ids->isEmpty()) {
            return [];
        }
        $sources = [
            ['production_form_problems', 'form_option_id'],
            ['evaluation_checks', 'visual_option_id'],
            ['evaluation_checks', 'jig_option_id'],
            ['evaluation_checks', 'compliance_option_id'],
            ['evaluation_check_jigs', 'form_option_id'],
            ['evaluation_check_compliances', 'form_option_id'],
            ['packing_checks', 'packaging_option_id'],
            ['packing_checks', 'repair_option_id'],
            ['packing_check_options', 'form_option_id'],
        ];
        $out = [];
        foreach ($sources as [$table, $column]) {
            foreach (DB::table($table)->whereIn($column, $ids)->selectRaw("$column id, COUNT(*) c")->groupBy($column)->get() as $r) {
                $out[$r->id] = ($out[$r->id] ?? 0) + (int) $r->c;
            }
        }

        return $out;
    }

    private function subject(FormOption $option): string
    {
        return (FormOption::GROUPS[$option->group] ?? $option->group).': '.$option->label;
    }

    /** @return array<string, ?string> */
    private function logValues(FormOption $option): array
    {
        return [
            'Kelompok' => FormOption::GROUPS[$option->group] ?? $option->group,
            'Label' => $option->label,
            'Jenis mesin' => $option->machine_type ? config("production.machine_types.{$option->machine_type}.label") : (in_array($option->group, FormOption::TIME_GROUPS, true) ? 'Semua mesin' : null),
            'Kolom DT Excel' => $option->downtimeReason?->name,
            'Urutan' => (string) $option->sort,
            'Status' => $option->is_active ? 'Aktif' : 'Nonaktif',
        ];
    }
}
