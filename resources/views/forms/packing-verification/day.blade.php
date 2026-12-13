<x-layouts.app title="Verifikasi Packing">
@php
    $items = $forms->flatMap->items;
    $n = fn ($v) => number_format((int) $v, 0, ',', '.');
@endphp
<div class="space-y-4">
    <div class="card card-pad">
        <div class="flex flex-wrap items-start gap-3">
            <div class="min-w-0 flex-1">
                <div class="text-[12px]" style="color:var(--muted)">Form Rekapan · Form Verifikasi Quantity Hasil Packing · PRD/PP/27</div>
                <div class="text-[18px] font-semibold mt-0.5">Packing · {{ $date->translatedFormat('l, d F Y') }}</div>
                <div class="text-[13px] mt-0.5" style="color:var(--ink-2)">{{ $forms->count() }} form · {{ $items->count() }} box · Qty {{ $n($items->sum('qty')) }} pcs</div>
            </div>
            <div class="flex flex-wrap gap-2">
                <a href="{{ route('forms.production.day', $date->toDateString()) }}" class="btn"><x-icon name="arrow-left" :size="16" />Pilih area</a>
                @if ($forms->isNotEmpty() && auth()->user()->hasRole('produksi'))
                    <a href="{{ route('forms.packing-verification.day-export', $date->toDateString()) }}" class="btn"><x-icon name="download" :size="16" />Export PRD/PP/27</a>
                @endif
                @if ($canCreate)
                    <a href="{{ route('forms.packing-verification.create', ['date' => $date->toDateString()]) }}" class="btn btn-primary"><x-icon name="plus" :size="16" />Isi verifikasi</a>
                @endif
            </div>
        </div>
    </div>

    <div class="card overflow-hidden">
        @if ($forms->isEmpty())
            <div class="card-pad text-center py-12">
                <div class="text-[15px] font-semibold">Belum ada verifikasi packing pada tanggal ini</div>
            </div>
        @else
            <div class="card-pad !py-3 flex flex-wrap items-center justify-between gap-2 border-b" style="border-color:var(--border)">
                <div>
                    <div class="card-title">Detail verifikasi</div>
                    <div class="card-sub">Urut shift · Qty = shaft A–E + unset + pinggir</div>
                </div>
                <span class="chip chip-muted lg:hidden"><x-icon name="arrow-left-right" :size="13" />Geser ke samping</span>
            </div>
            @include('forms.packing-verification._table', ['forms' => $forms, 'withHead' => true])
        @endif
    </div>
</div>
</x-layouts.app>
