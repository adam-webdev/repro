<x-layouts.app title="Schedule Produksi">
@php
    $num = fn ($v, $d = 0) => $v === null ? '–' : number_format($v, $d, ',', '.');
    $dec = fn ($v) => $v === null ? '–' : str_replace('.', ',', rtrim(rtrim(number_format($v, 2, '.', ''), '0'), '.'));
    $today = now()->toDateString();
    $maxDate = now()->addDays(\App\Services\ScheduleService::MAX_DAYS_AHEAD)->toDateString();
    // baris tanggal lalu: tanggal & kolom yang sudah terisi terkunci, hanya kolom kosong yang bisa diisi (diperiksa ulang di server)
    $rowData = function ($s) use ($today) {
        $values = \App\Http\Controllers\ScheduleController::editableValues($s);
        $past = $s->schedule_date->toDateString() < $today;

        return ['id' => $s->id, 'past' => $past, 'filled' => $past ? array_keys(array_filter($values, fn ($v) => $v !== null && $v !== '')) : []]
            + array_map(fn ($v) => $v ?? '', $values);
    };
    $back = json_encode(request()->only(['from', 'to', 'area_id', 'machine_id', 'process', 'q', 'status', 'page']));
    $editorCfg = [
        'storeUrl' => route('schedules.store'),
        'updateUrl' => route('schedules.update', '__ID__'),
        'defaultDate' => max($from, now()->toDateString()), // tambah baru tidak bisa backdate
        'old' => old('_editor') ? array_merge(old(), ['id' => old('_edit_id')]) : null,
        'errors' => $errors->getMessages(),
        'customers' => $customers->values(),
    ];
@endphp
<div class="space-y-4" x-data="scheduleEditor(@js($editorCfg))">
    @if (session('importErrors'))
        <x-alert type="crit">
            <div class="font-medium">File {{ session('importFile') }} belum disimpan. Perbaiki baris berikut lalu upload ulang:</div>
            <ul class="list-disc pl-5 mt-1 space-y-0.5 text-[13px] max-h-64 overflow-y-auto">
                @foreach (session('importErrors') as $e)<li>{{ $e }}</li>@endforeach
            </ul>
        </x-alert>
    @endif

    @if (session('importWarnings'))
        <x-alert type="warn">
            <div class="font-medium">Tersimpan, tapi cek jam baris berikut di file schedule:</div>
            <ul class="list-disc pl-5 mt-1 space-y-0.5 text-[13px] max-h-48 overflow-y-auto">
                @foreach (session('importWarnings') as $w)<li>{{ $w }}</li>@endforeach
            </ul>
        </x-alert>
    @endif

    @if ($canEdit)
        <div class="card card-pad" x-data="{ open: {{ session('importErrors') || $schedules->isEmpty() ? 'true' : 'false' }}, name: '', busy: false }">
            <div class="flex flex-wrap items-center gap-3">
                <div class="flex-1 min-w-[220px]">
                    <div class="card-title">Import schedule</div>
                    <div class="card-sub">File Excel schedule (.xlsm / .xlsx) dengan sheet <b>DATA</b> seperti template. Schedule terakhir: <b>{{ $lastDate ? \Carbon\Carbon::parse($lastDate)->translatedFormat('d M Y') : 'belum ada' }}</b>.</div>
                </div>
                <button type="button" class="btn" @click="open = !open"><x-icon name="upload" :size="16" /><span x-text="open ? 'Tutup' : 'Upload schedule'"></span></button>
                <button type="button" class="btn btn-primary" @click="openNew()"><x-icon name="plus" :size="16" />Tambah PRO</button>
            </div>
            <form x-show="open" x-cloak method="POST" action="{{ route('schedules.import') }}" enctype="multipart/form-data" class="mt-3 pt-3 border-t grid gap-3 lg:grid-cols-[1fr_auto] items-start"
                  style="border-color:var(--border)" @submit="busy = true">
                @csrf
                <label class="flex items-center gap-3 rounded-xl border-2 border-dashed px-4 py-4 cursor-pointer" style="border-color:var(--border-strong)">
                    <x-icon name="file-spreadsheet" :size="24" :stroke="1.5" style="color:var(--muted)" />
                    <span class="min-w-0">
                        <span class="block text-[14px] font-medium truncate" x-text="name || 'Pilih file schedule (.xlsm / .xlsx)'"></span>
                        <span class="block text-[12px]" style="color:var(--muted)">Yang dibaca kolom B–U: TANGGAL, CUSTOMER, WORK CENTER, NO PRO, KODE MATERIAL, PS, SPEC, D, T, L, PLANNING PCS, PLANNING KG, Bahan LT, SET UP, JAM KERJA, REMARKS, TOTAL JAM, PCS / JAM. Kolom aktual (TOTAL STD s.d. DT) diabaikan; area &amp; proses mengikuti master mesin.</span>
                    </span>
                    <input type="file" name="file" accept=".xlsx,.xlsm" class="hidden" @change="name = $event.target.files[0]?.name || ''">
                </label>
                <div class="space-y-2">
                    <button class="btn btn-primary w-full lg:w-auto !h-10" :disabled="!name || busy">
                        <span x-show="!busy">Simpan schedule</span><span x-show="busy" x-cloak>Membaca file…</span>
                    </button>
                    <p class="text-[12px] max-w-xs" style="color:var(--muted)">Tanggal yang ada di file <b>diganti</b> seluruhnya dengan isi file (termasuk baris yang ditambah / diedit manual di tanggal itu). Tanggal lain tidak berubah.
                        Hanya untuk <b>hari ini s/d {{ \App\Services\ScheduleService::MAX_DAYS_AHEAD }} hari ke depan</b>: file berisi tanggal yang sudah lewat ditolak seluruhnya. PRO yang sudah Selesai / Cancel tidak ikut diganti.</p>
                </div>
            </form>
        </div>
    @endif

    {{-- Filter bertingkat: Area membatasi pilihan Proses, Area + Proses membatasi pilihan Mesin ("Semua" = tanpa batas) --}}
    <form class="card card-pad !py-3.5 flex flex-wrap items-end gap-3" method="GET"
          x-data="{ area: @js((string) request('area_id', '')), process: @js((string) request('process', '')), machine: @js((string) request('machine_id', '')),
                    machines: @js($machines->map(fn ($m) => ['id' => (string) $m->id, 'code' => $m->code, 'type' => $m->type, 'area' => (string) $m->area_id])->values()),
                    types: @js(config('production.processes')),
                    inArea() { return this.machines.filter(m => !this.area || m.area === this.area); },
                    processOptions() { return Object.keys(this.types).filter(p => this.inArea().some(m => this.types[p].includes(m.type))); },
                    machineOptions() { return this.inArea().filter(m => !this.process || (this.types[this.process] || []).includes(m.type)); },
                    tidy() { if (this.process && !this.processOptions().includes(this.process)) this.process = ''; if (this.machine && !this.machineOptions().some(m => m.id === this.machine)) this.machine = ''; } }">
        <div><label class="label">Dari</label><input type="date" name="from" value="{{ $from }}" class="input w-[140px]"></div>
        <div><label class="label">Sampai</label><input type="date" name="to" value="{{ $to }}" class="input w-[140px]"></div>
        <div>
            <label class="label">Area</label>
            <select name="area_id" class="input w-[110px]" x-model="area" @change="tidy()">
                <option value="">Semua</option>
                @foreach ($areas as $a)<option value="{{ $a->id }}" @selected(request('area_id') == $a->id)>{{ $a->name }}</option>@endforeach
            </select>
        </div>
        <div>
            <label class="label">Proses</label>
            <select name="process" class="input w-[115px]" x-model="process" @change="tidy()">
                <option value="">Semua</option>
                <template x-for="p in processOptions()" :key="p"><option :value="p" x-text="p" :selected="p === process"></option></template>
            </select>
        </div>
        <div>
            <label class="label">Mesin</label>
            <select name="machine_id" class="input w-[120px]" x-model="machine">
                <option value="">Semua</option>
                <template x-for="m in machineOptions()" :key="m.id"><option :value="m.id" x-text="m.code" :selected="m.id === machine"></option></template>
            </select>
        </div>
        <div>
            <label class="label">Status PRO</label>
            <select name="status" class="input w-[130px]">
                <option value="">Semua</option>
                @foreach (['open' => 'Open', 'proses' => 'Proses', 'selesai' => 'Selesai', 'cancel' => 'Cancel'] as $k => $l)
                    <option value="{{ $k }}" @selected(request('status') === $k)>{{ $l }}</option>
                @endforeach
            </select>
        </div>
        <div class="flex-1 min-w-[180px]"><label class="label">Cari</label><input name="q" value="{{ request('q') }}" placeholder="No. PRO, customer, kode material, spec, mesin" class="input w-full"></div>
        <button class="btn btn-primary">Terapkan</button>
        @if ($canEdit)
            {{-- export mengikuti filter yang sedang dipakai: schedule + actual isian karu (sheet DATA seperti template) --}}
            <a href="{{ route('schedules.export', request()->except('page')) }}" class="btn" title="Export schedule + actual input karu sesuai filter"><x-icon name="download" :size="16" />Export Excel</a>
        @endif
    </form>

    {{-- Ringkasan tanggal terpilih (default hari ini); kartu status bisa diklik untuk menyaring daftar --}}
    @php
        $today = now()->toDateString();
        $dayLink = fn (int $plus) => route('schedules.index', array_merge(request()->except(['from', 'to', 'page']), ['from' => now()->addDays($plus)->toDateString(), 'to' => now()->addDays($plus)->toDateString()]));
        $statusLink = fn (?string $st) => route('schedules.index', array_merge(request()->except(['status', 'page']), ['from' => $from, 'to' => $to], $st ? ['status' => $st] : []));
        $rangeLabel = $from === $to
            ? ($from === $today ? 'Hari ini · ' : ($from === now()->addDay()->toDateString() ? 'Besok · ' : '')).\Carbon\Carbon::parse($from)->translatedFormat('l, d M Y')
            : \Carbon\Carbon::parse($from)->translatedFormat('d M').' – '.\Carbon\Carbon::parse($to)->translatedFormat('d M Y');
        $pct = $summary['plan'] > 0 ? min(999, $summary['actual_ok'] / $summary['plan'] * 100) : null;
        $cards = [
            ['Planning', $num($summary['plan']), 'pcs', $num($summary['pros']).' PRO · '.$num($summary['machines']).' mesin', 'calendar-days', 'var(--ink)', null],
            ['Hasil OK', $num($summary['actual_ok']), 'pcs', $pct !== null ? $num($pct, 0).'% dari planning' : 'belum ada planning', 'circle-check-big', 'var(--st-good)', null],
            ['Customer', $num($summary['customers']), '', $summary['top_customer'] ? 'Terbesar: '.$summary['top_customer']['name'].' · '.$num($summary['top_customer']['plan']).' pcs' : 'belum ada customer', 'users', 'var(--ink)', null],
            ['Sedang proses', $num($summary['proses']), 'PRO', 'sudah ada hasil OK', 'activity', 'var(--st-info)', 'proses'],
            ['Belum jalan', $num($summary['open']), 'PRO', 'belum ada hasil OK'.($summary['no_pro'] ? ' · '.$num($summary['no_pro']).' baris belum ada No. PRO' : ''), 'clock', 'var(--st-warn)', 'open'],
            ['Selesai', $num($summary['selesai']), 'PRO', 'Cancel '.$num($summary['cancel']).' PRO', 'check', 'var(--st-good)', 'selesai'],
        ];
    @endphp
    <div class="space-y-3">
        <div class="flex flex-wrap items-center gap-2">
            <div class="text-[15px] font-semibold mr-auto">{{ $rangeLabel }}</div>
            @foreach ([0 => 'Hari ini', 1 => 'Besok', 2 => 'Lusa'] as $plus => $label)
                @php $d = now()->addDays($plus)->toDateString(); @endphp
                <a href="{{ $dayLink($plus) }}" class="btn !h-8 !px-3 text-[13px] {{ $from === $d && $to === $d ? 'btn-primary' : '' }}">{{ $label }}</a>
            @endforeach
        </div>
        <div class="grid grid-cols-2 md:grid-cols-3 xl:grid-cols-6 gap-3">
            @foreach ($cards as [$label, $value, $unit, $sub, $icon, $color, $status])
                @php $active = $status && request('status') === $status; @endphp
                <{{ $status ? 'a' : 'div' }} @if ($status) href="{{ $statusLink($active ? null : $status) }}" title="{{ $active ? 'Tampilkan semua status' : 'Saring daftar: '.$label }}" @endif
                    class="card card-pad !py-3 min-w-0 block {{ $status ? 'hover:opacity-90' : '' }}" @if ($active) style="outline:2px solid {{ $color }};outline-offset:-2px" @endif>
                    <div class="flex items-center gap-1.5 text-[12px]" style="color:var(--muted)"><x-icon :name="$icon" :size="14" style="color:{{ $color }}" />{{ $label }}</div>
                    <div class="text-[22px] font-semibold mt-0.5 tabular-nums" style="color:{{ $color }}">{{ $value }} <span class="text-[12px] font-normal" style="color:var(--muted)">{{ $unit }}</span></div>
                    <div class="text-[12px] leading-snug line-clamp-2" style="color:var(--muted)" title="{{ $sub }}">{{ $sub }}</div>
                </{{ $status ? 'a' : 'div' }}>
            @endforeach
        </div>
    </div>

    <div class="card">
        <div class="overflow-x-auto">
            <table class="tbl tbl-compact">
                <thead><tr>
                    <th>Area</th><th>Customer</th><th>Proses</th><th>Mesin</th><th>No. PRO</th><th>Kode material</th><th>PS</th><th>Spec</th>
                    <th class="num">D</th><th class="num">T</th><th class="num">L</th>
                    <th class="num">Planning pcs</th><th class="num">Planning kg</th><th>Bahan LT</th><th class="num">Set up</th><th class="num">Jam kerja</th><th>Remarks</th><th class="num">Total jam</th><th class="num">Pcs / jam</th>
                    <th class="num" title="Hasil OK PRO ini di mesin & tanggal ini (semua shift): dari laporan produksi hasil import admin; shift yang belum diimport sementara dari Form Rekapan karu">Aktual OK</th>
                    <th title="Open = belum dikerjakan · Proses = sudah ada hasil OK (import / Form Rekapan) · Selesai / Cancel = ditutup supervisor">Status PRO</th>
                    @if ($canEdit)<th></th>@endif
                </tr></thead>
                <tbody>
                    @forelse ($schedules->groupBy(fn ($s) => $s->schedule_date->toDateString()) as $date => $rows)
                        <tr><td colspan="{{ $canEdit ? 22 : 21 }}" class="!py-2 font-semibold" style="background:var(--surface-2)">
                            {{ \Carbon\Carbon::parse($date)->translatedFormat('l, d M Y') }}
                            <span class="font-normal text-[12px] ml-2" style="color:var(--muted)">{{ $rows->count() }} baris{{ $schedules->hasPages() ? ' di halaman ini' : '' }} · planning {{ $num($rows->sum('planned_qty')) }} pcs</span>
                        </td></tr>
                        @foreach ($rows as $s)
                            @php $p = $progress[$s->id]; @endphp
                            <tr>
                                <td>{{ $s->area?->name ?? '–' }}</td>
                                <td class="max-w-[220px] truncate" title="{{ $s->customer?->name }}">{{ $s->customer?->name ?? '–' }}</td>
                                <td>{{ \App\Models\ProductionSchedule::processName($s->machine?->type) }}</td>
                                <td class="font-medium">@if ($s->machine){{ $s->machine->code }}@else<span class="chip chip-warn" title="Mesin belum diisi PPIC, lengkapi lewat Edit">Belum ada</span>@endif</td>
                                <td class="tabular-nums">@if ($s->order_no){{ $s->order_no }}@else<span class="chip chip-warn" title="No. PRO belum diisi PPIC, lengkapi lewat Edit">Belum ada</span>@endif</td>
                                <td>{{ $s->material_code ?? '–' }}</td>
                                <td>{{ $s->ps ?? '–' }}</td>
                                <td>{{ $s->spec ?? '–' }}</td>
                                <td class="num whitespace-nowrap">{{ $s->diameter_mm === null ? '–' : str_replace('.', ',', $s->diameter_mm) }}</td>
                                <td class="num">{{ $dec($s->thickness_mm) }}</td>
                                <td class="num">{{ $dec($s->length_mm) }}</td>
                                <td class="num font-medium">{{ $num($s->planned_qty) }}</td>
                                <td class="num">{{ $dec($s->planned_kg) }}</td>
                                <td>{{ $s->material_lt ?? '–' }}</td>
                                <td class="num">{{ $dec($s->setup_time) }}</td>
                                <td class="num">{{ $dec($s->work_time) }}</td>
                                <td class="max-w-[200px] truncate" title="{{ $s->remarks }}">{{ $s->remarks ?? '–' }}</td>
                                <td class="num">{{ $dec($s->total_hours) }}</td>
                                <td class="num">{{ $num($s->std_per_hour) }}</td>
                                <td class="num">{{ $p['actual_ok'] ? $num($p['actual_ok']) : '–' }}</td>
                                <td>
                                    @php
                                        $tip = 'Total OK '.$num($p['pro_ok']).($p['pro_plan'] ? ' dari planning '.$num($p['pro_plan']).' · sisa '.$num($p['remaining']) : '')
                                            .($p['provisional_ok'] ? ' · '.$num($p['provisional_ok']).' pcs masih dari Form Rekapan karu (sementara, menunggu import)' : '');
                                        $closedTip = $p['closed'] ? ' · ditutup '.$p['status_by'].' '.$p['status_at'].($p['status_note'] ? ' · '.$p['status_note'] : '') : '';
                                    @endphp
                                    @if ($p['status'] === 'selesai')
                                        <span class="chip chip-ok" title="{{ $tip.$closedTip }}">Selesai</span>
                                    @elseif ($p['status'] === 'cancel')
                                        <span class="chip chip-crit" title="{{ $tip.$closedTip }}">Cancel</span>
                                    @elseif ($p['status'] === 'proses')
                                        <span class="chip chip-info" title="{{ $tip }}">Proses {{ $p['pro_plan'] ? $num(min(999, $p['pro_ok'] / $p['pro_plan'] * 100), 0).'%' : $num($p['pro_ok']).' pcs' }}</span>
                                    @else
                                        <span class="chip chip-muted" title="{{ $tip }}">Open</span>
                                    @endif
                                    @if ($s->source === 'manual')<span class="chip chip-warn ml-1" title="Ditambah / diedit di aplikasi oleh {{ $s->updater?->name }}">Manual</span>@elseif ($s->updated_at->gt($s->created_at->copy()->addSecond()))<span class="chip chip-warn ml-1" title="Diedit oleh {{ $s->updater?->name }} {{ $s->updated_at->format('d/m H:i') }}">Diedit</span>@endif
                                </td>
                                @if ($canEdit)
                                    <td class="text-right">
                                        @if ($s->order_no)
                                        <button type="button" class="icon-btn" title="Status PRO (selesai / cancel / buka lagi)" aria-label="Ubah status PRO {{ $s->order_no }}"
                                                @click="openStatus(@js(['order_no' => $s->order_no, 'status' => $p['status'], 'note' => $p['status_note'], 'pro_ok' => $p['pro_ok'], 'pro_plan' => $p['pro_plan']]))"><x-icon name="circle-check-big" :size="15" /></button>
                                        @endif
                                        @if ($p['closed'])
                                            {{-- PRO Selesai / Cancel: schedule terkunci (buka lagi status PRO bila perlu diubah) --}}
                                            <span class="icon-btn" style="color:var(--muted)" title="PRO sudah {{ ucfirst($p['status']) }}: schedule terkunci. Buka lagi status PRO bila perlu diubah." aria-label="Schedule terkunci"><x-icon name="lock" :size="15" /></span>
                                        @else
                                        <button type="button" class="icon-btn" title="{{ $s->schedule_date->toDateString() < $today ? 'Edit (tanggal lalu: hanya kolom yang masih kosong)' : 'Edit' }}" aria-label="Edit schedule PRO {{ $s->order_no }}" @click="openEdit(@js($rowData($s)))"><x-icon name="pencil" :size="15" /></button>
                                        @if ($s->schedule_date->toDateString() >= $today)
                                        <form method="POST" action="{{ route('schedules.destroy', $s) }}" class="inline" data-confirm="Hapus schedule {{ $s->order_no ? 'PRO '.$s->order_no : 'tanpa No. PRO' }} ({{ $s->machine?->code ?? 'mesin belum ada' }}, {{ $s->schedule_date->format('d/m/Y') }})?" onsubmit="return confirm(this.dataset.confirm)">
                                            @csrf @method('DELETE')
                                            <input type="hidden" name="back" value="{{ $back }}">
                                            <button class="icon-btn" title="Hapus" aria-label="Hapus schedule PRO {{ $s->order_no }}"><x-icon name="trash-2" :size="15" /></button>
                                        </form>
                                        @endif
                                        @endif
                                    </td>
                                @endif
                            </tr>
                        @endforeach
                    @empty
                        <tr><td colspan="{{ $canEdit ? 22 : 21 }}" class="text-center !py-10" style="color:var(--muted)">Belum ada schedule untuk filter ini.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if ($schedules->hasPages())
            <div class="px-4 py-3 border-t" style="border-color:var(--border)">{{ $schedules->links() }}</div>
        @endif
    </div>

    @if ($canEdit)
        {{-- Tambah / edit satu baris schedule --}}
        <div x-show="show" x-cloak class="fixed inset-0 z-50 grid place-items-center p-4" style="background:rgba(0,0,0,.35)" @keydown.escape.window="show = false" @click.self="show = false">
            <form method="POST" :action="row.id ? cfg.updateUrl.replace('__ID__', row.id) : cfg.storeUrl" class="card w-full max-w-2xl max-h-[92vh] overflow-y-auto" style="box-shadow:0 20px 50px rgba(0,0,0,.25)">
                @csrf
                <input type="hidden" name="_method" :value="row.id ? 'PUT' : 'POST'">
                <input type="hidden" name="_editor" value="1">
                <input type="hidden" name="_edit_id" :value="row.id || ''">
                <input type="hidden" name="back" value="{{ $back }}">
                <div class="card-pad flex items-center gap-3 border-b" style="border-color:var(--border)">
                    <div class="flex-1"><div class="card-title" x-text="row.id ? (row.order_no ? 'Edit schedule PRO ' + row.order_no : 'Edit schedule (No. PRO belum ada)') : 'Tambah PRO ke schedule'"></div>
                        <div class="card-sub">Perubahan langsung terlihat di daftar & pencarian PRO form karu. Form karu yang sudah tersimpan tidak ikut berubah.</div>
                        <div class="text-[12.5px] mt-1.5 rounded-lg px-2.5 py-1.5" x-show="row.past" x-cloak style="background:color-mix(in srgb, var(--st-warn) 14%, transparent)">
                            <b>Tanggal sudah lewat:</b> tanggal &amp; kolom yang sudah terisi tidak bisa diubah. Hanya kolom yang masih kosong yang bisa dilengkapi.</div>
                        <div class="text-[12.5px] mt-1.5"><b>Kolom bertanda <span style="color:var(--bad)">*</span> wajib diisi</b> (Tanggal: hari ini s/d {{ \App\Services\ScheduleService::MAX_DAYS_AHEAD }} hari ke depan, tidak bisa backdate). Mesin &amp; No. PRO boleh dikosongkan dulu bila belum ada dari PPIC, lalu dilengkapi lewat Edit; barisnya tetap bisa dicari lewat customer / kode material. Isi <b>Customer, ukuran D/T/L, Planning pcs &amp; Pcs / jam</b> supaya form karu langsung terisi otomatis saat PRO ini dipilih.</div></div>
                    <button type="button" class="icon-btn" @click="show = false" aria-label="Tutup"><x-icon name="x" :size="17" /></button>
                </div>
                <div class="card-pad grid grid-cols-2 sm:grid-cols-3 gap-3">
                    <label class="block"><span class="label">Tanggal <span style="color:var(--bad)">*</span></span><input type="date" name="schedule_date" x-model="row.schedule_date" required class="input w-full" :readonly="row.past" :min="row.past ? null : '{{ $today }}'" max="{{ $maxDate }}"></label>
                    <label class="block"><span class="label">Mesin (work center)</span>
                        <select name="machine_id" x-model="row.machine_id" class="input w-full" :disabled="locked('machine_id')">
                            <option value="">Belum ada / pilih mesin</option>
                            @foreach ($machines as $m)<option value="{{ $m->id }}">{{ $m->code }}</option>@endforeach
                        </select></label>
                    <label class="block"><span class="label">No. PRO</span><input name="order_no" x-model="row.order_no" :readonly="locked('order_no')" maxlength="20" placeholder="Kosongkan bila belum ada" inputmode="numeric" class="input w-full" @input="row.order_no = row.order_no.replace(/\D+/g, '')"></label>
                    <div class="block col-span-2 sm:col-span-3"><span class="label">Customer</span>
                        <input type="hidden" name="customer" :value="row.customer">
                        <div class="flex items-center gap-2">
                            <div class="flex-1 min-w-0" x-show="!locked('customer')">@include('forms._customer_search', ['model' => 'row.customer', 'error' => "'customer'"])</div>
                            <input class="input w-full" x-show="locked('customer')" x-cloak :value="row.customer" readonly aria-label="Customer">
                            <button type="button" class="icon-btn shrink-0" x-show="row.customer && !locked('customer')" @click="row.customer = ''" title="Kosongkan customer" aria-label="Kosongkan customer"><x-icon name="x" :size="15" /></button>
                        </div>
                        <span class="field-err" x-text="err('customer')"></span></div>
                    <label class="block"><span class="label">Kode material</span><input name="material_code" x-model="row.material_code" :readonly="locked('material_code')" maxlength="60" class="input w-full"></label>
                    <label class="block"><span class="label">PS</span><input name="ps" x-model="row.ps" :readonly="locked('ps')" maxlength="30" class="input w-full"></label>
                    <label class="block"><span class="label">Spec</span><input name="spec" x-model="row.spec" :readonly="locked('spec')" maxlength="60" class="input w-full"></label>
                    <label class="block"><span class="label">D (mm)</span><input name="diameter_mm" maxlength="20" placeholder="mis. 22,2 atau 32/32" x-model="row.diameter_mm" :readonly="locked('diameter_mm')" class="input w-full"></label>
                    <label class="block"><span class="label">T (mm)</span><input type="number" step="0.01" min="0" name="thickness_mm" x-model="row.thickness_mm" :readonly="locked('thickness_mm')" class="input w-full"></label>
                    <label class="block"><span class="label">L (mm)</span><input type="number" step="0.01" min="0" name="length_mm" x-model="row.length_mm" :readonly="locked('length_mm')" class="input w-full"></label>
                    <label class="block"><span class="label">Planning pcs</span><input type="number" min="0" name="planned_qty" x-model="row.planned_qty" :readonly="locked('planned_qty')" class="input w-full"></label>
                    <label class="block"><span class="label">Planning kg</span><input type="number" step="0.01" min="0" name="planned_kg" x-model="row.planned_kg" :readonly="locked('planned_kg')" class="input w-full"></label>
                    <label class="block"><span class="label">Bahan LT</span><input name="material_lt" x-model="row.material_lt" :readonly="locked('material_lt')" maxlength="60" class="input w-full"></label>
                    <label class="block"><span class="label">Set up</span><input type="number" step="0.01" min="0" name="setup_time" x-model="row.setup_time" :readonly="locked('setup_time')" class="input w-full"></label>
                    <label class="block"><span class="label">Jam kerja</span><input type="number" step="0.01" min="0" name="work_time" x-model="row.work_time" :readonly="locked('work_time')" class="input w-full"></label>
                    <label class="block"><span class="label">Total jam</span><input type="number" step="0.01" min="0" name="total_hours" x-model="row.total_hours" :readonly="locked('total_hours')" class="input w-full"></label>
                    <label class="block"><span class="label">Pcs / jam</span><input type="number" min="0" name="std_per_hour" x-model="row.std_per_hour" :readonly="locked('std_per_hour')" class="input w-full"></label>
                    <label class="block col-span-2 sm:col-span-3"><span class="label">Remarks</span><input name="remarks" x-model="row.remarks" :readonly="locked('remarks')" maxlength="191" class="input w-full"></label>
                </div>
                <div class="card-pad pt-0 flex justify-end gap-2">
                    <button type="button" class="btn" @click="show = false">Batal</button>
                    <button class="btn btn-primary">Simpan</button>
                </div>
            </form>
        </div>
        {{-- Status PRO: selesai / cancel tidak muncul lagi di pencarian form karu; riwayatnya tetap di daftar ini --}}
        <div x-show="st.show" x-cloak class="fixed inset-0 z-50 grid place-items-center p-4" style="background:rgba(0,0,0,.35)" @keydown.escape.window="st.show = false" @click.self="st.show = false">
            <form method="POST" action="{{ route('schedules.status') }}" class="card w-full max-w-md" style="box-shadow:0 20px 50px rgba(0,0,0,.25)">
                @csrf
                <input type="hidden" name="order_no" :value="st.order_no">
                <input type="hidden" name="back" value="{{ $back }}">
                <div class="card-pad flex items-center gap-3 border-b" style="border-color:var(--border)">
                    <div class="flex-1"><div class="card-title" x-text="'Status PRO ' + st.order_no"></div>
                        <div class="card-sub" x-text="'Hasil OK: ' + nf(st.pro_ok) + (st.pro_plan ? ' dari planning ' + nf(st.pro_plan) + ' pcs' : ' pcs')"></div></div>
                    <button type="button" class="icon-btn" @click="st.show = false" aria-label="Tutup"><x-icon name="x" :size="17" /></button>
                </div>
                <div class="card-pad space-y-3">
                    <div class="grid grid-cols-3 gap-2">
                        <template x-for="o in [['open', 'Open / Proses'], ['selesai', 'Selesai'], ['cancel', 'Cancel']]" :key="o[0]">
                            <label class="btn !h-10 justify-center" :class="st.status === o[0] && 'btn-primary'">
                                <input type="radio" name="status" class="sr-only" :value="o[0]" x-model="st.status"><span x-text="o[1]"></span>
                            </label>
                        </template>
                    </div>
                    <p class="text-[12.5px]" style="color:var(--muted)" x-text="st.status === 'open' ? 'PRO tampil lagi di pencarian form karu.' : 'PRO tidak muncul lagi di pencarian form karu. Riwayatnya tetap ada di daftar schedule.'"></p>
                    <label class="block"><span class="label" x-text="st.status === 'cancel' ? 'Alasan cancel *' : 'Keterangan (opsional)'"></span>
                        <input name="note" x-model="st.note" maxlength="255" class="input" :required="st.status === 'cancel'" placeholder="mis. bahan habis, customer cukup 1.800"></label>
                </div>
                <div class="card-pad pt-0 flex justify-end gap-2">
                    <button type="button" class="btn" @click="st.show = false">Batal</button>
                    <button class="btn btn-primary">Simpan status</button>
                </div>
            </form>
        </div>
    @endif
</div>
</x-layouts.app>
