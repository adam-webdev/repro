{{-- Tombol perbesar grafik dashboard ke layar penuh; $id = id elemen grafik, kartunya memakai :class="full === $id && 'perf-full'". --}}
<button type="button" class="full-btn {{ $class ?? 'ml-auto' }}" @click="toggleFull('{{ $id }}')" :title="full === '{{ $id }}' ? 'Kecilkan (Esc)' : 'Perbesar grafik'"
        :aria-label="full === '{{ $id }}' ? 'Kecilkan grafik' : 'Perbesar grafik ke layar penuh'">
    <x-icon name="maximize-2" :size="16" x-show="full !== '{{ $id }}'" /><x-icon name="minimize-2" :size="16" x-show="full === '{{ $id }}'" x-cloak />
</button>
