@php $dtLv = config('production.dt_levels'); $ctLv = config('production.cutting_levels'); @endphp
<p class="text-[12px]" style="color:var(--muted)">
    Warna badge DT (total menit downtime per form): <span class="chip chip-ok">Hijau 0–{{ $dtLv['good_max'] }}</span>
    <span class="chip chip-warn">Kuning {{ $dtLv['good_max'] + 1 }}–{{ $dtLv['crit_min'] - 1 }}</span>
    <span class="chip chip-crit">Merah ≥ {{ $dtLv['crit_min'] }}</span> menit.
</p>
<p class="text-[12px]" style="color:var(--muted)">
    Warna badge cutting time (menit cutting / waktu kerja): <span class="chip chip-ok">Hijau ≥ {{ $ctLv['good_min'] }}%</span>
    <span class="chip chip-warn">Kuning {{ $ctLv['warn_min'] }}–{{ $ctLv['good_min'] - 1 }}%</span>
    <span class="chip chip-crit">Merah &lt; {{ $ctLv['warn_min'] }}%</span>
</p>
