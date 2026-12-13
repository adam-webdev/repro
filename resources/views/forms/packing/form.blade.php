@php
    $isRepair = $kind === 'repair';
    $kindLabel = \App\Models\PackingForm::KINDS[$kind];
    $cfg = [
        'config' => $config,
        'payload' => $payload,
        'today' => now()->toDateString(),
        'action' => $form ? route('forms.packing.update', $form) : route('forms.packing.store', $kind),
        'method' => $form ? 'PUT' : 'POST',
        'uploadUrl' => route('attachments.store'),
        'scheduleUrl' => route('schedules.search'),
        'karu' => \App\Services\KaruFormService::headerContext(auth()->user(), $form),
        'defaults' => $defaults ?? null,
    ];
    // Kolom ukur mengikuti lembar PDR/PP/14: OD, Tebal, Tinggi IB (packing saja, boleh kosong), Panjang Ln1–Ln3.
    $measures = array_merge([['od_mm', 'OD'], ['thickness_mm', 'Tebal']], $isRepair ? [] : [['ib_height_mm', 'Tinggi IB']], [['l1', 'Ln1'], ['l2', 'Ln2'], ['l3', 'Ln3']]);
    $output = $isRepair ? 'Actual hasil repair' : 'Actual hasil pack';
@endphp
<x-layouts.app :title="($form ? 'Edit Form ' : 'Isi Form ').$kindLabel">
<div class="karu max-w-5xl mx-auto space-y-4" x-data="packingForm(@js($cfg))">
    <div class="text-[12.5px] px-1" style="color:var(--muted)">Daily Supervisory Control Kepala Regu Marking {{ $kindLabel }} · PDR/PP/14</div>

    @include('forms._header', ['form' => $form, 'areas' => \App\Models\Area::orderBy('name')->get(['id', 'name']), 'packingAreas' => \App\Models\PackingForm::AREAS, 'packingAreaLabel' => 'Area '.strtolower($kindLabel)])


    <div class="card card-pad !py-3 text-[12.5px] flex items-start gap-1.5" style="color:var(--ink-2)">
        <x-icon name="info" :size="14" class="mt-0.5 shrink-0" />
        <span>
            <b>Kolom bertanda * wajib diisi.</b> Jam cek terisi jam sekarang (WIB), bisa diubah.
            Angka ukur boleh pakai koma, maks. 2 angka di belakang koma (mis. 28,12).
            @if ($isRepair)
                Nama MP boleh lebih dari satu (maks. 6 orang). No. NCR wajib, No. PRO opsional.
                Jenis problem / defect bisa dicari; bila tidak ada di daftar pilih <b>Lain-lain</b> lalu tulis. Alat bantu boleh dicentang lebih dari satu.
            @else
                Tinggi IB boleh dikosongkan (tercetak "-"). Kondisi packaging NG ditandai merah.
            @endif
            <b>Pengecekan visual pipa</b> wajib dicentang di setiap baris dan wajib foto langsung dengan kamera; foto lain opsional.
        </span>
    </div>

    <template x-for="(c, i) in f.checks" :key="i">
        <div :id="'check-' + i" class="card overflow-hidden" :style="hasErr('checks.' + i) && 'border-color:var(--st-crit)'">
            <div class="card-pad !py-3 flex items-center gap-3 border-b" style="border-color:var(--border)">
                <span class="grid place-items-center w-8 h-8 rounded-full text-[13px] font-semibold shrink-0" style="background:var(--surface-2)" x-text="i + 1"></span>
                <span class="min-w-0 flex-1 text-[14px] font-semibold truncate" x-text="summary(c)"></span>
                <span class="chip chip-crit" x-show="c.ik_ok === false || c.ps_ok === false" x-cloak>Tidak sesuai</span>
                <span class="chip chip-crit" x-show="c.packaging_ok === false" x-cloak>Packaging NG</span>
                <button type="button" class="icon-btn" style="color:var(--st-crit)" x-show="f.checks.length > 1" @click="removeCheck(i)" :aria-label="'Hapus pengecekan #' + (i + 1)">
                    <x-icon name="trash-2" :size="16" />
                </button>
            </div>

            <div class="card-pad space-y-5">
                {{-- identitas pengecekan --}}
                <div class="grid grid-cols-2 {{ $isRepair ? 'lg:grid-cols-5' : 'lg:grid-cols-4' }} gap-3">
                    <label class="block min-w-0">
                        <span class="label">Jam cek (WIB) *</span>
                        <input type="time" class="input" x-model="c.check_time" @input="c.auto_time = false" :class="err(`checks.${i}.check_time`) && 'is-invalid'" :data-error="err(`checks.${i}.check_time`) ? 1 : null">
                        <span class="field-err" x-text="err(`checks.${i}.check_time`)"></span>
                    </label>
                    <label class="block min-w-0">
                        <span class="label">No. PRO @if ($isRepair)<span class="font-normal" style="color:var(--muted)">(opsional)</span>@else*@endif</span>
                        <input class="input" x-model="c.order_no" inputmode="numeric" maxlength="20" placeholder="mis. 408894" @input="c.order_no = $event.target.value.replace(/\D+/g, ''); $event.target.value = c.order_no" :class="err(`checks.${i}.order_no`) && 'is-invalid'" :data-error="err(`checks.${i}.order_no`) ? 1 : null">
                        <span class="field-err" x-text="err(`checks.${i}.order_no`)"></span>
                    </label>
                    @if ($isRepair)
                        <label class="block min-w-0">
                            <span class="label">No. NCR *</span>
                            <input class="input" x-model="c.ncr_no" maxlength="30" placeholder="No. NCR" :class="err(`checks.${i}.ncr_no`) && 'is-invalid'" :data-error="err(`checks.${i}.ncr_no`) ? 1 : null">
                            <span class="field-err" x-text="err(`checks.${i}.ncr_no`)"></span>
                        </label>
                    @endif
                    <div class="block min-w-0">
                        <span class="label">Customer * <span class="font-normal" style="color:var(--muted)">(cari PRO / customer)</span></span>
                        @include('forms._schedule_search', ['target' => 'c', 'display' => 'c.customer', 'empty' => 'Cari No. PRO / customer', 'error' => '`checks.${i}.customer`', 'manual' => 'customer', 'closed' => true])
                        <span class="field-err" x-text="err(`checks.${i}.customer`)"></span>
                    </div>
                    <label class="block min-w-0">
                        <span class="label">Size *</span>
                        <input class="input" x-model="c.dimension" placeholder="Ø10 × 1,3 × 862" :class="err(`checks.${i}.dimension`) && 'is-invalid'" :data-error="err(`checks.${i}.dimension`) ? 1 : null">
                        <span class="field-err" x-text="err(`checks.${i}.dimension`)"></span>
                    </label>
                </div>

                {{-- nama MP: packing 1 orang, repair 1–6 orang --}}
                <div>
                    <span class="label">Nama MP *@if ($isRepair) <span class="font-normal" style="color:var(--muted)">(1–{{ \App\Models\PackingForm::MAX_MANPOWER['repair'] }} orang)</span>@endif</span>
                    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-2">
                        <template x-for="(mp, k) in c.manpower" :key="k">
                            <div class="flex items-center gap-1.5">
                                <input class="input flex-1 min-w-0" x-model="c.manpower[k]" maxlength="80" :placeholder="'Nama MP' + (c.manpower.length > 1 ? ' ' + (k + 1) : '')"
                                       :class="(err(`checks.${i}.manpower`) || err(`checks.${i}.manpower.${k}`)) && 'is-invalid'" :data-error="err(`checks.${i}.manpower`) ? 1 : null">
                                <button type="button" class="icon-btn shrink-0" x-show="c.manpower.length > 1" @click="c.manpower.splice(k, 1)" :aria-label="'Hapus MP ' + (k + 1)"><x-icon name="x" :size="15" /></button>
                            </div>
                        </template>
                        @if ($isRepair)
                            <button type="button" class="btn" style="border-style:dashed" x-show="c.manpower.length < cfg.maxManpower" @click="c.manpower.push('')"><x-icon name="plus" :size="15" />Tambah MP</button>
                        @endif
                    </div>
                    <span class="field-err" x-text="err(`checks.${i}.manpower`) || c.manpower.map((_, k) => err(`checks.${i}.manpower.${k}`)).find(Boolean)"></span>
                </div>

                {{-- dimensi aktual --}}
                <div>
                    <div class="text-[12px] font-semibold uppercase tracking-wider mb-2" style="color:var(--muted)">Pengecekan aktual dimensi (mm) *</div>
                    <div class="grid grid-cols-3 {{ $isRepair ? 'sm:grid-cols-5' : 'sm:grid-cols-6' }} gap-2">
                        @foreach ($measures as [$k, $l])
                            <label class="block min-w-0">
                                <span class="label">{{ $l }}@if ($k === 'ib_height_mm') <span class="font-normal" style="color:var(--muted)">(boleh -)</span>@endif</span>
                                <input type="text" inputmode="{{ $k === 'ib_height_mm' ? 'text' : 'decimal' }}" class="input" x-model="c.{{ $k }}"
                                       @input="c.{{ $k }} = cleanDecimal($event.target.value, {{ $k === 'ib_height_mm' ? 'true' : 'false' }}); $event.target.value = c.{{ $k }}"
                                       placeholder="{{ $k === 'ib_height_mm' ? '-' : '0,00' }}"
                                       :class="err(`checks.${i}.{{ $k }}`) && 'is-invalid'" :data-error="err(`checks.${i}.{{ $k }}`) ? 1 : null">
                                <span class="field-err" x-text="err(`checks.${i}.{{ $k }}`)"></span>
                            </label>
                        @endforeach
                    </div>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
                    <label class="block">
                        <span class="label">{{ $output }} (pcs) *</span>
                        <input type="number" inputmode="numeric" min="0" class="input" x-model="c.output_qty" :class="err(`checks.${i}.output_qty`) && 'is-invalid'" :data-error="err(`checks.${i}.output_qty`) ? 1 : null">
                        <span class="field-err" x-text="err(`checks.${i}.output_qty`)"></span>
                    </label>
                    @if ($isRepair)
                        {{-- jenis defect: pilih dari daftar (bisa dicari); "Lain-lain" → tulis sendiri --}}
                        <div class="min-w-0">
                            <span class="label">Jenis problem / defect *</span>
                            @include('forms._text_search', ['model' => 'c.defect', 'list' => 'defectLabels()', 'error' => '`checks.${i}.defect`', 'what' => 'jenis problem', 'allowNew' => false])
                            <input class="input mt-1.5" x-show="isOtherDefect(c)" x-model="c.defect_other" maxlength="150" placeholder="Tulis jenis problem…" aria-label="Jenis problem lain-lain"
                                   :class="err(`checks.${i}.defect`) && 'is-invalid'">
                            <span class="field-err" x-text="err(`checks.${i}.defect`)"></span>
                        </div>
                        {{-- alat bantu: boleh centang lebih dari satu + Lain-lain --}}
                        <div class="min-w-0">
                            <span class="label">Alat bantu / bahan repair * <span class="font-normal" style="color:var(--muted)">(boleh lebih dari 1)</span></span>
                            <div class="grid grid-cols-2 gap-x-3 gap-y-1">
                                <template x-for="o in opts('repair_tool')" :key="o.id">
                                    <label class="tick">
                                        <input type="checkbox" :checked="c.tool_ids.map(String).includes(String(o.id))" @change="toggleTool(c, o.id, $event.target.checked)">
                                        <span x-text="o.label"></span>
                                    </label>
                                </template>
                                <label class="tick">
                                    <input type="checkbox" x-model="c.tool_other_on">
                                    <span>Lain-lain</span>
                                </label>
                            </div>
                            <input class="input !h-9 !text-[14px] mt-1" x-show="c.tool_other_on" x-model="c.tool_other" maxlength="150"
                                   placeholder="Tulis alat bantu / bahan…" aria-label="Alat bantu lain-lain">
                            <span class="field-err" :data-error="err(`checks.${i}.tool_ids`) ? 1 : null" x-text="err(`checks.${i}.tool_ids`)"></span>
                        </div>
                    @else
                        <div>
                            <span class="label">Jenis packaging *</span>
                            <select class="input" x-model="c.packaging_option_id" :class="err(`checks.${i}.packaging_option_id`) && 'is-invalid'" :data-error="err(`checks.${i}.packaging_option_id`) ? 1 : null">
                                <option value="">– Pilih jenis packaging –</option>
                                <template x-for="o in opts('packaging')" :key="o.id"><option :value="o.id" x-text="o.label" :selected="String(o.id) === String(c.packaging_option_id)"></option></template>
                                <option value="other">Lain-lain (isi manual)</option>
                            </select>
                            <input class="input mt-1.5" x-show="c.packaging_option_id === 'other'" x-model="c.packaging_other" maxlength="150" placeholder="Tulis jenis packaging…" aria-label="Jenis packaging lain-lain">
                            <span class="field-err" x-text="err(`checks.${i}.packaging_option_id`)"></span>
                        </div>
                        {{-- kondisi packaging: NG tampil merah --}}
                        <div>
                            <span class="label">Kondisi packaging *</span>
                            <div class="seg-lg" :data-error="err(`checks.${i}.packaging_ok`) ? 1 : null">
                                <button type="button" :class="c.packaging_ok === true && 'on conform-ok'" @click="c.packaging_ok = true">OK</button>
                                <button type="button" :class="c.packaging_ok === false && 'on conform-ng'" @click="c.packaging_ok = false">NG</button>
                            </div>
                            <span class="field-err" x-text="err(`checks.${i}.packaging_ok`)"></span>
                        </div>
                    @endif
                </div>

                <div class="grid grid-cols-1 {{ $isRepair ? 'sm:grid-cols-2' : 'sm:grid-cols-3' }} gap-4">
                    @if ($isRepair)
                        <div>
                            <span class="label">Requesting departemen / original problem * <span class="font-normal" style="color:var(--muted)">(boleh lebih dari 1)</span></span>
                            <div class="space-y-1">
                                <template x-for="o in opts('repair_department')" :key="o.id">
                                    <label class="tick">
                                        <input type="checkbox" :checked="c.department_ids.map(String).includes(String(o.id))" @change="toggleDepartment(c, o.id, $event.target.checked)">
                                        <span x-text="o.label"></span>
                                    </label>
                                </template>
                                <label class="tick">
                                    <input type="checkbox" x-model="c.department_other_on">
                                    <span>Lainnya</span>
                                </label>
                                <input class="input !h-9 !text-[14px]" x-show="c.department_other_on" x-model="c.department_other" maxlength="150"
                                       placeholder="Tulis departemen…" aria-label="Requesting departemen lainnya">
                            </div>
                            <span class="field-err" :data-error="err(`checks.${i}.department_ids`) ? 1 : null" x-text="err(`checks.${i}.department_ids`)"></span>
                        </div>
                    @else
                        <div>
                            <span class="label">Jenis packing *</span>
                            <div class="space-y-1">
                                <template x-for="o in opts('packing_type')" :key="o.id">
                                    <label class="tick">
                                        <input type="checkbox" :checked="c.packing_type_ids.map(String).includes(String(o.id))" @change="togglePackingType(c, o.id, $event.target.checked)">
                                        <span x-text="o.label"></span>
                                    </label>
                                </template>
                            </div>
                            <span class="field-err" :data-error="err(`checks.${i}.packing_type_ids`) ? 1 : null" x-text="err(`checks.${i}.packing_type_ids`)"></span>
                        </div>
                    @endif
                    {{-- kesesuaian proses packing terhadap IK / PS (hanya packing): Tidak sesuai tampil merah --}}
                    @unless ($isRepair)
                    <div>
                        <span class="label">Kesesuaian proses {{ strtolower($kindLabel) }} terhadap STD *</span>
                        <div class="space-y-2">
                            @foreach (['ik_ok' => 'IK', 'ps_ok' => 'PS'] as $field => $label)
                                <div>
                                    <div class="flex items-center gap-2">
                                        <span class="w-7 text-[13px] font-semibold">{{ $label }}</span>
                                        <div class="seg-lg flex-1" :data-error="err(`checks.${i}.{{ $field }}`) ? 1 : null">
                                            <button type="button" :class="c.{{ $field }} === true && 'on conform-ok'" @click="c.{{ $field }} = true">Sesuai</button>
                                            <button type="button" :class="c.{{ $field }} === false && 'on conform-ng'" @click="c.{{ $field }} = false">Tidak sesuai</button>
                                        </div>
                                    </div>
                                    <span class="field-err" x-text="err(`checks.${i}.{{ $field }}`)"></span>
                                </div>
                            @endforeach
                        </div>
                    </div>
                    @endunless
                    <div><span class="label">Kontrol kepatuhan * <span class="font-normal" style="color:var(--muted)">(boleh lebih dari 1)</span></span>@include('forms.evaluation._ticks_multi', ['group' => $isRepair ? 'repair_compliance' : 'packing_compliance'])</div>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-[1fr_auto] gap-4">
                    <label class="block">
                        <span class="label">Keterangan / problem *</span>
                        <textarea class="input" rows="3" x-model="c.problem" placeholder="Temuan / keterangan, atau &quot;Tidak ada&quot;"
                                  :class="err(`checks.${i}.problem`) && 'is-invalid'" :data-error="err(`checks.${i}.problem`) ? 1 : null"></textarea>
                        <span class="field-err" x-text="err(`checks.${i}.problem`)"></span>
                    </label>
                    <div>
                        <span class="label">Foto (opsional)</span>
                        @include('forms.evaluation._photo_strip', ['key' => 'photos'])
                        <span class="field-err" x-text="err(`checks.${i}.attachments`)"></span>
                    </div>
                </div>
            </div>
        </div>
    </template>

    <div>
        <button type="button" class="btn w-full sm:w-auto" style="border-style:dashed" @click="addCheck()"><x-icon name="plus" :size="16" />Tambah pengecekan</button>
        <p class="text-[12px] mt-2" style="color:var(--muted)">Pengecekan baru otomatis membawa MP, PRO, customer &amp; size{{ $isRepair ? ', NCR, defect, alat bantu & departemen' : '' }} dari pengecekan sebelumnya (bisa diganti).</p>
    </div>

    <div class="sticky-bar -mx-4 lg:-mx-6 px-4 lg:px-6 py-3 flex flex-wrap items-center gap-x-3 gap-y-2">
        <span class="text-[13px] flex-1 min-w-[150px]" :style="message && 'color:var(--bad)'"
              x-text="message || (uploading ? `Mengunggah ${uploading} foto…` : `${f.checks.length} pengecekan`)"></span>
        <a href="{{ $form ? route('forms.packing.show', $form) : route('forms.evaluation.index') }}" class="btn">Batal</a>
        <button type="button" class="btn btn-primary !px-6" :disabled="saving || uploading > 0" @click="save()">
            <span x-show="!saving">Simpan</span><span x-show="saving" x-cloak>Menyimpan…</span>
        </button>
    </div>
</div>
</x-layouts.app>
