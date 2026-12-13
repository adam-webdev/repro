<x-layouts.app title="Verifikasi Packing">
<div class="max-w-[1400px] mx-auto space-y-4">
    <div class="max-w-4xl space-y-4">
        @include('forms._show_header', [
            'kind' => 'Form Verifikasi Quantity Hasil Packing · PRD/PP/27',
            'editRoute' => 'forms.packing-verification.edit', 'deleteRoute' => 'forms.packing-verification.destroy', 'areaLabel' => 'Packing',
            'exportRoute' => 'forms.packing-verification.export', 'exportLabel' => 'Export PRD/PP/27',
        ])
    </div>

    <div class="card overflow-hidden">
        <div class="card-pad !py-3 flex flex-wrap items-center justify-between gap-2 border-b" style="border-color:var(--border)">
            <div>
                <div class="card-title">Hasil verifikasi</div>
                <div class="card-sub">{{ $form->items->count() }} box · Qty {{ number_format((int) $form->items->sum('qty'), 0, ',', '.') }} pcs</div>
            </div>
            <span class="chip chip-muted lg:hidden"><x-icon name="arrow-left-right" :size="13" />Geser ke samping</span>
        </div>
        @include('forms.packing-verification._table', ['forms' => collect([$form]), 'withHead' => false])
    </div>

    <div class="card card-pad space-y-3">
        <div class="card-title">Foto box</div>
        @foreach ($form->items as $it)
            <div>
                <span class="label">#{{ $it->seq }} · Box {{ $it->box_no }} · {{ $it->customer?->name }}</span>
                @include('forms._gallery', ['photos' => $it->attachments])
            </div>
        @endforeach
    </div>

    <div class="max-w-4xl space-y-4">
        @if (auth()->user()->role !== 'karu')
            @include('forms._history')
        @endif
        <a href="{{ $backUrl }}" class="btn"><x-icon name="arrow-left" :size="16" />Kembali</a>
    </div>
</div>
</x-layouts.app>
