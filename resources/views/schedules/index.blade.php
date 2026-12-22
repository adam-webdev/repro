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
                <a href="{{ route('schedules.imports') }}" class="btn"><x-icon name="history" :size="16" />Riwayat import</a>
                <button type="button" class="btn btn-primary" @click="openNew()"><x-icon name="plus" :size="16" />Tambah PRO</button>
            </div>
            <form x-show="open" x-cloak method="POST" action="{{ route('schedules.import') }}" enctype="multipart/form-data" class="mt-3 pt-3 border-t grid gap-3 lg:grid-cols-[1fr_auto] items-start"
                  style="border-color:var(--border)" @submit="busy = true">
                @csrf
                <label class="flex items-center gap-3 rounded-xl border-2 border-dashed px-4 py-4 cursor-pointer" style="border-color:var(--border-strong)">
                    <x-icon name="file-spreadsheet" :size="24" :stroke="1.5" style="color:var(--muted)" />
                    <span class="min-w-0">
                        <span class="block text-[14px] font-medium truncate" x-text="name || 'Pilih file schedule (.xlsm / .xlsx)'"></span>
                        <span class="block text-[12px]" style="color:var(--muted)">Sheet SCHEDULE per tanggal (baris PLAN): WORK CENTER, NO PRO, CUSTOMER, KODE MATERIAL, PS, SPEC, D, T, L, PCS (total PRO), KG, LOG TUBE, SET UP, Jam Kerja (mulai), REMARKS, Total (jam), Pcs/ Jam, dan angka di kolom tanggal = qty planning hari itu (hanya hari ini s/d {{ \App\Services\ScheduleService::MAX_DAYS_AHEAD }} hari ke depan). Sheet DATA lama (kolom TANGGAL, PLANNING PCS, QTY PLANNING HARI, …) tetap bisa. File .xlsb disimpan dulu sebagai .xlsx / .xlsm. Yang diganti hanya schedule tanggal &amp; proses yang ada di file; area &amp; proses mengikuti master mesin.</span>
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
                    <th title="Kolom STATUS di file schedule PPIC (OPEN / CLOSE); hanya info, status PRO aplikasi ada di kolom paling kanan">Status PPIC</th>
                    <th>Area</th><th>Customer</th><th>Proses</th><th>Mesin</th><th>No. PRO</th><th>Kode material</th><th>PS</th><th>Spec</th>
                    <th class="num">D</th><th class="num">T</th><th class="num">L</th>
                    <th class="num">Planning pcs</th><th class="num" title="Target tanggal ini; di bawahnya rincian tanggal lain PRO yang sama">Qty planning hari</th><th class="num">Planning kg</th><th>Bahan LT</th><th class="num">Set up</th>
                    <th title="Tanggal & jam mulai (kolom Jam Kerja file PPIC)">Start</th><th>Finish</th><th class="num">Jam kerja</th><th>Remarks</th><th class="num">Total jam</th><th class="num">Pcs / jam</th>
                    <th>Ukuran</th><th class="num">Running (jam)</th><th class="num" title="Jam ke- sejak awal antrian mesin (kolom Start file PPIC)">Start (jam ke-)</th><th class="num" title="Jam ke- sejak awal antrian mesin (kolom Stop file PPIC)">Stop (jam ke-)</th>
                    <th class="num" title="Hasil OK PRO ini di mesin & tanggal ini (semua shift): dari laporan produksi hasil import admin; shift yang belum diimport sementara dari Form Rekapan karu">Aktual OK</th>
                    <th title="Open = belum dikerjakan · Proses = sudah ada hasil OK (import / Form Rekapan) · Selesai / Cancel = ditutup supervisor">Status PRO</th>
                    @if ($canEdit)<th></th>@endif
                </tr></thead>
                <tbody>
                    @forelse ($schedules->groupBy(fn ($s) => $s->schedule_date->toDateString()) as $date => $rows)
                        <tr><td colspan="{{ $canEdit ? 30 : 29 }}" class="!py-2 font-semibold" style="background:var(--surface-2)">
                            {{ \Carbon\Carbon::parse($date)->translatedFormat('l, d M Y') }}
                            <span class="font-normal text-[12px] ml-2" style="color:var(--muted)">{{ $rows->count() }} baris{{ $schedules->hasPages() ? ' di halaman ini' : '' }} · planning {{ $num($rows->sum(fn ($s) => $s->daily_planned_qty ?? $s->planned_qty)) }} pcs</span>
                        </td></tr>
                        @foreach ($rows as $s)
                            @php $p = $progress[$s->id]; @endphp
                            <tr>
                                <td>@if ($s->ppic_status)<span class="chip {{ $s->ppic_status === 'CLOSE' ? 'chip-ok' : 'chip-muted' }}">{{ $s->ppic_status }}</span>@else–@endif</td>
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
                                <td class="num">
                                    <span class="font-medium">{{ $num($s->daily_planned_qty) }}</span>
                                    @if (! empty($dailyPlans[$s->id]))
                                        {{-- rincian qty per tanggal PRO yang sama di mesin ini; tanggal baris ini ditebalkan --}}
                                        <span class="block text-[11px] leading-snug whitespace-nowrap" style="color:var(--muted)">
                                            @foreach ($dailyPlans[$s->id] as $d)
                                                <span class="block {{ $d['date'] === $s->schedule_date->toDateString() ? 'font-semibold' : '' }}" style="{{ $d['date'] === $s->schedule_date->toDateString() ? 'color:var(--ink)' : '' }}">{{ \Carbon\Carbon::parse($d['date'])->format('d/m') }} · {{ $num($d['qty']) }}</span>
                                            @endforeach
                                        </span>
                                    @endif
                                </td>
                                <td class="num">{{ $dec($s->planned_kg) }}</td>
                                <td>{{ $s->material_lt ?? '–' }}</td>
                                <td class="num">{{ $dec($s->setup_time) }}</td>
                                <td class="whitespace-nowrap">{{ $s->start_at?->format('d/m H:i') ?? '–' }}</td>
                                <td class="whitespace-nowrap">{{ $s->finish_at?->format('d/m H:i') ?? '–' }}</td>
                                <td class="num">{{ $dec($s->work_time) }}</td>
                                <td class="max-w-[200px] truncate" title="{{ $s->remarks }}">{{ $s->remarks ?? '–' }}</td>
                                <td class="num">{{ $dec($s->total_hours) }}</td>
                                <td class="num">{{ $num($s->std_per_hour) }}</td>
                                <td class="whitespace-nowrap">{{ $s->size_code ?? '–' }}</td>
                                <td class="num">{{ $dec($s->running_hours) }}</td>
                                <td class="num">{{ $dec($s->start_hour) }}</td>
                                <td class="num">{{ $dec($s->stop_hour) }}</td>
                                <td class="num">{{ $p['actual_ok'] ? $num($p['actual_ok']) : '–' }}</td>
                                <td>
                                    @php
                                        $waste = $p['pro_used'] - $p['pro_ok'];
                                        $tip = 'Terpakai '.$num($p['pro_used']).' (OK '.$num($p['pro_ok']).' + Reject / NC '.$num($waste).')'
                                            .($p['pro_plan'] ? ' dari planning '.$num($p['pro_plan']).' · sisa '.$num($p['remaining']) : '')
                                            .($p['provisional_ok'] ? ' · '.$num($p['provisional_ok']).' pcs masih dari Form Rekapan karu (sementara, menunggu import)' : '');
                                        $closedTip = $p['closed'] ? ' · ditutup '.$p['status_by'].' '.$p['status_at'].($p['status_note'] ? ' · '.$p['status_note'] : '') : '';
                                    @endphp
                                    @php
                                        $label = ['selesai' => 'Selesai', 'cancel' => 'Cancel', 'proses' => 'Proses', 'open' => 'Open'][$p['status']];
                                        $chip = ['selesai' => 'chip-ok', 'cancel' => 'chip-crit', 'proses' => 'chip-info', 'open' => 'chip-muted'][$p['status']];
                                        $pctPro = $p['pro_plan'] ? $p['pro_used'] / $p['pro_plan'] * 100 : null;
                                        $barColor = match (true) {
                                            $p['status'] === 'cancel' => 'var(--st-crit)',
                                            $p['status'] === 'selesai' || ($pctPro ?? 0) >= 100 => 'var(--st-good)',
                                            default => 'var(--st-info)',
                                        };
                                    @endphp
                                    <div class="pro-progress" title="{{ $tip.$closedTip }}">
                                        <div class="flex items-center justify-between gap-2">
                                            <span class="chip {{ $chip }}">{{ $label }}</span>
                                            <span class="text-[12px] font-medium tabular-nums">{{ $pctPro !== null ? $num(min(999, $pctPro), 0).'%' : $num($p['pro_used']).' pcs' }}</span>
                                        </div>
                                        @if ($pctPro !== null)
                                            <div class="pro-bar" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="{{ (int) min(100, round($pctPro)) }}" aria-label="Progress PRO {{ $s->order_no }}">
                                                <span style="width:{{ min(100, round($pctPro, 1)) }}%;background:{{ $barColor }}"></span>
                                            </div>
                                            <div class="text-[11px] tabular-nums" style="color:var(--muted)">{{ $num($p['pro_used']) }} / {{ $num($p['pro_plan']) }} pcs{{ $waste > 0 ? ' · OK '.$num($p['pro_ok']) : '' }}</div>
                                        @endif
                                    </div>
                                    @if ($s->source === 'manual')<span class="chip chip-warn mt-1" title="Ditambah / diedit di aplikasi oleh {{ $s->updater?->name }}">Manual</span>@elseif ($s->updated_at->gt($s->created_at->copy()->addSecond()))<span class="chip chip-warn mt-1" title="Diedit oleh {{ $s->updater?->name }} {{ $s->updated_at->format('d/m H:i') }}">Diedit</span>@endif
                                </td>
                                @if ($canEdit)
                                    <td class="text-right">
                                        <div class="inline-flex items-center gap-1 whitespace-nowrap">
                                        @if ($s->order_no)
                                            @php $statusData = ['order_no' => $s->order_no, 'note' => $p['status_note'], 'pro_ok' => $p['pro_ok'], 'pro_plan' => $p['pro_plan']]; @endphp
                                            @if ($p['closed'])
                                                <button type="button" class="btn btn-mini" title="Buka lagi PRO {{ $s->order_no }}: muncul lagi di pencarian form karu" @click="openStatus(@js($statusData), 'open')"><x-icon name="rotate-ccw" :size="13" />Buka lagi</button>
                                            @else
                                                <button type="button" class="btn btn-mini" title="Tandai PRO {{ $s->order_no }} selesai" @click="openStatus(@js($statusData), 'selesai')"><x-icon name="circle-check-big" :size="13" />Selesai</button>
                                                <button type="button" class="btn btn-mini btn-danger" title="Batalkan PRO {{ $s->order_no }} (semua mesin & tanggal)" @click="openStatus(@js($statusData), 'cancel')"><x-icon name="ban" :size="13" />Cancel</button>
                                            @endif
                                        @endif
                                        @if ($p['closed'])
                                            {{-- PRO Selesai / Cancel: schedule terkunci (buka lagi status PRO bila perlu diubah) --}}
                                            <span class="icon-btn" style="color:var(--muted)" title="PRO sudah {{ ucfirst($p['status']) }}: schedule terkunci. Buka lagi status PRO bila perlu diubah." aria-label="Schedule terkunci"><x-icon name="lock" :size="15" /></span>
                                        @else
                                        <button type="button" class="icon-btn" title="{{ $s->schedule_date->toDateString() < $today ? 'Edit (tanggal lalu: hanya kolom yang masih kosong)' : 'Edit' }}" aria-label="Edit schedule PRO {{ $s->order_no }}" @click="openEdit(@js($rowData($s)))"><x-icon name="pencil" :size="15" /></button>
                                        @if ($s->schedule_date->toDateString() >= $today || ! $p['has_output'])
                                        <form method="POST" action="{{ route('schedules.destroy', $s) }}" class="inline" data-confirm="Hapus schedule {{ $s->order_no ? 'PRO '.$s->order_no : 'tanpa No. PRO' }} ({{ $s->machine?->code ?? 'mesin belum ada' }}, {{ $s->schedule_date->format('d/m/Y') }})?" onsubmit="return confirm(this.dataset.confirm)">
                                            @csrf @method('DELETE')
                                            <input type="hidden" name="back" value="{{ $back }}">
                                            <button class="icon-btn" title="Hapus" aria-label="Hapus schedule PRO {{ $s->order_no }}"><x-icon name="trash-2" :size="15" /></button>
                                        </form>
                                        @endif
                                        @endif
                                        </div>
                                    </td>
                                @endif
                            </tr>
                        @endforeach
                    @empty
                        <tr><td colspan="{{ $canEdit ? 30 : 29 }}" class="text-center !py-10" style="color:var(--muted)">Belum ada schedule untuk filter ini.</td></tr>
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
                    <label class="block"><span class="label">Qty planning hari</span><input type="number" min="0" name="daily_planned_qty" x-model="row.daily_planned_qty" :readonly="locked('daily_planned_qty')" class="input w-full"></label>
                    <label class="block"><span class="label">Planning kg</span><input type="number" step="0.01" min="0" name="planned_kg" x-model="row.planned_kg" :readonly="locked('planned_kg')" class="input w-full"></label>
                    <label class="block"><span class="label">Bahan LT</span><input name="material_lt" x-model="row.material_lt" :readonly="locked('material_lt')" maxlength="60" class="input w-full"></label>
                    <label class="block"><span class="label">Set up</span><input type="number" step="0.01" min="0" name="setup_time" x-model="row.setup_time" :readonly="locked('setup_time')" class="input w-full"></label>
                    <label class="block"><span class="label">Jam kerja</span><input type="number" step="0.01" min="0" name="work_time" x-model="row.work_time" :readonly="locked('work_time')" class="input w-full"></label>
                    <label class="block"><span class="label">Total jam</span><input type="number" step="0.01" min="0" name="total_hours" x-model="row.total_hours" :readonly="locked('total_hours')" class="input w-full"></label>
                    <label class="block"><span class="label">Pcs / jam</span><input type="number" min="0" name="std_per_hour" x-model="row.std_per_hour" :readonly="locked('std_per_hour')" class="input w-full"></label>
                    <label class="block"><span class="label">Status PPIC</span>
                        <select name="ppic_status" x-model="row.ppic_status" :disabled="locked('ppic_status')" class="input w-full">
                            <option value="">–</option>
                            @foreach (\App\Models\ProductionSchedule::PPIC_STATUSES as $st)<option value="{{ $st }}">{{ $st }}</option>@endforeach
                        </select></label>
                    <label class="block"><span class="label">Ukuran</span><input name="size_code" x-model="row.size_code" :readonly="locked('size_code')" maxlength="30" class="input w-full"></label>
                    <label class="block"><span class="label">Running (jam)</span><input type="number" step="0.01" min="0" name="running_hours" x-model="row.running_hours" :readonly="locked('running_hours')" class="input w-full"></label>
                    <label class="block"><span class="label">Start (jam ke-)</span><input type="number" step="0.01" min="0" name="start_hour" x-model="row.start_hour" :readonly="locked('start_hour')" class="input w-full"></label>
                    <label class="block"><span class="label">Stop (jam ke-)</span><input type="number" step="0.01" min="0" name="stop_hour" x-model="row.stop_hour" :readonly="locked('stop_hour')" class="input w-full"></label>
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
                    <div class="flex-1"><div class="card-title" x-text="({ selesai: 'Tandai Selesai', cancel: 'Cancel', open: 'Buka lagi' })[st.status] + ' · PRO ' + st.order_no"></div>
                        <div class="card-sub" x-text="'Hasil OK: ' + nf(st.pro_ok) + (st.pro_plan ? ' dari planning ' + nf(st.pro_plan) + ' pcs' : ' pcs')"></div></div>
                    <button type="button" class="icon-btn" @click="st.show = false" aria-label="Tutup"><x-icon name="x" :size="17" /></button>
                </div>
                <div class="card-pad space-y-3">
                    <input type="hidden" name="status" :value="st.status">
                    <p class="text-[12.5px]" style="color:var(--muted)" x-text="st.status === 'open' ? 'PRO tampil lagi di pencarian form karu dan schedule-nya bisa diedit lagi.' : (st.status === 'cancel' ? 'Berlaku untuk PRO ini di semua mesin & tanggal: tidak muncul lagi di pencarian form karu. Bila hanya satu baris yang salah input (mis. mesin keliru), hapus baris itu saja.' : 'PRO tidak muncul lagi di pencarian form karu. Riwayatnya tetap ada di daftar schedule.')"></p>
                    <label class="block"><span class="label" x-text="st.status === 'cancel' ? 'Alasan cancel *' : 'Keterangan (opsional)'"></span>
                        <input name="note" x-model="st.note" maxlength="255" class="input" :required="st.status === 'cancel'" placeholder="mis. bahan habis, customer cukup 1.800"></label>
                </div>
                <div class="card-pad pt-0 flex justify-end gap-2">
                    <button type="button" class="btn" @click="st.show = false">Batal</button>
                    <button class="btn" :class="st.status === 'cancel' ? 'btn-danger' : 'btn-primary'" x-text="({ selesai: 'Tandai Selesai', cancel: 'Cancel PRO', open: 'Buka lagi' })[st.status]"></button>
                </div>
            </form>
        </div>
    @endif
</div>
</x-layouts.app>
