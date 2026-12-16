{{--
    Kartu Top 10 di halaman Data master.
    $title, $hint (cara peringkat dihitung), $period (kunci ?top=), $lastDate (Y-m-d|null),
    $rows: list of ['label' => string, 'sub' => ?string, 'href' => string, 'value' => float, 'valueText' => string, 'meta' => string]
--}}
@php($max = max(1, collect($rows)->max('value') ?? 1))
<div class="card card-pad">
    <div class="flex flex-wrap items-start justify-between gap-3">
        <div class="min-w-0">
            <div class="card-title flex items-center gap-1.5"><x-icon name="trophy" :size="16" />{{ $title }}</div>
            <div class="card-sub">{{ $hint }}@if ($lastDate) · data sampai {{ \Illuminate\Support\Carbon::parse($lastDate)->translatedFormat('d M Y') }}@endif</div>
        </div>
        <div class="seg shrink-0" role="group" aria-label="Periode Top 10">
            @foreach (\App\Services\MasterUsageRanking::PERIODS as $k => $l)
                <a href="{{ request()->fullUrlWithQuery(['top' => $k, 'page' => null]) }}" class="{{ $period === (string) $k ? 'on' : '' }}">{{ $l }}</a>
            @endforeach
        </div>
    </div>

    @if (! $rows)
        <div class="mt-3 text-[13px] py-6 text-center" style="color:var(--muted)">Belum ada data produksi pada periode ini.</div>
    @else
        <ol class="master-top mt-3">
            @foreach ($rows as $i => $r)
                <li>
                    <a href="{{ $r['href'] }}" class="master-top-row" title="Tampilkan di tabel di bawah">
                        <span class="master-top-rank {{ $i < 3 ? 'is-top' : '' }}">{{ $i + 1 }}</span>
                        <span class="min-w-0 flex-1">
                            <span class="flex items-baseline justify-between gap-2">
                                <span class="font-medium truncate">{{ $r['label'] }}@if (! empty($r['sub']))<span class="font-normal" style="color:var(--muted)"> · {{ $r['sub'] }}</span>@endif</span>
                                <b class="shrink-0 tabular-nums">{{ $r['valueText'] }}</b>
                            </span>
                            <span class="master-top-bar"><span style="width: {{ round($r['value'] / $max * 100, 1) }}%"></span></span>
                            <span class="block text-[11.5px] truncate" style="color:var(--muted)">{{ $r['meta'] }}</span>
                        </span>
                    </a>
                </li>
            @endforeach
        </ol>
    @endif
</div>
