<x-layouts.app :title="$form ? 'Edit Form Rekapan' : 'Isi Form Rekapan'">
@php
    $areas = \App\Models\Area::orderBy('name')->get(['id', 'name']);
    // dari kartu area (atau edit form ber-area): area dikunci, dropdown area tidak ditampilkan
    $fixedArea = $areas->firstWhere('id', $form ? $form->area_id : ($defaults['area_id'] ?? null));
    $cfg = [
        'config' => $config,
        'payload' => $payload,
        'today' => now()->toDateString(),
        'action' => $form ? route('forms.production.update', $form) : route('forms.production.store'),
        'method' => $form ? 'PUT' : 'POST',
        'uploadUrl' => route('attachments.store'),
        'scheduleUrl' => route('schedules.search'),
        'karu' => \App\Services\KaruFormService::headerContext(auth()->user(), $form),
        'defaults' => $defaults ?? null,
        'fixedAreaId' => $fixedArea?->id,
    ];
@endphp
<div class="karu max-w-3xl mx-auto space-y-4" x-data="productionForm(@js($cfg))">

    @include('forms._header', ['form' => $form, 'areas' => $areas, 'fixedArea' => $fixedArea])

    <div class="alert alert-info text-[13px]">
        <x-icon name="info" :size="16" />
        <span>Kolom bertanda <b>*</b> wajib diisi. Yang boleh dikosongkan hanya <b>Reject</b>, <b>Hasil NC</b> dan foto (opsional); bila Reject diisi, <b>keterangan reject</b> wajib, bila Hasil NC diisi, <b>keterangan NC</b> wajib. <b>Keterangan</b> (penjelasan &amp; penyelesaian reject / NC) selalu wajib.
            Hasil OK boleh kurang atau lebih dari qty planning; tanggal paling lama <b>{{ config('production.karu_backdate_days') }} hari ke belakang</b>.
            <b>Start jam &amp; qty planning</b> (jam terisi jam sekarang WIB, bisa diubah) dipakai untuk Actual / Plan di Monitoring Karu. Set Up / Bongkar / Downtime diisi bila ada, dan total menitnya maksimal <b>waktu kerja − cutting time</b>.</span>
    </div>

    <template x-for="(it, i) in f.items" :key="i">
        <div class="card" :id="'item-' + i" :class="hasErr('items.' + i) && '!border-[var(--bad)]'">
            {{-- judul mesin (ketuk untuk buka / tutup) --}}
            <button type="button" class="w-full flex items-center gap-3 card-pad !py-3.5 text-left" @click="it.open = !it.open">
                <span class="grid place-items-center w-8 h-8 rounded-full text-[13px] font-semibold shrink-0" style="background:var(--surface-2)" x-text="i + 1"></span>
                <span class="min-w-0 flex-1">
                    <span class="block text-[14.5px] font-semibold" x-text="(machineCode(it.machine_id) || 'Mesin belum dipilih') + (it.order_no ? ' · PRO ' + it.order_no : '')"></span>
                    <span class="block text-[12px] truncate" style="color:var(--muted)" x-text="summary(it)"></span>
                </span>
                <span class="chip chip-crit" x-show="hasErr('items.' + i)">Perlu dicek</span>
                <x-icon name="chevron-down" :size="18" class="chev" ::style="it.open && 'transform:rotate(180deg)'" />
            </button>

            <div class="reveal" :class="it.open && 'is-open'" :inert="!it.open"><div><div class="px-4 sm:px-5 pb-5 space-y-5 border-t" style="border-color:var(--border)">
                {{-- B. Data produksi --}}
                <div class="pt-4 space-y-3">
                    <div class="text-[12px] font-semibold uppercase tracking-wider" style="color:var(--muted)">Data produksi</div>
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                        <label class="block">
                            <span class="label">Jenis mesin *</span>
                            <select class="input" x-model="it.machine_type" @change="changeType(it)">
                                <option value="">Semua jenis</option>
                                <template x-for="t in cfg.machineTypes" :key="t.key"><option :value="t.key" x-text="t.label" :selected="t.key === it.machine_type"></option></template>
                            </select>
                        </label>
                        <div class="block">
                            <span class="label">Mesin *</span>
                            @include('forms._machine_search', ['model' => 'it.machine_id', 'list' => 'machinesFor(it)', 'error' => '`items.${i}.machine_id`', 'onPick' => 'pickMachine(it)'])
                            <span class="field-err" x-text="err(`items.${i}.machine_id`)"></span>
                        </div>
                        <div class="block">
                            <span class="label">No. PRO * <span class="font-normal" style="color:var(--muted)">(cari dari schedule)</span></span>
                            @include('forms._schedule_search', ['target' => 'it', 'display' => 'it.order_no', 'empty' => 'Cari No. PRO / customer', 'error' => '`items.${i}.order_no`', 'manual' => 'pro'])
                            <span class="field-err" x-text="err(`items.${i}.order_no`)"></span>
                            <span class="block text-[12px] mt-1" style="color:var(--muted)" x-show="it.schedule" x-cloak
                                  x-text="it.schedule ? [it.schedule.customer, 'schedule ' + scheduleDay(it.schedule.date), it.schedule.pro_used ? 'terpakai ' + nfmt(it.schedule.pro_used) + (it.schedule.pro_used !== it.schedule.pro_ok ? ' (OK ' + nfmt(it.schedule.pro_ok) + ' + Reject / NC ' + nfmt(it.schedule.pro_used - it.schedule.pro_ok) + ')' : '') + (it.schedule.pro_plan ? ' dari ' + nfmt(it.schedule.pro_plan) + ' · sisa ' + nfmt(it.schedule.remaining ?? 0) + ' (qty planning = sisa)' : ' pcs') : null].filter(Boolean).join(' · ') : ''"></span>
                            <span class="block text-[12px] mt-0.5" style="color:var(--accent)" x-show="it.schedule?.last" x-cloak x-text="scheduleLast(it.schedule?.last)"></span>
                        </div>
                        <label class="block">
                            <span class="label">Dimensi *</span>
                            <input class="input" x-model="it.dimension" placeholder="mis. Ø10 × 1,3 × 862" :class="err(`items.${i}.dimension`) && 'is-invalid'" :data-error="err(`items.${i}.dimension`) ? 1 : null">
                            <span class="field-err" x-text="err(`items.${i}.dimension`)"></span>
                        </label>
                        <div class="grid grid-cols-2 gap-3">
                            <label class="block min-w-0">
                                <span class="label">Start jam planning (WIB) *</span>
                                <input type="time" class="input" x-model="it.planned_start" @input="it.auto_time = false" :class="err(`items.${i}.planned_start`) && 'is-invalid'" :data-error="err(`items.${i}.planned_start`) ? 1 : null">
                                <span class="field-err" x-text="err(`items.${i}.planned_start`)"></span>
                            </label>
                            <label class="block min-w-0">
                                <span class="label">Qty planning (pcs) *</span>
                                <input type="number" inputmode="numeric" min="0" class="input" x-model="it.planned_qty" :class="err(`items.${i}.planned_qty`) && 'is-invalid'" :data-error="err(`items.${i}.planned_qty`) ? 1 : null">
                                <span class="field-err" x-text="err(`items.${i}.planned_qty`)"></span>
                            </label>
                        </div>
                        <div class="grid grid-cols-2 gap-3">
                            <label class="block min-w-0">
                                <span class="label">Waktu kerja (mnt) *</span>
                                <input type="number" inputmode="numeric" min="0" class="input" x-model="it.working_minutes" :class="err(`items.${i}.working_minutes`) && 'is-invalid'" :data-error="err(`items.${i}.working_minutes`) ? 1 : null">
                                <span class="field-err" x-text="err(`items.${i}.working_minutes`)"></span>
                            </label>
                            <label class="block min-w-0">
                                <span class="label">Cutting time (mnt) *</span>
                                <input type="number" inputmode="numeric" min="0" class="input" x-model="it.cutting_minutes" :class="err(`items.${i}.cutting_minutes`) && 'is-invalid'" :data-error="err(`items.${i}.cutting_minutes`) ? 1 : null">
                                <span class="field-err" x-text="err(`items.${i}.cutting_minutes`)"></span>
                            </label>
                        </div>
                    </div>
                </div>

                {{-- C. Problem: Set Up & DT --}}
                <div class="space-y-3">
                    <div class="flex flex-wrap items-center justify-between gap-x-3 gap-y-1">
                        <div class="text-[12px] font-semibold uppercase tracking-wider" style="color:var(--muted)">Problem (Set Up / Bongkar / DT)</div>
                        <span class="text-[12px]" style="color:var(--muted)" x-text="`Set up ${totalMinutes(it, 'setup')} mnt · Bongkar ${totalMinutes(it, 'bongkar')} mnt · DT ${totalMinutes(it, 'dt')} mnt`"></span>
                    </div>
                    {{-- selisih waktu kerja − cutting time wajib pas diisi Set Up + Bongkar + DT; kurang / lebih tidak bisa disimpan (isian tidak direset) --}}
                    <div class="rounded-xl px-3 py-2 text-[12.5px] flex items-start gap-2"
                         :style="budgetBad(it, err(`items.${i}.problem_minutes`)) ? 'background:color-mix(in srgb, var(--bad) 10%, transparent);color:var(--bad)' : 'background:var(--surface-2);color:var(--ink-2)'"
                         :data-error="budgetBad(it, err(`items.${i}.problem_minutes`)) ? 1 : null">
                        <x-icon name="info" :size="15" class="shrink-0 mt-0.5" />
                        <span x-text="spareMinutes(it) !== null ? budgetText(it) : (err(`items.${i}.problem_minutes`) || budgetText(it))"></span>
                    </div>
                    <template x-for="(p, j) in it.problems" :key="j">
                        <div class="rounded-xl p-3 space-y-2" style="background:var(--surface-2)">
                            <div class="flex items-center gap-2">
                                <span class="chip" :class="p.kind === 'dt' ? 'chip-warn' : 'chip-muted'" x-text="kindLabel(p.kind)"></span>
                                <span class="text-[12px]" style="color:var(--muted)" x-show="p.kind === 'dt'" x-text="'Opsi untuk ' + (cfg.machineTypes.find(t => t.key === (it.machine_type || 'umum'))?.label || '')"></span>
                                <button type="button" class="ml-auto text-[12.5px] font-medium" style="color:var(--bad)" @click="it.problems.splice(j, 1)">Hapus</button>
                            </div>
                            <div class="grid grid-cols-[minmax(0,1fr)_88px] gap-2">
                                @include('forms.production._option_search')
                                <input type="number" inputmode="numeric" min="0" class="input" x-model="p.minutes" :placeholder="minutesHint(it, p)" aria-label="Menit"
                                       :class="(err(`items.${i}.problems.${j}.minutes`) || overMinutes(it)) && 'is-invalid'" :data-error="err(`items.${i}.problems.${j}.minutes`) ? 1 : null">
                            </div>
                            <input class="input" x-show="p.option_id === 'other'" x-model="p.other_text" placeholder="Ketik keterangan lainnya" maxlength="150">
                            <span class="field-err" x-text="err(`items.${i}.problems.${j}.option_id`) || err(`items.${i}.problems.${j}.minutes`)"></span>
                            {{-- downtime panjang (>= cfg.followUpMinutes menit): root cause, tindakan perbaikan, PIC & status wajib; foto opsional --}}
                            <div class="pt-2 mt-1 border-t space-y-3" style="border-color:var(--border)" x-show="needsFollowUp(p)" x-cloak>
                                <p class="text-[12px]" style="color:var(--muted)" x-text="`Downtime ${cfg.followUpMinutes} menit ke atas: isi penyebab, tindakan perbaikan, PIC & status. Foto opsional.`"></p>
                                <div class="grid sm:grid-cols-2 gap-3">
                                    <label class="block">
                                        <span class="label">Problem / root cause *</span>
                                        <textarea class="input !h-auto py-2" rows="2" x-model="p.root_cause" maxlength="500" placeholder="Ketik penyebab masalah…"
                                                  :class="err(`items.${i}.problems.${j}.root_cause`) && 'is-invalid'" :data-error="err(`items.${i}.problems.${j}.root_cause`) ? 1 : null"></textarea>
                                        <span class="field-err" x-text="err(`items.${i}.problems.${j}.root_cause`)"></span>
                                    </label>
                                    <label class="block">
                                        <span class="label">Tindakan perbaikan *</span>
                                        <textarea class="input !h-auto py-2" rows="2" x-model="p.corrective_action" maxlength="500" placeholder="Ketik tindakan perbaikan…"
                                                  :class="err(`items.${i}.problems.${j}.corrective_action`) && 'is-invalid'" :data-error="err(`items.${i}.problems.${j}.corrective_action`) ? 1 : null"></textarea>
                                        <span class="field-err" x-text="err(`items.${i}.problems.${j}.corrective_action`)"></span>
                                    </label>
                                    <label class="block">
                                        <span class="label">PIC *</span>
                                        <input class="input" x-model="p.pic" maxlength="100" placeholder="Ketik nama penanggung jawab…" autocomplete="off"
                                               :class="err(`items.${i}.problems.${j}.pic`) && 'is-invalid'" :data-error="err(`items.${i}.problems.${j}.pic`) ? 1 : null">
                                        <span class="field-err" x-text="err(`items.${i}.problems.${j}.pic`)"></span>
                                    </label>
                                    <label class="block">
                                        <span class="label">Status *</span>
                                        <select class="input" x-model="p.status" :class="err(`items.${i}.problems.${j}.status`) && 'is-invalid'" :data-error="err(`items.${i}.problems.${j}.status`) ? 1 : null">
                                            <option value="">Pilih status…</option>
                                            @foreach (\App\Services\KaruFormService::FOLLOW_UP_STATUSES as $k => $l)<option value="{{ $k }}">{{ $l }}</option>@endforeach
                                        </select>
                                        <span class="field-err" x-text="err(`items.${i}.problems.${j}.status`)"></span>
                                    </label>
                                </div>
                                @include('forms._photos', ['row' => 'it.problems[j]', 'label' => 'Foto (opsional)'])
                            </div>
                        </div>
                    </template>
                    <div class="grid grid-cols-3 gap-2">
                        <button type="button" class="btn" @click="addProblem(it, 'setup')"><x-icon name="plus" :size="16" />Set Up</button>
                        <button type="button" class="btn" @click="addProblem(it, 'bongkar')"><x-icon name="plus" :size="16" />Bongkar</button>
                        <button type="button" class="btn" @click="addProblem(it, 'dt')"><x-icon name="plus" :size="16" />Downtime</button>
                    </div>
                </div>

                {{-- D. Pencapaian produksi --}}
                <div class="space-y-3">
                    <div class="text-[12px] font-semibold uppercase tracking-wider" style="color:var(--muted)">Pencapaian produksi</div>
                    <div class="grid grid-cols-2 gap-3">
                        <label class="block col-span-2">
                            <span class="label">Hasil OK (pcs) *</span>
                            <input type="number" inputmode="numeric" min="0" step="any" class="input" x-model="it.ok_qty" :class="err(`items.${i}.ok_qty`) && 'is-invalid'" :data-error="err(`items.${i}.ok_qty`) ? 1 : null">
                            <span class="field-err" x-text="err(`items.${i}.ok_qty`)"></span>
                        </label>
                        {{-- Reject & NC sebaris dengan keterangannya --}}
                        <label class="block">
                            <span class="label">Reject (pcs)</span>
                            <input type="number" inputmode="numeric" min="0" step="any" class="input" x-model="it.second_grade_qty" :class="err(`items.${i}.second_grade_qty`) && 'is-invalid'" :data-error="err(`items.${i}.second_grade_qty`) ? 1 : null" placeholder="Opsional">
                            <span class="field-err" x-text="err(`items.${i}.second_grade_qty`)"></span>
                        </label>
                        <label class="block">
                            <span class="label">Keterangan reject <span x-show="hasReject(it)">*</span></span>
                            <input class="input" x-model="it.reject_reason" maxlength="255" :disabled="!hasReject(it)" :placeholder="hasReject(it) ? 'mis. Burry, panjang kurang' : 'Isi jumlah dulu'"
                                   :class="err(`items.${i}.reject_reason`) && 'is-invalid'" :data-error="err(`items.${i}.reject_reason`) ? 1 : null">
                            <span class="field-err" x-text="err(`items.${i}.reject_reason`)"></span>
                        </label>
                        <label class="block">
                            <span class="label">Hasil NC (pcs)</span>
                            <input type="number" inputmode="numeric" min="0" step="any" class="input" x-model="it.nc_qty" :class="err(`items.${i}.nc_qty`) && 'is-invalid'" :data-error="err(`items.${i}.nc_qty`) ? 1 : null" placeholder="Opsional">
                            <span class="field-err" x-text="err(`items.${i}.nc_qty`)"></span>
                        </label>
                        <label class="block">
                            <span class="label">Keterangan NC <span x-show="hasNc(it)">*</span></span>
                            <input class="input" x-model="it.nc_reason" maxlength="255" :disabled="!hasNc(it)" :placeholder="hasNc(it) ? 'mis. Diameter tidak sesuai' : 'Isi jumlah dulu'"
                                   :class="err(`items.${i}.nc_reason`) && 'is-invalid'" :data-error="err(`items.${i}.nc_reason`) ? 1 : null">
                            <span class="field-err" x-text="err(`items.${i}.nc_reason`)"></span>
                        </label>
                        {{-- act output dihitung otomatis dari isian di atas (server menghitung ulang saat simpan) --}}
                        <label class="block">
                            <span class="label">Std output (pcs/jam) *</span>
                            <input type="number" inputmode="decimal" min="0" step="any" class="input" x-model="it.std_output" :class="err(`items.${i}.std_output`) && 'is-invalid'" :data-error="err(`items.${i}.std_output`) ? 1 : null">
                            <span class="field-err" x-text="err(`items.${i}.std_output`)"></span>
                        </label>
                        <div class="block">
                            <span class="label flex items-center gap-1">Act output (pcs/jam) · otomatis
                                <x-info-tip :title="'Rumus Act output'">
                                    <div><b>Act output</b> = (Hasil OK + Reject + Hasil NC) ÷ Cutting time (mnt) × 60</div>
                                    <div class="info-src">Reject &amp; Hasil NC yang kosong dihitung 0. Cutting time dari isian di atas; bila cutting time 0, act output tidak bisa dihitung.</div>
                                </x-info-tip></span>
                            <input class="input" readonly tabindex="-1" style="background:var(--surface-2)" :value="actOutputText(it)" placeholder="Isi cutting time & hasil dulu" aria-label="Act output (otomatis)"
                                   :class="err(`items.${i}.act_output`) && 'is-invalid'" :data-error="err(`items.${i}.act_output`) ? 1 : null">
                            <span class="block text-[12px] mt-1" style="color:var(--muted)" x-show="actOutput(it) !== null" x-text="actOutputHint(it)"></span>
                            <span class="field-err" x-text="err(`items.${i}.act_output`)"></span>
                        </div>
                        <label class="block col-span-2">
                            <span class="label">Keterangan *</span>
                            <input class="input" x-model="it.note" maxlength="255" placeholder="Penjelasan &amp; penyelesaian reject / NC, mis. Burry → mata pisau diganti"
                                   :class="err(`items.${i}.note`) && 'is-invalid'" :data-error="err(`items.${i}.note`) ? 1 : null">
                            <span class="field-err" x-text="err(`items.${i}.note`)"></span>
                        </label>
                    </div>
                </div>

                {{-- E. Foto --}}
                @include('forms._photos', ['row' => 'it'])

                <div class="flex justify-end" x-show="f.items.length > 1">
                    <button type="button" class="btn btn-danger" @click="removeItem(i)">Hapus PRO ini</button>
                </div>
            </div></div></div>
        </div>
    </template>

    <button type="button" class="btn w-full !h-12 !text-[14.5px]" style="border-style:dashed" @click="addItem()"><x-icon name="plus" :size="16" />Tambah PRO (ganti PRO / mesin lain)</button>

    <div class="sticky-bar -mx-4 lg:-mx-6 px-4 lg:px-6 py-3 flex flex-wrap items-center gap-x-3 gap-y-2">
        <span class="text-[13px] flex-1 min-w-[150px]" :style="message && 'color:var(--bad)'"
              x-text="message || (uploading ? `Mengunggah ${uploading} foto…` : `${f.items.length} PRO di form ini`)"></span>
        <a href="{{ $form ? route('forms.production.show', $form) : route('forms.production.index') }}" class="btn">Batal</a>
        <button type="button" class="btn btn-primary !px-6" :disabled="saving || uploading > 0" @click="save()">
            <span x-show="!saving">Simpan</span><span x-show="saving" x-cloak>Menyimpan…</span>
        </button>
    </div>
</div>
</x-layouts.app>
