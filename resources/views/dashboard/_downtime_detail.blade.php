{{--
    Rincian Set Up / Downtime. $anchor = letak panel (trend / pareto / machine), $s = state Alpine panel:
    dt = muncul saat grafik tren / donat / pareto diklik; dm = di bawah Cutting time per mesin, judulnya selalu tampil
    dan isinya bisa disembunyikan / ditampilkan (terbuka sendiri saat batang mesin diklik).
--}}
@php($s = $s ?? 'dt')
<div id="dt-detail-{{ $anchor }}" class="card" x-show="{{ $s }}.open && {{ $s }}.anchor === '{{ $anchor }}'" x-cloak>
    <div class="card-pad !pb-3 flex flex-wrap items-start gap-3" :class="!{{ $s }}.collapsed && 'border-b'" style="border-color:var(--border)">
        <span class="w-3 h-3 rounded-full mt-1.5 shrink-0" :style="'background:' + {{ $s }}.color"></span>
        <div class="min-w-0 flex-1">
            <div class="card-title" x-text="dtTitle({{ $s }})"></div>
            <div class="card-sub" x-show="{{ $s }}.data" x-text="dtSub({{ $s }})"></div>
        </div>
        @if ($anchor === 'machine')
            <button type="button" class="btn !h-8" x-show="{{ $s }}.machine && !{{ $s }}.collapsed" @click="openDowntime({{ $s }}.key, { anchor: 'machine', scroll: false })">
                <x-icon name="chevron-left" :size="15" />Kembali ke semua mesin terfilter
            </button>
        @endif
        <div class="seg" x-show="!{{ $s }}.reason && !{{ $s }}.collapsed">
            <template x-for="c in [{ key: 'setup', name: 'Set Up' }, { key: 'downtime', name: 'Downtime' }]" :key="c.key">
                <button type="button" :class="{{ $s }}.key === c.key && 'on'" @click="openDowntime(c.key, { bucket: {{ $s }}.bucket, machine: {{ $s }}.machine, anchor: {{ $s }}.anchor, scroll: false })" x-text="c.name"></button>
            </template>
        </div>
        <button type="button" class="btn !h-8" x-show="{{ $s }}.bucket" @click="openDowntime({{ $s }}.key, { machine: {{ $s }}.machine, reason: {{ $s }}.reason, anchor: {{ $s }}.anchor, scroll: false })">Seluruh periode</button>
        @if ($anchor === 'machine')
            <button type="button" class="btn !h-8" @click="{{ $s }}.collapsed = !{{ $s }}.collapsed" :aria-expanded="!{{ $s }}.collapsed">
                <span x-text="{{ $s }}.collapsed ? 'Tampilkan rincian' : 'Sembunyikan'"></span>
                <x-icon name="chevron-down" :size="15" class="transition-transform" ::class="!{{ $s }}.collapsed && 'rotate-180'" />
            </button>
        @else
            <button type="button" class="icon-btn" @click="{{ $s }}.open = false" aria-label="Tutup rincian"><x-icon name="x" :size="16" /></button>
        @endif
    </div>
    <div class="card-pad" x-show="!{{ $s }}.collapsed">
        <div x-show="{{ $s }}.loading" class="text-[13px]" style="color:var(--muted)">Memuat rincian…</div>
        <div x-show="!{{ $s }}.loading && {{ $s }}.data && !{{ $s }}.data.reasons.length" class="text-[13px]" style="color:var(--muted)">Tidak ada catatan untuk periode ini.</div>
        <div class="grid grid-cols-1 xl:grid-cols-3 gap-5" x-show="!{{ $s }}.loading && {{ $s }}.data?.reasons.length">
            <div class="xl:col-span-2">
                {{-- klik pareto: kolom DT sudah dipilih, jadi yang dirinci adalah mesinnya --}}
                <template x-if="{{ $s }}.reason">
                    <div>
                        <div class="label">Mesin yang mengalami <span x-text="{{ $s }}.reason"></span></div>
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-x-6 gap-y-2 mt-1">
                            <template x-for="m in {{ $s }}.data?.machines || []" :key="m.code">
                                <div>
                                    <div class="flex items-baseline justify-between gap-3 text-[13px]">
                                        <span class="font-medium" x-text="m.code"></span>
                                        <span class="shrink-0 tabular-nums text-right" style="color:var(--ink-2)">
                                            <b x-text="num(m.hours, 1) + ' j'"></b> · <span x-text="num(m.share, 1) + '%'"></span>
                                            <span style="color:var(--muted)" x-text="' · ' + m.occurrences + '×'"></span>
                                            <span class="block text-[11.5px]" style="color:var(--muted)" x-text="'AVG ' + avgPerEvent(m.minutes, m.occurrences)"></span>
                                        </span>
                                    </div>
                                    <div class="h-1.5 rounded-full mt-1" style="background:var(--surface-2)">
                                        <div class="h-1.5 rounded-full" :style="`width:${Math.max(1, m.share)}%;background:${ {{ $s }}.color }`"></div>
                                    </div>
                                </div>
                            </template>
                        </div>
                    </div>
                </template>
                <template x-if="!{{ $s }}.reason">
                    <div>
                        <div class="label">Penyebab (keterangan kolom Excel) · AVG = rata-rata menit per kejadian</div>
                        <div class="space-y-2 mt-1">
                            <template x-for="r in {{ $s }}.data?.reasons || []" :key="r.name">
                                <div>
                                    <div class="flex items-baseline justify-between gap-3 text-[13px]">
                                        <span class="font-medium min-w-0 truncate" x-text="r.name" :title="r.name"></span>
                                        <span class="shrink-0 tabular-nums text-right" style="color:var(--ink-2)">
                                            <b x-text="num(r.hours, 1) + ' j'"></b> · <span x-text="num(r.share, 1) + '%'"></span>
                                            <span style="color:var(--muted)" x-text="' · ' + r.occurrences + '×' + ({{ $s }}.machine ? '' : ' · ' + r.machines + ' mesin')"></span>
                                            <span class="ml-1 font-medium" style="color:var(--ink)" x-text="'AVG ' + avgPerEvent(r.minutes, r.occurrences)"></span>
                                        </span>
                                    </div>
                                    <div class="h-1.5 rounded-full mt-1" style="background:var(--surface-2)">
                                        <div class="h-1.5 rounded-full" :style="`width:${Math.max(1, r.share)}%;background:${ {{ $s }}.color }`"></div>
                                    </div>
                                </div>
                            </template>
                        </div>
                    </div>
                </template>
            </div>
            <div class="space-y-4">
                <div x-show="!{{ $s }}.reason && !{{ $s }}.machine">
                    <div class="label">Mesin terbanyak @if ($anchor === 'machine')<span class="font-normal">· klik untuk rincian mesin itu</span>@endif</div>
                    <table class="tbl mt-1">
                        <tbody>
                            <template x-for="m in {{ $s }}.data?.machines || []" :key="m.code">
                                @if ($anchor === 'machine')
                                    <tr class="cursor-pointer" @click="m.id && openDowntime({{ $s }}.key, { machine: { id: m.id, code: m.code }, anchor: 'machine', scroll: false })">
                                        <td class="underline underline-offset-2" x-text="m.code"></td><td class="num" x-text="num(m.hours, 1) + ' j'"></td></tr>
                                @else
                                    <tr><td x-text="m.code"></td><td class="num" x-text="num(m.hours, 1) + ' j'"></td></tr>
                                @endif
                            </template>
                        </tbody>
                    </table>
                </div>
                <div>
                    <div class="label">Catatan keterangan dari Excel</div>
                    <div class="text-[12.5px]" style="color:var(--muted)" x-show="!{{ $s }}.data?.notes.length">Tidak ada catatan teks di kolom keterangan sheet DT.</div>
                    <div class="space-y-2 mt-1 max-h-[260px] overflow-y-auto pr-1">
                        <template x-for="(n, ni) in {{ $s }}.data?.notes || []" :key="ni">
                            <div class="rounded-lg px-3 py-2 text-[12.5px]" style="background:var(--surface-2)">
                                <div style="color:var(--muted)" x-text="fmtDate(n.date) + ' · S' + n.shift + ' · ' + n.machine + (n.order_no ? ' · PRO ' + n.order_no : '') + ' · ' + n.minutes + ' mnt'"></div>
                                <div class="mt-0.5" x-text="n.note"></div>
                            </div>
                        </template>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>
