{{--
    Tabel Verifikasi Quantity Hasil Packing, kolom mengikuti lembar PRD/PP/27.
    $forms    : koleksi PackingVerification (items.customer & jumlah foto ikut dimuat)
    $withHead : true = tampilkan kolom form (shift, karu, aksi) di depan baris box
    $selectIds: (opsional) id yang boleh diceklis untuk hapus banyak; kolom ceklis hanya tampil bila diisi
--}}
@php
    $selectIds ??= null;
    $int = fn ($v) => $v === null ? '–' : number_format((int) $v, 0, ',', '.');
    $isAdmin = auth()->user()->role !== 'karu';
    $shafts = \App\Models\PackingVerificationItem::SHAFTS;
@endphp
<div class="overflow-x-auto">
    <table class="tbl">
        <thead>
            <tr>
                @if ($selectIds?->isNotEmpty())<th class="w-8" rowspan="2"><input type="checkbox" class="w-4 h-4 align-middle" style="accent-color:var(--accent)" aria-label="Pilih semua"
                    :checked="selected.length === all.length" @change="selected = $event.target.checked ? [...all] : []"></th>@endif
                @if ($withHead)
                    <th rowspan="2">Shift</th>
                    @if ($isAdmin)<th rowspan="2">Karu</th>@endif
                @endif
                <th rowspan="2" class="num">No</th><th rowspan="2">Customer</th><th rowspan="2">Ukuran</th>
                <th rowspan="2" class="num">Row</th><th rowspan="2" class="num">Column</th>
                <th colspan="5" class="text-center">Shaft</th>
                <th rowspan="2" class="num">Unset</th><th rowspan="2" class="num">Pinggir</th><th rowspan="2" class="num">Qty</th>
                <th rowspan="2">No. box</th><th rowspan="2">Operator</th><th rowspan="2">Checker</th><th rowspan="2" class="num">Foto</th>
                @if ($withHead)<th rowspan="2"></th>@endif
            </tr>
            <tr>@foreach (array_keys($shafts) as $label)<th class="num">{{ $label }}</th>@endforeach</tr>
        </thead>
        <tbody>
        @foreach ($forms as $f)
            @foreach ($f->items as $j => $it)
                <tr>
                    @if ($selectIds?->isNotEmpty() && $j === 0)
                        <td rowspan="{{ $f->items->count() }}" class="align-top">@if ($selectIds->contains((string) $f->id))<input type="checkbox" form="bulk-delete" name="ids[]" value="{{ $f->id }}" x-model="selected"
                            class="w-4 h-4 align-middle" style="accent-color:var(--accent)" aria-label="Pilih form shift {{ $f->shift }}">@endif</td>
                    @endif
                    @if ($withHead && $j === 0)
                        @php $span = $f->items->count(); @endphp
                        <td rowspan="{{ $span }}" class="font-medium align-top">Shift {{ $f->shift }}@if ($f->machine)<span class="block text-[11.5px] font-normal" style="color:var(--muted)">{{ $f->machine->code }}</span>@endif</td>
                        @if ($isAdmin)<td rowspan="{{ $span }}" class="align-top">{{ $f->karuLabel() }}</td>@endif
                    @endif
                    <td class="num">{{ $it->seq }}</td>
                    <td class="!whitespace-normal min-w-[150px]">{{ $it->customer?->name ?? '–' }}
                        @if ($it->order_no)<span class="block text-[11.5px]" style="color:var(--muted)">PRO {{ $it->order_no }}</span>@endif
                    </td>
                    <td class="tabular-nums">{{ $it->sizeText() }}</td>
                    <td class="num">{{ $it->rows }}</td>
                    <td class="num">{{ $it->columns }}</td>
                    @foreach ($shafts as $col)<td class="num">{{ $int($it->{$col}) }}</td>@endforeach
                    <td class="num">{{ $int($it->unset_qty) }}</td>
                    <td class="num">{{ $int($it->edge_qty) }}</td>
                    <td class="num font-semibold">{{ $int($it->qty) }}</td>
                    <td>{{ $it->box_no }}</td>
                    <td class="!whitespace-normal min-w-[120px]">{{ $it->operator }}</td>
                    <td>{{ $it->checker }}</td>
                    <td class="num">{{ $it->attachments_count ?? $it->attachments->count() }}</td>
                    @if ($withHead && $j === 0)
                        <td rowspan="{{ $span }}" class="text-right align-top">
                            <div class="inline-flex gap-1.5">
                                <a href="{{ route('forms.packing-verification.show', $f) }}" class="btn !h-8">Detail</a>
                                @if (\App\Services\KaruFormService::canEdit(auth()->user(), $f))
                                    <a href="{{ route('forms.packing-verification.edit', $f) }}" class="btn !h-8">Edit</a>
                                @endif
                            </div>
                        </td>
                    @endif
                </tr>
            @endforeach
        @endforeach
        </tbody>
    </table>
</div>
