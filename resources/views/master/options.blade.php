@php
    use App\Models\FormOption;
    $groupLabel = FormOption::GROUPS[$group];
    $isTime = in_array($group, FormOption::TIME_GROUPS, true);
    $formKey = collect(FormOption::FORMS)->search(fn ($f) => in_array($group, $f['groups'], true));
    $reasonCategory = $group === 'setup' ? 'setup' : 'downtime';
    $record = fn ($o) => [
        'id' => $o->id, 'label' => $o->label, 'machine_type' => $o->machine_type ?? '',
        'downtime_reason_id' => $o->downtime_reason_id ? (string) $o->downtime_reason_id : '', 'sort' => (string) $o->sort, 'system' => $o->isSystem(),
    ];
@endphp
<x-layouts.app title="Data master · Pilihan form karu">
<x-slot:actions>
    <button type="button" class="btn btn-primary" @click="$dispatch('master-add')"><x-icon name="plus" :size="16" /><span class="hidden sm:inline">Tambah pilihan</span></button>
</x-slot:actions>
<div class="space-y-4" x-data="masterForm(@js([
        'storeUrl' => route('master.options.store'),
        'updateUrl' => route('master.options.update', '__ID__'),
        'blank' => ['group' => $group, 'label' => '', 'machine_type' => '', 'downtime_reason_id' => '', 'sort' => ''],
    ]))">
    <span class="hidden" @master-add.window="openCreate()"></span>

    @include('master._nav', ['active' => 'options'])

    {{-- Kelompok pilihan per form --}}
    <div class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-4 gap-3">
        @foreach (FormOption::FORMS as $key => $form)
            <div class="card card-pad !py-3 {{ $formKey === $key ? 'ring-1 ring-[var(--ink)]' : '' }}">
                <div class="flex items-center justify-between gap-2">
                    <div class="text-[13px] font-semibold">{{ $form['label'] }}</div>
                    @if ($key === 'rekapan')<span class="chip chip-warn !text-[11px]" title="Menit Set Up / Bongkar / Downtime dihitung di Monitoring karu">Menit hilang</span>
                    @else<span class="chip chip-muted !text-[11px]">Ceklis</span>@endif
                </div>
                <div class="flex flex-wrap gap-1.5 mt-2">
                    @foreach ($form['groups'] as $g)
                        <a href="{{ route($key === 'rekapan' ? 'master.downtimes.index' : 'master.options.index', ['group' => $g]) }}"
                           class="chip !h-auto min-h-7 py-1 !text-[12px] whitespace-normal text-left {{ $g === $group ? 'chip-info !font-semibold' : 'chip-muted hover:bg-[var(--hover)]' }}"
                           @if ($g === $group) aria-current="page" @endif>{{ FormOption::GROUPS[$g] }} <span style="color:var(--muted)">{{ $groupCounts[$g] ?? 0 }}</span></a>
                    @endforeach
                </div>
            </div>
        @endforeach
    </div>

    <div class="card overflow-hidden">
        <div class="card-pad !pb-3 flex flex-wrap items-start justify-between gap-3 border-b" style="border-color:var(--border)">
            <div class="min-w-0">
                <div class="card-title">{{ $groupLabel }} <span class="font-normal" style="color:var(--muted)">· {{ FormOption::FORMS[$formKey]['label'] }}</span></div>
                <div class="card-sub">
                    @if ($isTime)
                        Pilihan menit hilang di Form Rekapan. <b>Kolom DT Excel</b> = kolom sheet DT yang setara, supaya bisa dibandingkan dengan data import. Urutan menentukan posisi di form.
                    @else
                        Pilihan ceklis di {{ FormOption::FORMS[$formKey]['label'] }}. Urutan menentukan posisi di form.
                    @endif
                </div>
            </div>
            <form method="GET" class="flex flex-wrap items-center gap-2 w-full sm:w-auto">
                <input type="hidden" name="group" value="{{ $group }}">
                <input name="q" value="{{ request('q') }}" class="input !h-9 flex-1 sm:w-48" placeholder="Cari label" aria-label="Cari label">
                <div class="seg">
                    @foreach (['semua' => 'Semua', 'aktif' => 'Aktif', 'nonaktif' => 'Nonaktif'] as $k => $l)
                        <button name="status" value="{{ $k }}" class="{{ $status === $k ? 'on' : '' }}">{{ $l }}</button>
                    @endforeach
                </div>
            </form>
        </div>

        {{-- HP: daftar --}}
        <div class="sm:hidden divide-y" style="border-color:var(--border)">
            @forelse ($options as $o)
                <div class="px-4 py-3 space-y-2 {{ $o->is_active ? '' : 'opacity-70' }}">
                    <div class="flex items-start justify-between gap-3">
                        <div class="min-w-0">
                            <div class="font-medium break-words">{{ $o->label }}
                                @if ($o->isSystem())<x-icon name="lock" :size="13" class="inline -mt-0.5" style="color:var(--muted)" />@endif</div>
                            <div class="text-[12px]" style="color:var(--muted)">
                                #{{ $o->sort }}@if ($isTime) · {{ $o->machine_type ? $machineTypes[$o->machine_type] : 'Semua mesin' }} · DT: {{ $o->downtimeReason?->name ?? '–' }}@endif
                                · dipakai {{ number_format($usage[$o->id] ?? 0, 0, ',', '.') }}×
                            </div>
                        </div>
                        <span class="chip {{ $o->is_active ? 'chip-ok' : 'chip-crit' }} shrink-0">{{ $o->is_active ? 'Aktif' : 'Nonaktif' }}</span>
                    </div>
                    <div class="flex gap-2">
                        @unless ($o->isSystem())
                            <form method="POST" action="{{ route('master.options.toggle', $o) }}" class="flex-1"
                                  onsubmit="return confirm(@js(($o->is_active ? 'Nonaktifkan' : 'Aktifkan').' pilihan "'.$o->label.'"?'))">@csrf
                                <button class="btn w-full">{{ $o->is_active ? 'Nonaktifkan' : 'Aktifkan' }}</button>
                            </form>
                        @endunless
                        <button type="button" class="btn flex-1" @click="openEdit(@js($record($o)))"><x-icon name="pencil" :size="15" />Edit</button>
                    </div>
                </div>
            @empty
                <div class="card-pad text-center" style="color:var(--muted)">Belum ada pilihan.</div>
            @endforelse
        </div>

        {{-- Desktop: tabel --}}
        <div class="overflow-x-auto hidden sm:block">
            <table class="tbl">
                <thead><tr>
                    <th class="num w-16">Urutan</th><th>Label di form</th>
                    @if ($isTime)<th>Jenis mesin</th><th>Kolom DT Excel</th>@endif
                    <th class="num">Dipakai</th><th>Status</th><th></th>
                </tr></thead>
                <tbody>
                @forelse ($options as $o)
                    <tr class="{{ $o->is_active ? '' : 'row-muted' }}">
                        <td class="num" style="color:var(--muted)">{{ $o->sort }}</td>
                        <td class="font-medium min-w-[180px]">{{ $o->label }}
                            @if ($o->isSystem())<span class="chip chip-muted !text-[11px] ml-1" title="Dipakai aturan form: label dikunci & tidak bisa dinonaktifkan"><x-icon name="lock" :size="12" />Sistem</span>@endif
                        </td>
                        @if ($isTime)
                            <td class="text-[12.5px]">{{ $o->machine_type ? $machineTypes[$o->machine_type] : 'Semua mesin' }}</td>
                            <td class="text-[12.5px] max-w-[220px] truncate" style="color:var(--ink-2)" title="{{ $o->downtimeReason?->name }}">{{ $o->downtimeReason?->name ?? '–' }}</td>
                        @endif
                        <td class="num">{{ number_format($usage[$o->id] ?? 0, 0, ',', '.') }}×</td>
                        <td><span class="chip {{ $o->is_active ? 'chip-ok' : 'chip-crit' }}">{{ $o->is_active ? 'Aktif' : 'Nonaktif' }}</span></td>
                        <td class="text-right whitespace-nowrap">
                            <button type="button" class="btn !h-8" @click="openEdit(@js($record($o)))"><x-icon name="pencil" :size="14" />Edit</button>
                            @unless ($o->isSystem())
                                <form method="POST" action="{{ route('master.options.toggle', $o) }}" class="inline"
                                      onsubmit="return confirm(@js(($o->is_active ? 'Nonaktifkan' : 'Aktifkan').' pilihan "'.$o->label.'"?'))">@csrf
                                    <button class="btn !h-8"><x-icon name="power" :size="14" />{{ $o->is_active ? 'Nonaktifkan' : 'Aktifkan' }}</button>
                                </form>
                            @endunless
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="{{ $isTime ? 7 : 5 }}" class="text-center py-8" style="color:var(--muted)">Belum ada pilihan.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <x-master-modal subject="pilihan" :title="$groupLabel.' · '.FormOption::FORMS[$formKey]['label']">
        <label class="block"><span class="label">Label di form *</span>
            <input class="input w-full" x-model="f.label" maxlength="120" :disabled="!!record?.system" placeholder="mis. Ganti blade" autocomplete="off" :class="err('label') && 'is-invalid'">
            <span class="field-err" x-text="err('label')"></span>
        </label>
        <div class="lock-note" x-show="record?.system" x-cloak>
            <x-icon name="lock" :size="15" class="mt-0.5" />
            <span>Pilihan sistem: labelnya dipakai aturan form (mis. wajib ukuran jig / foto visual pipa / isian lain-lain), jadi tidak bisa diubah atau dinonaktifkan. Urutan tetap bisa diubah.</span>
        </div>
        <div class="lock-note" x-show="mode === 'edit' && !record?.system && f.label.trim() !== (record?.label || '')" x-cloak>
            <x-icon name="triangle-alert" :size="15" class="mt-0.5" />
            <span>Ganti label hanya untuk membetulkan ejaan: form lama yang memilih pilihan ini ikut tampil dengan label baru. Jika artinya berbeda, tambah pilihan baru lalu nonaktifkan yang lama.</span>
        </div>
        @if ($isTime)
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <label class="block"><span class="label">Jenis mesin</span>
                    <select class="input w-full" x-model="f.machine_type" :class="err('machine_type') && 'is-invalid'">
                        <option value="">Semua mesin</option>
                        @foreach ($machineTypes as $k => $l)<option value="{{ $k }}">{{ $l }}</option>@endforeach
                    </select>
                    <span class="field-err" x-text="err('machine_type')"></span>
                </label>
                <label class="block"><span class="label">Kolom DT Excel</span>
                    <select class="input w-full" x-model="f.downtime_reason_id" :class="err('downtime_reason_id') && 'is-invalid'">
                        <option value="">Tidak ada / belum ditentukan</option>
                        @foreach ($reasons->where('category', $reasonCategory) as $r)<option value="{{ $r['id'] }}">{{ $r['name'] }}</option>@endforeach
                    </select>
                    <span class="field-err" x-text="err('downtime_reason_id')"></span>
                </label>
            </div>
        @endif
        <label class="block"><span class="label">Urutan</span>
            <input type="number" min="0" max="9999" class="input w-full sm:w-32" x-model="f.sort" placeholder="Otomatis" :class="err('sort') && 'is-invalid'">
            <span class="field-err" x-text="err('sort')"></span>
            <span class="field-hint">Angka kecil tampil lebih dulu. Kosongkan saat menambah agar masuk paling bawah.</span>
        </label>
    </x-master-modal>
</div>
</x-layouts.app>
