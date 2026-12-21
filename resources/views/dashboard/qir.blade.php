<x-layouts.app :title="'Dashboard · Quality Issue'">
    <div class="card card-pad">
        <div class="flex flex-col items-center text-center py-12 sm:py-16 max-w-[520px] mx-auto">
            <span class="grid place-items-center w-14 h-14 rounded-2xl" style="background:var(--brand-soft);color:var(--brand)">
                <x-icon name="shield-check" :size="26" />
            </span>
            <h1 class="mt-5 text-[20px] font-semibold tracking-tight">Quality Issue</h1>
            <p class="mt-2 text-[14px]" style="color:var(--muted)">
                Halaman ini sedang disiapkan dan belum ada data Quality Issue.
                Sementara ini grafik kualitas (Tren Kualitas, Pareto reject, Penyebab NC, dan Kualitas per mesin) ada di Dashboard › Production.
            </p>
            <a href="{{ route('dashboard') }}" class="btn btn-primary mt-6">
                <x-icon name="factory" :size="16" /> Buka Dashboard Production
            </a>
        </div>
    </div>
</x-layouts.app>
