<x-layouts.app title="Laporan Repair">
<div class="max-w-[1400px] mx-auto space-y-4">
    <div class="max-w-4xl space-y-4">
        @include('forms._show_header', [
            'kind' => 'Laporan Hasil Sortir / Rework / Repair · QCC/QM/29',
            'editRoute' => 'forms.repair.edit', 'deleteRoute' => 'forms.repair.destroy', 'areaLabel' => collect([$form->machine?->code, $form->jobTypeText()])->filter()->join(' · '),
            'exportRoute' => 'forms.repair.export', 'exportLabel' => 'Export QCC/QM/29',
        ])

        <div class="card card-pad">
            <dl class="grid grid-cols-2 gap-3 text-[13px]">
                @foreach ([['Jenis pekerjaan', $form->jobTypeText()], ['Dari', $form->sourceText()]] as [$l, $v])
                    <div class="rounded-xl px-3 py-2.5" style="background:var(--surface-2)">
                        <dt class="text-[11.5px]" style="color:var(--muted)">{{ $l }}</dt>
                        <dd class="text-[14px] font-semibold mt-0.5 break-words">{{ $v }}</dd>
                    </div>
                @endforeach
            </dl>
            {{-- No. NCR, masing-masing dengan waktu kerja & uraian pekerjaannya --}}
            <div class="mt-3 space-y-2">
                @foreach ($form->ncrs as $n)
                    <div class="rounded-xl px-3 py-2.5 text-[13px]" style="background:var(--surface-2)">
                        <div class="flex flex-wrap items-baseline gap-x-3 gap-y-0.5">
                            <span class="text-[14px] font-semibold">{{ $n->ncr_no ? 'NCR '.$n->ncr_no : 'Tanpa No. NCR' }}</span>
                            <span class="tabular-nums" style="color:var(--ink-2)">Waktu kerja {{ $n->workTimeText() }}</span>
                        </div>
                        @if ($n->description)<div class="mt-0.5" style="color:var(--ink-2)">{{ $n->description }}</div>@endif
                    </div>
                @endforeach
            </div>
            <div class="mt-3"><span class="label">Foto laporan</span>@include('forms._gallery', ['photos' => $form->attachments])</div>
        </div>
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
