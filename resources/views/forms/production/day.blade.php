<x-layouts.app title="Form Rekapan">
@php
    $n = fn ($v) => number_format((float) $v, 0, ',', '.');
    $carry = array_filter(request()->only(['shift', 'user_id', 'machine_id', 'dt']), fn ($v) => $v !== null && $v !== '');
@endphp
<div class="space-y-4 max-w-5xl" x-data="liveClock">
    <div class="flex flex-wrap items-center gap-3 sm:gap-4">
        <a href="{{ route('forms.production.index', $carry) }}" class="btn"><x-icon name="arrow-left" :size="16" />Daftar tanggal</a>
        <div class="min-w-0">
            <div class="text-[12px]" style="color:var(--muted)">Form Rekapan · pilih area</div>
            <div class="text-[18px] font-semibold">{{ $date->translatedFormat('l, d F Y') }}</div>
        </div>
        <span class="hidden sm:block self-stretch border-l" style="border-color:var(--border-strong)" aria-hidden="true"></span>
        <div class="clock-pill">
            <x-icon name="clock" :size="22" />
            <span>Running Jam :</span>
            <span class="time-val" x-text="now">{{ now('Asia/Jakarta')->format('H:i:s') }}</span>
        </div>
    </div>

    {{-- Satu kotak = satu area; seluruh kotak bisa diklik untuk membuka data form rekapan area itu --}}
    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 auto-rows-fr gap-4">
        @foreach ($cards as $card)
            <div class="relative h-full">
                <a href="{{ route('forms.production.area', [$date->toDateString(), $card['key']] + $carry) }}"
                   class="card h-full flex flex-col items-center justify-center text-center gap-2 p-6 min-h-[230px] transition hover:-translate-y-0.5 hover:shadow-lg focus-visible:outline-2 {{ $card['forms'] ? '' : 'opacity-75' }}"
                   style="{{ $card['forms'] ? 'border-color:var(--ink-2)' : '' }}">
                    <span class="grid place-items-center w-14 h-14 rounded-2xl" style="background:var(--surface-2)"><x-icon name="map-pin" :size="26" /></span>
                    <span class="text-[22px] font-semibold leading-tight">{{ $card['name'] }}</span>
                    @if ($card['forms'])
                        <span class="chip chip-ok">{{ $card['forms'] }} form · {{ $card['karus'] }} karu</span>
                        <span class="text-[12.5px]" style="color:var(--ink-2)">Shift {{ implode(', ', $card['shifts']) }} · DT {{ $n($card['dt']) }} mnt</span>
                    @else
                        <span class="chip chip-muted">Belum ada form</span>
                    @endif
                    @include('forms.evaluation._card_times', ['last' => $card['last']])
                </a>
                @if ($canCreate && $card['key'] !== \App\Http\Controllers\ProductionFormController::NO_AREA)
                    <a href="{{ route('forms.production.create', ['date' => $date->toDateString(), 'area_id' => $card['key']]) }}"
                       class="icon-btn absolute top-3 right-3 z-10" title="Isi form rekapan di {{ $card['name'] }}" aria-label="Isi form rekapan di {{ $card['name'] }}">
                        <x-icon name="plus" :size="18" />
                    </a>
                @endif
            </div>
        @endforeach

        {{-- Repair: Laporan Hasil Sortir / Rework / Repair (QCC/QM/29) --}}
        <div class="relative h-full">
            <a href="{{ route('forms.repair.day', $date->toDateString()) }}"
               class="card h-full flex flex-col items-center justify-center text-center gap-2 p-6 min-h-[230px] transition hover:-translate-y-0.5 hover:shadow-lg focus-visible:outline-2 {{ $repair['reports'] ? '' : 'opacity-75' }}"
               style="{{ $repair['reports'] ? 'border-color:var(--ink-2)' : '' }}">
                <span class="grid place-items-center w-14 h-14 rounded-2xl" style="background:var(--surface-2)"><x-icon name="wrench" :size="26" /></span>
                <span class="text-[22px] font-semibold leading-tight">Repair</span>
                @if ($repair['reports'])
                    <span class="chip chip-ok">{{ $repair['reports'] }} laporan</span>
                    <span class="text-[12.5px]" style="color:var(--ink-2)">Shift {{ implode(', ', $repair['shifts']) }} · OK {{ $n($repair['ok']) }} · NG {{ $n($repair['ng']) }} btg</span>
                @else
                    <span class="chip chip-muted">Belum ada laporan</span>
                @endif
                @include('forms.evaluation._card_times', ['last' => $repair['last']])
            </a>
            @if ($canCreate)
                <a href="{{ route('forms.repair.create', ['date' => $date->toDateString()]) }}"
                   class="icon-btn absolute top-3 right-3 z-10" title="Isi laporan repair" aria-label="Isi laporan repair">
                    <x-icon name="plus" :size="18" />
                </a>
            @endif
        </div>

        {{-- Packing: Form Verifikasi Quantity Hasil Packing (PRD/PP/27) --}}
        <div class="relative h-full">
            <a href="{{ route('forms.packing-verification.day', $date->toDateString()) }}"
               class="card h-full flex flex-col items-center justify-center text-center gap-2 p-6 min-h-[230px] transition hover:-translate-y-0.5 hover:shadow-lg focus-visible:outline-2 {{ $packing['forms'] ? '' : 'opacity-75' }}"
               style="{{ $packing['forms'] ? 'border-color:var(--ink-2)' : '' }}">
                <span class="grid place-items-center w-14 h-14 rounded-2xl" style="background:var(--surface-2)"><x-icon name="package" :size="26" /></span>
                <span class="text-[22px] font-semibold leading-tight">Packing</span>
                @if ($packing['forms'])
                    <span class="chip chip-ok">{{ $packing['forms'] }} form · {{ $n($packing['boxes']) }} box</span>
                    <span class="text-[12.5px]" style="color:var(--ink-2)">Shift {{ implode(', ', $packing['shifts']) }} · Qty {{ $n($packing['qty']) }} pcs</span>
                @else
                    <span class="chip chip-muted">Belum ada verifikasi</span>
                @endif
                @include('forms.evaluation._card_times', ['last' => $packing['last']])
            </a>
            @if ($canCreate)
                <a href="{{ route('forms.packing-verification.create', ['date' => $date->toDateString()]) }}"
                   class="icon-btn absolute top-3 right-3 z-10" title="Isi verifikasi packing" aria-label="Isi verifikasi packing">
                    <x-icon name="plus" :size="18" />
                </a>
            @endif
        </div>
    </div>

</div>
</x-layouts.app>
