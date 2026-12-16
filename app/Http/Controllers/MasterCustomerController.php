<?php

namespace App\Http\Controllers;

use App\Models\Customer;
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
 * Data master › Customer (hanya Admin Master): tambah, ubah nama, aktif / nonaktif. Tidak ada hapus.
 * Nama disimpan dalam bentuk baku (huruf besar, tanpa "PT.") karena import Excel & form mencocokkan customer lewat nama.
 */
class MasterCustomerController extends Controller
{
    public function index(Request $request): View
    {
        $status = $request->input('status', 'aktif');
        $customers = Customer::query()
            ->when($request->filled('q'), fn ($q) => $q->where('name', 'like', '%'.trim($request->input('q')).'%'))
            ->when($status !== 'semua', fn ($q) => $q->where('is_active', $status === 'aktif'))
            ->addSelect(['customers.*',
                'pro_count' => DB::table('production_orders')->selectRaw('COUNT(*)')->whereColumn('customer_id', 'customers.id'),
                'schedule_count' => DB::table('production_schedules')->selectRaw('COUNT(*)')->whereColumn('customer_id', 'customers.id'),
            ])
            ->when($request->input('sort') === 'dipakai', fn ($q) => $q->orderByDesc('pro_count'), fn ($q) => $q->orderBy('name'))
            ->paginate(50)->withQueryString();

        return view('master.customers', [
            'customers' => $customers,
            'status' => $status,
            'counts' => Customer::query()->selectRaw('is_active, COUNT(*) c')->groupBy('is_active')->pluck('c', 'is_active'),
            'top' => $this->top($request),
        ]);
    }

    /**
     * Top 10 customer dengan hasil baik (pcs) terbanyak.
     *
     * @return array{period: string, lastDate: ?string, rows: list<array<string, mixed>>}
     */
    private function top(Request $request): array
    {
        $period = MasterUsageRanking::period($request->input('top'));
        $ranking = MasterUsageRanking::customers($period);
        $names = Customer::whereIn('id', $ranking->pluck('id'))->pluck('name', 'id');

        return [
            'period' => $period,
            'lastDate' => MasterUsageRanking::lastDate(),
            'rows' => $ranking->filter(fn ($r) => $names->has($r->id))->map(fn ($r) => [
                'label' => $names[$r->id],
                'href' => route('master.customers.index', ['q' => $names[$r->id], 'status' => 'semua', 'top' => $period]),
                'value' => $r->ok,
                'valueText' => MasterUsageRanking::number($r->ok).' pcs',
                'meta' => MasterUsageRanking::number($r->orders).' PRO · '.MasterUsageRanking::number($r->days).' hari produksi',
            ])->values()->all(),
        ];
    }

    public function store(Request $request): JsonResponse
    {
        $data = $this->validated($request, null);
        $customer = Customer::create(['name' => $data['name'], 'is_active' => true]);
        MasterDataLog::created('customer', $customer->id, 'Customer '.$customer->name, $this->logValues($customer));
        session()->flash('success', 'Customer '.$customer->name.' ditambahkan.');

        return response()->json(['ok' => true, 'id' => $customer->id]);
    }

    public function update(Request $request, Customer $customer): JsonResponse
    {
        $data = $this->validated($request, $customer);
        $before = $this->logValues($customer);
        $customer->update(['name' => $data['name']]);
        if (MasterDataLog::updated('customer', $customer->id, 'Customer '.$customer->name, $before, $this->logValues($customer))) {
            SummaryBuilder::bumpCache();
        }
        session()->flash('success', 'Customer '.$customer->name.' disimpan.');

        return response()->json(['ok' => true]);
    }

    /** Nonaktif = hilang dari pilihan customer di form; data lama & import tetap memakai customer ini. */
    public function toggle(Customer $customer): RedirectResponse
    {
        $before = $this->logValues($customer);
        $customer->update(['is_active' => ! $customer->is_active]);
        MasterDataLog::updated('customer', $customer->id, 'Customer '.$customer->name, $before, $this->logValues($customer));

        return back()->with('success', 'Customer '.$customer->name.($customer->is_active
            ? ' diaktifkan, muncul lagi di pilihan form.'
            : ' dinonaktifkan: tidak muncul di pilihan form baru, data lama tetap ada.'));
    }

    /** @return array{name: string} */
    private function validated(Request $request, ?Customer $customer): array
    {
        $request->merge(['name' => Customer::normalizeName($request->input('name'))]);

        return $request->validate([
            'name' => ['required', 'string', 'max:150', Rule::unique('customers', 'name')->ignore($customer?->id)],
        ], [
            'name.required' => 'Nama customer wajib diisi.',
            'name.max' => 'Nama customer maksimal 150 karakter.',
            'name.unique' => 'Customer dengan nama ini sudah ada (nama disimpan huruf besar tanpa "PT.").',
        ]);
    }

    /** @return array<string, ?string> */
    private function logValues(Customer $customer): array
    {
        return ['Nama' => $customer->name, 'Status' => $customer->is_active ? 'Aktif' : 'Nonaktif'];
    }
}
