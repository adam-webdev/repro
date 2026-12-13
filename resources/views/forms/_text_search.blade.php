{{--
    Pilihan teks yang bisa dicari (ketik sebagian, mis. "rin" atau "karat"), tampilannya sama dengan pilih mesin.
    Teks yang belum ada di daftar tetap bisa dipakai lewat pilihan "Pakai ..." (isian sendiri / DLL).
    $model : ekspresi Alpine nilai teks, mis. "c.customer"
    $list  : ekspresi Alpine daftar teks, mis. "cfg.customers" atau "optLabels('repair_type')"
    $error : ekspresi Alpine path error, mis. "`checks.${i}.customer`"
    $what  : nama pilihan untuk teks tombol, mis. "customer" / "jenis defect"
    $newHint : (opsional) keterangan pilihan isian sendiri, mis. "customer baru"
    $allowNew : (opsional, default true) false = hanya boleh memilih dari daftar (tanpa isian sendiri)
    Daftar pilihan memakai posisi fixed supaya tidak terpotong tabel yang bisa digeser.
--}}
@php
    $newHint = $newHint ?? 'isi sendiri';
    $allowNew = $allowNew ?? true;
@endphp
<div class="relative min-w-0 flex-1" x-data="{ open: false, q: '', pos: '', listMax: 280,
        list() { return {{ $list }} || []; },
        place() { ({ pos: this.pos, listMax: this.listMax } = comboPlace(this.$refs.btn, 240)); },
        toggle() { this.open = !this.open; this.q = ''; if (this.open) { this.place(); this.$nextTick(() => this.$refs.q.focus()); } },
        pick(name) { {{ $model }} = String(name).trim(); this.open = false; } }"
     @click.outside="open = false" @keydown.escape.stop="open = false"
     @scroll.window.capture="open && !$refs.pop.contains($event.target) && place()" @resize.window="open && place()">
    <button type="button" x-ref="btn" class="input w-full flex items-center gap-2 text-left" @click="toggle()" aria-haspopup="listbox" :aria-expanded="open" aria-label="Pilih {{ $what }}"
            :class="err({{ $error }}) && 'is-invalid'" :data-error="err({{ $error }}) ? 1 : null" :title="err({{ $error }}) || {{ $model }}">
        <span class="flex-1 min-w-0 truncate" :style="!{{ $model }} && 'color:var(--muted)'" x-text="{{ $model }} || 'Pilih {{ $what }}'"></span>
        <x-icon name="search" :size="15" class="shrink-0" style="color:var(--muted)" />
    </button>
    <div x-show="open" x-cloak x-ref="pop" class="combo-pop" :style="pos">
        <div class="p-2 border-b" style="border-color:var(--border)">
            <input x-ref="q" type="search" class="input w-full" x-model="q" placeholder="{{ $allowNew ? 'Cari / ketik' : 'Cari' }} {{ $what }}…" aria-label="Cari {{ $what }}"
                   @keydown.enter.prevent="const first = searchLabels(list(), q)[0]; if (first) pick(first);@if ($allowNew) else if (q.trim()) pick(q)@endif">
        </div>
        <div class="combo-list" role="listbox" :style="`max-height:${listMax}px`">
            <template x-for="name in searchLabels(list(), q).slice(0, 100)" :key="name">
                <button type="button" class="combo-item" :class="String(name) === String({{ $model }}) && 'on'" @click="pick(name)" x-text="name"></button>
            </template>
            @if ($allowNew)
                <button type="button" class="combo-item" x-show="isNewLabel(list(), q)" @click="pick(q)" style="color:var(--accent)">
                    <x-icon name="plus" :size="15" class="shrink-0" /><span class="min-w-0 truncate">Pakai "<span x-text="q.trim()"></span>" ({{ $newHint }})</span>
                </button>
                <div class="px-3 py-2 text-[13px]" style="color:var(--muted)" x-show="!searchLabels(list(), q).length && !isNewLabel(list(), q)">Ketik {{ $what }}.</div>
            @else
                <div class="px-3 py-2 text-[13px]" style="color:var(--muted)" x-show="!searchLabels(list(), q).length">Tidak ditemukan. Pilih Lain-lain lalu tulis {{ $what }}.</div>
            @endif
        </div>
    </div>
</div>
