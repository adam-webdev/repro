{{--
    Cari PRO di schedule produksi (No. PRO atau nama customer) lalu isi otomatis data planning baris form karu.
    PRO yang ditutup supervisor (selesai / cancel) tidak ditawarkan; PRO yang sedang proses tampil di atas beserta sisanya.
    $target  : ekspresi Alpine baris form, mis. "it" / "c" (dipakai applySchedule(target, row))
    $display : ekspresi Alpine teks tombol, mis. "it.order_no"
    $empty   : teks tombol bila $display kosong
    $error   : (opsional) ekspresi Alpine path error, mis. "`items.${i}.order_no`"
    $closed  : (opsional, default false) true = ikut tampilkan PRO yang sudah selesai / cancel (Packing, Repair)
    $manual  : (opsional) isian di luar schedule: 'pro' = No. PRO diketik sendiri (angka), 'customer' = pilih / ketik customer (Form Daily)
--}}
@php
    $error = $error ?? "''";
    $manual = $manual ?? null;
    $closed = $closed ?? false;
@endphp
<div class="relative min-w-0 flex-1" x-data="{ open: false, q: '', rows: [], loading: false, failed: false, pos: '', listMax: 320, timer: null, seq: 0,
        place() { ({ pos: this.pos, listMax: this.listMax } = comboPlace(this.$refs.btn, 320)); },
        toggle() { this.open = !this.open; this.q = ''; if (this.open) { this.place(); this.load(); this.$nextTick(() => this.$refs.q.focus()); } },
        queue() { clearTimeout(this.timer); this.timer = setTimeout(() => this.load(), 250); },
        async load() {
            const n = ++this.seq; this.loading = true; this.failed = false;
            try { const rows = await scheduleSearch(this.q, {{ $closed ? 'true' : 'false' }}); if (n === this.seq) this.rows = rows; }
            catch (e) { if (n === this.seq) { this.rows = []; this.failed = true; } }
            finally { if (n === this.seq) this.loading = false; }
        },
        pick(r) { applySchedule({{ $target }}, r); this.open = false; },
        manualPro() { return /^\d{1,20}$/.test(this.q.trim()) && !this.rows.some(r => r.order_no === this.q.trim()); },
        useManual() { {{ $target }}.order_no = this.q.trim(); {{ $target }}.schedule = null; this.open = false; },
        customers() { return this.q.trim() ? searchLabels(cfg.customers || [], this.q).slice(0, 8) : []; },
        newCustomer() { return !/^\d+$/.test(this.q.trim()) && isNewLabel(cfg.customers || [], this.q); },
        useCustomer(name) { {{ $target }}.customer = String(name).trim(); {{ $target }}.schedule = null; this.open = false; } }"
     @click.outside="open = false" @keydown.escape.stop="open = false"
     @scroll.window.capture="open && !$refs.pop.contains($event.target) && place()" @resize.window="open && place()">
    <button type="button" x-ref="btn" class="input flex items-center gap-2 text-left" @click="toggle()" aria-haspopup="listbox" :aria-expanded="open" aria-label="Cari PRO di schedule"
            :class="err({{ $error }}) && 'is-invalid'" :data-error="err({{ $error }}) ? 1 : null" :title="err({{ $error }}) || {{ $display }}">
        <span class="flex-1 min-w-0 truncate" :style="!{{ $display }} && 'color:var(--muted)'" x-text="{{ $display }} || '{{ $empty }}'"></span>
        <x-icon name="search" :size="15" class="shrink-0" style="color:var(--muted)" />
    </button>
    <div x-show="open" x-cloak x-ref="pop" class="combo-pop" :style="pos">
        <div class="p-2 border-b" style="border-color:var(--border)">
            <input x-ref="q" type="search" class="input" x-model="q" @input="queue()" placeholder="Cari No. PRO / customer / kode material…" aria-label="Cari No. PRO, customer atau kode material di schedule"
                   @keydown.enter.prevent="if (rows[0]) pick(rows[0]);@if ($manual === 'pro') else if (manualPro()) useManual();@elseif ($manual === 'customer') else if (customers()[0]) useCustomer(customers()[0]); else if (newCustomer()) useCustomer(q);@endif">
            <div class="text-[11.5px] mt-1.5 px-0.5" style="color:var(--muted)">Ketik No. PRO / customer / kode material / mesin untuk cari di semua tanggal schedule{{ $closed ? ' (termasuk PRO yang sudah selesai)' : ' · PRO yang sudah selesai / cancel tidak ditampilkan' }}</div>
        </div>
        <div class="combo-list" role="listbox" :style="`max-height:${listMax}px`">
            <template x-for="r in rows" :key="r.id">
                <button type="button" class="combo-item !items-start !py-2" @click="pick(r)">
                    <span class="min-w-0 flex-1">
                        <span class="flex items-center gap-1.5 flex-wrap">
                            <span class="font-semibold tabular-nums" x-text="r.order_no || 'PRO belum ada'" :style="!r.order_no && 'color:var(--st-warn)'"></span>
                            <span class="chip !h-[18px] !text-[11px]" :class="{ proses: 'chip-info', selesai: 'chip-ok', cancel: 'chip-crit' }[r.status]" x-show="r.status !== 'open'" x-text="scheduleStatus(r.status)"></span>
                            <span class="text-[12px]" style="color:var(--muted)" x-text="(r.machine || 'mesin belum ada') + ' · ' + scheduleDay(r.date)"></span>
                        </span>
                        <span class="block text-[12.5px] truncate" x-text="[r.customer || '-', r.material_code].filter(Boolean).join(' · ')"></span>
                        <span class="block text-[12px] truncate" style="color:var(--muted)"
                              x-text="[r.dimension, r.start ? 'start ' + r.start : null, r.planned_qty !== null ? 'plan ' + nfmt(r.planned_qty) + ' pcs' : null, r.daily_planned_qty !== null ? 'plan hari ' + nfmt(r.daily_planned_qty) + ' pcs' : null, r.pro_used ? 'terpakai ' + nfmt(r.pro_used) + (r.remaining !== null ? ' · sisa ' + nfmt(r.remaining) : '') : null].filter(Boolean).join(' · ')"></span>
                        <span class="block text-[12px] truncate" style="color:var(--accent)" x-show="r.last" x-text="scheduleLast(r.last)"></span>
                    </span>
                </button>
            </template>
            <div class="px-3 py-2 text-[13px]" style="color:var(--muted)" x-show="loading && !rows.length">Mencari…</div>
            <div class="px-3 py-2 text-[13px]" style="color:var(--bad)" x-show="failed">Gagal memuat schedule. Cek koneksi lalu coba lagi.</div>
            <div class="px-3 py-2 text-[13px]" style="color:var(--muted)" x-show="!loading && !failed && !rows.length">Tidak ada di schedule.@if ($manual === 'pro') Ketik No. PRO untuk isi manual.@elseif ($manual === 'customer') Ketik nama customer untuk isi manual.@endif</div>
            @if ($manual === 'customer')
                <div class="px-3 pt-2 pb-1 text-[11.5px] font-semibold uppercase tracking-wider" style="color:var(--muted)" x-show="customers().length || newCustomer()">Di luar schedule (isi manual)</div>
                <template x-for="name in customers()" :key="'c-' + name">
                    <button type="button" class="combo-item" @click="useCustomer(name)" x-text="name"></button>
                </template>
                <button type="button" class="combo-item" x-show="newCustomer()" @click="useCustomer(q)" style="color:var(--accent)">
                    <x-icon name="plus" :size="15" class="shrink-0" /><span class="min-w-0 truncate">Pakai "<span x-text="q.trim()"></span>" (customer baru)</span>
                </button>
            @endif
            @if ($manual === 'pro')
                <button type="button" class="combo-item" x-show="manualPro()" @click="useManual()" style="color:var(--accent)">
                    <x-icon name="plus" :size="15" class="shrink-0" /><span class="min-w-0 truncate">Pakai PRO "<span x-text="q.trim()"></span>" (di luar schedule, isi manual)</span>
                </button>
            @endif
        </div>
    </div>
</div>
