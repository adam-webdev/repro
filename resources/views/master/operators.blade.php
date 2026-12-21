<x-layouts.app title="Data master · Operator">
<x-slot:actions>
    <button type="button" class="btn btn-primary" @click="$dispatch('master-add')"><x-icon name="plus" :size="16" /><span class="hidden sm:inline">Tambah operator</span></button>
</x-slot:actions>
<div class="space-y-4" x-data="masterForm(@js([
        'storeUrl' => route('master.operators.store'),
        'updateUrl' => route('master.operators.update', '__ID__'),
        'blank' => ['name' => ''],
    ]))">
    <span class="hidden" @master-add.window="openCreate()"></span>

    @include('master._nav', ['active' => 'operators'])

    <div class="grid grid-cols-2 gap-3 sm:max-w-md">
        <div class="card card-pad !py-3 master-stat"><span class="text-[12px]" style="color:var(--muted)">Operator aktif</span><b>{{ $counts[1] ?? 0 }}</b></div>
        <div class="card card-pad !py-3 master-stat"><span class="text-[12px]" style="color:var(--muted)">Nonaktif</span><b>{{ $counts[0] ?? 0 }}</b></div>
    </div>

    <form method="GET" class="card card-pad !py-3 grid grid-cols-2 sm:flex sm:flex-wrap sm:items-end gap-2.5">
        <label class="block col-span-2 sm:flex-1 sm:min-w-[220px]"><span class="label">Cari nama</span>
            <input name="q" value="{{ request('q') }}" class="input w-full" placeholder="mis. Budi"></label>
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
        $record = fn ($o) => ['id' => $o->id, 'name' => $o->name];
        $used = fn ($o) => $usage[mb_strtolower($o->name)] ?? 0;
    @endphp

    {{-- HP: kartu --}}
    <div class="sm:hidden space-y-2.5">
        @forelse ($operators as $o)
            <div class="card card-pad space-y-2 {{ $o->is_active ? '' : 'opacity-70' }}">
                <div class="flex items-start justify-between gap-3">
                    <div class="min-w-0">
                        <div class="font-semibold break-words">{{ $o->name }}</div>
                        <div class="text-[12.5px]" style="color:var(--muted)">Dipakai di {{ number_format($used($o), 0, ',', '.') }} form</div>
                    </div>
                    <span class="chip {{ $o->is_active ? 'chip-ok' : 'chip-crit' }} shrink-0">{{ $o->is_active ? 'Aktif' : 'Nonaktif' }}</span>
                </div>
                <div class="flex gap-2">
                    <form method="POST" action="{{ route('master.operators.toggle', $o) }}" class="flex-1"
                          onsubmit="return confirm(@js(($o->is_active ? 'Nonaktifkan' : 'Aktifkan').' operator '.$o->name.'?'))">@csrf
                        <button class="btn w-full">{{ $o->is_active ? 'Nonaktifkan' : 'Aktifkan' }}</button>
                    </form>
                    <button type="button" class="btn flex-1" @click="openEdit(@js($record($o)))"><x-icon name="pencil" :size="15" />Edit</button>
                </div>
            </div>
        @empty
            <div class="card card-pad text-center" style="color:var(--muted)">Belum ada operator untuk filter ini.</div>
        @endforelse
    </div>

    {{-- Desktop: tabel --}}
    <div class="card overflow-hidden hidden sm:block">
        <div class="overflow-x-auto">
            <table class="tbl">
                <thead><tr><th>Nama operator</th><th class="num" title="Jumlah form karu yang memakai nama ini">Dipakai</th><th>Status</th><th></th></tr></thead>
                <tbody>
                @forelse ($operators as $o)
                    <tr class="{{ $o->is_active ? '' : 'row-muted' }}">
                        <td class="font-medium">{{ $o->name }}</td>
                        <td class="num">{{ number_format($used($o), 0, ',', '.') }} form</td>
                        <td><span class="chip {{ $o->is_active ? 'chip-ok' : 'chip-crit' }}">{{ $o->is_active ? 'Aktif' : 'Nonaktif' }}</span></td>
                        <td class="text-right whitespace-nowrap">
                            <button type="button" class="btn !h-8" @click="openEdit(@js($record($o)))"><x-icon name="pencil" :size="14" />Edit</button>
                            <form method="POST" action="{{ route('master.operators.toggle', $o) }}" class="inline"
                                  onsubmit="return confirm(@js(($o->is_active ? 'Nonaktifkan' : 'Aktifkan').' operator '.$o->name.'?'))">@csrf
                                <button class="btn !h-8"><x-icon name="power" :size="14" />{{ $o->is_active ? 'Nonaktifkan' : 'Aktifkan' }}</button>
                            </form>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="4" class="text-center py-8" style="color:var(--muted)">Belum ada operator untuk filter ini.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </div>

    {{ $operators->links() }}

    <x-master-modal subject="operator" title="Operator aktif muncul sebagai pilihan Nama operator di form karu.">
        <label class="block"><span class="label">Nama operator *</span>
            <input class="input w-full" x-model="f.name" maxlength="100" placeholder="mis. Budi Santoso" autocomplete="off" :class="err('name') && 'is-invalid'">
            <span class="field-err" x-text="err('name')"></span>
        </label>
        <div class="lock-note" x-show="mode === 'edit' && f.name.trim() !== (record?.name || '')" x-cloak>
            <x-icon name="triangle-alert" :size="15" class="mt-0.5" />
            <span>Ganti nama hanya mengubah pilihan untuk form baru. Form lama tetap menyimpan nama operator seperti saat diisi.</span>
        </div>
    </x-master-modal>
</div>
</x-layouts.app>
