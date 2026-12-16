<x-layouts.app title="Data master · Mesin">
<x-slot:actions>
    <button type="button" class="btn btn-primary" @click="$dispatch('master-add')"><x-icon name="plus" :size="16" /><span class="hidden sm:inline">Tambah mesin</span></button>
</x-slot:actions>
<div class="space-y-4" x-data="masterForm(@js([
        'storeUrl' => route('master.machines.store'),
        'updateUrl' => route('master.machines.update', '__ID__'),
        'blank' => ['code' => '', 'area_id' => '', 'building' => '', 'operator_count' => '1'],
    ]))">
    <span class="hidden" @master-add.window="openCreate()"></span>

    @include('master._nav', ['active' => 'machines'])

    <div class="grid grid-cols-2 sm:grid-cols-4 gap-3">
        <div class="card card-pad !py-3 master-stat"><span class="text-[12px]" style="color:var(--muted)">Mesin aktif</span><b>{{ $counts[1] ?? 0 }}</b></div>
        <div class="card card-pad !py-3 master-stat"><span class="text-[12px]" style="color:var(--muted)">Nonaktif</span><b>{{ $counts[0] ?? 0 }}</b></div>
        <div class="card card-pad !py-3 master-stat"><span class="text-[12px]" style="color:var(--muted)">Jenis mesin</span><b>{{ $types->count() }}</b></div>
        <div class="card card-pad !py-3 master-stat"><span class="text-[12px]" style="color:var(--muted)">Area</span><b>{{ $areas->count() }}</b></div>
    </div>

    @include('master._top', ['title' => 'Mesin paling banyak dipakai · Top 10', 'hint' => 'Peringkat jam kerja dari data produksi · klik untuk lihat di tabel', 'period' => $top['period'], 'lastDate' => $top['lastDate'], 'rows' => $top['rows']])

    <form method="GET" class="card card-pad !py-3 grid grid-cols-2 sm:flex sm:flex-wrap sm:items-end gap-2.5">
        <input type="hidden" name="top" value="{{ $top['period'] }}">
        <label class="block col-span-2 sm:flex-1 sm:min-w-[180px]"><span class="label">Cari kode</span>
            <input name="q" value="{{ request('q') }}" class="input w-full" placeholder="mis. CUTP-509"></label>
        <label class="block"><span class="label">Area</span>
            <select name="area_id" class="input w-full" onchange="this.form.submit()">
                <option value="">Semua area</option>
                @foreach ($areas as $a)<option value="{{ $a->id }}" @selected((string) request('area_id') === (string) $a->id)>{{ $a->name }}</option>@endforeach
                <option value="none" @selected(request('area_id') === 'none')>Tanpa area</option>
            </select>
        </label>
        <label class="block"><span class="label">Jenis</span>
            <select name="type" class="input w-full" onchange="this.form.submit()">
                <option value="">Semua jenis</option>
                @foreach ($types as $t)<option value="{{ $t }}" @selected(request('type') === $t)>{{ $t }}</option>@endforeach
            </select>
        </label>
        <div class="col-span-2 sm:col-span-1"><span class="label">Status</span>
            <div class="seg w-full sm:w-auto">
                @foreach (['aktif' => 'Aktif', 'nonaktif' => 'Nonaktif', 'semua' => 'Semua'] as $k => $l)
                    <button name="status" value="{{ $k }}" class="flex-1 {{ $status === $k ? 'on' : '' }}">{{ $l }}</button>
                @endforeach
            </div>
        </div>
        <button class="btn col-span-2 sm:col-span-1"><x-icon name="search" :size="15" />Cari</button>
    </form>

    @php
        $record = fn ($m) => ['id' => $m->id, 'code' => $m->code, 'area_id' => $m->area_id ? (string) $m->area_id : '', 'building' => $m->building ?? '', 'operator_count' => (string) $m->operator_count];
        $formLabel = fn ($m) => config('production.machine_types.'.\App\Models\Machine::formType($m->code).'.label');
    @endphp

    {{-- HP: kartu --}}
    <div class="sm:hidden space-y-2.5">
        @forelse ($machines as $m)
            @php($u = $usage[$m->id] ?? null)
            <div class="card card-pad space-y-2 {{ $m->is_active ? '' : 'opacity-70' }}">
                <div class="flex items-start justify-between gap-3">
                    <div class="min-w-0">
                        <div class="master-code">{{ $m->code }}</div>
                        <div class="text-[12.5px]" style="color:var(--muted)">{{ $m->area?->name ?? 'Tanpa area' }} · {{ $m->building ?? 'Gedung –' }} · {{ $m->operator_count }} operator</div>
                    </div>
                    <span class="chip {{ $m->is_active ? 'chip-ok' : 'chip-crit' }} shrink-0">{{ $m->is_active ? 'Aktif' : 'Nonaktif' }}</span>
                </div>
                <div class="text-[12.5px]" style="color:var(--ink-2)">{{ $formLabel($m) }} · {{ $u ? 'Data terakhir '.\Carbon\Carbon::parse($u->last_date)->format('d/m/Y') : 'Belum ada data produksi' }}</div>
                <div class="flex gap-2">
                    <form method="POST" action="{{ route('master.machines.toggle', $m) }}" class="flex-1"
                          onsubmit="return confirm('{{ $m->is_active ? 'Nonaktifkan' : 'Aktifkan' }} mesin {{ $m->code }}?')">@csrf
                        <button class="btn w-full">{{ $m->is_active ? 'Nonaktifkan' : 'Aktifkan' }}</button>
                    </form>
                    <button type="button" class="btn flex-1" @click="openEdit(@js($record($m)))"><x-icon name="pencil" :size="15" />Edit</button>
                </div>
            </div>
        @empty
            <div class="card card-pad text-center" style="color:var(--muted)">Tidak ada mesin untuk filter ini.</div>
        @endforelse
    </div>

    {{-- Desktop: tabel --}}
    <div class="card overflow-hidden hidden sm:block">
        <div class="overflow-x-auto">
            <table class="tbl">
                <thead><tr><th>Kode</th><th>Jenis</th><th>Form karu</th><th>Area</th><th>Gedung</th><th class="num">Operator</th><th>Data produksi</th><th>Status</th><th></th></tr></thead>
                <tbody>
                @forelse ($machines as $m)
                    @php($u = $usage[$m->id] ?? null)
                    <tr class="{{ $m->is_active ? '' : 'row-muted' }}">
                        <td class="master-code">{{ $m->code }}</td>
                        <td><span class="chip chip-muted">{{ $m->type }}</span></td>
                        <td class="text-[12.5px]" style="color:var(--ink-2)">{{ $formLabel($m) }}</td>
                        <td>{{ $m->area?->name ?? '–' }}</td>
                        <td>{{ $m->building ?? '–' }}</td>
                        <td class="num">{{ $m->operator_count }}</td>
                        <td class="text-[12.5px]" style="color:var(--ink-2)">{{ $u ? $u->days.' hari · terakhir '.\Carbon\Carbon::parse($u->last_date)->format('d/m/Y') : 'Belum ada' }}</td>
                        <td><span class="chip {{ $m->is_active ? 'chip-ok' : 'chip-crit' }}">{{ $m->is_active ? 'Aktif' : 'Nonaktif' }}</span></td>
                        <td class="text-right whitespace-nowrap">
                            <button type="button" class="btn !h-8" @click="openEdit(@js($record($m)))"><x-icon name="pencil" :size="14" />Edit</button>
                            <form method="POST" action="{{ route('master.machines.toggle', $m) }}" class="inline"
                                  onsubmit="return confirm('{{ $m->is_active ? 'Nonaktifkan' : 'Aktifkan' }} mesin {{ $m->code }}?')">@csrf
                                <button class="btn !h-8" title="{{ $m->is_active ? 'Sembunyikan dari pilihan form baru' : 'Tampilkan lagi di pilihan form' }}"><x-icon name="power" :size="14" />{{ $m->is_active ? 'Nonaktifkan' : 'Aktifkan' }}</button>
                            </form>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="9" class="text-center py-8" style="color:var(--muted)">Tidak ada mesin untuk filter ini.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <x-master-modal subject="mesin" title="Mesin muncul di form karu, schedule & template import sesuai areanya.">
        <label class="block"><span class="label">Kode mesin *</span>
            <input class="input w-full uppercase master-code" x-model="f.code" :disabled="mode === 'edit'" placeholder="mis. CUTP-513" maxlength="30" autocomplete="off"
                   :class="err('code') && 'is-invalid'">
            <span class="field-err" x-text="err('code')"></span>
            <span class="field-hint" x-show="mode === 'create'">Format: awalan jenis, tanda minus, nomor (CUTP-513, M&amp;P-503). Jenis mesin diambil dari awalan.</span>
        </label>
        <div class="lock-note" x-show="mode === 'edit'" x-cloak>
            <x-icon name="lock" :size="15" class="mt-0.5" />
            <span>Kode mesin dikunci karena import Excel mencocokkan mesin lewat kode. Jika kode berubah, tambahkan mesin baru lalu nonaktifkan yang lama.</span>
        </div>
        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
            <label class="block"><span class="label">Area</span>
                <select class="input w-full" x-model="f.area_id" :class="err('area_id') && 'is-invalid'">
                    <option value="">Tanpa area</option>
                    @foreach ($areas as $a)<option value="{{ $a->id }}">{{ $a->name }}</option>@endforeach
                </select>
                <span class="field-err" x-text="err('area_id')"></span>
            </label>
            <label class="block"><span class="label">Gedung</span>
                <input class="input w-full" x-model="f.building" list="building-list" maxlength="30" placeholder="mis. Gd Eksisting" :class="err('building') && 'is-invalid'">
                <datalist id="building-list">@foreach ($buildings as $b)<option value="{{ $b }}">@endforeach</datalist>
                <span class="field-err" x-text="err('building')"></span>
            </label>
        </div>
        <div class="lock-note" x-show="mode === 'edit' && String(f.area_id) !== String(record?.area_id ?? '')" x-cloak>
            <x-icon name="triangle-alert" :size="15" class="mt-0.5" />
            <span>Pindah area: pilihan mesin di form karu & kartu area langsung memakai area baru. Data import lama tetap di area saat diimport.</span>
        </div>
        <label class="block"><span class="label">Jumlah operator *</span>
            <input type="number" min="1" max="20" class="input w-full sm:w-32" x-model="f.operator_count" :class="err('operator_count') && 'is-invalid'">
            <span class="field-err" x-text="err('operator_count')"></span>
        </label>
    </x-master-modal>
</div>
</x-layouts.app>
