{{--
    Tabel Laporan Sortir / Rework / Repair, kolom mengikuti lembar QCC/QM/29.
    $reports  : koleksi RepairReport (items.customer ikut dimuat)
    $withHead : true = tampilkan kolom laporan (shift, karu, waktu kerja, pekerjaan, aksi) di depan baris pipa
    $selectIds: (opsional) id yang boleh diceklis untuk hapus banyak; kolom ceklis hanya tampil bila diisi
--}}
@php
    $selectIds ??= null;
    $dec = fn ($v) => $v === null ? '–' : rtrim(rtrim(number_format((float) $v, 2, ',', '.'), '0'), ',');
    $int = fn ($v) => number_format((int) $v, 0, ',', '.');
    $isAdmin = auth()->user()->role !== 'karu';
@endphp
<div class="overflow-x-auto">
    <table class="tbl">
        <thead><tr>
            @if ($selectIds?->isNotEmpty())<th class="w-8"><input type="checkbox" class="w-4 h-4 align-middle" style="accent-color:var(--accent)" aria-label="Pilih semua"
                    :checked="selected.length === all.length" @change="selected = $event.target.checked ? [...all] : []"></th>@endif
            @if ($withHead)
                <th>Shift</th>
                @if ($isAdmin)<th>Karu</th>@endif
                <th>Waktu kerja</th>
                <th>Pekerjaan</th>
            @endif
            <th class="num">No</th><th>Customer</th><th>No. batch</th><th>Kode material</th>
            <th class="num">Dia</th><th class="num">Tebal</th><th class="num">Panjang</th>
            <th class="num">OK (btg)</th><th class="num">NG (btg)</th><th>Keterangan</th>
            @if ($withHead)<th></th>@endif
        </tr></thead>
        <tbody>
        @foreach ($reports as $r)
            @foreach ($r->items as $j => $it)
                <tr>
                    @if ($selectIds?->isNotEmpty() && $j === 0)
                        <td rowspan="{{ $r->items->count() }}" class="align-top">@if ($selectIds->contains((string) $r->id))<input type="checkbox" form="bulk-delete" name="ids[]" value="{{ $r->id }}" x-model="selected"
                            class="w-4 h-4 align-middle" style="accent-color:var(--accent)" aria-label="Pilih laporan shift {{ $r->shift }}">@endif</td>
                    @endif
                    @if ($withHead && $j === 0)
                        @php $span = $r->items->count(); @endphp
                        <td rowspan="{{ $span }}" class="font-medium align-top">Shift {{ $r->shift }}@if ($r->machine)<span class="block text-[11.5px] font-normal" style="color:var(--muted)">{{ $r->machine->code }}</span>@endif</td>
                        @if ($isAdmin)
                            <td rowspan="{{ $span }}" class="align-top">{{ $r->user?->name }}
                                @if ($r->operator_name)<span class="block text-[11.5px]" style="color:var(--muted)">Operator: {{ $r->operator_name }}</span>@endif
                            </td>
                        @endif
                        <td rowspan="{{ $span }}" class="align-top tabular-nums">
                            @foreach ($r->ncrs as $n)<span class="block">{{ $n->workTimeText() }}</span>@endforeach
                        </td>
                        <td rowspan="{{ $span }}" class="align-top !whitespace-normal min-w-[180px] max-w-[280px]">
                            <span class="font-medium">{{ $r->jobTypeText() }}</span> · Dari {{ $r->sourceText() }}
                            @foreach ($r->ncrs as $n)
                                @if ($n->ncr_no || $n->description)<span class="block text-[11.5px]" style="color:var(--muted)">{{ $n->ncr_no ? 'NCR '.$n->ncr_no : '' }}{{ $n->ncr_no && $n->description ? ' · ' : '' }}{{ $n->description }}</span>@endif
                            @endforeach
                        </td>
                    @endif
                    <td class="num">{{ $it->seq }}</td>
                    <td class="!whitespace-normal min-w-[150px]">{{ $it->customer?->name ?? '–' }}</td>
                    <td>{{ $it->batch_no ?? '–' }}</td>
                    <td>{{ $it->material_code ?? '–' }}</td>
                    <td class="num">{{ $dec($it->dia) }}</td>
                    <td class="num">{{ $dec($it->thickness_mm) }}</td>
                    <td class="num">{{ $dec($it->length_mm) }}</td>
                    <td class="num font-semibold">{{ $int($it->ok_qty) }}</td>
                    <td class="num">@if ($it->ng_qty)<span class="chip chip-crit">{{ $int($it->ng_qty) }}</span>@else – @endif</td>
                    <td class="!whitespace-normal min-w-[160px]">{{ $it->note ?? '–' }}</td>
                    @if ($withHead && $j === 0)
                        <td rowspan="{{ $span }}" class="text-right align-top">
                            <div class="inline-flex gap-1.5">
                                <a href="{{ route('forms.repair.show', $r) }}" class="btn !h-8">Detail</a>
                                @if (\App\Services\KaruFormService::canEdit(auth()->user(), $r))
                                    <a href="{{ route('forms.repair.edit', $r) }}" class="btn !h-8">Edit</a>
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
