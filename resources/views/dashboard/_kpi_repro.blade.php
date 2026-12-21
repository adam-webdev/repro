{{-- KPI Repro per bulan (Supervisor & Admin Master): KPI Dept dari data import Excel, KPI Individu dari Form Rekapan karu. --}}
<div class="card card-pad">
    <div class="flex flex-wrap items-start justify-between gap-3">
        <div class="min-w-0">
            <div class="card-title flex items-center gap-1">KPI Repro
                <x-info-tip>
                    <ul>
                        <li><b>Produktivitas</b> = total output (pcs baik) ÷ total jam kerja</li>
                        <li><b>Cutting time</b> = total waktu kerja − total cutting time (jam di luar cutting; makin kecil makin baik)</li>
                        <li><b>Defect ratio</b> = total NG (pcs reject) ÷ total cutting (baik + NC + reject) × 100</li>
                        <li>▲▼ = dibanding bulan sebelumnya</li>
                    </ul>
                    <div class="info-src">KPI Dept: data produksi hasil import Excel per area (atau seluruh departemen). KPI Individu: Form Rekapan yang diisi karu itu sendiri, karena data import tidak menyimpan nama karu.</div>
                </x-info-tip>
            </div>
            <div class="card-sub" x-text="kpiTitle()"></div>
        </div>
        <div class="seg shrink-0">
            <button type="button" :class="kp.type === 'dept' && 'on'" @click="kp.type = 'dept'; loadKpi()">KPI Dept</button>
            <button type="button" :class="kp.type === 'individu' && 'on'" @click="kp.type = 'individu'; loadKpi()">KPI Individu (Karu)</button>
        </div>
    </div>

    <div class="grid grid-cols-2 items-end gap-3 mt-3 sm:flex sm:flex-wrap">
        <div class="min-w-0">
            <label class="label" for="kpi-month">Periode (bulan)</label>
            <input id="kpi-month" type="month" class="input w-full sm:w-[160px]" x-model="kp.month" @change="loadKpi()">
        </div>
        <div class="min-w-0">
            <label class="label" for="kpi-area">Area</label>
            <select id="kpi-area" class="input w-full sm:w-[140px]" x-model="kp.area_id" @change="loadKpi()">
                <option value="">Semua area</option>
                <template x-for="a in cfg.areas" :key="a.id"><option :value="a.id" x-text="a.name"></option></template>
            </select>
        </div>
        <div class="col-span-2 min-w-0 relative" x-show="kp.type === 'individu'" x-data="{ open: false, q: '', before: '' }"
             @click.outside="if (open) { open = false; if (before !== JSON.stringify(kp.user_ids)) loadKpi() }">
            <label class="label" for="kpi-karu">Nama karu <span class="font-normal" style="color:var(--muted)">· centang beberapa untuk dibandingkan</span></label>
            <button id="kpi-karu" type="button" class="input w-full sm:w-[260px] flex items-center justify-between gap-2 text-left"
                    @click="open = !open; if (open) { before = JSON.stringify(kp.user_ids); $nextTick(() => $refs.kq.focus()) } else if (before !== JSON.stringify(kp.user_ids)) loadKpi()" :aria-expanded="open">
                <span class="truncate" :style="!kp.user_ids.length && 'color:var(--muted)'" x-text="kp.user_ids.length ? kpiKaruLabel() : 'Pilih karu…'"></span>
                <x-icon name="chevron-down" :size="16" class="shrink-0" style="color:var(--muted)" />
            </button>
            <div x-show="open" x-cloak class="combo-pop w-[min(300px,calc(100vw-32px))] !right-auto p-2 space-y-2">
                <input x-ref="kq" type="search" x-model="q" class="input w-full !h-9" placeholder="Cari nama karu…" aria-label="Cari nama karu">
                <div class="max-h-[260px] overflow-auto">
                    <template x-for="k in kpiKarus().filter(k => !q || k.name.toLowerCase().includes(q.toLowerCase()))" :key="k.id">
                        <label class="flex items-center gap-2 px-2 py-1.5 rounded-md text-[13.5px] cursor-pointer hover:bg-[var(--hover)]"
                               :class="!kp.user_ids.includes(String(k.id)) && kp.user_ids.length >= {{ \App\Services\KpiReproService::MAX_KARUS }} && 'opacity-50 pointer-events-none'">
                            <input type="checkbox" class="w-4 h-4" style="accent-color:var(--brand)" :value="String(k.id)" x-model="kp.user_ids">
                            <span x-text="k.name"></span>
                        </label>
                    </template>
                </div>
                <div class="flex items-center justify-between gap-2 pt-1 border-t" style="border-color:var(--border)">
                    <span class="text-[12px]" style="color:var(--muted)" x-text="kp.user_ids.length + ' dipilih · maks {{ \App\Services\KpiReproService::MAX_KARUS }}'"></span>
                    <span class="flex gap-1.5">
                        <button type="button" class="btn !h-8" x-show="kp.user_ids.length" @click="kp.user_ids = []">Kosongkan</button>
                        <button type="button" class="btn btn-primary !h-8" @click="open = false; if (before !== JSON.stringify(kp.user_ids)) loadKpi()">Terapkan</button>
                    </span>
                </div>
            </div>
        </div>
    </div>

    <div class="mt-4 text-[13px]" style="color:var(--muted)" x-show="kp.type === 'individu' && !kp.user_ids.length">Pilih nama karu untuk melihat KPI individunya. Centang beberapa karu untuk membandingkan.</div>
    <div class="mt-4 text-[13px]" style="color:var(--muted)" x-show="kp.loading">Memuat KPI…</div>
    <div class="mt-4 field-err" x-show="kp.error" x-text="kp.error"></div>

    <div x-show="kp.data && !kp.loading">
        {{-- beberapa karu dicentang: tabel perbandingan, terbaik per KPI ditandai --}}
        <div class="mt-4 overflow-x-auto rounded-xl border" style="border-color:var(--border)" x-show="kpiCompare()">
            <table class="tbl">
                <thead><tr>
                    <th>Karu</th>
                    <template x-for="m in kpiMetrics()" :key="m.key"><th class="num"><span x-text="m.label"></span><span class="block text-[11px] font-normal" style="color:var(--muted)" x-text="m.unit + ' · makin ' + (m.better === 'naik' ? 'tinggi' : 'kecil') + ' makin baik'"></span></th></template>
                    <th class="num">Form</th>
                </tr></thead>
                <tbody>
                    <template x-for="r in kpiCompareRows()" :key="r.id">
                        <tr>
                            <td class="font-medium" x-text="r.name"></td>
                            <template x-for="c in r.cells" :key="c.key">
                                <td class="num">
                                    <span class="font-semibold tabular-nums" x-text="c.text"></span>
                                    <span class="chip chip-ok !text-[11px] ml-1" x-show="c.best">terbaik</span>
                                    <span class="block text-[11.5px]" :class="c.good ? 'delta-up' : 'delta-down'" x-show="c.delta" x-text="c.delta + ' vs bulan lalu'"></span>
                                </td>
                            </template>
                            <td class="num" x-text="r.rows"></td>
                        </tr>
                    </template>
                </tbody>
            </table>
        </div>

        <div class="grid grid-cols-1 sm:grid-cols-3 gap-3 mt-4" x-show="!kpiCompare()">
            <template x-for="c in kpiCards()" :key="c.key">
                <div class="rounded-xl px-4 py-3" style="background:var(--surface-2)">
                    <div class="flex items-center justify-between gap-2">
                        <span class="text-[12.5px] font-medium" style="color:var(--ink-2)" x-text="c.label"></span>
                        <span class="text-[11px]" style="color:var(--muted)" x-text="c.unit"></span>
                    </div>
                    <div class="kpi-value mt-1" x-text="c.value"></div>
                    <div class="mt-1 text-[12px] flex items-center gap-1" x-show="c.delta !== null">
                        <span :class="c.good ? 'delta-up' : 'delta-down'" x-text="c.deltaText"></span>
                        <span style="color:var(--muted)">vs bulan lalu</span>
                    </div>
                    <div class="mt-1.5 text-[12px]" style="color:var(--muted)" x-text="c.formula"></div>
                    <div class="text-[12px] tabular-nums" style="color:var(--ink-2)" x-text="c.detail"></div>
                </div>
            </template>
        </div>
        <div class="mt-2 text-[12px]" style="color:var(--muted)"
             x-text="kp.data && (kp.type === 'individu' ? kp.data.current.rows + ' form rekapan' : num(kp.data.current.rows) + ' laporan produksi') + ' pada bulan ini' + (kp.data && !kp.data.current.rows ? ' (belum ada data)' : '')"></div>

        {{-- grafik perbandingan per bulan --}}
        <div class="mt-5 pt-4 border-t" style="border-color:var(--border)">
            <div class="flex flex-wrap items-start justify-between gap-3">
                <div class="min-w-0">
                    <div class="text-[14px] font-semibold flex items-center gap-1">Perbandingan KPI per bulan
                        <x-info-tip>
                            <ul>
                                <li><b>Batang</b> = nilai KPI tiap bulan sampai bulan yang dipilih di Periode; batang merah = bulan terpilih</li>
                                <li><b>Garis putus-putus</b> = rata-rata bulan yang punya data dalam rentang</li>
                                <li>Rentang <b>1 bln</b> = bulan terpilih dibanding bulan sebelumnya</li>
                            </ul>
                            <div class="info-src">Sumber sama dengan kartu KPI di atas (KPI Dept / KPI Individu), mengikuti area &amp; karu yang dipilih.</div>
                        </x-info-tip>
                    </div>
                    <div class="card-sub" x-text="kpiMetric().label + ' (' + kpiMetric().unit + ') · makin ' + (kpiMetric().better === 'naik' ? 'tinggi' : 'kecil') + ' makin baik' + (kpiAvgText() ? ' · ' + kpiAvgText() : '')"></div>
                </div>
                <div class="flex flex-wrap gap-2">
                    <div class="seg" role="group" aria-label="Pilih KPI">
                        <template x-for="m in kpiMetrics()" :key="m.key">
                            <button type="button" :class="kp.metric === m.key && 'on'" @click="kp.metric = m.key; renderKpiTrend()" x-text="m.label"></button>
                        </template>
                    </div>
                    <div class="seg" role="group" aria-label="Rentang bulan">
                        <template x-for="r in kpiRanges" :key="r">
                            <button type="button" :class="kp.range === r && 'on'" @click="kp.range = r; loadKpi()" x-text="r + ' bln'"></button>
                        </template>
                    </div>
                </div>
            </div>
            <div id="ch-kpi-trend" class="mt-2 min-h-[280px]"></div>
        </div>
    </div>
</div>
