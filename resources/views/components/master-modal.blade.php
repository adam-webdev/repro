@props(['title', 'subject' => 'data'])
{{--
    Modal tambah / edit Data master (dipakai di dalam x-data="masterForm(...)"). Di HP muncul sebagai panel dari bawah.
    Slot = isian form; pakai f.<kolom> untuk nilai dan err('<kolom>') untuk pesan error.
--}}
<div x-show="show" x-cloak class="fixed inset-0 z-50 flex items-end sm:items-center justify-center sm:p-4" style="background:rgba(0,0,0,.4)"
     @keydown.escape.window="close()" @click.self="close()" x-transition.opacity.duration.150ms role="dialog" aria-modal="true" :aria-label="(mode === 'edit' ? 'Edit ' : 'Tambah ') + '{{ $subject }}'">
    <form x-ref="panel" @submit.prevent="save()" class="card master-modal w-full sm:max-w-lg max-h-[92vh] flex flex-col !rounded-b-none sm:!rounded-b-[12px]"
          x-show="show" x-transition:enter="transition ease-out duration-200" x-transition:enter-start="opacity-0 translate-y-4" x-transition:enter-end="opacity-100 translate-y-0">
        <div class="card-pad !pb-3 flex items-start gap-3 border-b" style="border-color:var(--border)">
            <span class="grid place-items-center w-9 h-9 rounded-lg shrink-0" style="background:var(--surface-2)">
                <x-icon x-show="mode === 'create'" name="plus" :size="18" /><x-icon x-show="mode === 'edit'" name="pencil" :size="17" />
            </span>
            <div class="min-w-0 flex-1">
                <div class="text-[15.5px] font-semibold leading-tight" x-text="(mode === 'edit' ? 'Edit ' : 'Tambah ') + '{{ $subject }}'"></div>
                <div class="text-[12.5px] mt-0.5" style="color:var(--muted)">{{ $title }}</div>
            </div>
            <button type="button" class="icon-btn" @click="close()" aria-label="Tutup"><x-icon name="x" :size="17" /></button>
        </div>
        <div class="card-pad space-y-3.5 overflow-y-auto">
            {{ $slot }}
            <div x-show="failed" x-cloak class="alert alert-crit text-[13px]" x-text="failed"></div>
        </div>
        <div class="px-5 py-3 border-t flex items-center justify-end gap-2" style="border-color:var(--border);padding-bottom:max(12px, env(safe-area-inset-bottom))">
            <button type="button" class="btn" @click="close()" :disabled="saving">Batal</button>
            <button type="submit" class="btn btn-primary min-w-[110px]" :disabled="saving">
                <span x-show="!saving" x-text="mode === 'edit' ? 'Simpan perubahan' : 'Tambah'"></span>
                <span x-show="saving" x-cloak>Menyimpan…</span>
            </button>
        </div>
    </form>
</div>
