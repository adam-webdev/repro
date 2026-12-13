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
        <div class="col-span-2 min-w-0" x-show="kp.type === 'individu'">
            <label class="label" for="kpi-karu">Nama karu</label>
            <select id="kpi-karu" class="input w-full sm:w-[220px]" x-model="kp.user_id" @change="loadKpi()">
                <option value="">Pilih karu…</option>
                <template x-for="k in kpiKarus()" :key="k.id"><option :value="k.id" x-text="k.name"></option></template>
            </select>
        </div>
    </div>

    <div class="mt-4 text-[13px]" style="color:var(--muted)" x-show="kp.type === 'individu' && !kp.user_id">Pilih nama karu untuk melihat KPI individunya.</div>
    <div class="mt-4 text-[13px]" style="color:var(--muted)" x-show="kp.loading">Memuat KPI…</div>
    <div class="mt-4 field-err" x-show="kp.error" x-text="kp.error"></div>

    <div x-show="kp.data && !kp.loading">
        <div class="grid grid-cols-1 sm:grid-cols-3 gap-3 mt-4">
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
    </div>
</div>
