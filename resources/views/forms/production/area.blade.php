<x-layouts.app title="Form Rekapan">
@php
    // Karu hanya melihat form miliknya sendiri, jadi kolom nama & riwayat input tidak perlu ditampilkan.
    $isAdmin = auth()->user()->role !== 'karu';
    $n = fn ($v) => number_format((float) $v, 0, ',', '.');
    $carry = array_filter(request()->only(['shift', 'user_id', 'machine_id', 'dt']), fn ($v) => $v !== null && $v !== '');
    $areaName = $area?->name ?? 'Semua area';
    // setelah hapus kembali ke halaman ini (filter ikut)
    $back = request()->fullUrl();
    $editableIds = $forms->filter(fn ($f) => \App\Services\KaruFormService::canEdit(auth()->user(), $f))->map(fn ($f) => (string) $f->id)->values();
    $allProblems = $forms->flatMap->items->flatMap->problems;
@endphp
<div class="space-y-4" x-data="{ q: '', words() { return this.q.toLowerCase().split(/\s+/).filter(Boolean); }, hit(el) { return this.words().every(w => el.dataset.search.includes(w)); } }">
    <div class="card card-pad">
        <div class="flex flex-wrap items-start gap-3">
            <div class="min-w-0 flex-1">
                <div class="text-[12px]" style="color:var(--muted)">Form Rekapan</div>
                <div class="text-[18px] font-semibold mt-0.5">{{ $areaName }} · {{ $date->translatedFormat('l, d F Y') }}</div>
                <div class="text-[13px] mt-0.5" style="color:var(--ink-2)">
                    {{ $forms->count() }} form · {{ $forms->sum(fn ($f) => $f->items->count()) }} PRO · Qty planning {{ $n(\App\Models\ProductionForm::plannedQtyOncePerPro($forms->flatMap->items)) }} pcs · Hasil OK {{ $n($forms->sum(fn ($f) => $f->items->sum('ok_qty'))) }} pcs ·
                    DT {{ $n($allProblems->where('kind', 'dt')->sum('minutes')) }} mnt
                </div>
            </div>
            <div class="flex flex-wrap gap-2">
                @if ($forms->isNotEmpty())
                    {{-- cari di daftar halaman ini: shift, karu, mesin, PRO, material, operator --}}
                    <label class="relative block w-full sm:w-[220px]">
                        <span class="absolute left-3 top-1/2 -translate-y-1/2 pointer-events-none" style="color:var(--muted)"><x-icon name="search" :size="16" /></span>
                        <input type="search" class="input w-full !pl-9" x-model="q" placeholder="Cari data…" aria-label="Cari data form rekapan">
                    </label>
                @endif
                <a href="{{ route('forms.production.day', [$date->toDateString()] + $carry) }}" class="btn"><x-icon name="arrow-left" :size="16" />Pilih area</a>
                @if ($forms->isNotEmpty() && auth()->user()->hasRole('produksi'))
                    <a href="{{ route('forms.production.export', ['from' => $date->toDateString(), 'to' => $date->toDateString(), 'area_id' => $areaKey] + $carry) }}" class="btn"><x-icon name="download" :size="16" />Export Excel</a>
                @endif
                @if ($canCreate && $area)
                    <a href="{{ route('forms.production.create', ['date' => $date->toDateString(), 'area_id' => $area->id]) }}" class="btn btn-primary"><x-icon name="plus" :size="16" />Isi form</a>
                @endif
            </div>
        </div>
    </div>

    <div class="card" x-data="{ selected: [], all: @js($editableIds), visibleIds() { return [...$root.querySelectorAll('tr[data-search]')].filter(el => hit(el)).map(el => el.dataset.id).filter(id => this.all.includes(id)); } }"
         x-init="$watch('q', () => $nextTick(() => selected = selected.filter(id => visibleIds().includes(id))))">
        @if ($editableIds->isNotEmpty())
            {{-- hapus banyak: muncul setelah ada form yang diceklis --}}
            <form id="bulk-delete" method="POST" action="{{ route('forms.production.destroy-many') }}" x-show="selected.length" x-cloak
                  class="card-pad !py-2.5 flex flex-wrap items-center gap-2.5 border-b" style="border-color:var(--border); background:var(--surface-2)"
                  @submit="if (!confirm('Hapus ' + selected.length + ' form rekapan terpilih? Riwayatnya tetap tersimpan.')) $event.preventDefault()">
                @csrf
                <input type="hidden" name="back" value="{{ $back }}">
                <span class="text-[13px] font-medium"><span x-text="selected.length"></span> form dipilih</span>
                <button type="button" class="btn !h-8 ml-auto" @click="selected = []">Batal</button>
                <button class="btn btn-danger !h-8"><x-icon name="trash-2" :size="15" />Hapus terpilih</button>
            </form>
        @endif
        @if ($forms->isEmpty())
            <div class="card-pad text-center py-12">
                <div class="text-[15px] font-semibold">Belum ada form rekapan di {{ $areaName }} pada tanggal ini</div>
                <p class="text-[13px] mt-1" style="color:var(--muted)">Pilih area lain, atau isi form baru.</p>
            </div>
        @else
            <div class="overflow-x-auto">
                <table class="tbl">
                    <thead><tr>
                        @if ($editableIds->isNotEmpty())
                            <th class="w-8"><input type="checkbox" class="w-4 h-4 align-middle" style="accent-color:var(--accent)" aria-label="Pilih semua"
                                :checked="visibleIds().length && selected.length === visibleIds().length" @change="selected = $event.target.checked ? visibleIds() : []"></th>
                        @endif
                        <th class="w-10">No</th>
                        <th>Shift</th>
                        @if ($isAdmin)<th>Karu</th>@endif
                        <th>Mesin · PRO · Material</th>
                        <th class="num">Qty planning</th><th class="num">Hasil OK</th><th class="num">Set up</th><th class="num">Bongkar + DT</th><th class="text-center">DT</th><th class="text-center">Cutting time</th><th class="num">Foto</th>
                        @if ($isAdmin)<th>Diinput</th><th>Terakhir diedit</th>@endif
                        <th></th>
                    </tr></thead>
                    <tbody>
                    @foreach ($forms as $form)
                        @php
                            $problems = $form->items->flatMap->problems;
                            $su = $problems->where('kind', 'setup')->sum('minutes');
                            $dt = $problems->whereIn('kind', ['dt', 'bongkar'])->sum('minutes');
                            $dtOnly = (int) $problems->where('kind', 'dt')->sum('minutes');
                            $photos = $form->items->sum('attachments_count');
                            $pros = $form->items->map(fn ($i) => trim(($i->machine?->code ?? '-').($i->order_no ? ' · '.$i->order_no : '')));
                            $mats = $form->items->map(fn ($i) => $materials[$i->order_no] ?? null)->filter()->unique()->values();
                            $manualPros = $form->items->where('pro_manual', true)->map(fn ($i) => ($i->machine?->code ?? '-').' · '.$i->order_no)->values();
                            $search = mb_strtolower(implode(' ', ['shift '.$form->shift, $form->user?->name, $form->substituteLabel(), $form->operator_name, $pros->join(' '), $mats->join(' '), $manualPros->isNotEmpty() ? 'pro manual' : '']));
                        @endphp
                        <tr data-id="{{ $form->id }}" data-search="{{ $search }}" x-show="hit($el)">
                            @if ($editableIds->isNotEmpty())
                                <td>@if ($editableIds->contains((string) $form->id))<input type="checkbox" form="bulk-delete" name="ids[]" value="{{ $form->id }}" x-model="selected"
                                    class="w-4 h-4 align-middle" style="accent-color:var(--accent)" aria-label="Pilih form shift {{ $form->shift }} {{ $form->user?->name }}">@endif</td>
                            @endif
                            <td class="tabular-nums font-semibold" style="color:var(--muted)">#{{ $loop->iteration }}</td>
                            <td class="font-medium">Shift {{ $form->shift }}</td>
                            @if ($isAdmin)<td>{{ $form->user?->name }}@if ($sub = $form->substituteLabel())<span class="block text-[11.5px]" style="color:var(--muted)">{{ $sub }}</span>@endif</td>@endif
                            <td class="!whitespace-normal min-w-[180px] max-w-[320px]">
                                <span title="{{ $pros->join(', ') }}">{{ $pros->take(3)->join(', ') }}{{ $pros->count() > 3 ? ' +'.($pros->count() - 3) : '' }}</span>
                                <span class="block text-[11.5px]" style="color:var(--muted)">{{ $form->items->count() }} PRO · Material: {{ $mats->isNotEmpty() ? $mats->take(2)->join(', ').($mats->count() > 2 ? ' +'.($mats->count() - 2) : '') : '–' }}</span>
                                <span class="block text-[11.5px]" style="color:var(--muted)">Operator: {{ $form->operator_name ?: '–' }}</span>
                                @if ($manualPros->isNotEmpty())<span class="chip chip-warn !text-[11px] mt-1" title="PRO diketik manual oleh karu, tidak ada di Jadwal Produksi saat disimpan: {{ $manualPros->join(', ') }}">{{ $manualPros->count() }} PRO manual</span>@endif
                            </td>
                            <td class="num">{{ ($plan = \App\Models\ProductionForm::plannedQtyOncePerPro($form->items)) ? $n($plan) : '–' }}</td>
                            <td class="num">{{ $n($form->items->sum('ok_qty')) }}</td>
                            <td class="num">{{ $su ? $n($su).' mnt' : '–' }}</td>
                            <td class="num">{{ $dt ? $n($dt).' mnt' : '–' }}</td>
                            <td class="text-center"><span class="chip {{ \App\Models\ProductionForm::LEVEL_CHIPS[\App\Models\ProductionForm::dtLevel($dtOnly)] }}">{{ $n($dtOnly) }} mnt</span></td>
                            <td class="text-center">@if (($ct = $form->cuttingTimePercent()) !== null)<span class="chip {{ \App\Models\ProductionForm::LEVEL_CHIPS[\App\Models\ProductionForm::cuttingLevel($ct)] }}">{{ number_format($ct, 1, ',', '.') }}%</span>@else<span style="color:var(--muted)">–</span>@endif</td>
                            <td class="num">{{ $photos ?: '–' }}</td>
                            @if ($isAdmin)
                                <td><span class="block">{{ $form->creator?->name ?? $form->user?->name }}</span><span class="text-[11.5px]" style="color:var(--muted)">{{ $form->created_at->format('d/m/Y H:i') }}</span></td>
                                <td><span class="block">{{ $form->updater?->name ?? '–' }}</span><span class="text-[11.5px]" style="color:var(--muted)">{{ $form->updated_at->format('d/m/Y H:i') }}</span></td>
                            @endif
                            <td class="text-right">
                                <div class="inline-flex gap-1.5">
                                    <a href="{{ route('forms.production.show', $form) }}" class="btn !h-8">Detail</a>
                                    @if (\App\Services\KaruFormService::canEdit(auth()->user(), $form))
                                        <a href="{{ route('forms.production.edit', $form) }}" class="btn !h-8">Edit</a>
                                        <form method="POST" action="{{ route('forms.production.destroy', $form) }}" x-data
                                              data-confirm="Hapus form rekapan {{ $form->form_date->format('d/m/Y') }} shift {{ $form->shift }}? Riwayatnya tetap tersimpan." @submit="if (!confirm($el.dataset.confirm)) $event.preventDefault()">
                                            @csrf @method('DELETE')
                                            <input type="hidden" name="back" value="{{ $back }}">
                                            <button class="btn btn-danger !h-8">Hapus</button>
                                        </form>
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
                <div class="card-pad text-center text-[13px]" style="color:var(--muted)" x-show="words().length && ![...$root.querySelectorAll('tr[data-search]')].some(el => hit(el))" x-cloak>Tidak ada data yang cocok dengan pencarian.</div>
            </div>
        @endif
    </div>

    @include('forms.production._dt_legend')
</div>
</x-layouts.app>
