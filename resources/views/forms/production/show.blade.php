<x-layouts.app title="Form Rekapan">
@php
    $n = fn ($v, $d = 0, $unit = '') => $v === null ? '–' : number_format((float) $v, $d, ',', '.').$unit;
@endphp
<div class="max-w-4xl mx-auto space-y-4">
    @include('forms._show_header', ['kind' => 'Form Rekapan', 'editRoute' => 'forms.production.edit', 'deleteRoute' => 'forms.production.destroy'])

    {{-- Ringkasan semua PRO: cutting time % = menit cutting / waktu kerja, NG rate % = reject / total cutting (OK + reject + NC) --}}
    @php
        $ct = $form->cuttingTimePercent();
        $ng = $form->ngRatePercent();
        $pct = fn (?float $v) => $v === null ? '–' : number_format($v, 1, ',', '.').'%';
        $items = $form->items;
    @endphp
    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
        <div class="card card-pad flex items-center gap-4">
            <span class="grid place-items-center w-11 h-11 rounded-xl shrink-0" style="background:var(--surface-2)"><x-icon name="clock" :size="22" /></span>
            <div class="min-w-0 flex-1">
                <div class="text-[12.5px]" style="color:var(--ink-2)">Cutting time</div>
                <div class="text-[12px]" style="color:var(--muted)">{{ $n($items->sum('cutting_minutes'), 0, ' mnt') }} cutting / {{ $n($items->sum('working_minutes'), 0, ' mnt') }} waktu kerja</div>
            </div>
            @if ($ct !== null)
                <span class="chip {{ \App\Models\ProductionForm::LEVEL_CHIPS[\App\Models\ProductionForm::cuttingLevel($ct)] }} !h-8 !text-[16px] !font-semibold !px-2.5">{{ $pct($ct) }}</span>
            @else
                <span class="text-[18px] font-bold" style="color:var(--muted)">–</span>
            @endif
        </div>
        <div class="card card-pad flex items-center gap-4">
            <span class="grid place-items-center w-11 h-11 rounded-xl shrink-0" style="background:var(--surface-2)"><x-icon name="triangle-alert" :size="22" /></span>
            <div class="min-w-0 flex-1">
                <div class="text-[12.5px]" style="color:var(--ink-2)">NG rate</div>
                <div class="text-[12px]" style="color:var(--muted)">{{ $n($items->sum('second_grade_qty'), 0, ' pcs') }} reject / {{ $n($items->sum(fn ($it) => (int) $it->ok_qty + (int) $it->second_grade_qty + (int) $it->nc_qty), 0, ' pcs') }} total cutting</div>
            </div>
            <span class="text-[22px] font-bold tabular-nums">{{ $pct($ng) }}</span>
        </div>
    </div>

    @foreach ($form->items as $i => $it)
        @php
            $setup = $it->problems->where('kind', 'setup');
            $bongkar = $it->problems->where('kind', 'bongkar');
            $dt = $it->problems->where('kind', 'dt');
        @endphp
        <div class="card">
            <div class="card-pad !pb-3 flex flex-wrap items-center gap-3">
                <span class="grid place-items-center w-8 h-8 rounded-full text-[13px] font-semibold" style="background:var(--surface-2)">{{ $i + 1 }}</span>
                <div class="min-w-0 flex-1">
                    <div class="text-[15px] font-semibold">{{ $it->machine?->code }}{{ $it->order_no ? ' · PRO '.$it->order_no : '' }}
                        @if ($it->pro_manual)<span class="chip chip-warn !text-[11px] align-middle ml-1" title="PRO diketik manual oleh karu, tidak ada di Jadwal Produksi saat form disimpan">PRO manual</span>@endif
                    </div>
                    <div class="text-[12.5px]" style="color:var(--muted)">{{ config('production.machine_types.'.$it->machine_type.'.label') }}{{ $it->dimension ? ' · '.$it->dimension : '' }}</div>
                </div>
            </div>
            <div class="px-5 pb-5 space-y-4">
                <div class="grid grid-cols-2 sm:grid-cols-4 gap-3">
                    @foreach ([['Start planning', $it->planned_start ? substr($it->planned_start, 0, 5) : '–'], ['Qty planning', $n($it->planned_qty, 0, ' pcs')], ['Waktu kerja', $n($it->working_minutes, 0, ' mnt')], ['Cutting time', $n($it->cutting_minutes, 0, ' mnt')], ['Std output', $n($it->std_output, 1, ' pcs/j')], ['Act output', $n($it->act_output, 1, ' pcs/j')], ['Hasil OK', $n($it->ok_qty, 0, ' pcs')], ['Reject', $n($it->second_grade_qty, 0, ' pcs')], ['NC', $n($it->nc_qty, 0, ' pcs')], ['Capaian', (float) $it->std_output > 0 && $it->act_output !== null ? $n((float) $it->act_output / (float) $it->std_output * 100, 1).'%' : '–'], ['Cutting time %', $it->working_minutes > 0 ? $n($it->cutting_minutes / $it->working_minutes * 100, 1).'%' : '–'], ['NG rate %', ($tot = (int) $it->ok_qty + (int) $it->second_grade_qty + (int) $it->nc_qty) > 0 ? $n($it->second_grade_qty / $tot * 100, 1).'%' : '–']] as [$l, $v])
                        <div class="rounded-xl px-3 py-2.5" style="background:var(--surface-2)">
                            <div class="text-[11.5px]" style="color:var(--muted)">{{ $l }}</div>
                            <div class="text-[15px] font-semibold mt-0.5">{{ $v }}</div>
                        </div>
                    @endforeach
                </div>
                @foreach ([['Keterangan reject', $it->reject_reason], ['Keterangan NC', $it->nc_reason]] as [$l, $v])
                    @if ($v)
                        <div class="rounded-xl px-3 py-2.5 text-[13.5px]" style="background:var(--surface-2)">
                            <span class="text-[11.5px] block" style="color:var(--muted)">{{ $l }}</span>{{ $v }}
                        </div>
                    @endif
                @endforeach

                <div>
                    <div class="label">Problem</div>
                    @if ($it->problems->isEmpty())
                        <span class="text-[13px]" style="color:var(--muted)">Tidak ada set up / downtime.</span>
                    @else
                        <table class="tbl">
                            <thead><tr><th>Jenis</th><th>Keterangan</th><th class="num">Menit</th></tr></thead>
                            <tbody>
                            @foreach ($it->problems as $p)
                                <tr>
                                    <td><span class="chip {{ $p->kind === 'dt' ? 'chip-warn' : 'chip-muted' }}">{{ ['setup' => 'SET UP', 'bongkar' => 'BONGKAR'][$p->kind] ?? 'DT' }}</span></td>
                                    <td class="!whitespace-normal">{{ \App\Models\FormOption::display($p->option, $p->other_text) }}
                                        @if ($p->kind === 'dt' && $p->option)<span class="text-[11.5px] ml-1" style="color:var(--muted)">· {{ $p->option->categoryLabel() }}</span>@endif
                                    </td>
                                    <td class="num">{{ $n($p->minutes) }}</td>
                                </tr>
                                {{-- downtime panjang: root cause, tindakan perbaikan, PIC, status & foto --}}
                                @if ($p->hasFollowUp())
                                    <tr>
                                        <td></td>
                                        <td colspan="2" class="!whitespace-normal">
                                            <div class="grid sm:grid-cols-2 gap-x-4 gap-y-1.5 text-[13px]">
                                                <div><span class="text-[11.5px] block" style="color:var(--muted)">Problem / root cause</span>{{ $p->root_cause }}</div>
                                                <div><span class="text-[11.5px] block" style="color:var(--muted)">Tindakan perbaikan</span>{{ $p->corrective_action }}</div>
                                                <div><span class="text-[11.5px] block" style="color:var(--muted)">PIC</span>{{ $p->pic }}</div>
                                                <div><span class="text-[11.5px] block" style="color:var(--muted)">Status</span><span class="chip {{ $p->status === 'close' ? 'chip-ok' : 'chip-crit' }}">{{ $p->statusLabel() }}</span></div>
                                            </div>
                                            @if ($p->attachments->isNotEmpty())
                                                <div class="mt-2">@include('forms._gallery', ['photos' => $p->attachments])</div>
                                            @endif
                                        </td>
                                    </tr>
                                @endif
                            @endforeach
                            <tr><td colspan="2" style="color:var(--muted)">Total set up {{ $setup->sum('minutes') }} mnt · Bongkar {{ $bongkar->sum('minutes') }} mnt · DT {{ $dt->sum('minutes') }} mnt</td><td class="num font-semibold">{{ $it->problems->sum('minutes') }}</td></tr>
                            </tbody>
                        </table>
                    @endif
                </div>

                @if ($it->note)
                    <div><div class="label">Keterangan</div><div class="text-[13.5px]">{{ $it->note }}</div></div>
                @endif
                <div>
                    <div class="label">Dokumentasi foto</div>
                    @include('forms._gallery', ['photos' => $it->attachments])
                </div>
            </div>
        </div>
    @endforeach

    @if (auth()->user()->role !== 'karu')

        @include('forms._history')

    @endif

    <a href="{{ route('forms.production.area', [$form->form_date->toDateString(), $form->area_id ?? \App\Http\Controllers\ProductionFormController::NO_AREA]) }}" class="btn"><x-icon name="arrow-left" :size="16" />Kembali</a>
</div>
</x-layouts.app>
