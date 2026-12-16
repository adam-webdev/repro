<x-layouts.app :title="$form ? 'Edit Form Daily Supervisor' : 'Isi Form Daily Supervisor'">
@php
    $areas = \App\Models\Area::orderBy('name')->get(['id', 'name']);
    // dari kartu area (atau edit form ber-area): area dikunci, dropdown area tidak ditampilkan
    $fixedArea = $areas->firstWhere('id', $form ? $form->area_id : ($defaults['area_id'] ?? null));
    $cfg = [
        'config' => $config,
        'payload' => $payload,
        'today' => now()->toDateString(),
        'action' => $form ? route('forms.evaluation.update', $form) : route('forms.evaluation.store'),
        'method' => $form ? 'PUT' : 'POST',
        'uploadUrl' => route('attachments.store'),
        'scheduleUrl' => route('schedules.search'),
        'karu' => \App\Services\KaruFormService::headerContext(auth()->user(), $form),
        'defaults' => $defaults ?? null,
        'fixedAreaId' => $fixedArea?->id,
    ];
    // Kolom ukur mengikuti lembar PDR/PP/13: OD (D1–D4), Tebal, Tinggi IB (boleh minus), Panjang (P1–P3).
    // Angka boleh diketik pakai koma, maksimal 2 angka di belakang koma.
    // P2 & P3 opsional, kolom lain wajib (bertanda *).
    $measures = [['d1', 'D1 *'], ['d2', 'D2 *'], ['d3', 'D3 *'], ['d4', 'D4 *'], ['thickness_mm', 'Tebal *'], ['ib_height_mm', 'Tinggi IB *'], ['p1', 'P1 *'], ['p2', 'P2'], ['p3', 'P3']];
@endphp
<div class="karu max-w-[1400px] mx-auto space-y-4" x-data="evaluationForm(@js($cfg))" x-effect="syncArea()">
    <div class="text-[12.5px] px-1" style="color:var(--muted)">Form Daily Supervisor Kepala Regu Area · PDR/PP/13 · diisi saat ada masalah atau sewaktu-waktu.</div>

    <div class="max-w-3xl">
        @include('forms._header', ['form' => $form, 'areas' => $areas, 'areaMachines' => true, 'fixedArea' => $fixedArea])
    </div>

    <div class="card overflow-hidden">
        <div class="card-pad !py-3 flex flex-wrap items-center justify-between gap-2 border-b" style="border-color:var(--border)">
            <div>
                <div class="card-title">Detail pengecekan</div>
                <div class="card-sub">Satu baris = satu jam cek / mesin. Centang yang sesuai, sama seperti di lembar kertas.</div>
                <div class="text-[12.5px] mt-1 flex items-center gap-1.5" style="color:var(--ink-2)"><x-icon name="info" :size="14" /><span><b>Kolom bertanda * wajib diisi.</b> Jam cek terisi jam sekarang (WIB), ubah bila pengecekan dilakukan di jam lain. Angka ukur boleh pakai koma, maks. 2 angka di belakang koma (mis. 28,12); Tinggi IB boleh minus. P2 &amp; P3 opsional. <b>Mesin EXSW</b> otomatis memakai check sheet CS MTM: cukup isi jam cek, customer, size dan check sheet (1 hasil ukur per titik item 1–10 wajib; Judge OK / NG terisi otomatis dari batas toleransi, NG merah bila di luar batas); jig, visual, kepatuhan, actual cutting, problem &amp; foto tidak dipakai. <b>Pengecekan visual pipa</b> wajib dicentang di setiap baris dan wajib foto langsung dengan kamera; foto lain opsional. Jika tidak ada masalah, tulis "Tidak ada" di Problem.</span></div>
            </div>
        </div>

        {{-- HP / tablet: satu pengecekan = satu kartu, kolom disusun ke bawah --}}
        <div class="lg:hidden divide-y" style="border-color:var(--border)">
            <template x-for="(c, i) in f.checks" :key="i">
                <div :id="'check-' + i" class="p-4 space-y-4" :style="hasErr('checks.' + i) && 'background:color-mix(in srgb, var(--st-crit) 5%, var(--surface))'">
                    <div class="flex items-center gap-3">
                        <span class="grid place-items-center w-8 h-8 rounded-full text-[13px] font-semibold shrink-0" style="background:var(--surface-2)" x-text="i + 1"></span>
                        <span class="min-w-0 flex-1 text-[14px] font-semibold truncate" x-text="summary(c)"></span>
                        <button type="button" class="icon-btn" style="color:var(--st-crit)" x-show="f.checks.length > 1" @click="removeCheck(i)" :aria-label="'Hapus pengecekan #' + (i + 1)">
                            <x-icon name="trash-2" :size="16" />
                        </button>
                    </div>
                    <div class="grid grid-cols-2 gap-3">
                        <div class="min-w-0">
                            <span class="label">Jam cek (WIB) *</span>
                            <input type="time" class="input tabular-nums" x-model="c.check_time" @input="c.auto_time = false" :class="err(`checks.${i}.check_time`) && 'is-invalid'" :data-error="err(`checks.${i}.check_time`) ? 1 : null">
                            <span class="field-err" x-text="err(`checks.${i}.check_time`)"></span>
                        </div>
                        <div class="block min-w-0">
                            <span class="label">Mesin *</span>
                            @include('forms._machine_search', ['model' => 'c.machine_id', 'list' => 'machinesFor()', 'error' => '`checks.${i}.machine_id`'])
                            <span class="field-err" x-text="err(`checks.${i}.machine_id`)"></span>
                        </div>
                        <div class="block min-w-0 col-span-2 sm:col-span-1">
                            <span class="label">Customer * <span class="font-normal" style="color:var(--muted)">(cari No. PRO / customer di schedule)</span></span>
                            @include('forms._schedule_search', ['target' => 'c', 'display' => 'c.customer', 'empty' => 'Cari No. PRO / customer', 'error' => '`checks.${i}.customer`', 'manual' => 'customer'])
                            <span class="block text-[12px] mt-1" style="color:var(--muted)" x-show="c.schedule" x-cloak x-text="c.schedule ? 'PRO ' + c.schedule.order_no + ' · schedule ' + scheduleDay(c.schedule.date) + (c.schedule.last ? ' · ' + scheduleLast(c.schedule.last) : '') : ''"></span>
                            <span class="field-err" x-text="err(`checks.${i}.customer`)"></span>
                        </div>
                        <label class="block min-w-0 col-span-2 sm:col-span-1">
                            <span class="label">Size / dimensi *</span>
                            <input class="input" x-model="c.dimension" placeholder="Ø10 × 1,3 × 862" :class="err(`checks.${i}.dimension`) && 'is-invalid'" :data-error="err(`checks.${i}.dimension`) ? 1 : null">
                            <span class="field-err" x-text="err(`checks.${i}.dimension`)"></span>
                        </label>
                    </div>
                    <div x-show="isCs(c)" x-cloak>@include('forms.evaluation._cs_mtm')</div>
                    <div x-show="!isCs(c)">
                        <div class="text-[12px] font-semibold uppercase tracking-wider mb-2" style="color:var(--muted)">Pengecekan aktual (mm)</div>
                        <div class="grid grid-cols-3 sm:grid-cols-4 gap-2">
                            @foreach ($measures as [$k, $l])
                                <label class="block min-w-0">
                                    <span class="label">{{ $l }}</span>
                                    <input type="text" inputmode="{{ $k === 'ib_height_mm' ? 'text' : 'decimal' }}" class="input" x-model="c.{{ $k }}" @input="c.{{ $k }} = cleanDecimal($event.target.value, {{ $k === 'ib_height_mm' ? 'true' : 'false' }}); $event.target.value = c.{{ $k }}"
                                           placeholder="{{ $k === 'ib_height_mm' ? '0,00 / -0,00' : '0,00' }}"
                                           :class="err(`checks.${i}.{{ $k }}`) && 'is-invalid'" :data-error="err(`checks.${i}.{{ $k }}`) ? 1 : null">
                                    <span class="field-err" x-text="err(`checks.${i}.{{ $k }}`)"></span>
                                </label>
                            @endforeach
                        </div>
                    </div>
                    <div class="grid grid-cols-2 gap-3" x-show="!isCs(c)">
                        <div class="min-w-0"><span class="label">Jig * <span class="font-normal" style="color:var(--muted)">(boleh lebih dari 1)</span></span>@include('forms.evaluation._jigs')</div>
                        <div class="min-w-0"><span class="label">Visual *</span>@include('forms.evaluation._ticks', ['g' => 'visual', 'l' => 'Visual'])</div>
                    </div>
                    <label class="block" x-show="!isCs(c)">
                        <span class="label">Actual cutting (pcs) *</span>
                        <input type="number" inputmode="numeric" min="0" class="input" x-model="c.actual_cutting" :class="err(`checks.${i}.actual_cutting`) && 'is-invalid'" :data-error="err(`checks.${i}.actual_cutting`) ? 1 : null">
                        <span class="field-err" x-text="err(`checks.${i}.actual_cutting`)"></span>
                    </label>
                    <div x-show="!isCs(c)"><span class="label">Kontrol kepatuhan *</span>@include('forms.evaluation._ticks_multi')</div>
                    <label class="block" x-show="!isCs(c)">
                        <span class="label">Problem / keterangan *</span>
                        <textarea class="input" rows="3" x-model="c.problem" placeholder="Temuan / keterangan, atau &quot;Tidak ada&quot;"
                                  :class="err(`checks.${i}.problem`) && 'is-invalid'" :data-error="err(`checks.${i}.problem`) ? 1 : null"></textarea>
                        <span class="field-err" x-text="err(`checks.${i}.problem`)"></span>
                    </label>
                    <div x-show="!isCs(c)">
                        <span class="label">Evidence foto (opsional)</span>
                        @include('forms.evaluation._photo_strip', ['key' => 'photos'])
                        <span class="field-err" x-text="err(`checks.${i}.attachments`)"></span>
                    </div>
                </div>
            </template>
        </div>

        <div class="sheet-scroll hidden lg:block">
            <table class="sheet">
                <thead>
                    <tr>
                        <th rowspan="2" class="sheet-sticky w-[124px]">Jam cek *<br><span class="font-normal">(WIB)</span></th>
                        <th rowspan="2" class="min-w-[124px]">Mesin *</th>
                        <th rowspan="2" class="min-w-[190px]">Customer &amp; dimensi *</th>
                        <th colspan="{{ count($measures) }}" class="sheet-group">Pengecekan aktual (mm)</th>
                        <th rowspan="2" class="min-w-[170px]">Jig *<br><span class="font-normal">(boleh lebih dari 1)</span></th>
                        <th rowspan="2" class="min-w-[140px]">Visual *</th>
                        <th rowspan="2" class="w-[92px]">Actual cutting<br><span class="font-normal">(pcs) *</span></th>
                        <th rowspan="2" class="min-w-[230px]">Kontrol kepatuhan *</th>
                        <th rowspan="2" class="min-w-[220px]">Problem / keterangan *</th>
                        <th rowspan="2" class="min-w-[170px]">Evidence foto<br><span class="font-normal">(opsional)</span></th>
                        <th rowspan="2" class="w-[52px]"><span class="sr-only">Aksi</span></th>
                    </tr>
                    <tr>
                        @foreach ($measures as [$k, $l])
                            <th class="sheet-sub w-[68px]">{{ $l }}</th>
                        @endforeach
                    </tr>
                </thead>
                <template x-for="(c, i) in f.checks" :key="i">
                    <tbody>
                        <tr :id="'check-row-' + i" :class="hasErr('checks.' + i) && 'has-err'">
                            {{-- jam cek + nomor baris (kolom ini tetap terlihat saat digeser) --}}
                            <td class="sheet-sticky">
                                <div class="text-[11px] font-semibold mb-1" style="color:var(--muted)" x-text="'#' + (i + 1)"></div>
                                <input type="time" class="input sheet-num w-[104px] !px-1.5" x-model="c.check_time" @input="c.auto_time = false" aria-label="Jam cek"
                                       :class="err(`checks.${i}.check_time`) && 'is-invalid'" :data-error="err(`checks.${i}.check_time`) ? 1 : null" :title="err(`checks.${i}.check_time`)">
                            </td>
                            <td>
                                @include('forms._machine_search', ['model' => 'c.machine_id', 'list' => 'machinesFor()', 'error' => '`checks.${i}.machine_id`'])
                                <span class="field-err" x-text="err(`checks.${i}.machine_id`)"></span>
                            </td>
                            <td>
                                <div class="space-y-1.5">
                                    <div class="sheet-pre"><span>Cust</span>@include('forms._schedule_search', ['target' => 'c', 'display' => 'c.customer', 'empty' => 'Cari PRO / customer', 'error' => '`checks.${i}.customer`', 'manual' => 'customer'])</div>
                                    <label class="sheet-pre"><span>Size</span><input class="input" x-model="c.dimension" placeholder="Ø10 × 1,3 × 862"
                                        :class="err(`checks.${i}.dimension`) && 'is-invalid'" :data-error="err(`checks.${i}.dimension`) ? 1 : null" :title="err(`checks.${i}.dimension`)"></label>
                                </div>
                            </td>
                            @foreach ($measures as [$k, $l])
                                <td>
                                    {{-- mesin EXSW: hasil ukur diisi di check sheet CS MTM di baris bawah --}}
                                    <span class="block w-[64px] text-center text-[12px] pt-2.5" style="color:var(--muted)" x-show="isCs(c)" x-cloak>{{ $loop->first ? 'CS MTM ↓' : '–' }}</span>
                                    <input type="text" inputmode="{{ $k === 'ib_height_mm' ? 'text' : 'decimal' }}" class="input sheet-num w-[64px]" x-model="c.{{ $k }}" aria-label="{{ rtrim($l, ' *') }}" x-show="!isCs(c)"
                                           @input="c.{{ $k }} = cleanDecimal($event.target.value, {{ $k === 'ib_height_mm' ? 'true' : 'false' }}); $event.target.value = c.{{ $k }}"
                                           :class="err(`checks.${i}.{{ $k }}`) && 'is-invalid'" :data-error="err(`checks.${i}.{{ $k }}`) ? 1 : null"
                                           :title="err(`checks.${i}.{{ $k }}`)">
                                </td>
                            @endforeach
                            <td><span class="block text-center pt-2.5" style="color:var(--muted)" x-show="isCs(c)" x-cloak>–</span><div x-show="!isCs(c)">@include('forms.evaluation._jigs')</div></td>
                            <td><span class="block text-center pt-2.5" style="color:var(--muted)" x-show="isCs(c)" x-cloak>–</span><div x-show="!isCs(c)">@include('forms.evaluation._ticks', ['g' => 'visual', 'l' => 'Visual'])</div></td>
                            <td>
                                <span class="block text-center pt-2.5" style="color:var(--muted)" x-show="isCs(c)" x-cloak>–</span>
                                <input type="number" inputmode="numeric" min="0" class="input sheet-num w-[80px]" x-model="c.actual_cutting" aria-label="Actual cutting" x-show="!isCs(c)"
                                       :class="err(`checks.${i}.actual_cutting`) && 'is-invalid'" :data-error="err(`checks.${i}.actual_cutting`) ? 1 : null" :title="err(`checks.${i}.actual_cutting`)">
                            </td>
                            <td><span class="block text-center pt-2.5" style="color:var(--muted)" x-show="isCs(c)" x-cloak>–</span><div x-show="!isCs(c)">@include('forms.evaluation._ticks_multi')</div></td>
                            <td>
                                <span class="block text-center pt-2.5" style="color:var(--muted)" x-show="isCs(c)" x-cloak>–</span>
                                <textarea class="input sheet-note" rows="3" x-show="!isCs(c)" x-model="c.problem" placeholder="Temuan / keterangan, atau &quot;Tidak ada&quot;" aria-label="Problem / keterangan"
                                          :class="err(`checks.${i}.problem`) && 'is-invalid'" :data-error="err(`checks.${i}.problem`) ? 1 : null"></textarea>
                                <span class="field-err" x-text="err(`checks.${i}.problem`)"></span>
                            </td>
                            <td>
                                <span class="block text-center pt-2.5" style="color:var(--muted)" x-show="isCs(c)" x-cloak>–</span>
                                <div x-show="!isCs(c)">@include('forms.evaluation._photo_strip', ['key' => 'photos'])</div>
                                <span class="field-err" :data-error="err(`checks.${i}.attachments`) ? 1 : null" x-text="err(`checks.${i}.attachments`)"></span>
                            </td>
                            <td class="text-center">
                                <button type="button" class="icon-btn" style="color:var(--st-crit)" x-show="f.checks.length > 1" @click="removeCheck(i)" :aria-label="'Hapus baris #' + (i + 1)">
                                    <x-icon name="trash-2" :size="16" />
                                </button>
                            </td>
                        </tr>
                        <tr x-show="isCs(c)" x-cloak :class="hasErr('checks.' + i + '.check_sheet') && 'has-err'">
                            <td class="sheet-sticky"><span class="text-[11px] font-semibold" style="color:var(--muted)" x-text="'#' + (i + 1)"></span></td>
                            <td colspan="{{ count($measures) + 10 }}">
                                <div class="sticky left-[140px] w-max">@include('forms.evaluation._cs_mtm')</div>
                            </td>
                        </tr>
                    </tbody>
                </template>
            </table>
        </div>

        <div class="card-pad !py-3 border-t" style="border-color:var(--border)">
            <button type="button" class="btn w-full sm:w-auto" style="border-style:dashed" @click="addCheck()"><x-icon name="plus" :size="16" />Tambah baris pengecekan</button>
            <p class="text-[12px] mt-2" style="color:var(--muted)">Baris baru otomatis memakai mesin, customer &amp; size dari baris sebelumnya. Jam cek terisi jam sekarang (WIB) dan bisa diubah.</p>
        </div>
    </div>

    <div class="sticky-bar -mx-4 lg:-mx-6 px-4 lg:px-6 py-3 flex flex-wrap items-center gap-x-3 gap-y-2">
        <span class="text-[13px] flex-1 min-w-[150px]" :style="message && 'color:var(--bad)'"
              x-text="message || (uploading ? `Mengunggah ${uploading} foto…` : `${f.checks.length} baris pengecekan`)"></span>
        <a href="{{ $form ? route('forms.evaluation.show', $form) : route('forms.evaluation.index') }}" class="btn">Batal</a>
        <button type="button" class="btn btn-primary !px-6" :disabled="saving || uploading > 0" @click="save()">
            <span x-show="!saving">Simpan</span><span x-show="saving" x-cloak>Menyimpan…</span>
        </button>
    </div>
</div>
</x-layouts.app>
