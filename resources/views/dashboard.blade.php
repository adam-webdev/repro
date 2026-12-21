@php($kpiCols = ['production' => 'grid-cols-2 md:grid-cols-4 2xl:grid-cols-7', 'downtime' => 'grid-cols-1 sm:grid-cols-3'][$page])
<x-layouts.app :title="'Dashboard · '.$pageTitle">
<div x-data="dashboard(@js([
        'page' => $page,
        'filters' => $filters,
        'endpoint' => route('dashboard.data'),
        'detailEndpoint' => route('dashboard.downtime-detail'),
        'typeEndpoint' => route('dashboard.downtime-type'),
        'topEndpoint' => route('dashboard.downtime-top'),
        'perfProcesses' => $perfProcesses,
        'trendEndpoint' => route('dashboard.trend'),
        'kpiEndpoint' => auth()->user()->hasRole('produksi') ? route('dashboard.kpi') : null,
        'karus' => $karus,
        'processes' => $processes,
        'areas' => $areas,
        'canOpenForms' => auth()->user()->hasRole('karu', 'produksi'),
        'customerUrl' => auth()->user()->hasRole('produksi') ? route('customers.show', '__ID__') : null,
        'machines' => $machines,
        'minDate' => $range->min ?? null,
        'maxDate' => $range->max ?? null,
    ]))" x-init="init()" class="space-y-4">

    @include('dashboard._filters')

    {{-- ===================== KPI ===================== --}}
    <div class="grid gap-3 {{ $kpiCols }}">
        <template x-for="k in kpis()" :key="k.key">
            <div class="card card-pad !py-4">
                <div class="flex items-center justify-between gap-2">
                    <span class="flex items-center gap-0.5 min-w-0">
                        <span class="text-[12.5px] font-medium" style="color:var(--ink-2)" x-text="k.label"></span>
                        <x-info-tip :title="'Rumus'"><div x-html="k.info"></div><div class="info-src">Sumber: data produksi hasil import Excel, sesuai filter periode, shift, gudang, area &amp; mesin yang sedang dipilih. ▲▼ = dibanding periode sebelumnya dengan panjang yang sama.</div></x-info-tip>
                    </span>
                    <span class="text-[11px]" style="color:var(--muted)" x-text="k.hint"></span>
                </div>
                <div class="kpi-value mt-1.5" x-text="d ? k.value : '—'"></div>
                <div class="mt-1 text-[12px] flex items-center gap-1" x-show="d && k.delta !== null">
                    <span :class="k.good ? 'delta-up' : 'delta-down'" x-text="k.deltaText"></span>
                    <span style="color:var(--muted)">vs periode lalu</span>
                </div>
                {{-- frekuensi (Downtime & Set Up), dibanding periode lalu --}}
                <div class="mt-1 text-[12px] flex flex-wrap items-center gap-x-1" x-show="d && k.extra">
                    <span class="font-medium" style="color:var(--ink-2)" x-text="k.extra?.text"></span>
                    <span x-show="k.extra?.delta !== null && k.extra?.delta !== undefined" :class="k.extra?.good ? 'delta-up' : 'delta-down'" x-text="k.extra?.deltaText"></span>
                </div>
                <div class="mt-1 text-[12px]" style="color:var(--muted)" x-show="d && k.sub" x-text="k.sub"></div>
            </div>
        </template>
    </div>

    <div class="perf-backdrop" x-show="full" x-cloak @click="toggleFull(full)"></div>

    @if ($page === 'production')
    {{-- ===================== HASIL PRODUKSI ===================== --}}
    <div class="grid grid-cols-1 gap-3">
        <div class="card card-pad">
            <div class="flex flex-wrap items-start justify-between gap-3">
                <div class="min-w-0">
                    <div class="card-title flex items-center gap-1">Hasil produksi
            <x-info-tip>
                <ul>
                    <li><b>Baik, NC, Reject</b> = jumlah pcs per hari / minggu / bulan (sesuai pilihan "Tampilkan per")</li>
                    <li><b>Persen</b> = pcs ÷ (Baik + NC + Reject) × 100</li>
                    <li><b>Garis Cutting time</b> = Cutting time ÷ Jam kerja × 100 per periode (sumbu kanan)</li>
                </ul>
                <div class="info-src">Sumber: data produksi hasil import Excel, sesuai filter periode, shift, gudang, area &amp; mesin yang sedang dipilih. Area &amp; mesin bisa difilter khusus untuk grafik ini.</div>
            </x-info-tip>
            </div>
                    <div class="card-sub">Baik, NC, dan Reject (pcs, sumbu kiri) + garis Cutting time % (sumbu kanan) per <span x-text="periodLabel()"></span><span x-show="chartScope('production')" x-text="' · ' + chartScope('production')"></span></div>
                </div>
                <div class="seg shrink-0">
                    <button :class="prodMode==='stack' && 'on'" @click="prodMode='stack'; renderProduction()">Jumlah</button>
                    <button :class="prodMode==='pct' && 'on'" @click="prodMode='pct'; renderProduction()">Persen</button>
                </div>
            </div>
            @include('dashboard._chart_filter', ['chart' => 'production'])
            <div class="mt-3 flex flex-wrap items-center gap-x-4 gap-y-1 text-[12px]" style="color:var(--ink-2)" aria-hidden="true">
                <template x-for="l in prodLegend()" :key="l.name">
                    <span class="inline-flex items-center gap-1.5">
                        <span :class="l.line ? 'w-4 h-[3px] rounded-full' : 'w-2.5 h-2.5 rounded-full'" :style="'background:' + l.color"></span><span x-text="l.name"></span>
                    </span>
                </template>
            </div>
            <div id="ch-production" class="min-h-[300px]"></div>
        </div>
    </div>

    <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
        <div class="card card-pad">
            <div class="card-title flex items-center gap-1">Perbandingan shift
            <x-info-tip>
                <ul>
                    <li><b>Grafik</b> = pcs Baik, NC, Reject per shift</li>
                    <li><b>Cutting</b> = Cutting time ÷ Jam kerja × 100</li>
                    <li><b>NC / Reject</b> = pcs ÷ total pcs × 100</li>
                    <li><b>DT</b> = jam downtime</li>
                </ul>
                <div class="info-src">Sumber: data produksi hasil import Excel, sesuai filter periode, shift, gudang, area &amp; mesin yang sedang dipilih.</div>
            </x-info-tip>
            </div>
            <div class="card-sub">Hasil per shift</div>
            <div id="ch-shift" class="mt-1 min-h-[200px]"></div>
            <div class="overflow-x-auto -mx-1">
            <table class="tbl tbl-compact mt-1">
                <thead><tr><th>Shift</th><th class="num" title="Cutting time">Cutting</th><th class="num">NC</th><th class="num">Reject</th><th class="num" title="Downtime">DT</th></tr></thead>
                <tbody>
                <template x-for="s in (d?.shifts || [])" :key="s.shift">
                    <tr><td x-text="'Shift ' + s.shift"></td><td class="num" x-text="pct(s.cutting_pct)"></td><td class="num" x-text="pct(s.nc_pct)"></td>
                        <td class="num" x-text="pct(s.reject_pct)"></td><td class="num" x-text="num(s.downtime_hours) + ' j'"></td></tr>
                </template>
                </tbody>
            </table>
            </div>
        </div>
        <div class="card card-pad">
            <div class="card-title flex items-center gap-1">Perbandingan area
            <x-info-tip>
                <ul>
                    <li><b>Grafik</b> = pcs Baik, NC, Reject per area</li>
                    <li>Daftar mesin = mesin yang berproduksi di area itu, dengan total pcs baik</li>
                </ul>
                <div class="info-src">Sumber: data produksi hasil import Excel, sesuai filter periode, shift, gudang, area &amp; mesin yang sedang dipilih.</div>
            </x-info-tip>
            </div>
            <div class="card-sub">Hasil per area · mesin yang berproduksi di tiap area</div>
            <div id="ch-area" class="mt-2 min-h-[260px]"></div>
            <div class="space-y-2 mt-1">
                <template x-for="a in (d?.areas || [])" :key="a.area">
                    <div class="text-[12.5px]">
                        <div class="flex justify-between gap-2">
                            <b x-text="a.area"></b>
                            <span style="color:var(--muted)" x-text="a.machines.length + ' mesin · ' + short(a.ok) + ' pcs baik'"></span>
                        </div>
                        <div class="mt-0.5 leading-relaxed" style="color:var(--ink-2)" x-text="a.machines.map(m => m.code).join(', ')"></div>
                    </div>
                </template>
            </div>
        </div>
    </div>

    <div class="grid grid-cols-1 xl:grid-cols-3 gap-3">
        <div class="card xl:col-span-2 flex flex-col">
            <div class="card-pad !pb-2">
                <div class="card-title flex items-center gap-1">Produktivitas per mesin
            <x-info-tip>
                <ul>
                    <li><b>Baik</b> = total pcs baik · <b>Ton</b> = berat baik ÷ 1.000</li>
                    <li><b>Jam kerja</b> = total waktu kerja (jam)</li>
                    <li><b>Cutting time</b> = Cutting time ÷ Jam kerja × 100 (hijau ≥ 85%, kuning ≥ 75%)</li>
                    <li><b>Capaian</b> = kapasitas cutting ÷ kapasitas × 100</li>
                </ul>
                <div class="info-src">Sumber: data produksi hasil import Excel, sesuai filter periode, shift, gudang, area &amp; mesin yang sedang dipilih.</div>
            </x-info-tip>
            </div>
                <div class="card-sub">Klik judul kolom untuk mengurutkan</div>
            </div>
            <div class="overflow-auto max-h-[460px] px-2 pb-2">
                <table class="tbl">
                    <thead><tr>
                        <template x-for="c in machineCols" :key="c.key">
                            <th class="th-sort" :class="c.num && 'num'" @click="sortBy(c.key, 'prod')">
                                <span x-text="c.label"></span><span x-show="sorts.prod.key===c.key" x-text="sorts.prod.dir>0 ? ' ↑' : ' ↓'"></span>
                            </th>
                        </template>
                    </tr></thead>
                    <tbody>
                    <template x-for="m in sortedMachines('prod')" :key="m.id">
                        <tr class="cursor-pointer" @click="f.machine_ids = [String(m.id)]; load()" title="Klik untuk tampilkan mesin ini saja">
                            <td class="font-medium" x-text="m.code"></td>
                            <td x-text="m.area || '-'"></td>
                            <td class="num" x-text="num(m.ok)"></td>
                            <td class="num" x-text="num(m.ok_kg / 1000, 1)"></td>
                            <td class="num" x-text="num(m.working_hours, 1)"></td>
                            <td class="num"><span class="chip" :class="badge(m.cutting_pct, 85, 75)" x-text="pct(m.cutting_pct)"></span></td>
                            <td class="num" x-text="pct(m.achievement)"></td>
                        </tr>
                    </template>
                    </tbody>
                </table>
            </div>
        </div>
        <div class="card card-pad">
            <div class="card-title flex items-center gap-1">Customer teratas
            <x-info-tip>
                <ul>
                    <li><b>Batang</b> = total pcs baik per customer, 8 terbesar</li>
                </ul>
                <div class="info-src">Sumber: data produksi hasil import Excel, sesuai filter periode, shift, gudang, area &amp; mesin yang sedang dipilih.</div>
            </x-info-tip>
            </div>
            <div class="card-sub">Hasil baik (pcs)<span x-show="cfg.customerUrl"> · <b>klik</b> untuk detail customer</span></div>
            <div id="ch-customers" class="mt-2 min-h-[380px]" :class="cfg.customerUrl && 'cursor-pointer'"></div>
        </div>
    </div>

    {{-- ===================== TREN KUALITAS ===================== --}}
    <div class="card card-pad">
        <div class="card-title flex items-center gap-1">Tren Kualitas
            <x-info-tip>
                <ul>
                    <li><b>Garis Yield</b> = Σ (panjang hasil × (Baik + NC)) ÷ Σ (panjang bahan × qty bahan) × 100 (sumbu kiri)</li>
                    <li><b>Batang NC % / Reject %</b> = pcs ÷ total pcs × 100 per periode (sumbu kanan)</li>
                </ul>
                <div class="info-src">Sumber: data produksi hasil import Excel, sesuai filter periode, shift, gudang, area &amp; mesin yang sedang dipilih. Area &amp; mesin bisa difilter khusus untuk grafik ini.</div>
            </x-info-tip>
        </div>
        <div class="card-sub">Yield (garis, sumbu kiri) + NC % dan Reject % (batang, sumbu kanan) per <span x-text="periodLabel()"></span><span x-show="chartScope('yield')" x-text="' · ' + chartScope('yield')"></span></div>
        @include('dashboard._chart_filter', ['chart' => 'yield'])
        <div class="mt-3 flex flex-wrap items-center gap-x-4 gap-y-1 text-[12px]" style="color:var(--ink-2)" aria-hidden="true">
            <template x-for="l in qualLegend()" :key="l.name">
                <span class="inline-flex items-center gap-1.5">
                    <span :class="l.line ? 'w-4 h-[3px] rounded-full' : 'w-2.5 h-2.5 rounded-full'" :style="'background:' + l.color"></span><span x-text="l.name"></span>
                </span>
            </template>
        </div>
        <div id="ch-yield" class="min-h-[320px]"></div>
    </div>

    <div class="grid grid-cols-1 xl:grid-cols-2 gap-3">
        <div class="card card-pad">
            <div class="card-title flex items-center gap-1">Pareto reject · 10 jenis teratas
            <x-info-tip>
                <ul>
                    <li><b>Batang</b> = total pcs reject per jenis, 10 terbesar</li>
                    <li><b>% share</b> = pcs jenis itu ÷ total pcs reject <b>semua</b> jenis (bukan hanya 10 teratas) × 100</li>
                    <li><b>kum (% kumulatif)</b> = jumlah share dari jenis terbesar sampai jenis itu</li>
                    <li>Kode mesin di ujung batang = mesin penyumbang reject terbanyak</li>
                </ul>
                <div class="info-src">Sumber: data produksi hasil import Excel, sesuai filter periode, shift, gudang, area &amp; mesin yang sedang dipilih.</div>
            </x-info-tip>
            </div>
            <div class="card-sub">Jumlah pcs reject per jenis · % share · kum = % kumulatif · nama mesin penyumbang di ujung batang</div>
            <div id="ch-defect-pareto" class="mt-2 min-h-[340px]"></div>
        </div>
        <div class="card card-pad">
            <div class="card-title flex items-center gap-1">Penyebab NC
            <x-info-tip>
                <ul>
                    <li><b>Potongan</b> = total pcs NC per keterangan penyebab NC, 5 terbesar; sisanya digabung jadi "Lainnya"</li>
                </ul>
                <div class="info-src">Sumber: data produksi hasil import Excel, sesuai filter periode, shift, gudang, area &amp; mesin yang sedang dipilih — kolom NC &amp; penyebab NC.</div>
            </x-info-tip>
            </div>
            <div class="card-sub">NC = barang tidak sesuai (umumnya kondisi bahan)</div>
            <div id="ch-nc" class="mt-2 min-h-[300px]"></div>
        </div>
    </div>

    <div class="grid grid-cols-1 gap-3">
        <div class="card flex flex-col">
            <div class="card-pad !pb-2">
                <div class="card-title flex items-center gap-1">Kualitas per mesin
            <x-info-tip>
                <ul>
                    <li><b>Total</b> = Baik + NC + Reject (pcs)</li>
                    <li><b>NC % / Reject %</b> = pcs ÷ total pcs × 100 · hijau ≤ rata-rata periode, kuning sampai 1,5× rata-rata, merah di atasnya</li>
                    <li><b>Yield</b> = Σ (panjang hasil × (Baik + NC)) ÷ Σ (panjang bahan × qty bahan) × 100</li>
                </ul>
                <div class="info-src">Sumber: data produksi hasil import Excel, sesuai filter periode, shift, gudang, area &amp; mesin yang sedang dipilih.</div>
            </x-info-tip>
            </div>
                <div class="card-sub">Diurutkan dari reject % terbesar · klik judul kolom untuk mengurutkan</div>
            </div>
            <div class="overflow-auto max-h-[460px] px-2 pb-2">
                <table class="tbl">
                    <thead><tr>
                        <template x-for="c in qualityCols" :key="c.key">
                            <th class="th-sort" :class="c.num && 'num'" @click="sortBy(c.key, 'qual')">
                                <span x-text="c.label"></span><span x-show="sorts.qual.key===c.key" x-text="sorts.qual.dir>0 ? ' ↑' : ' ↓'"></span>
                            </th>
                        </template>
                    </tr></thead>
                    <tbody>
                    <template x-for="m in sortedMachines('qual')" :key="m.id">
                        <tr class="cursor-pointer" @click="f.machine_ids = [String(m.id)]; load()" title="Klik untuk tampilkan mesin ini saja">
                            <td class="font-medium" x-text="m.code"></td>
                            <td x-text="m.area || '-'"></td>
                            <td class="num" x-text="num(m.total)"></td>
                            <td class="num" x-text="num(m.nc)"></td>
                            <td class="num"><span class="chip" :class="badgeVsAvg(m.nc_pct, d?.kpi?.nc_pct)" x-text="pct(m.nc_pct)"></span></td>
                            <td class="num" x-text="num(m.reject)"></td>
                            <td class="num"><span class="chip" :class="badgeVsAvg(m.reject_pct, d?.kpi?.reject_pct)" x-text="pct(m.reject_pct)"></span></td>
                            <td class="num" x-text="pct(m.yield_sap)"></td>
                        </tr>
                    </template>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    {{-- ===================== CUTTING TIME PER MESIN ===================== --}}
    <div class="card card-pad">
        <div class="flex flex-wrap items-start justify-between gap-2">
            <div>
                <div class="card-title flex items-center gap-1">Cutting time % per mesin
            <x-info-tip>
                <ul>
                    <li><b>Cutting time %</b> = Cutting time ÷ Jam kerja × 100, per mesin</li>
                    <li>Warna: hijau ≥ 85%, kuning ≥ 75%, merah &lt; 75%</li>
                    <li><b>Garis putus-putus / Rata-rata</b> = Cutting time ÷ Jam kerja semua mesin</li>
                </ul>
                <div class="info-src">Sumber: data produksi hasil import Excel, sesuai filter periode, shift, gudang, area &amp; mesin yang sedang dipilih.</div>
            </x-info-tip>
            </div>
                <div class="card-sub">Cutting time ÷ jam kerja per mesin · hijau ≥ 85%, kuning ≥ 75%, merah &lt; 75% · garis putus-putus = rata-rata · <b>klik batang</b> untuk rincian downtime satu mesin, atau <b>Tampilkan rincian</b> di bawah untuk semua mesin terfilter</div>
            </div>
            <div class="text-right" x-show="d">
                <div class="text-[11.5px]" style="color:var(--muted)">Rata-rata</div>
                <div class="text-[20px] font-semibold leading-tight" x-text="pct(d?.kpi.cutting_pct)"></div>
            </div>
        </div>
        <div id="ch-cutting-machine" class="mt-2 min-h-[340px] cursor-pointer"></div>
    </div>

    @include('dashboard._downtime_detail', ['anchor' => 'machine', 's' => 'dm'])

    @if (auth()->user()->hasRole('produksi'))
        @include('dashboard._kpi_repro')
    @endif
    @else
    {{-- ===================== DOWNTIME ===================== --}}
    <div class="grid grid-cols-1 xl:grid-cols-3 gap-3">
        <div class="card card-pad xl:col-span-2 perf-section" :class="full === 'ch-downtime-trend' && 'perf-full'">
            <div class="card-title flex items-center gap-1">Tren Set Up &amp; Downtime
            <x-info-tip>
                <ul>
                    <li><b>Batang</b> = jam Set Up &amp; Downtime per periode, dikelompokkan sesuai kolom DT di sheet</li>
                    <li><b>Garis</b> = jam cutting time per periode (sumbu kanan)</li>
                    <li>Jam = menit ÷ 60</li>
                </ul>
                <div class="info-src">Sumber: data produksi hasil import Excel, sesuai filter periode, shift, gudang, area &amp; mesin yang sedang dipilih.</div>
            </x-info-tip>
            @include('dashboard._full_btn', ['id' => 'ch-downtime-trend'])
            </div>
            <div class="card-sub">Jam Set Up &amp; Downtime (batang, sumbu kiri) dan jam cutting time (garis, sumbu kanan) per <span x-text="periodLabel()"></span> · <b>klik batang</b> untuk lihat penyebabnya</div>
            <div id="ch-downtime-trend" class="mt-2 min-h-[300px] cursor-pointer"></div>
        </div>
        <div class="card card-pad perf-section" :class="full === 'ch-downtime-cat' && 'perf-full'">
            <div class="card-title flex items-center gap-1">Komposisi Set Up &amp; Downtime
            <x-info-tip>
                <ul>
                    <li><b>Jam kerja</b> = Set Up + Downtime + Cutting time</li>
                    <li>Tiap potongan = total jam kelompok itu dalam periode terpilih</li>
                </ul>
                <div class="info-src">Sumber: data produksi hasil import Excel, sesuai filter periode, shift, gudang, area &amp; mesin yang sedang dipilih.</div>
            </x-info-tip>
            @include('dashboard._full_btn', ['id' => 'ch-downtime-cat'])
            </div>
            <div class="card-sub">Jam kerja = Set Up + Downtime (kolom sheet DT) + Cutting time · <b>klik</b> Set Up / Downtime untuk lihat penyebabnya</div>
            <div id="ch-downtime-cat" class="mt-2 min-h-[300px] cursor-pointer"></div>
        </div>
    </div>

    @include('dashboard._downtime_detail', ['anchor' => 'trend', 's' => 'dt'])

    {{-- ===================== PLANNED vs UNPLANNED ===================== --}}
    <div class="grid grid-cols-1 xl:grid-cols-3 gap-3">
        <div class="card card-pad xl:col-span-2 perf-section" :class="full === 'ch-downtime-type' && 'perf-full'">
            <div class="card-title flex items-center gap-1">Planned vs Unplanned DT
            <x-info-tip>
                <ul>
                    <li><b>Set Up</b> = kolom DT kelompok Set Up (Seting Awal, Ganti Panjang, Ganti Tebal)</li>
                    <li><b>Planned DT</b> = downtime terencana: Persiapan, G Karpet, Ganti Pahat (Horizontal, Vertical, Plan, Dalam, Luar), G Gergaji, Preventive, Verifikasi LT, 5R</li>
                    <li><b>Unplanned DT</b> = kolom downtime lainnya (setting, kerusakan, tunggu, meeting, lain-lain)</li>
                    <li>Jam = menit ÷ 60</li>
                </ul>
                <div class="info-src">Sumber: data produksi hasil import Excel (sheet DT), sesuai filter periode, shift, gudang, area &amp; mesin yang sedang dipilih.</div>
            </x-info-tip>
            @include('dashboard._full_btn', ['id' => 'ch-downtime-type'])
            </div>
            <div class="flex flex-wrap items-end justify-between gap-2">
                <div class="card-sub">Jam Set Up, Planned DT &amp; Unplanned DT per <span x-text="periodLabel()"></span> (batang bertumpuk)<span x-show="tp.process" x-text="' · mesin ' + perfLabel(tp.process)"></span></div>
                <select class="input !h-8 w-[170px] text-[13px]" x-model="tp.process" @change="loadDtType()" aria-label="Jenis mesin grafik Planned vs Unplanned DT">
                    <option value="">Ikut filter di atas</option>
                    <template x-for="(name, key) in cfg.perfProcesses" :key="key"><option :value="key" x-text="name"></option></template>
                </select>
            </div>
            <div id="ch-downtime-type" class="mt-2 min-h-[300px]"></div>
        </div>
        <div class="card card-pad">
            <div class="card-title flex items-center gap-1">Ringkasan tipe DT
            <x-info-tip>
                <ul>
                    <li><b>% jam kerja</b> = jam tipe itu ÷ total jam kerja × 100</li>
                    <li><b>% total DT</b> = jam tipe itu ÷ (Set Up + Planned + Unplanned) × 100</li>
                </ul>
            </x-info-tip>
            </div>
            <div class="card-sub">Total periode terpilih<span x-show="tp.process" x-text="' · mesin ' + perfLabel(tp.process)"></span> · jam kerja <span x-text="dtTypeData() ? num(dtTypeData().working_hours, 0) + ' jam' : '-'"></span></div>
            <div class="mt-3 grid gap-2.5">
                <template x-for="s in (dtTypeData()?.series || [])" :key="s.key">
                    <div class="dt-type-row">
                        <div class="flex items-center justify-between gap-2">
                            <span class="flex items-center gap-2 text-[13px] font-medium"><span class="dt-dot" :style="'background:' + dtTypeColor(s.key)"></span><span x-text="s.name"></span></span>
                            <span class="text-[13px] font-semibold tabular-nums" x-text="num(s.hours, 1) + ' jam'"></span>
                        </div>
                        <div class="pro-bar mt-1.5"><span :style="'width:' + Math.min(100, dtTypeShare(s)) + '%;background:' + dtTypeColor(s.key)"></span></div>
                        <div class="mt-1 text-[12px] flex justify-between" style="color:var(--muted)">
                            <span x-text="pct(s.pct) + ' jam kerja'"></span>
                            <span x-text="pct(dtTypeShare(s)) + ' total DT'"></span>
                        </div>
                    </div>
                </template>
            </div>
        </div>
    </div>

    <div class="grid grid-cols-1 xl:grid-cols-2 gap-3">
        <div class="card card-pad perf-section" :class="full === 'ch-downtime-pareto' && 'perf-full'">
            <div class="card-title flex items-center gap-1">Pareto downtime · 10 kolom DT teratas
            <x-info-tip>
                <ul>
                    <li><b>Batang</b> = total jam per kolom DT, 10 terbesar</li>
                    <li><b>% share</b> = jam kolom itu ÷ total jam <b>semua</b> kolom DT (bukan hanya 10 teratas) × 100</li>
                    <li><b>kum (% kumulatif)</b> = jumlah share dari kolom terbesar sampai kolom itu</li>
                </ul>
                <div class="info-src">Sumber: data produksi hasil import Excel, sesuai filter periode, shift, gudang, area &amp; mesin yang sedang dipilih.</div>
            </x-info-tip>
            @include('dashboard._full_btn', ['id' => 'ch-downtime-pareto'])
            </div>
            <div class="card-sub">Jam downtime · % share · kum = % kumulatif · <b>klik batang</b> untuk lihat mesinnya</div>
            <div id="ch-downtime-pareto" class="mt-2 min-h-[340px] cursor-pointer"></div>
        </div>
        <div class="card card-pad perf-section" :class="full === 'ch-downtime-freq' && 'perf-full'">
            <div class="card-title flex items-center gap-1">Paling sering terjadi · 10 kolom DT teratas
            <x-info-tip>
                <ul>
                    <li><b>Batang</b> = jumlah kejadian per kolom DT (Set Up &amp; Downtime), 10 terbanyak</li>
                    <li><b>Kejadian</b> = tiap kolom DT yang terisi per mesin, shift &amp; hari</li>
                    <li><b>% share</b> = kejadian kolom itu ÷ total kejadian semua kolom × 100; <b>kum</b> = % kumulatif</li>
                </ul>
                <div class="info-src">Sumber: data produksi hasil import Excel (sheet DT), sesuai filter periode, shift, gudang, area &amp; mesin yang sedang dipilih.</div>
            </x-info-tip>
            @include('dashboard._full_btn', ['id' => 'ch-downtime-freq'])
            </div>
            <div class="card-sub">Masalah yang paling sering muncul walau menitnya kecil · <b>klik batang</b> untuk rinciannya</div>
            <div id="ch-downtime-freq" class="mt-2 min-h-[340px] cursor-pointer"></div>
        </div>
    </div>

    @include('dashboard._downtime_detail', ['anchor' => 'pareto', 's' => 'dt'])

    {{-- ===================== TOTAL JAM DOWNTIME TERTINGGI PER JENIS MESIN ===================== --}}
    <div class="card card-pad perf-section" :class="full === 'ch-downtime-top' && 'perf-full'">
        <div class="flex flex-wrap items-start justify-between gap-3">
            <div class="min-w-0">
                <div class="card-title flex items-center gap-1">Total jam downtime tertinggi <span x-text="tt.data ? tt.data.label : ''"></span> <span x-text="tt.data ? monthRangeLabel(tt.data.from, tt.data.to) : ''"></span>
                    <x-info-tip>
                        <ul>
                            <li>10 kolom DT dengan total jam terbesar dalam rentang bulan, <b>tanpa Set Up</b></li>
                            <li>Batang = jam per bulan; di bawah nama DT tertulis tipenya (Planned / Unplanned DT)</li>
                            <li>Filter grafik ini terpisah dari filter di atas (jenis mesin &amp; bulan sendiri)</li>
                        </ul>
                        <div class="info-src">Sumber: data produksi hasil import Excel (sheet DT).</div>
                    </x-info-tip>
                </div>
                <div class="card-sub">Jam downtime per bulan, urut dari total terbesar · tabel angka di bawah grafik</div>
            </div>
            <div class="flex flex-wrap items-end gap-2">
                <div>
                    <label class="label" for="tt-process">Jenis mesin</label>
                    <select id="tt-process" class="input !h-9 w-[150px]" x-model="tt.process" @change="loadTop()">
                        <template x-for="(name, key) in cfg.perfProcesses" :key="key"><option :value="key" x-text="name" :selected="key === tt.process"></option></template>
                    </select>
                </div>
                <div>
                    <label class="label" for="tt-from">Dari bulan</label>
                    <input id="tt-from" type="month" class="input !h-9 w-[150px]" x-model="tt.from" @change="loadTop()">
                </div>
                <div>
                    <label class="label" for="tt-to">Sampai bulan</label>
                    <input id="tt-to" type="month" class="input !h-9 w-[150px]" x-model="tt.to" @change="loadTop()">
                </div>
                @include('dashboard._full_btn', ['id' => 'ch-downtime-top', 'class' => 'self-end'])
            </div>
        </div>
        <div id="ch-downtime-top" class="mt-2 min-h-[360px]"></div>
        <div class="overflow-x-auto mt-1" x-show="tt.data?.reasons.length">
            <table class="tbl tbl-striped tbl-compact tt-table">
                <thead>
                    <tr>
                        <th class="tt-corner"></th>
                        <template x-for="g in topTypeGroups()" :key="g.start"><th class="text-center tt-type" :colspan="g.span" :class="'tt-' + g.type" x-text="g.label"></th></template>
                    </tr>
                    <tr>
                        <th></th>
                        <template x-for="r in (tt.data?.reasons || [])" :key="r.name"><th class="text-center !whitespace-normal min-w-[90px]" x-text="r.name"></th></template>
                    </tr>
                </thead>
                <tbody>
                    <template x-for="(m, mi) in (tt.data?.months || [])" :key="m">
                        <tr>
                            <td class="font-medium"><span class="dt-dot inline-block mr-1.5 align-middle" :style="'background:' + topMonthColor(mi)"></span><span x-text="monthShort(m)"></span></td>
                            <template x-for="r in tt.data.reasons" :key="r.name"><td class="text-center tabular-nums" x-text="num(r.data[mi], 0)"></td></template>
                        </tr>
                    </template>
                    <tr class="perf-total">
                        <td>Total</td>
                        <template x-for="r in (tt.data?.reasons || [])" :key="r.name"><td class="text-center tabular-nums" x-text="num(r.hours, 0)"></td></template>
                    </tr>
                </tbody>
            </table>
        </div>
    </div>


    {{-- ===================== EVALUASI DOWNTIME ===================== --}}
    <div class="card flex flex-col">
        <div class="card-pad !pb-3 flex flex-wrap items-start justify-between gap-3">
            <div class="min-w-0">
                <div class="card-title flex items-center gap-1">Evaluasi Set Up &amp; Downtime
                <x-info-tip>
                    <ul>
                        <li><b>Jam</b> = total menit kolom DT ÷ 60</li>
                        <li><b>Kejadian</b> = tiap kolom DT yang terisi per mesin, shift &amp; hari</li>
                        <li><b>Rata-rata</b> = total menit ÷ kejadian (lama satu kejadian)</li>
                        <li><b>% kelompok</b> = jam kolom itu ÷ total jam kelompoknya (Set Up atau Downtime) × 100</li>
                        <li><b>Prioritas</b>: <i>Besar &amp; sering</i> = jam dan kejadian sama-sama di atas rata-rata semua penyebab; <i>Lama</i> = jam besar tapi jarang; <i>Sering</i> = sering tapi singkat; <i>Pantau</i> = sisanya</li>
                    </ul>
                    <div class="info-src">Sumber: data produksi hasil import Excel (sheet DT), sesuai filter periode, shift, gudang, area &amp; mesin yang sedang dipilih.</div>
                </x-info-tip>
                </div>
                <div class="card-sub">Semua penyebab, urut jam terbesar · klik judul kolom untuk mengurutkan · <b>klik baris</b> untuk rincian mesin &amp; catatan</div>
            </div>
            <div class="flex flex-wrap items-center gap-2 w-full sm:w-auto">
                <div class="seg">
                    <template x-for="c in [{ key: '', name: 'Semua' }, { key: 'downtime', name: 'Downtime' }, { key: 'setup', name: 'Set Up' }]" :key="c.key">
                        <button type="button" :class="ev.cat === c.key && 'on'" @click="ev.cat = c.key" x-text="c.name"></button>
                    </template>
                </div>
                <input type="search" class="input !h-9 w-full sm:w-56" placeholder="Cari penyebab / mesin" x-model.debounce.200ms="ev.q" aria-label="Cari penyebab atau mesin">
            </div>
        </div>
        <div class="px-4 pb-3 grid grid-cols-1 sm:grid-cols-3 gap-2" x-show="d">
            <template x-for="t in evalHighlights()" :key="t.key">
                <button type="button" class="ev-high" @click="t.row && openEval(t.row)" :disabled="!t.row">
                    <span class="ev-high-label" x-text="t.label"></span>
                    <span class="ev-high-name" x-text="t.row ? t.row.name : '—'"></span>
                    <span class="ev-high-sub" x-text="t.row ? t.text(t.row) : 'Tidak ada data'"></span>
                </button>
            </template>
        </div>
        <div class="overflow-auto max-h-[560px] px-2 pb-2">
            <table class="tbl">
                <thead><tr>
                    <th>Penyebab (kolom DT)</th>
                    <template x-for="c in evalCols" :key="c.key">
                        <th class="th-sort num" @click="evalSortBy(c.key)"><span x-text="c.label"></span><span x-show="ev.sort === c.key" x-text="ev.dir > 0 ? ' ↑' : ' ↓'"></span></th>
                    </template>
                    <th>Prioritas</th>
                    <th>Mesin terbanyak</th>
                </tr></thead>
                <tbody>
                <template x-for="r in evalRows()" :key="r.category_key + r.name">
                    <tr class="cursor-pointer" @click="openEval(r)" title="Klik untuk rincian mesin & catatan">
                        <td class="min-w-[180px]">
                            <div class="font-medium" x-text="r.name"></div>
                            <span class="chip !text-[11px] mt-0.5" :class="{ setup: 'chip-warn', planned: 'chip-info', unplanned: 'chip-crit' }[r.dt_type] || 'chip-crit'" x-text="{ setup: 'Set Up', planned: 'Planned DT', unplanned: 'Unplanned DT' }[r.dt_type] || r.category"></span>
                        </td>
                        <td class="num font-semibold" x-text="num(r.hours, 1)"></td>
                        <td class="num" x-text="num(r.occurrences) + '×'"></td>
                        <td class="num" x-text="r.avg_minutes === null ? '–' : num(r.avg_minutes, 1) + ' mnt'"></td>
                        <td class="num">
                            <div class="flex items-center justify-end gap-2">
                                <span class="ev-bar hidden md:block"><span :style="'width:' + Math.min(100, r.share) + '%'"></span></span>
                                <span x-text="pct(r.share)"></span>
                            </div>
                        </td>
                        <td><span class="chip !text-[11px] whitespace-nowrap" :class="evalPriority(r).chip" x-text="evalPriority(r).label"></span></td>
                        <td class="text-[12.5px] min-w-[200px]" style="color:var(--ink-2)" x-text="r.machines.map(m => m.code + ' ' + num(m.hours, 1) + ' j').join(' · ')"></td>
                    </tr>
                </template>
                <tr x-show="d && !evalRows().length"><td colspan="7" class="text-center py-8" style="color:var(--muted)">Tidak ada Set Up / Downtime untuk filter ini</td></tr>
                </tbody>
            </table>
        </div>
    </div>

    @include('dashboard._downtime_detail', ['anchor' => 'eval', 's' => 'dt'])
    @endif

</div>
</x-layouts.app>
