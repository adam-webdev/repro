<x-layouts.app :title="'Form '.$form->kindLabel()">
<div class="max-w-[1400px] mx-auto space-y-4">
    <div class="max-w-4xl">
        @include('forms._show_header', [
            'kind' => 'Form '.$form->kindLabel().' · '.$form->areaLabel().' · PDR/PP/14',
            'editRoute' => 'forms.packing.edit', 'deleteRoute' => 'forms.packing.destroy',
            'exportRoute' => 'forms.packing.export', 'exportLabel' => 'Export PDR/PP/14', 'areaLabel' => 'Area packing '.$form->areaLabel(),
        ])
    </div>

    <div class="card overflow-hidden">
        <div class="card-pad !py-3 flex flex-wrap items-center justify-between gap-2 border-b" style="border-color:var(--border)">
            <div>
                <div class="card-title">Detail pengecekan</div>
                <div class="card-sub">{{ $form->checks->count() }} pengecekan</div>
            </div>
            <span class="chip chip-muted lg:hidden"><x-icon name="arrow-left-right" :size="13" />Geser ke samping</span>
        </div>
        @include('forms.packing._table', ['checks' => $form->checks, 'isRepair' => $form->isRepair(), 'sheet' => false])
    </div>

    <div class="max-w-4xl space-y-4">
        @if (auth()->user()->role !== 'karu')
            @include('forms._history')
        @endif
        <a href="{{ $backUrl }}" class="btn"><x-icon name="arrow-left" :size="16" />Kembali</a>
    </div>
</div>
</x-layouts.app>
