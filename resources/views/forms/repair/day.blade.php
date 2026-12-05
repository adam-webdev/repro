<x-layouts.app title="Laporan Repair">
@php
    $items = $reports->flatMap->items;
    $n = fn ($v) => number_format((int) $v, 0, ',', '.');
@endphp
<div class="space-y-4">
    <div class="card card-pad">
        <div class="flex flex-wrap items-start gap-3">
            <div class="min-w-0 flex-1">
                <div class="text-[12px]" style="color:var(--muted)">Form Rekapan · Laporan Hasil Sortir / Rework / Repair · QCC/QM/29</div>
                <div class="text-[18px] font-semibold mt-0.5">Repair · {{ $date->translatedFormat('l, d F Y') }}</div>
                <div class="text-[13px] mt-0.5" style="color:var(--ink-2)">
                    {{ $reports->count() }} laporan · {{ $items->count() }} baris · OK {{ $n($items->sum('ok_qty')) }} btg · NG {{ $n($items->sum('ng_qty')) }} btg
                </div>
            </div>
            <div class="flex flex-wrap gap-2">
                <a href="{{ route('forms.production.day', $date->toDateString()) }}" class="btn"><x-icon name="arrow-left" :size="16" />Pilih area</a>
                @if ($reports->isNotEmpty() && auth()->user()->hasRole('produksi'))
                    <a href="{{ route('forms.repair.day-export', $date->toDateString()) }}" class="btn"><x-icon name="download" :size="16" />Export Excel</a>
                @endif
                @if ($canCreate)
                    <a href="{{ route('forms.repair.create', ['date' => $date->toDateString()]) }}" class="btn btn-primary"><x-icon name="plus" :size="16" />Isi laporan</a>
                @endif
            </div>
        </div>
    </div>

    <div class="card overflow-hidden">
        @if ($reports->isEmpty())
            <div class="card-pad text-center py-12">
                <div class="text-[15px] font-semibold">Belum ada laporan repair pada tanggal ini</div>
            </div>
        @else
            <div class="card-pad !py-3 flex flex-wrap items-center justify-between gap-2 border-b" style="border-color:var(--border)">
                <div>
                    <div class="card-title">Detail laporan</div>
                    <div class="card-sub">Urut shift lalu jam mulai kerja</div>
                </div>
                <span class="chip chip-muted lg:hidden"><x-icon name="arrow-left-right" :size="13" />Geser ke samping</span>
            </div>
            @include('forms.repair._table', ['reports' => $reports, 'withHead' => true])
        @endif
    </div>
</div>
</x-layouts.app>
