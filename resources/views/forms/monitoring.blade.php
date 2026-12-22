<x-layouts.app title="Monitoring Karu">
{{-- Monitoring Daily: dari Form Rekapan karu (termasuk planning) + planning jadwal PPIC yang belum diisi karu — App\Services\MonitoringDailyService. --}}
<div x-data="monitoringDaily(@js([
        'filters' => $filters,
        'endpoint' => route('forms.monitoring.data'),
        'today' => now()->toDateString(),
        'followUpMinutes' => \App\Services\KaruFormService::followUpMinutes(),
    ]))" x-init="init()" class="space-y-3">

    {{-- ===================== FILTER ===================== --}}
    <div class="card card-pad !py-3 flex flex-wrap items-end gap-x-3 gap-y-2">
        {{-- Grup mesin: bisa pilih lebih dari satu --}}
        <div class="relative min-w-0" x-data="{ open: false, before: '' }"
             @click.outside="if (open) { open = false; if (before !== JSON.stringify(f.groups)) load() }">
            <span class="label">Grup mesin</span>
            <button type="button" class="input w-[170px] flex items-center gap-2 text-left" :aria-expanded="open"
                    @click="open = !open; if (open) { before = JSON.stringify(f.groups) } else if (before !== JSON.stringify(f.groups)) load()">
                <span class="flex-1 min-w-0 truncate" x-text="f.groups.length ? f.groups.join(', ') : 'Semua mesin'"></span>
                <x-icon name="chevron-down" :size="15" style="color:var(--muted)" />
            </button>
            <div x-show="open" x-cloak class="combo-pop w-[min(220px,calc(100vw-32px))] !right-auto max-sm:fixed max-sm:!left-4 max-sm:!right-4 max-sm:!top-auto max-sm:bottom-4 max-sm:!w-auto">
                <div class="flex items-center justify-between px-3 pt-2 text-[12px]">
                    <span style="color:var(--muted)" x-text="f.groups.length ? f.groups.length + ' grup dipilih' : 'Semua mesin'"></span>
                    <button type="button" class="font-medium underline underline-offset-2" x-show="f.groups.length" @click="f.groups = []">Kosongkan</button>
                </div>
                <div class="combo-list">
                    @foreach ($groups as $g)
                        <label class="tick !mx-0 !px-2">
                            <input type="checkbox" :checked="f.groups.includes(@js($g))" @change="toggleGroup(@js($g))">
                            <span class="flex-1">{{ $g }}</span>
                            <span class="text-[11.5px]" style="color:var(--muted)">{{ \App\Services\MonitoringDailyService::groupLabel([$g]) !== $g ? \App\Services\MonitoringDailyService::groupLabel([$g]) : '' }}</span>
                        </label>
                    @endforeach
                </div>
                <div class="p-2 border-t" style="border-color:var(--border)">
                    <button type="button" class="btn btn-primary w-full" @click="open = false; if (before !== JSON.stringify(f.groups)) load()">Terapkan</button>
                </div>
            </div>
        </div>
        <div>
            <label class="label">Area</label>
            <select class="input w-[140px]" x-model="f.area_id" @change="load()">
                <option value="">Semua area</option>
                @foreach ($areas as $a)<option value="{{ $a->id }}">{{ $a->name }}</option>@endforeach
            </select>
        </div>
        <div>
            <label class="label">Tanggal</label>
            <input type="date" class="input w-[150px]" x-model="f.date" @change="load()">
        </div>
        <div>
            <label class="label">Shift</label>
            <select class="input w-[110px]" x-model="f.shift" @change="load()">
                <option value="">Semua</option>
                @foreach (config('production.karu_shifts') as $s => $label)<option value="{{ $s }}">{{ $label }}</option>@endforeach
            </select>
        </div>
        <button class="btn" @click="reset()" x-show="isFiltered()" x-cloak>Reset</button>
        <div class="ml-auto text-[12px]" style="color:var(--muted)">
            <span x-show="loading">Memuat…</span>
            <span x-show="!loading">Sumber: Form Rekapan karu &amp; jadwal PPIC</span>
        </div>
    </div>

    <div class="md-board space-y-3">
        <div class="md-full-backdrop" x-show="full" x-cloak @click="toggleFull(full)"></div>
        {{-- ===================== BARIS 1: KPI & produksi 1 bulan ===================== --}}
        <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
            <div class="md-tile">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <span class="md-pill gold" x-text="d ? d.group_label.toUpperCase() : '—'"></span>
                    <span class="md-pill date"><x-icon name="calendar-days" :size="15" /><span x-text="shortDate(f.date)"></span></span>
                </div>
                <div class="grid grid-cols-3 gap-2 mt-3">
                    <template x-for="k in kpis()" :key="k.key">
                        <div>
                            <div class="md-kpi"><div class="md-kpi-val" x-text="d ? k.value : '—'"></div></div>
                            <div class="flex items-center justify-between gap-1 mt-1 px-0.5">
                                <span class="flex items-center gap-0.5 min-w-0">
                                    <span class="md-kpi-label" x-text="k.label"></span>
                                    <x-info-tip :title="'Rumus'"><div x-html="k.info"></div><div class="info-src">Sumber: Form Rekapan karu pada tanggal &amp; shift yang sedang difilter (grup mesin bila dipilih). ▲▼ = perubahan dibanding hari sebelumnya.</div></x-info-tip>
                                </span>
                                <span class="text-[11px] font-bold text-right leading-tight" x-show="d">
                                    <template x-if="k.change !== null">
                                        <span :class="k.change >= 0 ? 'md-up' : 'md-down'" x-text="(k.change >= 0 ? '▲' : '▼') + num(Math.abs(k.change), 1) + '%'"></span>
                                    </template>
                                    <span class="block text-[9.5px] font-semibold" style="color:var(--md-muted)" x-text="k.sub"></span>
                                </span>
                            </div>
                        </div>
                    </template>
                </div>
            </div>

            <div class="md-tile" :class="full === 'ch-md-actstd' && 'md-full'">
                <span class="flex items-center gap-1 min-w-0">
                    <span class="md-pill" x-text="'Actual / standart ' + groupShort()"></span>
                    <x-info-tip>
                        <ul>
                            <li><b>Actual / Standart %</b> = Act output ÷ Std output × 100, per mesin</li>
                            <li><b>Act output</b> &amp; <b>Std output</b> = pcs/jam isian karu, dirata-rata tertimbang waktu kerja (hanya PRO yang punya keduanya)</li>
                            <li>Hijau ≥ 100%, kuning 90–99%, merah &lt; 90%</li>
                            <li><b>Klik batang</b> untuk membuka rincian mesin itu di bawah</li>
                        </ul>
                        <div class="info-src">Sumber: Form Rekapan karu pada tanggal &amp; shift yang sedang difilter (grup mesin &amp; area bila dipilih) — isian Act output, Std output &amp; Waktu kerja.</div>
                    </x-info-tip>
                        <button type="button" class="md-full-btn" @click="toggleFull('ch-md-actstd')" :title="full === 'ch-md-actstd' ? 'Kecilkan (Esc)' : 'Perbesar grafik'" :aria-label="full === 'ch-md-actstd' ? 'Kecilkan grafik' : 'Perbesar grafik ke layar penuh'">
                            <x-icon name="maximize-2" :size="16" x-show="full !== 'ch-md-actstd'" /><x-icon name="minimize-2" :size="16" x-show="full === 'ch-md-actstd'" x-cloak />
                        </button>
                </span>
                <div id="ch-md-actstd" class="mt-1 min-h-[200px] cursor-pointer"></div>
                <div class="text-[11.5px] text-center" style="color:var(--md-muted)" x-show="d?.machines.length">Klik batang mesin untuk melihat rinciannya</div>
            </div>
        </div>

        {{-- ===================== BARIS 2: produksi, actual / planning, NG per mesin ===================== --}}
        <div class="grid grid-cols-1 xl:grid-cols-12 gap-3">
            <div class="md-tile xl:col-span-5" :class="full === 'ch-md-production' && 'md-full'">
                <div class="flex items-start justify-between gap-2">
                    <span class="flex items-center gap-1 min-w-0">
                        <span class="md-pill" x-text="'Performance mesin ' + groupShort()"></span>
                        <x-info-tip>
                            <ul>
                                <li><b>Batang · Total pcs</b> = Hasil OK + Reject + Hasil NC per mesin</li>
                                <li><b>Cutting time</b> = Jam kerja − (Downtime + Set Up + Bongkar) (menit)</li>
                                <li><b>Cutting time %</b> = Cutting time ÷ Jam kerja × 100</li>
                                <li><b>DT &amp; SU rate %</b> = (Downtime + Set Up + Bongkar) ÷ Jam kerja × 100. DT = downtime, SU = set up; makin kecil makin bagus.</li>
                                <li><b>Angka besar</b> = total pcs semua mesin</li>
                                <li><b>Klik batang</b> untuk membuka rincian mesin itu di bawah</li>
                            </ul>
                            <div class="info-src">Sumber: Form Rekapan karu pada tanggal &amp; shift yang sedang difilter (grup mesin bila dipilih) — isian Hasil OK / Reject / NC, Waktu kerja, menit Downtime, Set Up &amp; Bongkar.</div>
                        </x-info-tip>
                        <button type="button" class="md-full-btn" @click="toggleFull('ch-md-production')" :title="full === 'ch-md-production' ? 'Kecilkan (Esc)' : 'Perbesar grafik'" :aria-label="full === 'ch-md-production' ? 'Kecilkan grafik' : 'Perbesar grafik ke layar penuh'">
                            <x-icon name="maximize-2" :size="16" x-show="full !== 'ch-md-production'" /><x-icon name="minimize-2" :size="16" x-show="full === 'ch-md-production'" x-cloak />
                        </button>
                    </span>
                    <div class="md-big" style="color:var(--md-teal)" x-text="d ? num(d.kpi.total_pc) : '—'"></div>
                </div>
                <div id="ch-md-production" class="mt-1 min-h-[300px] cursor-pointer"></div>
                <div class="text-[11.5px] text-center" style="color:var(--md-muted)" x-show="d?.machines.length">Klik batang mesin untuk melihat rinciannya</div>
            </div>
            <div class="md-tile xl:col-span-4" :class="full === 'ch-md-eff' && 'md-full'">
                <span class="flex items-center gap-1 min-w-0">
                    <span class="md-pill">Presentase actual / planning</span>
                    <x-info-tip>
                        <ul>
                            <li><b>Actual</b> (batang) = Hasil OK + Reject + Hasil NC (pcs)</li>
                            <li><b>Planning</b> (batang) = jumlah Qty planning semua PRO di mesin itu (pcs)</li>
                            <li><b>Actual / Planning %</b> (garis) = Actual ÷ Planning × 100. Titik hijau ≥ 100%, kuning 90–99%, merah &lt; 90%.</li>
                        </ul>
                        <div class="info-src">Sumber: Form Rekapan karu pada tanggal &amp; shift yang sedang difilter (grup mesin bila dipilih) — isian Qty planning dan Hasil OK / Reject / NC. PRO di jadwal PPIC yang belum diisi karu tetap tampil dengan qty planning hari dari jadwal (actual 0 sampai karu input); khusus tampilan semua shift, karena jadwal tidak dibagi per shift.</div>
                    </x-info-tip>
                        <button type="button" class="md-full-btn" @click="toggleFull('ch-md-eff')" :title="full === 'ch-md-eff' ? 'Kecilkan (Esc)' : 'Perbesar grafik'" :aria-label="full === 'ch-md-eff' ? 'Kecilkan grafik' : 'Perbesar grafik ke layar penuh'">
                            <x-icon name="maximize-2" :size="16" x-show="full !== 'ch-md-eff'" /><x-icon name="minimize-2" :size="16" x-show="full === 'ch-md-eff'" x-cloak />
                        </button>
                </span>
                <div id="ch-md-eff" class="mt-1 min-h-[300px]"></div>
            </div>
            <div class="md-tile xl:col-span-3" :class="full === 'ch-md-ng' && 'md-full'">
                <span class="flex items-center gap-1 min-w-0">
                    <span class="md-pill">NG tertinggi</span>
                    <x-info-tip>
                        <ul>
                            <li><b>NG rate %</b> = Hasil NG (Reject) ÷ Total pcs (OK + Reject + NC) × 100, per mesin</li>
                            <li>Diurutkan dari NG rate terbesar, maksimal 8 mesin; mesin tanpa NG tidak ditampilkan</li>
                            <li><b>Klik batang</b> untuk melihat PRO mana saja yang NG dan keterangan NG-nya</li>
                        </ul>
                        <div class="info-src">Sumber: isian <b>Reject</b> (hasil NG) di Form Rekapan karu pada tanggal &amp; shift yang sedang difilter (grup mesin bila dipilih).</div>
                    </x-info-tip>
                        <button type="button" class="md-full-btn" @click="toggleFull('ch-md-ng')" :title="full === 'ch-md-ng' ? 'Kecilkan (Esc)' : 'Perbesar grafik'" :aria-label="full === 'ch-md-ng' ? 'Kecilkan grafik' : 'Perbesar grafik ke layar penuh'">
                            <x-icon name="maximize-2" :size="16" x-show="full !== 'ch-md-ng'" /><x-icon name="minimize-2" :size="16" x-show="full === 'ch-md-ng'" x-cloak />
                        </button>
                </span>
                <div id="ch-md-ng" class="mt-1 min-h-[300px] cursor-pointer"></div>
            </div>
        </div>

        {{-- ===================== RINCIAN NG: muncul saat batang NG tertinggi diklik ===================== --}}
        <div class="md-tile" id="md-ng-detail" x-show="ng" x-cloak>
            <div class="flex flex-wrap items-center justify-between gap-2">
                <span class="md-pill" x-text="ng ? 'NG ' + ng.code + ' · ' + num(ng.ng) + ' dari ' + num(ng.pcs) + ' pcs (' + num(ng.rate, 2) + '%)' : ''"></span>
                <button type="button" class="md-full-btn" @click="ng = null" title="Tutup rincian NG" aria-label="Tutup rincian NG"><x-icon name="x" :size="18" /></button>
            </div>
            <div class="overflow-x-auto mt-2">
                <table class="tbl text-[12.5px]">
                    <thead><tr>
                        <th>No. PRO</th><th>Customer</th><th x-text="ng?.pros.some(r => r.karus) ? 'Shift · Karu' : 'Shift'"></th>
                        <th class="num">NG (pcs)</th><th class="num">Total (pcs)</th><th class="num">NG rate</th><th>Keterangan NG</th>
                    </tr></thead>
                    <tbody>
                        <template x-for="r in (ng?.pros || [])" :key="r.order_no || '-'">
                            <tr>
                                <td class="font-medium tabular-nums"><span x-text="r.order_no || '(tanpa PRO)'"></span><span x-show="r.pro_manual" class="chip chip-warn !text-[10.5px] ml-1" title="PRO diketik manual oleh karu, tidak ada di Jadwal Produksi saat disimpan">Manual</span></td>
                                <td class="!whitespace-normal min-w-[140px]"><span x-text="r.customer || '–'"></span><span class="block text-[11px]" style="color:var(--md-muted)" x-show="r.dimension" x-text="r.dimension"></span></td>
                                <td class="!whitespace-normal min-w-[150px]">
                                    <template x-if="r.karus"><div>
                                        <template x-for="k in r.karus" :key="k.shift + k.name">
                                            <div class="leading-snug"><span class="font-semibold tabular-nums" x-text="'S' + k.shift"></span> · <span x-text="k.name"></span></div>
                                        </template>
                                    </div></template>
                                    <span x-show="!r.karus" x-text="r.shifts.join(', ')"></span>
                                </td>
                                <td class="num font-semibold" x-text="num(r.ng)"></td>
                                <td class="num" x-text="num(r.pcs)"></td>
                                <td class="num" x-text="num(r.rate, 2) + '%'"></td>
                                <td class="!whitespace-normal min-w-[200px]" x-text="r.reasons.length ? r.reasons.join(' · ') : '–'"></td>
                            </tr>
                        </template>
                    </tbody>
                </table>
            </div>
        </div>

        {{-- ===================== BARIS 3: set up & downtime per tanggal ===================== --}}
        <div class="md-tile" :class="full === 'ch-md-loss' && 'md-full'">
            <span class="flex items-center gap-1 min-w-0 w-full">
                <span class="md-pill" x-text="'Set up & downtime ' + groupShort() + ' ' + (d?.month.label || '')"></span>
                <x-info-tip>
                    <ul>
                        <li><b>Batang kuning</b> = jumlah menit Set Up + Bongkar per tanggal</li>
                        <li><b>Batang merah</b> = jumlah menit Downtime per tanggal</li>
                    </ul>
                    <div class="info-src">Sumber: menit Set Up, Bongkar &amp; Downtime yang diisi karu di Form Rekapan, satu bulan penuh dari tanggal yang difilter.</div>
                </x-info-tip>
                        <button type="button" class="md-full-btn" x-show="showLoss" x-cloak @click="toggleFull('ch-md-loss')" :title="full === 'ch-md-loss' ? 'Kecilkan (Esc)' : 'Perbesar grafik'" :aria-label="full === 'ch-md-loss' ? 'Kecilkan grafik' : 'Perbesar grafik ke layar penuh'">
                            <x-icon name="maximize-2" :size="16" x-show="full !== 'ch-md-loss'" /><x-icon name="minimize-2" :size="16" x-show="full === 'ch-md-loss'" x-cloak />
                        </button>
                <button type="button" class="md-toggle ml-auto" @click="toggleLoss()" :aria-expanded="showLoss">
                    <span x-text="showLoss ? 'Sembunyikan grafik' : 'Tampilkan grafik'"></span>
                    <x-icon name="chevron-down" :size="15" class="transition-transform" ::class="showLoss && 'rotate-180'" />
                </button>
            </span>
            <div id="ch-md-loss" class="mt-1 min-h-[200px]" x-show="showLoss" x-cloak></div>
        </div>

        {{-- ===================== BARIS 4: kartu per mesin ===================== --}}
        {{-- tersembunyi sampai batang grafik Performance mesin diklik --}}
        <div class="flex flex-wrap items-center gap-1 scroll-mt-4" id="md-machines" x-show="d?.machines.length && mFocus" x-cloak>
            <span class="md-pill" x-text="mFocus && mFocus !== 'all' ? 'Rincian mesin ' + (d?.machines.find(m => m.machine_id === mFocus)?.code || '') : 'Rincian per mesin'"></span>
            <x-info-tip>
                <ul>
                    <li><b>Cutting time</b> = Jam kerja − (Downtime + Set Up + Bongkar); % = Cutting time ÷ Jam kerja. Hijau = mencapai target mesin, merah = di bawah.</li>
                    <li><b>Actual / Plan</b> = Total pcs aktual ÷ Qty planning × 100</li>
                    <li><b>Baris downtime / set up</b>: MNT = jumlah menit, FREQ = berapa kali diisi, % = menit ÷ jam kerja. Bongkar masuk kelompok Set Up.</li>
                    <li><b>Total downtime</b> = menit Downtime + Set Up + Bongkar dan % terhadap jam kerja</li>
                    <li><b>Downtime {{ \App\Services\KaruFormService::followUpMinutes() }} mnt ke atas</b> (kotak kuning): root cause, tindakan perbaikan, status OPEN / CLOSE, PIC &amp; foto yang diisi karu.</li>
                    <li><b>Lihat rincian PRO</b> (tombol hijau di bawah kartu): grafik &amp; tabel PRO mana saja yang menyumbang Set Up dan Downtime di mesin itu.</li>
                </ul>
                <div class="info-src">Sumber: Form Rekapan karu pada tanggal &amp; shift yang sedang difilter (grup mesin bila dipilih), per mesin (semua PRO digabung).</div>
            </x-info-tip>
            <span class="ml-auto flex flex-wrap gap-1.5">
                <button type="button" class="md-toggle" x-show="mFocus !== 'all'" @click="mFocus = 'all'">Tampilkan semua mesin</button>
                <button type="button" class="md-toggle" @click="mFocus = null"><x-icon name="x" :size="14" />Tutup</button>
            </span>
        </div>
        <div class="flex flex-wrap gap-3 items-start" x-show="mFocus" x-cloak>
            <template x-for="m in (d?.machines || []).filter(m => mFocus === 'all' || m.machine_id === mFocus)" :key="m.machine_id">
                <div class="md-card">
                    <table>
                        <thead>
                            <tr><th x-text="m.code"></th><th>MNT</th><th>FREQ</th><th>%</th></tr>
                        </thead>
                        <tbody>
                            <tr>
                                <td colspan="4" class="md-boxes">
                                    <div class="md-box-row">
                                        <div class="md-box">
                                            <div class="md-box-label">Cutting time</div>
                                            <div class="md-box-val" :class="!m.working_minutes ? '' : (m.cutting_pct >= m.target_efficiency ? 'good' : 'bad')"
                                                 x-text="!m.working_minutes ? '-' : num(m.cutting_pct, 0) + '%'"></div>
                                            <div class="md-box-sub" x-text="!m.working_minutes ? 'jam kerja kosong' : 'target ' + num(m.target_efficiency, 0) + '%'"></div>
                                        </div>
                                        <div class="md-box">
                                            <div class="md-box-label">Actual / Plan</div>
                                            <div class="md-box-val" x-text="m.productivity === null ? '-' : num(m.productivity, 0) + '%'"></div>
                                            <div class="md-box-sub" x-text="m.planned_qty ? num(m.pcs) + ' / ' + num(m.planned_qty) + ' pcs' : 'belum ada planning'"></div>
                                        </div>
                                    </div>
                                </td>
                            </tr>
                            <tr x-show="m.planned_qty || m.planned_start">
                                <td colspan="4" class="md-plan !text-left !normal-case"
                                    x-text="'Planning: ' + (m.planned_start ? 'start ' + m.planned_start : '') + (m.planned_qty ? ' · ' + num(m.planned_qty) + ' pcs' : '') + ' · aktual ' + num(m.pcs) + ' pcs'"></td>
                            </tr>
                            <tr class="md-cut">
                                <td>Cutting time</td><td x-text="num(m.table.cutting.minutes)"></td><td></td><td x-text="m.table.cutting.pct + '%'"></td>
                            </tr>
                            <template x-for="r in m.table.downtime" :key="'dt' + r.name">
                                <tr><td x-text="r.name"></td><td x-text="num(r.minutes)"></td><td x-text="num(r.freq)"></td><td x-text="r.pct + '%'"></td></tr>
                            </template>
                            <tr class="md-sub"><td colspan="4" class="!text-center">SET UP</td></tr>
                            <template x-for="r in m.table.setup" :key="'su' + r.name">
                                <tr><td x-text="r.name"></td><td x-text="num(r.minutes)"></td><td x-text="num(r.freq)"></td><td x-text="r.pct + '%'"></td></tr>
                            </template>
                            <tr class="md-total">
                                <td class="!text-right">Total downtime</td><td x-text="num(m.table.total.minutes)"></td><td></td><td x-text="m.table.total.pct + '%'"></td>
                            </tr>
                        </tbody>
                    </table>
                    {{-- downtime panjang (>= 30 mnt) dari Form Rekapan: root cause, tindakan perbaikan, status, PIC & foto --}}
                    <div class="md-fu" x-show="m.follow_ups?.length">
                        <div class="md-fu-head" x-text="'Downtime ' + followUpMinutes + ' mnt ke atas · ' + m.follow_ups.length"></div>
                        <template x-for="(u, ui) in m.follow_ups" :key="ui">
                            <div class="md-fu-item">
                                <div class="flex items-start gap-2">
                                    <div class="min-w-0 flex-1">
                                        <div class="md-fu-name" x-text="u.name"></div>
                                        <div class="md-fu-meta" x-text="[num(u.minutes) + ' mnt', u.dt_type === 'planned' ? 'Planned DT' : (u.dt_type === 'unplanned' ? 'Unplanned DT' : ''), 'Shift ' + u.shift, u.order_no ? 'PRO ' + u.order_no : ''].filter(Boolean).join(' · ')"></div>
                                    </div>
                                    <span class="md-fu-status" :class="u.status === 'close' ? 'is-close' : 'is-open'" x-text="u.status === 'close' ? 'CLOSE' : 'OPEN'"></span>
                                </div>
                                <dl class="md-fu-grid">
                                    <dt>Root cause</dt><dd x-text="u.root_cause"></dd>
                                    <dt>Tindakan perbaikan</dt><dd x-text="u.corrective_action"></dd>
                                    <dt>PIC</dt><dd x-text="u.pic"></dd>
                                    <dt>Foto</dt>
                                    <dd>
                                        <span x-show="!u.photos.length" style="color:#6b7280">–</span>
                                        <span class="flex flex-wrap gap-1" x-show="u.photos.length">
                                            <template x-for="(src, si) in u.photos" :key="si">
                                                <a :href="src" target="_blank" rel="noopener" class="md-fu-photo" :aria-label="'Buka foto ' + (si + 1)"><img :src="src" alt="Foto downtime" loading="lazy"></a>
                                            </template>
                                        </span>
                                    </dd>
                                </dl>
                            </div>
                        </template>
                    </div>
                    {{-- rincian per PRO: PRO mana yang menyumbang Set Up & Downtime --}}
                    <button type="button" class="md-pro-btn" x-show="m.pros?.length" @click="openPros(m)" :aria-label="'Rincian PRO mesin ' + m.code"
                            title="Klik untuk melihat grafik & tabel PRO yang menyumbang Set Up / Downtime">
                        <span class="md-pro-ico"><x-icon name="activity" :size="15" /></span>
                        <span class="min-w-0 flex-1">
                            <span class="block md-pro-title">Lihat rincian PRO</span>
                            <span class="block md-pro-sub" x-text="m.pros.length + ' PRO · ' + proSummaryShort(m)"></span>
                        </span>
                        <span class="md-pro-go">Buka<x-icon name="chevron-right" :size="15" /></span>
                    </button>
                </div>
            </template>
            <div class="md-tile w-full text-center text-[13px]" style="color:var(--md-muted)" x-show="d && !d.machines.length">
                Belum ada Form Rekapan karu atau jadwal PPIC untuk tanggal & grup ini.
            </div>
        </div>

        {{-- ===================== POPUP: rincian PRO satu mesin ===================== --}}
        <template x-if="pro">
            <div>
                <div class="md-full-backdrop" @click="closePros()"></div>
                <div class="md-tile md-full space-y-3" role="dialog" aria-modal="true" :aria-label="'Rincian PRO ' + pro.code" @keydown.escape.window="closePros()">
                    <div class="flex flex-wrap items-start gap-2">
                        <div class="min-w-0 flex-1">
                            <div class="flex items-center gap-1">
                                <span class="md-pill" x-text="pro.code + ' · Rincian per PRO'"></span>
                                <x-info-tip>
                                    <ul>
                                        <li>Satu batang = satu No. PRO di mesin ini; PRO yang sama di beberapa shift digabung.</li>
                                        <li><b>Set Up</b> = menit Set Up + Bongkar, <b>Downtime</b> = menit Downtime yang diisi karu di baris PRO tersebut.</li>
                                        <li><b>% jam kerja</b> = (Set Up + Downtime) ÷ waktu kerja PRO × 100. Urutan dari penyumbang menit terbesar.</li>
                                    </ul>
                                    <div class="info-src">Sumber: Form Rekapan karu pada tanggal &amp; shift yang sedang difilter. Customer dari schedule produksi (No. PRO). Karu = yang menginput Form Rekapan PRO itu per shift (S1–S3).</div>
                                </x-info-tip>
                            </div>
                            <div class="text-[12.5px] mt-1" style="color:var(--md-muted)" x-text="shortDate(d.filters.date) + (d.filters.shift ? ' · Shift ' + d.filters.shift : ' · semua shift')"></div>
                        </div>
                        <button type="button" class="md-full-btn" @click="closePros()" title="Tutup (Esc)" aria-label="Tutup rincian PRO"><x-icon name="x" :size="18" /></button>
                    </div>
                    <div class="grid grid-cols-2 sm:grid-cols-4 gap-2">
                        <template x-for="k in proKpis()" :key="k.label">
                            <div class="md-tile !p-2.5">
                                <div class="md-kpi-label" x-text="k.label"></div>
                                <div class="text-[20px] font-bold tabular-nums" :style="k.color ? 'color:' + k.color : ''" x-text="k.value"></div>
                                <div class="text-[11.5px]" style="color:var(--md-muted)" x-text="k.sub"></div>
                            </div>
                        </template>
                    </div>
                    <div id="ch-md-pros"></div>
                    <div class="overflow-x-auto">
                        <table class="tbl text-[12.5px]">
                            <thead><tr><th class="num">#</th><th>No. PRO</th><th>Customer</th><th x-text="proHasKaru() ? 'Shift · Karu' : 'Shift'"></th><th class="num">Total pcs</th><th class="num">Set Up</th><th class="num">Downtime</th><th class="num">% jam kerja</th><th>Penyebab</th></tr></thead>
                            <tbody>
                                <template x-for="(r, i) in pro.pros" :key="i">
                                    <tr>
                                        <td class="num" x-text="i + 1"></td>
                                        <td class="font-medium tabular-nums"><span x-text="r.order_no || '(tanpa PRO)'"></span><span x-show="r.pro_manual" class="chip chip-warn !text-[10.5px] ml-1" title="PRO diketik manual oleh karu, tidak ada di Jadwal Produksi saat disimpan">Manual</span></td>
                                        <td class="!whitespace-normal min-w-[140px]"><span x-text="r.customer || '–'"></span><span class="block text-[11px]" style="color:var(--md-muted)" x-show="r.dimension" x-text="r.dimension"></span></td>
                                        <td class="!whitespace-normal min-w-[150px]">
                                            <template x-if="r.karus"><div>
                                                <template x-for="k in r.karus" :key="k.shift + k.name">
                                                    <div class="leading-snug"><span class="font-semibold tabular-nums" x-text="'S' + k.shift"></span> · <span x-text="k.name"></span></div>
                                                </template>
                                            </div></template>
                                            <span x-show="!r.karus" x-text="r.shifts.join(', ')"></span>
                                        </td>
                                        <td class="num" x-text="num(r.pcs)"></td>
                                        <td class="num" x-text="r.setup_minutes ? num(r.setup_minutes) + ' mnt · ' + r.setup_freq + '×' : '–'"></td>
                                        <td class="num" x-text="r.dt_minutes ? num(r.dt_minutes) + ' mnt · ' + r.dt_freq + '×' : '–'"></td>
                                        <td class="num" x-text="r.setup_minutes + r.dt_minutes ? r.loss_pct + '%' : '–'"></td>
                                        <td class="!whitespace-normal min-w-[200px]" x-text="r.reasons.map(x => (x.kind === 'dt' ? 'DT ' : 'SU ') + x.name + ' ' + x.minutes + ' mnt').join(' · ') || '–'"></td>
                                    </tr>
                                </template>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </template>
    </div>
</div>
</x-layouts.app>
