@php
    $monthNames = ['Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];
    [$prevYear, $year] = $data['years'];
    $scope = $data['month'] ? $monthNames[$data['month'] - 1] : 'setahun';
    $typeText = implode(', ', $types);
@endphp
<x-layouts.app :title="'Performance Mesin · '.$label">
<div x-data="performance(@js(['data' => $data, 'label' => $label]))" x-init="init()" class="space-y-4">
    <div class="perf-backdrop" x-show="full" x-cloak @click="toggleFull(full)"></div>

    {{-- ===================== JENIS MESIN & FILTER ===================== --}}
    <div class="card card-pad !py-3.5">
        <div class="flex flex-wrap items-end justify-between gap-3">
            <div class="min-w-0">
                <span class="label">Jenis mesin</span>
                <div class="seg flex-wrap max-w-full">
                    @foreach ($processes as $slug => $name)
                        <a href="{{ route('performance.show', ['process' => $slug, 'year' => $year, 'month' => $data['month']]) }}" class="{{ $slug === $process ? 'on' : '' }}" @if ($slug === $process) aria-current="page" @endif>{{ $name }}</a>
                    @endforeach
                </div>
            </div>
            <form method="GET" action="{{ route('performance.show', $process) }}" class="flex flex-wrap items-end gap-2" x-ref="filter">
                <div>
                    <label class="label" for="perf-year">Tahun</label>
                    <select id="perf-year" name="year" class="input w-[110px]" @change="$refs.filter.submit()">
                        @foreach ($years as $y)
                            <option value="{{ $y }}" @selected($y === $year)>{{ $y }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="label" for="perf-month">Bulan (per mesin &amp; area)</label>
                    <select id="perf-month" name="month" class="input w-[170px]" @change="$refs.filter.submit()">
                        <option value="">Setahun penuh</option>
                        @foreach ($monthNames as $i => $m)
                            <option value="{{ $i + 1 }}" @selected($data['month'] === $i + 1)>{{ $m }}</option>
                        @endforeach
                    </select>
                </div>
                <noscript><button class="btn">Terapkan</button></noscript>
            </form>
        </div>
        <div class="mt-2 text-[12px]" style="color:var(--muted)">
            Mesin {{ $label }} ({{ $typeText }}) · tahun {{ $year }} dibanding {{ $prevYear }} · sumber: data produksi hasil import Excel
        </div>
    </div>

    {{-- ===================== RINGKASAN TAHUN ===================== --}}
    <div class="grid gap-3 grid-cols-2 md:grid-cols-4 xl:grid-cols-6">
        <template x-for="k in kpis()" :key="k.key">
            <div class="card card-pad !py-4">
                <span class="text-[12.5px] font-medium" style="color:var(--ink-2)" x-text="k.label"></span>
                <div class="kpi-value mt-1.5" x-text="k.value"></div>
                <div class="mt-1 text-[12px]" style="color:var(--muted)" x-text="k.prev"></div>
            </div>
        </template>
    </div>

    @php
        $ctCols = [['pc', 'Total PC', 'int'], ['kg', 'Total KG', 'kg'], ['ct_pct', 'CT%', 'pct'], ['su_pct', 'SU%', 'pct'], ['dt_pct', 'DT%', 'pct']];
        $ctInfo = '<ul><li><b>Total PC</b> = total cutting (pcs), <b>Total KG</b> = total cutting (kg)</li><li><b>CT%</b> = cutting time ÷ jam kerja × 100</li>'
            .'<li><b>SU%</b> = set up ÷ jam kerja × 100</li><li><b>DT%</b> = (downtime − set up) ÷ jam kerja × 100</li></ul>'
            .'<div class="info-src">Sumber: data produksi hasil import Excel, mesin '.e($typeText).'.</div>';
        $short = ['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];
    @endphp

    {{-- ===================== BY MONTH ===================== --}}
    @foreach ([$year, $prevYear] as $y)
        @include('dashboard._performance_section', [
            'id' => "perf-month-$y", 'title' => "$label by month $y", 'firstCol' => 'Bulan',
            'sub' => 'Tabel per bulan · grafik Output vs CT: batang Total PC & Total KG, garis CT%, SU%, DT%',
            'info' => $ctInfo, 'cols' => [...$ctCols, ['kg_per_pc', 'KG/PC', 'dec3']],
            'rows' => [[(string) $y, $data['monthly'][$y]['total'], true], ...array_map(fn ($m) => [$short[$m['month'] - 1], $m], $data['monthly'][$y]['months'])],
        ])
    @endforeach

    {{-- ===================== BY MESIN ===================== --}}
    @foreach ([$year, $prevYear] as $y)
        @include('dashboard._performance_section', [
            'id' => "perf-machine-$y", 'title' => "$label by mesin $y".($data['month'] ? ' · '.$monthNames[$data['month'] - 1] : ''), 'firstCol' => 'Mesin',
            'sub' => ucfirst($scope)." $y · tabel per mesin · grafik Output vs CT per mesin",
            'info' => $ctInfo, 'cols' => $ctCols,
            'rows' => count($data['machines'][$y]['rows']) ? [[(string) $y, $data['machines'][$y]['total'], true], ...array_map(fn ($r) => [$r['code'], $r], $data['machines'][$y]['rows'])] : [],
        ])
    @endforeach

    {{-- ===================== PRODUKTIVITAS PER MESIN: PC/JAM & KG/JAM, per jam kerja vs per jam net cutting time ===================== --}}
    @php
        $prodInfo = fn (string $unit, string $total) => '<ul><li><b>'.$unit.'/Jam (JK)</b> = '.$total.' ÷ jam kerja: ikut turun bila banyak downtime / set up (impact downtime)</li>'
            .'<li><b>'.$unit.'/Jam (CT)</b> = '.$total.' ÷ jam net cutting time: kecepatan potong murni mesin</li>'
            .'<li>Selisih keduanya = output yang hilang karena downtime &amp; set up</li></ul>'
            .'<div class="info-src">Sumber: data produksi hasil import Excel, mesin '.e($typeText).'.</div>';
        $machineRows = count($data['machines'][$year]['rows']) ? [[(string) $year, $data['machines'][$year]['total'], true], ...array_map(fn ($r) => [$r['code'], $r], $data['machines'][$year]['rows'])] : [];
    @endphp
    @include('dashboard._performance_section', [
        'id' => 'perf-pcjam', 'title' => "PC/Jam per mesin $label $year".($data['month'] ? ' · '.$monthNames[$data['month'] - 1] : ''), 'firstCol' => 'Mesin',
        'sub' => ucfirst($scope)." $year · per jam kerja (impact downtime) vs per jam net cutting time (speed potong)",
        'info' => $prodInfo('PC', 'total pcs'),
        'cols' => [['hours', 'Jam kerja', 'dec1'], ['cut_hours', 'Jam CT', 'dec1'], ['pc', 'Total PC', 'int'], ['pc_per_hour', 'PC/Jam (JK)', 'dec1'], ['pc_per_cut_hour', 'PC/Jam (CT)', 'dec1']],
        'rows' => $machineRows,
    ])
    @include('dashboard._performance_section', [
        'id' => 'perf-kgjam', 'title' => "KG/Jam per mesin $label $year".($data['month'] ? ' · '.$monthNames[$data['month'] - 1] : ''), 'firstCol' => 'Mesin',
        'sub' => ucfirst($scope)." $year · per jam kerja (impact downtime) vs per jam net cutting time (speed potong)",
        'info' => $prodInfo('KG', 'total kg'),
        'cols' => [['hours', 'Jam kerja', 'dec1'], ['cut_hours', 'Jam CT', 'dec1'], ['kg', 'Total KG', 'kg'], ['kg_per_hour', 'KG/Jam (JK)', 'dec1'], ['kg_per_cut_hour', 'KG/Jam (CT)', 'dec1']],
        'rows' => $machineRows,
    ])

    {{-- ===================== BY AREA ===================== --}}
    @foreach ($data['areas'] as $i => $area)
        @php
            $areaRows = [];
            foreach ([$prevYear, $year] as $y) {
                if (count($area['years'][$y]['rows'])) {
                    $areaRows[] = [(string) $y, $area['years'][$y]['total'], true];
                    foreach ($area['years'][$y]['rows'] as $r) {
                        $areaRows[] = [$r['code'], $r];
                    }
                }
            }
        @endphp
        @include('dashboard._performance_section', [
            'id' => "perf-area-$i", 'title' => "$label by mesin {$area['name']} th $prevYear – $year", 'firstCol' => 'Tahun / mesin',
            'sub' => ucfirst($scope).' · mesin dikelompokkan per tahun, area sesuai data produksi saat itu',
            'info' => $ctInfo, 'cols' => $ctCols, 'rows' => $areaRows,
        ])
    @endforeach

    {{-- ===================== JAM KERJA vs OUTPUT ===================== --}}
    @foreach ([$year, $prevYear] as $y)
        @include('dashboard._performance_section', [
            'id' => "perf-hours-$y", 'title' => "Jam kerja vs Output mesin $label $y", 'firstCol' => 'Bulan',
            'sub' => 'Batang Total PC & Total KG · garis jam kerja per bulan (jam lembur / OT menyusul)',
            'cols' => [['pc', 'Total PC', 'int'], ['kg', 'Total KG', 'kg'], ['hours', 'Jam kerja', 'dec1'], ['pc_per_hour', 'PC/Jam', 'dec1']],
            'rows' => [[(string) $y, $data['monthly'][$y]['total'], true], ...array_map(fn ($m) => [$short[$m['month'] - 1], $m], $data['monthly'][$y]['months'])],
        ])
    @endforeach

    {{-- ===================== KG/PC vs PC/JAM ===================== --}}
    @include('dashboard._performance_section', [
        'id' => 'perf-trend', 'title' => "KG/PC vs PC/Jam output mesin $label $prevYear s.d. $year", 'firstCol' => 'Bulan',
        'sub' => "Januari $prevYear sampai Desember $year · KG/PC = total kg ÷ total pcs, PC/Jam = total pcs ÷ jam kerja",
        'cols' => [['kg_per_pc', 'KG/PC', 'dec3'], ['pc_per_hour', 'PC/Jam (JK)', 'dec1']],
        'rows' => array_map(fn ($t) => [$short[$t['month'] - 1].' '.$t['year'], $t], $data['trend']),
    ])
</div>
</x-layouts.app>
