<x-layouts.app title="Verifikasi Packing">
<div class="max-w-[1400px] mx-auto space-y-4">
    <div class="max-w-4xl space-y-4">
        @include('forms._show_header', [
            'kind' => 'Form Verifikasi Quantity Hasil Packing · PRD/PP/27',
            'editRoute' => 'forms.packing-verification.edit', 'deleteRoute' => 'forms.packing-verification.destroy', 'areaLabel' => 'Packing'.($form->machine ? ' · '.$form->machine->code : ''),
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

    {{-- visual susunan pipa tiap box: satu gambar per shaft yang terisi (row ganjil kuning, row genap biru, kosong = belum terisi) --}}
    <div class="card card-pad space-y-4" x-data>
        <div class="flex flex-wrap items-center justify-between gap-2">
            <div>
                <div class="card-title">Visual susunan</div>
                <div class="card-sub">Gambar pipa per shaft sesuai row × column dan jumlah pcs yang diisi.</div>
            </div>
            <span class="text-[12px] flex items-center gap-3" style="color:var(--muted)">
                <span class="flex items-center gap-1"><span class="inline-block w-3 h-3 rounded-full" style="background:#eab308"></span>Row ganjil</span>
                <span class="flex items-center gap-1"><span class="inline-block w-3 h-3 rounded-full" style="background:#2563eb"></span>Row genap</span>
                <span class="flex items-center gap-1"><span class="inline-block w-3 h-3 rounded-full" style="border:1.5px solid var(--muted)"></span>Kosong</span>
            </span>
        </div>
        @foreach ($form->items as $it)
            @php
                [$odd, $even] = array_map('intval', explode('/', $it->columns)) + [1 => null];
                $even ??= $odd;
                $filledShafts = array_filter($it->shafts(), fn ($v) => (int) $v > 0);
            @endphp
            <div class="rounded-xl p-3 space-y-2" style="background:var(--surface-2)">
                <div class="text-[13px]"><b>#{{ $it->seq }} · Box {{ $it->box_no }}</b> · {{ $it->customer?->name ?? '–' }}
                    <span style="color:var(--muted)">· {{ $it->rows }} row × {{ $it->columns }} ({{ $odd === $even ? 'pola sama' : 'pola ganjil-genap' }}) · isi 1 shaft {{ number_format($it->per_shaft, 0, ',', '.') }} pcs</span></div>
                <div class="flex flex-wrap gap-3">
                    @foreach ($filledShafts as $label => $pcs)
                        <div class="rounded-lg p-2" style="background:var(--surface)">
                            <div class="text-[12.5px] mb-1"><b>Shaft {{ $label }}</b> · {{ number_format($pcs, 0, ',', '.') }}@if ($pcs < $it->per_shaft) dari {{ number_format($it->per_shaft, 0, ',', '.') }}@endif pcs</div>
                            <div x-html="window.pipeSvg({{ (int) $it->rows }}, {{ $odd }}, {{ $even }}, {{ min((int) $pcs, (int) $it->per_shaft) }}, 11)"></div>
                        </div>
                    @endforeach
                </div>
                @if ($it->unset_qty || $it->edge_qty)
                    <div class="text-[12.5px]" style="color:var(--muted)">
                        {{ collect(['Unset' => $it->unset_qty, 'Pinggir' => $it->edge_qty])->filter()->map(fn ($v, $k) => $k.' '.number_format($v, 0, ',', '.').' pcs')->join(' · ') }}
                        · Qty box {{ number_format($it->qty, 0, ',', '.') }} pcs</div>
                @endif
            </div>
        @endforeach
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
