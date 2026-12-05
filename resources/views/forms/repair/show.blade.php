<x-layouts.app title="Laporan Repair">
<div class="max-w-[1400px] mx-auto space-y-4">
    <div class="max-w-4xl space-y-4">
        @include('forms._show_header', [
            'kind' => 'Laporan Hasil Sortir / Rework / Repair · QCC/QM/29',
            'editRoute' => 'forms.repair.edit', 'deleteRoute' => 'forms.repair.destroy', 'areaLabel' => $form->jobTypeText(),
            'exportRoute' => 'forms.repair.export', 'exportLabel' => 'Export QCC/QM/29',
        ])

        <div class="card card-pad">
            <dl class="grid grid-cols-2 sm:grid-cols-4 gap-3 text-[13px]">
                @foreach ([['Waktu kerja', $form->workTimeText()], ['Jenis pekerjaan', $form->jobTypeText()], ['Dari', $form->sourceText()], ['No. NCR', $form->ncr_no ?? '–']] as [$l, $v])
                    <div class="rounded-xl px-3 py-2.5" style="background:var(--surface-2)">
                        <dt class="text-[11.5px]" style="color:var(--muted)">{{ $l }}</dt>
                        <dd class="text-[14px] font-semibold mt-0.5 break-words">{{ $v }}</dd>
                    </div>
                @endforeach
            </dl>
            @if ($form->description)
                <div class="mt-3 text-[13.5px]"><span class="label !mb-0.5">Uraian pekerjaan</span>{{ $form->description }}</div>
            @endif
        </div>
    </div>

    <div class="card overflow-hidden">
        <div class="card-pad !py-3 flex flex-wrap items-center justify-between gap-2 border-b" style="border-color:var(--border)">
            <div>
                <div class="card-title">Hasil sortir / rework / repair</div>
                <div class="card-sub">{{ $form->items->count() }} baris · OK {{ number_format((int) $form->items->sum('ok_qty'), 0, ',', '.') }} btg · NG {{ number_format((int) $form->items->sum('ng_qty'), 0, ',', '.') }} btg</div>
            </div>
            <span class="chip chip-muted lg:hidden"><x-icon name="arrow-left-right" :size="13" />Geser ke samping</span>
        </div>
        @include('forms.repair._table', ['reports' => collect([$form]), 'withHead' => false])
    </div>

    <div class="max-w-4xl space-y-4">
        @if (auth()->user()->role !== 'karu')
            @include('forms._history')
        @endif
        <a href="{{ $backUrl }}" class="btn"><x-icon name="arrow-left" :size="16" />Kembali</a>
    </div>
</div>
</x-layouts.app>
