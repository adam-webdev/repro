<x-layouts.app title="Form Daily Supervisor">
<div class="space-y-4 max-w-5xl" x-data="liveClock">
    <div class="flex flex-wrap items-center gap-3 sm:gap-4">
        <a href="{{ route('forms.evaluation.index') }}" class="btn"><x-icon name="arrow-left" :size="16" />Daftar tanggal</a>
        <div class="min-w-0">
            <div class="text-[12px]" style="color:var(--muted)">Form Daily Supervisor · pilih area</div>
            <div class="text-[18px] font-semibold">{{ $date->translatedFormat('l, d F Y') }}</div>
        </div>
        <span class="hidden sm:block self-stretch border-l" style="border-color:var(--border-strong)" aria-hidden="true"></span>
        <div class="clock-pill">
            <x-icon name="clock" :size="22" />
            <span>Running Jam :</span>
            <span class="time-val" x-text="now">{{ now('Asia/Jakarta')->format('H:i:s') }}</span>
        </div>
    </div>

    {{-- Satu kotak = satu area; seluruh kotak bisa diklik untuk membuka detail area itu --}}
    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 auto-rows-fr gap-4">
        @foreach ($cards as $card)
            @php $s = $card['stat']; @endphp
            <div class="relative h-full">
                <a href="{{ route('forms.evaluation.area', [$date->toDateString(), $card['key']]) }}"
                   class="card h-full flex flex-col items-center justify-center text-center gap-2 p-6 min-h-[230px] transition hover:-translate-y-0.5 hover:shadow-lg focus-visible:outline-2 {{ $s ? '' : 'opacity-75' }}"
                   style="{{ $s ? 'border-color:var(--ink-2)' : '' }}">
                    <span class="grid place-items-center w-14 h-14 rounded-2xl" style="background:var(--surface-2)"><x-icon name="map-pin" :size="26" /></span>
                    <span class="text-[22px] font-semibold leading-tight">{{ $card['name'] }}</span>
                    @if ($s)
                        <span class="chip chip-ok">{{ $s->checks }} pengecekan</span>
                        <span class="text-[12.5px]" style="color:var(--ink-2)">Shift {{ implode(', ', $s->shifts) }}</span>
                    @else
                        <span class="chip chip-muted">Belum ada pengecekan</span>
                    @endif
                    @include('forms.evaluation._card_times', ['last' => $card['last']])
                </a>
                @if ($canCreate && $card['key'] !== \App\Http\Controllers\EvaluationFormController::NO_AREA)
                    <a href="{{ route('forms.evaluation.create', ['date' => $date->toDateString(), 'area_id' => $card['key']]) }}"
                       class="icon-btn absolute top-3 right-3 z-10" title="Tambah pengecekan di {{ $card['name'] }}" aria-label="Tambah pengecekan di {{ $card['name'] }}">
                        <x-icon name="plus" :size="18" />
                    </a>
                @endif
            </div>
        @endforeach

        {{-- Packing & Repair (PDR/PP/14): satu kotak per jenis; area packing (Eksisting / Ekspansi) dipilih di dalam form --}}
        @foreach ($packingCards as $pc)
            <div class="relative h-full">
                <a href="{{ route('forms.packing.sheet', [$pc['kind'], $date->toDateString()]) }}"
                   class="card h-full flex flex-col items-center justify-center text-center gap-2 p-6 min-h-[230px] transition hover:-translate-y-0.5 hover:shadow-lg focus-visible:outline-2 {{ $pc['checks'] ? '' : 'opacity-75' }}"
                   style="{{ $pc['checks'] ? 'border-color:var(--ink-2)' : '' }}">
                    <span class="grid place-items-center w-14 h-14 rounded-2xl" style="background:var(--surface-2)"><x-icon :name="$pc['icon']" :size="26" /></span>
                    <span class="text-[22px] font-semibold leading-tight">{{ $pc['name'] }}</span>
                    @if ($pc['checks'])
                        <span class="chip chip-ok">{{ $pc['checks'] }} pengecekan</span>
                        <span class="text-[12.5px]" style="color:var(--ink-2)">Shift {{ implode(', ', $pc['shifts']) }}</span>
                    @else
                        <span class="chip chip-muted">Belum ada pengecekan</span>
                    @endif
                    @include('forms.evaluation._card_times', ['last' => $pc['last']])
                </a>
                @if ($canCreate)
                    <a href="{{ route('forms.packing.create', [$pc['kind'], 'date' => $date->toDateString()]) }}"
                       class="icon-btn absolute top-3 right-3 z-10" title="Tambah {{ strtolower($pc['name']) }}" aria-label="Tambah {{ strtolower($pc['name']) }}">
                        <x-icon name="plus" :size="18" />
                    </a>
                @endif
            </div>
        @endforeach
    </div>
</div>
</x-layouts.app>
