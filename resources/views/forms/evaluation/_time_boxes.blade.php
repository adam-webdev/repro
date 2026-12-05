{{-- Kepala detail area / lembar packing-repair: running jam (jam sekarang WIB, berjalan) dan jam cek terakhir --}}
<div class="flex flex-wrap items-center gap-2 lg:border-l lg:pl-4" style="border-color:var(--border-strong)" x-data="liveClock">
    <div class="time-box time-box-live">
        <x-icon name="clock" :size="22" />
        <div>
            <div class="time-label">Running Jam</div>
            <div class="time-val" x-text="now">{{ now('Asia/Jakarta')->format('H:i:s') }}</div>
        </div>
    </div>
    <div class="time-box">
        <x-icon name="circle-check-big" :size="22" />
        <div>
            <div class="time-label">Terakhir Pengecekan</div>
            <div class="time-val">{{ $lastCheck ? $lastCheck.' WIB' : '–' }}</div>
        </div>
    </div>
</div>
