{{--
    Pilih mesin yang bisa dicari (ketik sebagian kode, mis. "501" atau "cutp 5").
    $model  : ekspresi Alpine nilai mesin, mis. "it.machine_id"
    $list   : ekspresi Alpine daftar mesin, mis. "machinesFor(it)"
    $error  : ekspresi Alpine path error, mis. "`items.${i}.machine_id`"
    $onPick : (opsional) ekspresi Alpine setelah mesin dipilih, mis. "pickMachine(it)"
    Daftar pilihan memakai posisi fixed supaya tidak terpotong tabel yang bisa digeser.
--}}
@php $onPick = $onPick ?? ''; @endphp
<div class="relative min-w-0" x-data="{ open: false, q: '', pos: '', listMax: 280,
        place() { ({ pos: this.pos, listMax: this.listMax } = comboPlace(this.$refs.btn, 220)); },
        toggle() { this.open = !this.open; this.q = ''; if (this.open) { this.place(); this.$nextTick(() => this.$refs.q.focus()); } },
        pick(m) { {{ $model }} = m.id; this.open = false; {!! $onPick !!} } }"
     @click.outside="open = false" @keydown.escape.stop="open = false"
     @scroll.window.capture="open && !$refs.pop.contains($event.target) && place()" @resize.window="open && place()">
    <button type="button" x-ref="btn" class="input flex items-center gap-2 text-left" @click="toggle()" aria-haspopup="listbox" :aria-expanded="open" aria-label="Pilih mesin"
            :class="err({{ $error }}) && 'is-invalid'" :data-error="err({{ $error }}) ? 1 : null" :title="err({{ $error }})">
        <span class="flex-1 min-w-0 truncate" :style="!{{ $model }} && 'color:var(--muted)'" x-text="machineCode({{ $model }}) || 'Pilih mesin'"></span>
        <x-icon name="search" :size="15" class="shrink-0" style="color:var(--muted)" />
    </button>
    <div x-show="open" x-cloak x-ref="pop" class="combo-pop" :style="pos">
        <div class="p-2 border-b" style="border-color:var(--border)">
            <input x-ref="q" type="search" class="input" x-model="q" placeholder="Cari kode mesin…" aria-label="Cari mesin"
                   @keydown.enter.prevent="const first = searchMachines({{ $list }}, q)[0]; if (first) pick(first)">
        </div>
        <div class="combo-list" role="listbox" :style="`max-height:${listMax}px`">
            <template x-for="m in searchMachines({{ $list }}, q)" :key="m.id">
                <button type="button" class="combo-item" :class="String(m.id) === String({{ $model }}) && 'on'" @click="pick(m)" x-text="m.code"></button>
            </template>
            <div class="px-3 py-2 text-[13px]" style="color:var(--muted)" x-show="!searchMachines({{ $list }}, q).length">Mesin tidak ditemukan.</div>
        </div>
    </div>
</div>
