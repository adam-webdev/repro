{{-- Hasil check sheet CS MTM satu pengecekan ($c) seperti kolom J–U kertas: hasil ukur + judge per titik, lalu appearance. --}}
@php
    $cs = \App\Services\CsMtmSheet::class;
    $sheet = $c->check_sheet ?? [];
    $judge = fn (?string $j) => $j ? '<span class="conform '.($j === 'OK' ? 'ok' : 'ng').'">'.e($j).'</span>' : '<span style="color:var(--muted)">–</span>';
@endphp
<div class="sheet-scroll !max-h-none">
    <table class="sheet sheet-read !text-[12.5px]">
        <thead>
            <tr>
                <th class="w-[40px]">No</th>
                <th class="min-w-[170px]">Inspection item</th>
                <th>Nominal</th>
                <th>Tolerance</th>
                <th>Instrument</th>
                <th>Titik</th>
                @for ($n = 1; $n <= $cs::SAMPLES; $n++)
                    <th class="sheet-sub min-w-[56px]">{{ $cs::SAMPLES > 1 ? $n : 'Hasil ukur' }}</th>
                @endfor
                <th class="text-center">Judge</th>
            </tr>
        </thead>
        <tbody>
            <tr><td colspan="{{ 7 + $cs::SAMPLES }}" class="font-semibold" style="background:var(--surface-2)">A. Dimension</td></tr>
            @foreach ($cs::rows() as $r)
                @php $e = $sheet['dimension'][$r['key']] ?? []; @endphp
                <tr>
                    @if ($r['first'])
                        <td rowspan="{{ $r['span'] }}" class="font-semibold">{{ $r['no'] }}</td>
                        <td rowspan="{{ $r['span'] }}">{{ $r['item'] }}</td>
                        <td rowspan="{{ $r['span'] }}" class="tabular-nums">{{ $r['nominal'] }}</td>
                        <td rowspan="{{ $r['span'] }}" class="whitespace-nowrap">{{ $r['tolerance'] }}</td>
                        <td rowspan="{{ $r['span'] }}">{{ $r['instrument'] }}</td>
                    @endif
                    <td>{{ $r['point'] ?: '–' }}</td>
                    @for ($n = 0; $n < $cs::SAMPLES; $n++)
                        <td class="text-right tabular-nums">{{ $cs::number($e['values'][$n] ?? null) }}</td>
                    @endfor
                    <td class="text-center">{!! $judge($e['judge'] ?? null) !!}</td>
                </tr>
            @endforeach
            <tr><td colspan="{{ 7 + $cs::SAMPLES }}" class="font-semibold" style="background:var(--surface-2)">B. Appearance</td></tr>
            @foreach ($cs::appearance() as $a)
                <tr>
                    <td class="font-semibold">{{ $a['no'] }}</td>
                    <td>{{ $a['item'] }}</td>
                    <td colspan="2">{{ $a['standard'] }}</td>
                    <td>Visual</td>
                    <td colspan="{{ 1 + $cs::SAMPLES }}"></td>
                    <td class="text-center">{!! $judge($sheet['appearance'][$a['no']] ?? null) !!}</td>
                </tr>
            @endforeach
        </tbody>
    </table>
</div>
