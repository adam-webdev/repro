<x-layouts.app :title="'Form '.$kindLabel">
@php $user = auth()->user(); @endphp
<div class="max-w-[1500px] mx-auto space-y-4">
    <div class="card card-pad">
        <div class="flex flex-wrap items-center gap-3">
            <div class="min-w-0">
                <div class="text-[12px]" style="color:var(--muted)">Daily Supervisory Control Kepala Regu Marking {{ $kindLabel }} · PDR/PP/14</div>
                <div class="text-[18px] font-semibold mt-0.5">{{ $kindLabel }}{{ $area ? ' '.$areaLabel : '' }} · {{ $date->translatedFormat('l, d F Y') }}</div>
                <div class="text-[13px] mt-0.5" style="color:var(--ink-2)">
                    {{ $checks->count() }} pengecekan dari {{ $forms->count() }} form ·
                    {{ $forms->map(fn ($f) => $f->user ? $f->karuLabel() : null)->filter()->unique()->join(', ') ?: 'belum ada karu' }}
                </div>
            </div>
            @include('forms.evaluation._time_boxes')
            <div class="flex flex-wrap gap-2 xl:ml-auto">
                <a href="{{ route('forms.evaluation.day', $date->toDateString()) }}" class="btn"><x-icon name="arrow-left" :size="16" />Kembali</a>
                @if ($checks->isNotEmpty() && $user->hasRole('produksi'))
                    <a href="{{ route('forms.packing.sheet-export', array_filter([$kind, $date->toDateString(), $area])) }}" class="btn"><x-icon name="download" :size="16" />Export Excel</a>
                @endif
                @if ($canCreate)
                    <a href="{{ route('forms.packing.create', array_filter([$kind, 'date' => $date->toDateString(), 'area' => $area])) }}" class="btn btn-primary"><x-icon name="plus" :size="16" />Tambah pengecekan</a>
                @endif
            </div>
        </div>

        {{-- area packing dipilih di dalam form; di sini hanya penyaring tampilan & export --}}
        <div class="seg mt-3 w-full sm:w-auto" role="tablist" aria-label="Area packing">
            @foreach (['' => 'Semua area'] + \App\Models\PackingForm::AREAS as $key => $label)
                @php $count = $key === '' ? $areaCounts->sum() : ($areaCounts[$key] ?? 0); @endphp
                <a href="{{ route('forms.packing.sheet', array_filter([$kind, $date->toDateString(), $key])) }}" role="tab" @class(['on' => ($area ?? '') === $key]) aria-selected="{{ ($area ?? '') === $key ? 'true' : 'false' }}">
                    {{ $label }} <span class="tabular-nums" style="color:var(--muted)">{{ $count }}</span>
                </a>
            @endforeach
        </div>
    </div>

    @if ($checks->isEmpty())
        <div class="card card-pad text-center py-12">
            <div class="text-[15px] font-semibold">Belum ada pengecekan {{ strtolower($kindLabel) }}{{ $area ? ' '.$areaLabel : '' }} pada tanggal ini</div>
        </div>
    @else
        <div class="card overflow-hidden">
            <div class="card-pad !py-3 flex flex-wrap items-center justify-between gap-2 border-b" style="border-color:var(--border)">
                <div>
                    <div class="card-title">Detail pengecekan</div>
                    <div class="card-sub">Gabungan semua karu, urut shift lalu jam cek. @unless ($kind === 'repair') Baris merah = ada proses tidak sesuai IK / PS atau packaging NG.@endunless</div>
                </div>
                <span class="chip chip-muted lg:hidden"><x-icon name="arrow-left-right" :size="13" />Geser ke samping</span>
            </div>
            @include('forms.packing._table', ['checks' => $checks, 'isRepair' => $kind === 'repair', 'sheet' => true])
        </div>
    @endif
</div>
</x-layouts.app>
