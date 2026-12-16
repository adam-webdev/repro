<x-layouts.app title="Data master · Material">
<x-slot:actions>
    <button type="button" class="btn btn-primary" @click="$dispatch('master-add')"><x-icon name="plus" :size="16" /><span class="hidden sm:inline">Tambah material</span></button>
</x-slot:actions>
<div class="space-y-4" x-data="masterForm(@js([
        'storeUrl' => route('master.materials.store'),
        'updateUrl' => route('master.materials.update', '__ID__'),
        'blank' => ['code' => '', 'od_mm' => '', 'thickness_mm' => '', 'length_mm' => ''],
        'numeric' => ['od_mm', 'thickness_mm', 'length_mm'],
    ]))">
    <span class="hidden" @master-add.window="openCreate()"></span>

    @include('master._nav', ['active' => 'materials'])

    @include('master._top', ['title' => 'Material paling sering dipakai · Top 10', 'hint' => 'Peringkat jumlah PRO dari data produksi · klik untuk lihat di tabel', 'period' => $top['period'], 'lastDate' => $top['lastDate'], 'rows' => $top['rows']])

    <form method="GET" class="card card-pad !py-3 grid grid-cols-2 sm:flex sm:flex-wrap sm:items-end gap-2.5">
        <input type="hidden" name="top" value="{{ $top['period'] }}">
        <label class="block col-span-2 sm:flex-1 sm:min-w-[220px]"><span class="label">Cari kode material</span>
            <input name="q" value="{{ request('q') }}" class="input w-full master-code" placeholder="mis. X1B13AIA0100"></label>
        <label class="block"><span class="label">Urutkan</span>
            <select name="sort" class="input w-full" onchange="this.form.submit()">
                <option value="">Kode A–Z</option>
                <option value="dipakai" @selected(request('sort') === 'dipakai')>Paling banyak dipakai</option>
            </select>
        </label>
        <button class="btn"><x-icon name="search" :size="15" />Cari</button>
        <div class="col-span-2 sm:ml-auto text-[12.5px] self-center" style="color:var(--muted)">{{ number_format($materials->total(), 0, ',', '.') }} dari {{ number_format($total, 0, ',', '.') }} material</div>
    </form>

    @php
        $mm = fn ($v) => $v === null ? '–' : rtrim(rtrim(number_format($v, 2, ',', '.'), '0'), ',');
        $record = fn ($m) => ['id' => $m->id, 'code' => $m->code, 'od_mm' => $m->od_mm, 'thickness_mm' => $m->thickness_mm, 'length_mm' => $m->length_mm];
    @endphp

    {{-- HP: kartu --}}
    <div class="sm:hidden space-y-2.5">
        @forelse ($materials as $m)
            <div class="card card-pad flex items-center gap-3">
                <div class="min-w-0 flex-1">
                    <div class="master-code break-all">{{ $m->code }}</div>
                    <div class="text-[12.5px] mt-0.5" style="color:var(--ink-2)">{{ $m->size_label }}</div>
                    <div class="text-[12px]" style="color:var(--muted)">Dipakai {{ number_format($m->pro_count, 0, ',', '.') }} PRO</div>
                </div>
                <button type="button" class="btn !h-9 shrink-0" @click="openEdit(@js($record($m)))" aria-label="Edit {{ $m->code }}"><x-icon name="pencil" :size="15" /></button>
            </div>
        @empty
            <div class="card card-pad text-center" style="color:var(--muted)">Tidak ada material untuk pencarian ini.</div>
        @endforelse
    </div>

    {{-- Desktop: tabel --}}
    <div class="card overflow-hidden hidden sm:block">
        <div class="overflow-x-auto">
            <table class="tbl">
                <thead><tr><th>Kode material</th><th class="num">OD (mm)</th><th class="num">Tebal (mm)</th><th class="num">Panjang (mm)</th><th class="num">Dipakai</th><th></th></tr></thead>
                <tbody>
                @forelse ($materials as $m)
                    <tr>
                        <td class="master-code">{{ $m->code }}</td>
                        <td class="num">{{ $mm($m->od_mm) }}</td>
                        <td class="num">{{ $mm($m->thickness_mm) }}</td>
                        <td class="num">{{ $mm($m->length_mm) }}</td>
                        <td class="num">{{ number_format($m->pro_count, 0, ',', '.') }} PRO</td>
                        <td class="text-right"><button type="button" class="btn !h-8" @click="openEdit(@js($record($m)))"><x-icon name="pencil" :size="14" />Edit</button></td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="text-center py-8" style="color:var(--muted)">Tidak ada material untuk pencarian ini.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </div>

    {{ $materials->links() }}

    <x-master-modal subject="material" title="Ukuran dipakai untuk menampilkan size di detail customer & form rekapan.">
        <label class="block"><span class="label">Kode material *</span>
            <input class="input w-full uppercase master-code" x-model="f.code" :disabled="mode === 'edit'" placeholder="mis. X1B13AIA0100+08620" maxlength="40" autocomplete="off"
                   :class="err('code') && 'is-invalid'">
            <span class="field-err" x-text="err('code')"></span>
            <span class="field-hint" x-show="mode === 'create'">Ukuran yang dikosongkan diisi otomatis dari kode bila formatnya dikenali (mis. X1B13AIA0100+08620 → OD 10, tebal 1,3, panjang 862).</span>
        </label>
        <div class="lock-note" x-show="mode === 'edit'" x-cloak>
            <x-icon name="lock" :size="15" class="mt-0.5" />
            <span>Kode material dikunci karena import Excel mencocokkan material lewat kode.</span>
        </div>
        <div class="grid grid-cols-3 gap-3">
            @foreach (['od_mm' => 'OD', 'thickness_mm' => 'Tebal', 'length_mm' => 'Panjang'] as $key => $label)
                <label class="block min-w-0"><span class="label">{{ $label }} (mm)</span>
                    <input type="text" inputmode="decimal" class="input w-full tabular-nums" x-model="f.{{ $key }}" placeholder="0,00" :class="err('{{ $key }}') && 'is-invalid'">
                    <span class="field-err" x-text="err('{{ $key }}')"></span>
                </label>
            @endforeach
        </div>
    </x-master-modal>
</div>
</x-layouts.app>
