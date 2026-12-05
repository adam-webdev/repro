{{--
    Tabel Laporan Sortir / Rework / Repair, kolom mengikuti lembar QCC/QM/29.
    $reports  : koleksi RepairReport (items.customer ikut dimuat)
    $withHead : true = tampilkan kolom laporan (shift, karu, waktu kerja, pekerjaan, aksi) di depan baris pipa
--}}
@php
    $dec = fn ($v) => $v === null ? '–' : rtrim(rtrim(number_format((float) $v, 2, ',', '.'), '0'), ',');
    $int = fn ($v) => number_format((int) $v, 0, ',', '.');
    $isAdmin = auth()->user()->role !== 'karu';
@endphp
<div class="overflow-x-auto">
    <table class="tbl">
        <thead><tr>
            @if ($withHead)
                <th>Shift</th>
                @if ($isAdmin)<th>Karu</th>@endif
                <th>Waktu kerja</th>
                <th>Pekerjaan</th>
            @endif
            <th class="num">No</th><th>Customer</th><th>No. order</th><th>Spec</th><th>Kode material</th><th>No. batch</th>
            <th class="num">Dia</th><th class="num">Tebal</th><th class="num">Panjang</th>
            <th class="num">OK (btg)</th><th class="num">NG (btg)</th><th>Keterangan</th>
            @if ($withHead)<th></th>@endif
        </tr></thead>
        <tbody>
        @foreach ($reports as $r)
            @foreach ($r->items as $j => $it)
                <tr>
                    @if ($withHead && $j === 0)
                        @php $span = $r->items->count(); @endphp
                        <td rowspan="{{ $span }}" class="font-medium align-top">Shift {{ $r->shift }}</td>
                        @if ($isAdmin)
                            <td rowspan="{{ $span }}" class="align-top">{{ $r->user?->name }}
                                @if ($r->operator_name)<span class="block text-[11.5px]" style="color:var(--muted)">Operator: {{ $r->operator_name }}</span>@endif
                            </td>
                        @endif
                        <td rowspan="{{ $span }}" class="align-top tabular-nums">{{ $r->workTimeText() }}</td>
                        <td rowspan="{{ $span }}" class="align-top !whitespace-normal min-w-[180px] max-w-[280px]">
                            <span class="font-medium">{{ $r->jobTypeText() }}</span> · Dari {{ $r->sourceText() }}
                            @if ($r->ncr_no)<span class="block text-[11.5px]" style="color:var(--muted)">NCR {{ $r->ncr_no }}</span>@endif
                            @if ($r->description)<span class="block text-[11.5px]" style="color:var(--muted)">{{ $r->description }}</span>@endif
                        </td>
                    @endif
                    <td class="num">{{ $it->seq }}</td>
                    <td class="!whitespace-normal min-w-[150px]">{{ $it->customer?->name ?? '–' }}</td>
                    <td>{{ $it->order_no ?? '–' }}</td>
                    <td>{{ $it->spec ?? '–' }}</td>
                    <td>{{ $it->material_code ?? '–' }}</td>
                    <td>{{ $it->batch_no ?? '–' }}</td>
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
