{{--
    Tabel baca pengecekan Packing / Repair, susunan kolom mengikuti lembar PDR/PP/14.
    $checks  : koleksi PackingCheck (relasi customer, packaging, repairType, options, attachments, pipePhotos)
    $isRepair: kolom hasil repair, NCR, jenis defect, alat bantu & requesting departemen, tanpa Tinggi IB / packaging
    $sheet   : true = lembar gabungan (kolom karu & tombol aksi per pengecekan)
--}}
@php
    $dec = fn ($v) => \App\Models\PackingCheck::decimal($v) ?? '–';
    $measures = array_merge([['od_mm', 'OD'], ['thickness_mm', 'Tebal']], $isRepair ? [] : [['ib_height_mm', 'Tinggi IB']], [['l1', 'Ln1'], ['l2', 'Ln2'], ['l3', 'Ln3']]);
    $user = auth()->user();
@endphp
<div class="sheet-scroll">
    <table class="sheet sheet-read">
        <thead>
            <tr>
                <th rowspan="2" class="sheet-sticky">Jam cek</th>
                @if ($sheet)<th rowspan="2" class="min-w-[130px]">Karu</th>@endif
                <th rowspan="2" class="min-w-[130px]">Nama MP</th>
                <th rowspan="2" class="min-w-[190px]">{{ $isRepair ? 'PRO · NCR' : 'PRO' }} · customer &amp; size</th>
                <th colspan="{{ count($measures) }}" class="sheet-group">Pengecekan aktual dimensi (mm)</th>
                <th rowspan="2">{{ $isRepair ? 'Hasil repair' : 'Hasil pack' }}<br><span class="font-normal">(pcs)</span></th>
                <th rowspan="2" class="min-w-[170px]">{{ $isRepair ? 'Defect · alat bantu · req. departemen' : 'Packaging (jenis & kondisi) · jenis packing' }}</th>
                @unless ($isRepair)<th rowspan="2" class="min-w-[150px]">Kesesuaian proses<br><span class="font-normal">terhadap STD</span></th>@endunless
                <th rowspan="2" class="min-w-[200px]">Kontrol kepatuhan</th>
                <th rowspan="2" class="min-w-[220px]">Keterangan</th>
                <th rowspan="2" class="min-w-[130px]">Foto</th>
                @if ($sheet)<th rowspan="2"><span class="sr-only">Aksi</span></th>@endif
            </tr>
            <tr>
                @foreach ($measures as [$k, $l])
                    <th class="sheet-sub min-w-[64px]">{{ $l }}</th>
                @endforeach
            </tr>
        </thead>
        <tbody>
            @foreach ($checks as $i => $c)
                <tr @class(['has-err' => $c->hasNonconformity()])>
                    <td class="sheet-sticky">
                        <div class="text-[11px] font-semibold" style="color:var(--muted)">#{{ $sheet ? $i + 1 : $c->seq }}</div>
                        <div class="font-semibold tabular-nums">{{ $c->check_time ? substr($c->check_time, 0, 5) : '–' }}</div>
                    </td>
                    @if ($sheet)
                        <td>
                            <div class="font-medium">{{ $c->form->user?->name ?? '–' }}</div>
                            @if ($sub = $c->form->substituteLabel())<span class="chip chip-warn !text-[11px] mt-0.5">{{ $sub }}</span>@endif
                            @if ($c->form->batch)<div class="text-[11.5px]" style="color:var(--ink-2)">Batch: {{ $c->form->batch }}</div>@endif
                            {{-- form lama (sebelum isian Batch) menyimpan nama operator --}}
                            @if ($c->form->operator_name)<div class="text-[11.5px]" style="color:var(--ink-2)">Operator: {{ $c->form->operator_name }}</div>@endif
                            <div class="text-[11.5px]" style="color:var(--muted)">Shift {{ $c->form->shift }} · {{ $c->form->areaLabel() }}</div>
                        </td>
                    @endif
                    <td>
                        @foreach ($c->manpowerNames() as $name)<div>{{ $name }}</div>@endforeach
                    </td>
                    <td>
                        <div class="sheet-pre"><span>PRO</span><b>{{ $c->order_no ?: '–' }}</b></div>
                        @if ($isRepair)<div class="sheet-pre mt-1"><span>NCR</span>{{ $c->ncr_no ?: '–' }}</div>@endif
                        <div class="sheet-pre mt-1"><span>Cust</span>@if ($c->customer && $user->hasRole('produksi'))<a href="{{ route('customers.show', $c->customer) }}" class="underline underline-offset-2">{{ $c->customer->name }}</a>@else{{ $c->customer?->name ?? '–' }}@endif</div>
                        <div class="sheet-pre mt-1"><span>Size</span>{{ $c->dimension ?: '–' }}</div>
                    </td>
                    @foreach ($measures as [$k, $l])
                        <td class="text-right tabular-nums">{{ $dec($c->{$k}) }}</td>
                    @endforeach
                    <td class="text-right tabular-nums">{{ $c->output_qty !== null ? number_format($c->output_qty, 0, ',', '.') : '–' }}</td>
                    <td>
                        @if ($isRepair)
                            <div class="sheet-pre"><span>Defect</span><b>{{ $c->defectText() ?? '–' }}</b></div>
                            <div class="sheet-pre mt-1"><span>Alat</span>{{ $c->toolText() ?? '–' }}</div>
                            <div class="text-[11.5px] mt-1.5" style="color:var(--muted)">Req. departemen</div>
                            <div>{{ $c->departmentText() ?? '–' }}</div>
                        @else
                            <div class="font-medium">{{ $c->packagingText() ?? '–' }}</div>
                            @if ($c->packaging_ok !== null)
                                <span class="conform {{ $c->packaging_ok ? 'ok' : 'ng' }} mt-0.5"><x-icon :name="$c->packaging_ok ? 'check' : 'x'" :size="13" :stroke="3" />Kondisi {{ $c->packagingConditionText() }}</span>
                            @endif
                            @foreach ($c->packingTypes() as $o)
                                <div class="tick-read on mt-1"><span class="tick-box"><x-icon name="check" :size="12" :stroke="3" /></span>{{ $o->label }}</div>
                            @endforeach
                        @endif
                    </td>
                    @unless ($isRepair)
                    <td>
                        @foreach (['IK' => $c->ik_ok, 'PS' => $c->ps_ok] as $label => $ok)
                            <div class="flex items-center gap-1.5 {{ $loop->first ? '' : 'mt-1' }}">
                                <span class="w-6 text-[12px] font-semibold" style="color:var(--muted)">{{ $label }}</span>
                                @if ($ok === null)
                                    <span>–</span>
                                @else
                                    <span class="conform {{ $ok ? 'ok' : 'ng' }}"><x-icon :name="$ok ? 'check' : 'x'" :size="13" :stroke="3" />{{ $ok ? 'Sesuai' : 'Tidak sesuai' }}</span>
                                @endif
                            </div>
                        @endforeach
                    </td>
                    @endunless
                    <td>
                        <ul class="space-y-1">
                            @foreach ($c->compliances() as $o)
                                <li class="tick-read on"><span class="tick-box"><x-icon name="check" :size="12" :stroke="3" /></span>{{ $o->label }}</li>
                            @endforeach
                            @if ($c->compliance_other)
                                <li class="tick-read on"><span class="tick-box"><x-icon name="check" :size="12" :stroke="3" /></span>Lainnya: {{ $c->compliance_other }}</li>
                            @endif
                        </ul>
                        @if ($c->pipePhotos->isNotEmpty() || $c->pipe_photo_url)
                            <div class="mt-2 space-y-1.5">
                                <div class="text-[11.5px] font-semibold" style="color:var(--muted)">Foto visual pipa</div>
                                @if ($c->pipePhotos->isNotEmpty())@include('forms._gallery', ['photos' => $c->pipePhotos])@endif
                                @if ($c->pipe_photo_url)
                                    <a href="{{ $c->pipe_photo_url }}" target="_blank" rel="noopener noreferrer" class="inline-flex items-center gap-1 text-[12.5px] underline underline-offset-2 break-all"><x-icon name="link" :size="13" />Buka link gambar</a>
                                @endif
                            </div>
                        @endif
                    </td>
                    <td class="whitespace-pre-line">{{ $c->problem ?: '–' }}</td>
                    <td>@include('forms._gallery', ['photos' => $c->attachments])</td>
                    @if ($sheet)
                        <td class="whitespace-nowrap">
                            <div class="flex flex-col gap-1.5">
                                @if ($user->role !== 'karu' || $c->form->user_id === $user->id)
                                    <a href="{{ route('forms.packing.show', $c->form) }}" class="btn !h-8">Detail</a>
                                @endif
                                @if (\App\Services\KaruFormService::canEdit($user, $c->form))
                                    <a href="{{ route('forms.packing.edit', $c->form) }}" class="btn !h-8">Edit</a>
                                    <form method="POST" action="{{ route('forms.packing.check.destroy', $c) }}" x-data
                                          data-confirm="Hapus pengecekan jam {{ $c->check_time ? substr($c->check_time, 0, 5) : '' }} PRO {{ $c->order_no }}? Riwayatnya tetap tersimpan." @submit="if (!confirm($el.dataset.confirm)) $event.preventDefault()">
                                        @csrf @method('DELETE')
                                        <button class="btn btn-danger !h-8 w-full">Hapus</button>
                                    </form>
                                @endif
                            </div>
                        </td>
                    @endif
                </tr>
            @endforeach
        </tbody>
    </table>
</div>
