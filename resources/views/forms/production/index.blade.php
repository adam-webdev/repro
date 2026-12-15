<x-layouts.app title="Form Rekapan">
    <x-slot:actions>
        @if (auth()->user()->hasRole('produksi'))
            <a href="{{ route('forms.production.export', request()->only(['from', 'to', 'shift', 'area_id', 'user_id', 'machine_id', 'dt'])) }}" class="btn"><x-icon name="download" :size="16" /><span class="hidden sm:inline">Export Excel</span></a>
        @endif
        @if ($canCreate)
            {{-- isi form selalu lewat kartu area (area & mesinnya terkunci); tanggal baru belum ada di daftar, jadi buka kartu area hari ini --}}
            <a href="{{ route('forms.production.day', now()->toDateString()) }}" class="btn btn-primary"><x-icon name="map-pin" :size="16" /><span class="hidden sm:inline">Pilih area hari ini</span></a>
        @endif
    </x-slot:actions>
@php
    $n = fn ($v) => number_format((float) $v, 0, ',', '.');
    // filter selain tanggal ikut dibawa ke halaman area & data
    $carry = array_filter(request()->only(['shift', 'area_id', 'user_id', 'machine_id', 'dt']), fn ($v) => $v !== null && $v !== '');
@endphp
<div class="space-y-4">
    @include('forms._filters')

    <div class="card">
        @if ($days->isEmpty())
            <div class="card-pad text-center py-12">
                <div class="text-[15px] font-semibold">Belum ada form pada periode ini</div>
                <p class="text-[13px] mt-1" style="color:var(--muted)">Ubah filter tanggal, atau pilih kartu area hari ini untuk mengisi form baru.</p>
                @if ($canCreate)<a href="{{ route('forms.production.day', now()->toDateString()) }}" class="btn btn-primary mt-4"><x-icon name="map-pin" :size="16" />Pilih area hari ini</a>@endif
            </div>
        @else
            <div class="card-pad !py-3 border-b" style="border-color:var(--border)">
                <div class="card-title">Daftar tanggal</div>
                <div class="card-sub">Pilih tanggal untuk melihat area, lalu pilih area untuk melihat semua form rekapan di area itu.</div>
            </div>
            <ul class="divide-y" style="border-color:var(--border)">
                @foreach ($days as $day)
                    @php $date = \Illuminate\Support\Carbon::parse($day->form_date); @endphp
                    <li>
                        <a href="{{ route('forms.production.day', [$date->toDateString()] + $carry) }}" class="flex flex-wrap items-center gap-3 px-4 sm:px-5 py-3.5 hover:bg-[var(--hover)]">
                            <span class="grid place-items-center w-11 h-11 rounded-xl shrink-0 leading-none text-center" style="background:var(--surface-2)">
                                <span class="block">
                                    <span class="block text-[16px] font-semibold">{{ $date->format('d') }}</span>
                                    <span class="block text-[10.5px] uppercase mt-0.5" style="color:var(--muted)">{{ $date->translatedFormat('M') }}</span>
                                </span>
                            </span>
                            <span class="min-w-0 flex-1">
                                <span class="block text-[14.5px] font-semibold">{{ $date->translatedFormat('l, d F Y') }}</span>
                                @php
                                    $parts = array_filter([
                                        $day->forms ? $day->forms.' form · '.$day->areas.' area · '.$day->karus.' karu · DT '.$n($day->dt).' mnt' : 'Belum ada form rekapan mesin',
                                        $day->repairs ? $day->repairs.' laporan repair' : null,
                                        $day->packings ? $day->packings.' verifikasi packing' : null,
                                    ]);
                                @endphp
                                <span class="block text-[12.5px]" style="color:var(--muted)">{{ implode(' · ', $parts) }}</span>
                            </span>
                            <x-icon name="chevron-right" :size="18" style="color:var(--muted)" />
                        </a>
                    </li>
                @endforeach
            </ul>
        @endif
    </div>


    {{ $days->links() }}
</div>
</x-layouts.app>
