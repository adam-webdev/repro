<x-layouts.app title="Form Rekapan">
@php
    $n = fn ($v) => number_format((float) $v, 0, ',', '.');
    $carry = array_filter(request()->only(['shift', 'user_id', 'machine_id', 'dt']), fn ($v) => $v !== null && $v !== '');
@endphp
<div class="space-y-4 max-w-5xl">
    <div class="flex flex-wrap items-center gap-3">
        <a href="{{ route('forms.production.index', $carry) }}" class="btn"><x-icon name="arrow-left" :size="16" />Daftar tanggal</a>
        <div class="min-w-0 flex-1">
            <div class="text-[12px]" style="color:var(--muted)">Form Rekapan · pilih area</div>
            <div class="text-[18px] font-semibold">{{ $date->translatedFormat('l, d F Y') }}</div>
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
                        <span class="flex flex-wrap justify-center gap-1.5">
                            @foreach (\App\Models\ProductionForm::DT_LEVELS as $level => $label)
                                <span class="dt-box dt-{{ $level }} !min-w-0 !h-[22px] !text-[11.5px]" title="Form dengan DT {{ strtolower($label) }}">{{ $label }} {{ $card['levels'][$level] }}</span>
                            @endforeach
                        </span>
                    @else
                        <span class="chip chip-muted">Belum ada form</span>
                    @endif
                    <span class="text-[12.5px] font-medium inline-flex items-center gap-1 mt-1" style="color:var(--ink-2)">Lihat detail <x-icon name="chevron-right" :size="15" /></span>
                </a>
                @if ($canCreate && $card['key'] !== \App\Http\Controllers\ProductionFormController::NO_AREA)
                    <a href="{{ route('forms.production.create', ['date' => $date->toDateString(), 'area_id' => $card['key']]) }}"
                       class="icon-btn absolute top-3 right-3 z-10" title="Isi form rekapan di {{ $card['name'] }}" aria-label="Isi form rekapan di {{ $card['name'] }}">
                        <x-icon name="plus" :size="18" />
                    </a>
                @endif
            </div>
        @endforeach
    </div>

    @include('forms.production._dt_legend')
</div>
</x-layouts.app>
