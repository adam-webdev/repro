{{--
    Tombol filter nama karu di halaman harian (Verifikasi Packing / Repair); hanya untuk Supervisor & Admin.
    Daftar nama karu yang mengisi hari itu tampil sebagai pilihan dan bisa dicari; kotak cari selalu kosong saat dibuka.
    $karu      : teks filter yang sedang aktif ('' = tidak ada)
    $karuNames : nama karu yang mengisi form pada hari itu
--}}
@if (auth()->user()->role !== 'karu')
    <div class="relative" x-data="{ open: false, q: '', names: @js($karuNames), active: @js(mb_strtolower($karu)),
            shown() { const q = this.q.trim().toLowerCase(); return this.names.filter(n => !q || n.toLowerCase().includes(q)); },
            pick(name) { window.location.href = @js(url()->current()) + '?karu=' + encodeURIComponent(name); } }"
         @click.outside="open = false" @keydown.escape.window="open = false">
        <button type="button" class="btn karu-filter-btn {{ $karu !== '' ? 'is-active' : '' }}" @click="open = !open; q = ''; open && $nextTick(() => $refs.q.focus())"
                :aria-expanded="open" aria-label="Filter nama karu{{ $karu !== '' ? ' (aktif: '.$karu.')' : '' }}" title="Filter nama karu">
            <x-icon name="funnel" :size="16" />
            <span>{{ $karu !== '' ? 'Karu: '.$karu : 'Filter karu' }}</span>
            @if ($karu !== '')<span class="karu-filter-dot" aria-hidden="true"></span>@endif
        </button>
        <div x-show="open" x-cloak class="combo-pop !right-0 !left-auto w-[min(280px,calc(100vw-32px))] p-2 space-y-2">
            <form method="GET" @submit="if (shown().length === 1) { $event.preventDefault(); pick(shown()[0]) }">
                <div class="relative">
                    <x-icon name="search" :size="16" class="absolute left-2.5 top-1/2 -translate-y-1/2 pointer-events-none" style="color:var(--muted)" />
                    <input x-ref="q" x-model="q" name="karu" type="search" class="input w-full !h-9 !pl-8" placeholder="Cari nama karu…" autocomplete="off" aria-label="Cari nama karu">
                </div>
            </form>
            <div class="max-h-[260px] overflow-auto" role="listbox" aria-label="Nama karu">
                <template x-for="name in shown()" :key="name">
                    <button type="button" role="option" :aria-selected="name.toLowerCase() === active" @click="pick(name)"
                            class="w-full flex items-center justify-between gap-2 px-2.5 py-2 rounded-md text-left text-[13.5px] hover:bg-[var(--hover)]"
                            :class="name.toLowerCase() === active && 'font-semibold'" :style="name.toLowerCase() === active && 'color:var(--brand)'">
                        <span x-text="name"></span>
                        <x-icon name="check" :size="15" x-show="name.toLowerCase() === active" />
                    </button>
                </template>
                <div class="px-2.5 py-2 text-[12.5px]" style="color:var(--muted)" x-show="!shown().length"
                     x-text="names.length ? 'Tidak ada karu yang cocok · tekan Enter untuk cari teks ini' : 'Belum ada karu yang mengisi hari ini'"></div>
            </div>
            @if ($karu !== '')
                <a href="{{ url()->current() }}" class="btn w-full !h-8">Hapus filter · tampilkan semua karu</a>
            @endif
        </div>
    </div>
@endif
