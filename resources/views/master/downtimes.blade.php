@php
    use App\Http\Controllers\MasterOptionController;
    use App\Models\FormOption;
    $isDt = $group === 'dt';
    $reasonCategory = $group === 'setup' ? 'setup' : 'downtime';
    $record = fn ($o) => [
        'id' => $o->id, 'label' => $o->label, 'machine_type' => $o->machine_type ?? '', 'dt_type' => $o->dt_type ?? '',
        'downtime_reason_id' => $o->downtime_reason_id ? (string) $o->downtime_reason_id : '', 'sort' => (string) $o->sort, 'system' => $o->isSystem(),
    ];
    $categoryChip = fn ($o) => match (true) {
        $o->group !== 'dt' => 'chip-muted',
        $o->dt_type === 'planned' => 'chip-info',
        $o->dt_type === 'unplanned' => 'chip-warn',
        default => 'chip-crit',
    };
    $filterUrl = fn (array $change) => route('master.downtimes.index', array_filter(array_merge(
        ['group' => $group, 'mesin' => $machine, 'kategori' => $category, 'status' => $status === 'semua' ? null : $status, 'q' => request('q')], $change)));
@endphp
<x-layouts.app title="Data master · Downtime">
<x-slot:actions>
    <button type="button" class="btn btn-primary" @click="$dispatch('master-add')"><x-icon name="plus" :size="16" /><span class="hidden sm:inline">Tambah {{ mb_strtolower(FormOption::GROUPS[$group]) }}</span></button>
</x-slot:actions>
<div class="space-y-4" x-data="masterForm(@js([
        'storeUrl' => route('master.options.store'),
        'updateUrl' => route('master.options.update', '__ID__'),
        'blank' => ['group' => $group, 'label' => '', 'machine_type' => $machine && $machine !== 'umum' ? $machine : '', 'dt_type' => $category && $category !== 'kosong' ? $category : '', 'downtime_reason_id' => '', 'sort' => ''],
    ]))">
    <span class="hidden" @master-add.window="openCreate()"></span>

    @include('master._nav', ['active' => 'downtimes'])

    {{-- Kelompok: Set Up / Bongkar / Downtime; Downtime per jenis mesin --}}
    <div class="card card-pad !py-3 space-y-3">
        <div class="flex flex-wrap items-center gap-2">
            @foreach (FormOption::TIME_GROUPS as $g)
                <a href="{{ route('master.downtimes.index', ['group' => $g]) }}" class="chip !h-8 !text-[13px] {{ $g === $group ? 'chip-info !font-semibold' : 'chip-muted hover:bg-[var(--hover)]' }}"
                   @if ($g === $group) aria-current="page" @endif>{{ FormOption::GROUPS[$g] }} <span style="color:var(--muted)">{{ $groupCounts[$g] ?? 0 }}</span></a>
            @endforeach
        </div>
        @if ($isDt)
            <div class="grid grid-cols-1 sm:grid-cols-3 gap-2">
                @foreach ($machineTypes as $k => $l)
                    <a href="{{ $filterUrl(['mesin' => $machine === $k ? null : $k]) }}"
                       class="rounded-xl px-3 py-2.5 border {{ $machine === $k ? 'ring-1 ring-[var(--ink)]' : '' }}" style="border-color:var(--border);background:var(--surface-2)">
                        <div class="text-[12px]" style="color:var(--muted)">{{ $l }}</div>
                        <div class="text-[18px] font-semibold">{{ $machineCounts[$k] ?? 0 }} <span class="text-[12px] font-normal" style="color:var(--muted)">pilihan aktif</span></div>
                    </a>
                @endforeach
            </div>
            <p class="text-[12.5px]" style="color:var(--ink-2)">
                Mesin Laser &amp; Mesin EXS (Swaging) hanya menampilkan daftar downtime miliknya di Form Rekapan. Pilihan <b>Mesin lainnya</b> tampil di semua mesin selain itu.
                Kategori <b>Planned DT</b> / <b>Unplanned DT</b> dipakai di form dan Monitoring Karu.
            </p>
            @if ($uncategorized)
                <div class="lock-note">
                    <x-icon name="triangle-alert" :size="15" class="mt-0.5" />
                    <span>{{ $uncategorized }} pilihan downtime belum punya kategori. <a href="{{ $filterUrl(['kategori' => 'kosong', 'mesin' => null]) }}" class="underline">Lihat</a> lalu Edit untuk memilih Planned / Unplanned DT.</span>
                </div>
            @endif
        @else
            <p class="text-[12.5px]" style="color:var(--ink-2)">{{ FormOption::GROUPS[$group] }} berlaku untuk semua mesin. <b>Kolom DT Excel</b> = kolom sheet DT yang setara, supaya bisa dibandingkan dengan data import.</p>
        @endif
    </div>

    <div class="card overflow-hidden">
        <form method="GET" class="card-pad !py-3 flex flex-wrap items-end gap-2 border-b" style="border-color:var(--border)">
            <input type="hidden" name="group" value="{{ $group }}">
            <label class="block flex-1 min-w-[160px]"><span class="label">Cari</span>
                <input name="q" value="{{ request('q') }}" class="input !h-9 w-full" placeholder="Nama downtime"></label>
            @if ($isDt)
                <label class="block"><span class="label">Jenis mesin</span>
                    <select name="mesin" class="input !h-9" onchange="this.form.submit()">
                        <option value="">Semua</option>
                        @foreach ($machineTypes as $k => $l)<option value="{{ $k }}" @selected($machine === $k)>{{ $l }}</option>@endforeach
                    </select>
                </label>
                <label class="block"><span class="label">Kategori</span>
                    <select name="kategori" class="input !h-9" onchange="this.form.submit()">
                        <option value="">Semua</option>
                        @foreach (FormOption::DT_TYPES as $k => $l)<option value="{{ $k }}" @selected($category === $k)>{{ $l }}</option>@endforeach
                        <option value="kosong" @selected($category === 'kosong')>Belum ditentukan</option>
                    </select>
                </label>
            @endif
            <div><span class="label">Status</span>
                <div class="seg">
                    @foreach (['semua' => 'Semua', 'aktif' => 'Aktif', 'nonaktif' => 'Nonaktif'] as $k => $l)
                        <button name="status" value="{{ $k }}" class="{{ $status === $k ? 'on' : '' }}">{{ $l }}</button>
                    @endforeach
                </div>
            </div>
            <button class="btn !h-9"><x-icon name="search" :size="15" />Cari</button>
        </form>

        {{-- HP: daftar --}}
        <div class="sm:hidden divide-y" style="border-color:var(--border)">
            @forelse ($options as $o)
                <div class="px-4 py-3 space-y-2 {{ $o->is_active ? '' : 'opacity-70' }}">
                    <div class="flex items-start justify-between gap-3">
                        <div class="min-w-0">
                            <div class="font-medium break-words">{{ $o->label }}</div>
                            <div class="flex flex-wrap items-center gap-1.5 mt-1">
                                <span class="chip {{ $categoryChip($o) }} !text-[11px]">{{ $o->categoryLabel() }}</span>
                                <span class="text-[12px]" style="color:var(--muted)">{{ MasterOptionController::machineLabel($o) }} · #{{ $o->sort }} · dipakai {{ number_format($usage[$o->id] ?? 0, 0, ',', '.') }}×</span>
                            </div>
                        </div>
                        <span class="chip {{ $o->is_active ? 'chip-ok' : 'chip-crit' }} shrink-0">{{ $o->is_active ? 'Aktif' : 'Nonaktif' }}</span>
                    </div>
                    <div class="flex gap-2">
                        <form method="POST" action="{{ route('master.options.toggle', $o) }}" class="flex-1"
                              onsubmit="return confirm(@js(($o->is_active ? 'Nonaktifkan' : 'Aktifkan').' pilihan "'.$o->label.'"?'))">@csrf
                            <button class="btn w-full">{{ $o->is_active ? 'Nonaktifkan' : 'Aktifkan' }}</button>
                        </form>
                        <button type="button" class="btn flex-1" @click="openEdit(@js($record($o)))"><x-icon name="pencil" :size="15" />Edit</button>
                    </div>
                </div>
            @empty
                <div class="card-pad text-center" style="color:var(--muted)">Tidak ada pilihan untuk filter ini.</div>
            @endforelse
        </div>

        {{-- Desktop: tabel --}}
        <div class="overflow-x-auto hidden sm:block">
            <table class="tbl">
                <thead><tr>
                    <th>Kategori</th><th>{{ FormOption::GROUPS[$group] }}</th><th>Jenis mesin</th><th class="num w-16">Urutan</th><th>Kolom DT Excel</th>
                    <th class="num">Dipakai</th><th>Status</th><th></th>
                </tr></thead>
                <tbody>
                @forelse ($options as $o)
                    <tr class="{{ $o->is_active ? '' : 'row-muted' }}">
                        <td><span class="chip {{ $categoryChip($o) }}">{{ $o->categoryLabel() }}</span></td>
                        <td class="font-medium min-w-[180px]">{{ $o->label }}</td>
                        <td class="text-[12.5px]">{{ MasterOptionController::machineLabel($o) }}</td>
                        <td class="num" style="color:var(--muted)">{{ $o->sort }}</td>
                        <td class="text-[12.5px] max-w-[220px] truncate" style="color:var(--ink-2)" title="{{ $o->downtimeReason?->name }}">{{ $o->downtimeReason?->name ?? '–' }}</td>
                        <td class="num">{{ number_format($usage[$o->id] ?? 0, 0, ',', '.') }}×</td>
                        <td><span class="chip {{ $o->is_active ? 'chip-ok' : 'chip-crit' }}">{{ $o->is_active ? 'Aktif' : 'Nonaktif' }}</span></td>
                        <td class="text-right whitespace-nowrap">
                            <button type="button" class="btn !h-8" @click="openEdit(@js($record($o)))"><x-icon name="pencil" :size="14" />Edit</button>
                            <form method="POST" action="{{ route('master.options.toggle', $o) }}" class="inline"
                                  onsubmit="return confirm(@js(($o->is_active ? 'Nonaktifkan' : 'Aktifkan').' pilihan "'.$o->label.'"?'))">@csrf
                                <button class="btn !h-8"><x-icon name="power" :size="14" />{{ $o->is_active ? 'Nonaktifkan' : 'Aktifkan' }}</button>
                            </form>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="8" class="text-center py-8" style="color:var(--muted)">Tidak ada pilihan untuk filter ini.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <x-master-modal subject="{{ mb_strtolower(FormOption::GROUPS[$group]) }}" :title="FormOption::GROUPS[$group].' · Form Rekapan'">
        <label class="block"><span class="label">Nama di form *</span>
            <input class="input w-full" x-model="f.label" maxlength="120" placeholder="mis. Ganti Gas" autocomplete="off" :class="err('label') && 'is-invalid'">
            <span class="field-err" x-text="err('label')"></span>
        </label>
        <div class="lock-note" x-show="mode === 'edit' && f.label.trim() !== (record?.label || '')" x-cloak>
            <x-icon name="triangle-alert" :size="15" class="mt-0.5" />
            <span>Ganti nama hanya untuk membetulkan ejaan: form lama yang memilih pilihan ini ikut tampil dengan nama baru. Jika artinya berbeda, tambah pilihan baru lalu nonaktifkan yang lama.</span>
        </div>
        @if ($isDt)
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <label class="block"><span class="label">Jenis mesin</span>
                    <select class="input w-full" x-model="f.machine_type" :class="err('machine_type') && 'is-invalid'">
                        @foreach ($machineTypes as $k => $l)<option value="{{ $k === 'umum' ? '' : $k }}">{{ $l }}</option>@endforeach
                    </select>
                    <span class="field-err" x-text="err('machine_type')"></span>
                </label>
                <label class="block"><span class="label">Kategori *</span>
                    <select class="input w-full" x-model="f.dt_type" :class="err('dt_type') && 'is-invalid'">
                        <option value="">Pilih kategori…</option>
                        @foreach (FormOption::DT_TYPES as $k => $l)<option value="{{ $k }}">{{ $l }}</option>@endforeach
                    </select>
                    <span class="field-err" x-text="err('dt_type')"></span>
                </label>
            </div>
        @endif
        <label class="block"><span class="label">Kolom DT Excel</span>
            <select class="input w-full" x-model="f.downtime_reason_id" :class="err('downtime_reason_id') && 'is-invalid'">
                <option value="">Tidak ada / belum ditentukan</option>
                @foreach ($reasons->where('category', $reasonCategory) as $r)<option value="{{ $r['id'] }}">{{ $r['name'] }}</option>@endforeach
            </select>
            <span class="field-err" x-text="err('downtime_reason_id')"></span>
        </label>
        <label class="block"><span class="label">Urutan</span>
            <input type="number" min="0" max="9999" class="input w-full sm:w-32" x-model="f.sort" placeholder="Otomatis" :class="err('sort') && 'is-invalid'">
            <span class="field-err" x-text="err('sort')"></span>
            <span class="field-hint">Angka kecil tampil lebih dulu (per jenis mesin). Kosongkan saat menambah agar masuk paling bawah.</span>
        </label>
    </x-master-modal>
</div>
</x-layouts.app>
