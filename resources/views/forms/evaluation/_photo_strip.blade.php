{{-- Foto kecil di baris pengecekan `c`. $key = photos (evidence umum) | pipe_photos (visual pipa).
     Daftar lain: $row = ekspresi objek pemilik daftar, $keyJs = ekspresi kuncinya, mis. row "c.option_photos", keyJs "o.id". --}}
@php
    $row = $row ?? 'c';
    $keyJs = $keyJs ?? "'".$key."'";
@endphp
<div class="flex flex-wrap gap-1.5">
    <template x-for="(p, pi) in {{ $row }}[{{ $keyJs }}]" :key="pi">
        <div class="thumb !w-12 !h-12">
            <img :src="p.url" alt="Foto bukti">
            <div x-show="p.uploading" class="absolute inset-0 grid place-items-center text-[9.5px] font-semibold" style="background:rgba(0,0,0,.45);color:#fff">…</div>
            <div x-show="p.error" class="absolute inset-0" style="background:rgba(160,30,30,.75)" :title="p.error"></div>
            <button type="button" @click="removePhoto({{ $row }}, pi, {{ $keyJs }})" class="absolute top-0.5 right-0.5 grid place-items-center w-5 h-5 rounded-full"
                    style="background:rgba(0,0,0,.6);color:#fff" aria-label="Hapus foto"><x-icon name="x" :size="11" :stroke="2.25" /></button>
        </div>
    </template>
    {{-- kamera di dalam halaman (tidak bergantung memori HP); input file = cadangan bila kamera halaman tidak tersedia --}}
    <div class="thumb !w-12 !h-12 grid place-items-center cursor-pointer" style="border-style:dashed" role="button" tabindex="0" title="Ambil foto dengan kamera" aria-label="Ambil foto dengan kamera"
         @click="pickPhoto({{ $row }}, {{ $keyJs }}, $el.querySelector('input'))" @keydown.enter.prevent="pickPhoto({{ $row }}, {{ $keyJs }}, $el.querySelector('input'))">
        <x-icon name="camera" :size="18" style="color:var(--ink-2)" />
        <input type="file" accept="image/*" capture="environment" class="hidden" @click.stop @change="addPhotos({{ $row }}, $event.target.files, {{ $keyJs }}); $event.target.value = ''">
    </div>
    {{-- pesan gagal unggah terbaca di HP (kotak merah saja tidak cukup) --}}
    <span class="field-err basis-full" x-show="{{ $row }}[{{ $keyJs }}].some(p => p.error)" x-text="{{ $row }}[{{ $keyJs }}].find(p => p.error)?.error"></span>
</div>
