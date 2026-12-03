@php $dtLv = config('production.dt_levels'); @endphp
<p class="text-[12px]" style="color:var(--muted)">
    Warna kotak DT (total menit downtime per form): <span class="dt-box dt-good !min-w-0 !h-5 !text-[11px]">Hijau 0–{{ $dtLv['good_max'] }}</span>
    <span class="dt-box dt-warn !min-w-0 !h-5 !text-[11px]">Kuning {{ $dtLv['good_max'] + 1 }}–{{ $dtLv['crit_min'] - 1 }}</span>
    <span class="dt-box dt-crit !min-w-0 !h-5 !text-[11px]">Merah ≥ {{ $dtLv['crit_min'] }}</span> menit.
</p>
