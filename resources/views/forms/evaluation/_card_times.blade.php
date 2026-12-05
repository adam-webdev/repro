{{-- Bawah kartu area: running jam (jam sekarang WIB, berjalan) dan jam cek terakhir. Butuh x-data="liveClock" di pembungkus halaman. --}}
<span class="time-strip">
    <span class="time-item">
        <x-icon name="clock" :size="18" />
        <span class="min-w-0">
            <span class="time-label block">Running Jam</span>
            <span class="time-val block" x-text="now">{{ now('Asia/Jakarta')->format('H:i:s') }}</span>
        </span>
    </span>
    <span class="time-item">
        <x-icon name="circle-check-big" :size="18" />
        <span class="min-w-0">
            <span class="time-label block">Terakhir Pengecekan</span>
            <span class="time-val block">{{ $last ? $last.' WIB' : '–' }}</span>
        </span>
    </span>
</span>
