{{-- Navigasi antar halaman Data master + aturan umum (tidak ada hapus). $active = machines | materials | customers | operators | downtimes | options --}}
<div class="card overflow-hidden">
    <div class="flex overflow-x-auto master-tabs" role="tablist" aria-label="Data master">
        @foreach ([
            'machines' => ['Mesin', 'settings-2'],
            'materials' => ['Material', 'package'],
            'customers' => ['Customer', 'building-2'],
            'operators' => ['Operator', 'user-round'],
            'downtimes' => ['Downtime', 'timer'],
            'options' => ['Pilihan Form Karu', 'list-checks'],
        ] as $key => [$label, $icon])
            <a href="{{ route("master.$key.index") }}" role="tab" aria-selected="{{ $active === $key ? 'true' : 'false' }}"
               class="master-tab {{ $active === $key ? 'is-active' : '' }}">
                <x-icon :name="$icon" :size="16" />{{ $label }}
            </a>
        @endforeach
    </div>
    <div class="px-4 py-2.5 border-t text-[12.5px] flex items-start gap-2" style="border-color:var(--border);color:var(--ink-2);background:var(--surface-2)">
        <x-icon name="info" :size="15" class="mt-0.5" />
        <span>Data master <b>tidak bisa dihapus</b> karena dipakai data produksi &amp; form lama. Yang tidak dipakai lagi cukup <b>dinonaktifkan</b>: hilang dari pilihan form baru, riwayat tetap utuh. Semua perubahan tercatat di <a href="{{ route('activity.index') }}" class="underline">Log aktivitas</a>.</span>
    </div>
</div>
