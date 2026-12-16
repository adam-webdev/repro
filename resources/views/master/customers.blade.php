<x-layouts.app title="Data master · Customer">
<x-slot:actions>
    <button type="button" class="btn btn-primary" @click="$dispatch('master-add')"><x-icon name="plus" :size="16" /><span class="hidden sm:inline">Tambah customer</span></button>
</x-slot:actions>
<div class="space-y-4" x-data="masterForm(@js([
        'storeUrl' => route('master.customers.store'),
        'updateUrl' => route('master.customers.update', '__ID__'),
        'blank' => ['name' => ''],
    ]))">
    <span class="hidden" @master-add.window="openCreate()"></span>

    @include('master._nav', ['active' => 'customers'])

    <div class="grid grid-cols-2 gap-3 sm:max-w-md">
        <div class="card card-pad !py-3 master-stat"><span class="text-[12px]" style="color:var(--muted)">Customer aktif</span><b>{{ $counts[1] ?? 0 }}</b></div>
        <div class="card card-pad !py-3 master-stat"><span class="text-[12px]" style="color:var(--muted)">Nonaktif</span><b>{{ $counts[0] ?? 0 }}</b></div>
    </div>

    @include('master._top', ['title' => 'Customer terbesar · Top 10', 'hint' => 'Peringkat hasil baik (pcs) dari data produksi · klik untuk lihat di tabel', 'period' => $top['period'], 'lastDate' => $top['lastDate'], 'rows' => $top['rows']])

    <form method="GET" class="card card-pad !py-3 grid grid-cols-2 sm:flex sm:flex-wrap sm:items-end gap-2.5">
        <input type="hidden" name="top" value="{{ $top['period'] }}">
        <label class="block col-span-2 sm:flex-1 sm:min-w-[220px]"><span class="label">Cari nama</span>
            <input name="q" value="{{ request('q') }}" class="input w-full" placeholder="mis. RINNAI"></label>
        <label class="block"><span class="label">Urutkan</span>
            <select name="sort" class="input w-full" onchange="this.form.submit()">
                <option value="">Nama A–Z</option>
                <option value="dipakai" @selected(request('sort') === 'dipakai')>Paling banyak PRO</option>
            </select>
        </label>
        <div><span class="label">Status</span>
            <div class="seg w-full sm:w-auto">
                @foreach (['aktif' => 'Aktif', 'nonaktif' => 'Nonaktif', 'semua' => 'Semua'] as $k => $l)
                    <button name="status" value="{{ $k }}" class="flex-1 {{ $status === $k ? 'on' : '' }}">{{ $l }}</button>
                @endforeach
            </div>
        </div>
        <button class="btn col-span-2 sm:col-span-1"><x-icon name="search" :size="15" />Cari</button>
    </form>

    @php($record = fn ($c) => ['id' => $c->id, 'name' => $c->name])

    {{-- HP: kartu --}}
    <div class="sm:hidden space-y-2.5">
        @forelse ($customers as $c)
            <div class="card card-pad space-y-2 {{ $c->is_active ? '' : 'opacity-70' }}">
                <div class="flex items-start justify-between gap-3">
                    <div class="min-w-0">
                        <div class="font-semibold break-words">{{ $c->name }}</div>
                        <div class="text-[12.5px]" style="color:var(--muted)">{{ number_format($c->pro_count, 0, ',', '.') }} PRO · {{ number_format($c->schedule_count, 0, ',', '.') }} baris schedule</div>
                    </div>
                    <span class="chip {{ $c->is_active ? 'chip-ok' : 'chip-crit' }} shrink-0">{{ $c->is_active ? 'Aktif' : 'Nonaktif' }}</span>
                </div>
                <div class="flex gap-2">
                    <form method="POST" action="{{ route('master.customers.toggle', $c) }}" class="flex-1"
                          onsubmit="return confirm(@js(($c->is_active ? 'Nonaktifkan' : 'Aktifkan').' customer '.$c->name.'?'))">@csrf
                        <button class="btn w-full">{{ $c->is_active ? 'Nonaktifkan' : 'Aktifkan' }}</button>
                    </form>
                    <button type="button" class="btn flex-1" @click="openEdit(@js($record($c)))"><x-icon name="pencil" :size="15" />Edit</button>
                </div>
            </div>
        @empty
            <div class="card card-pad text-center" style="color:var(--muted)">Tidak ada customer untuk filter ini.</div>
        @endforelse
    </div>

    {{-- Desktop: tabel --}}
    <div class="card overflow-hidden hidden sm:block">
        <div class="overflow-x-auto">
            <table class="tbl">
                <thead><tr><th>Nama customer</th><th class="num">PRO</th><th class="num">Schedule</th><th>Status</th><th></th></tr></thead>
                <tbody>
                @forelse ($customers as $c)
                    <tr class="{{ $c->is_active ? '' : 'row-muted' }}">
                        <td class="font-medium">
                            @if ($c->pro_count)
                                <a href="{{ route('customers.show', $c) }}" class="hover:underline" title="Lihat detail customer">{{ $c->name }}</a>
                            @else
                                {{ $c->name }}
                            @endif
                        </td>
                        <td class="num">{{ number_format($c->pro_count, 0, ',', '.') }}</td>
                        <td class="num">{{ number_format($c->schedule_count, 0, ',', '.') }}</td>
                        <td><span class="chip {{ $c->is_active ? 'chip-ok' : 'chip-crit' }}">{{ $c->is_active ? 'Aktif' : 'Nonaktif' }}</span></td>
                        <td class="text-right whitespace-nowrap">
                            <button type="button" class="btn !h-8" @click="openEdit(@js($record($c)))"><x-icon name="pencil" :size="14" />Edit</button>
                            <form method="POST" action="{{ route('master.customers.toggle', $c) }}" class="inline"
                                  onsubmit="return confirm(@js(($c->is_active ? 'Nonaktifkan' : 'Aktifkan').' customer '.$c->name.'?'))">@csrf
                                <button class="btn !h-8"><x-icon name="power" :size="14" />{{ $c->is_active ? 'Nonaktifkan' : 'Aktifkan' }}</button>
                            </form>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="text-center py-8" style="color:var(--muted)">Tidak ada customer untuk filter ini.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </div>

    {{ $customers->links() }}

    <x-master-modal subject="customer" title="Customer aktif muncul di pilihan customer form karu & schedule.">
        <label class="block"><span class="label">Nama customer *</span>
            <input class="input w-full uppercase" x-model="f.name" maxlength="150" placeholder="mis. RINNAI INDONESIA" autocomplete="off" :class="err('name') && 'is-invalid'">
            <span class="field-err" x-text="err('name')"></span>
            <span class="field-hint">Disimpan huruf besar tanpa "PT." dan tanpa titik/koma, sama seperti hasil import Excel.</span>
        </label>
        <div class="lock-note" x-show="mode === 'edit' && f.name.trim().toUpperCase() !== (record?.name || '')" x-cloak>
            <x-icon name="triangle-alert" :size="15" class="mt-0.5" />
            <span>Ganti nama hanya untuk membetulkan ejaan: semua PRO, schedule & form lama ikut tampil dengan nama baru. Import Excel berikutnya yang masih memakai nama lama akan membuat customer baru.</span>
        </div>
    </x-master-modal>
</div>
</x-layouts.app>
