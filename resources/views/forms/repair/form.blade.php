@php
    $cfg = [
        'config' => ['customers' => \App\Models\Customer::pickList()],
        'processMachines' => $machines = \App\Models\Machine::forProcess('repair'),
        'payload' => $payload,
        'today' => now()->toDateString(),
        'action' => $report ? route('forms.repair.update', $report) : route('forms.repair.store'),
        'method' => $report ? 'PUT' : 'POST',
        'karu' => \App\Services\KaruFormService::headerContext(auth()->user(), $report),
        'defaults' => $defaults ?? null,
        'uploadUrl' => route('attachments.store'),
        'scheduleUrl' => route('schedules.search'),
    ];
    $form = $report; // nama variabel yang dipakai bagian atas form karu
@endphp
<x-layouts.app :title="($report ? 'Edit' : 'Isi').' Laporan Repair'">
<div class="karu max-w-5xl mx-auto space-y-4" x-data="repairReportForm(@js($cfg))">
    <div class="text-[12.5px] px-1" style="color:var(--muted)">Laporan Hasil Sortir / Rework / Repair · QCC/QM/29</div>

    @include('forms._header', ['form' => $report, 'areas' => collect(), 'noArea' => true, 'processMachines' => $machines, 'processMachineLabel' => config('production.process_machines.repair.label'), 'headerExtra' => 'forms.repair._job'])

    {{-- No. NCR: bisa lebih dari satu per laporan, masing-masing dengan waktu kerja & uraian pekerjaan --}}
    <div class="card card-pad space-y-3">
        <div class="flex items-center justify-between gap-2">
            <div class="card-title">No. NCR &amp; waktu kerja</div>
            <span class="text-[12px]" style="color:var(--muted)" x-text="f.ncrs.length + ' NCR'"></span>
        </div>
        <template x-for="(n, k) in f.ncrs" :key="k">
            <div :id="'ncr-' + k" class="rounded-xl p-3 space-y-2" style="background:var(--surface-2)">
                <div class="flex items-center gap-2" x-show="f.ncrs.length > 1">
                    <span class="text-[12px] font-semibold uppercase tracking-wider" style="color:var(--muted)" x-text="'NCR #' + (k + 1)"></span>
                    <button type="button" class="ml-auto text-[12.5px] font-medium" style="color:var(--bad)" @click="removeNcr(k)">Hapus</button>
                </div>
                <div class="grid grid-cols-2 sm:grid-cols-[2fr_1fr_1fr] gap-3">
                    <label class="block min-w-0 col-span-2 sm:col-span-1">
                        <span class="label">No. NCR <span class="font-normal" style="color:var(--muted)">(opsional)</span></span>
                        <input class="input w-full" x-model="n.ncr_no" maxlength="60" placeholder="mis. 156/NCR-SEF/XI/2026" :class="err(`ncrs.${k}.ncr_no`) && 'is-invalid'" :data-error="err(`ncrs.${k}.ncr_no`) ? 1 : null">
                        <span class="field-err" x-text="err(`ncrs.${k}.ncr_no`)"></span>
                    </label>
                    <label class="block min-w-0">
                        <span class="label">Waktu kerja mulai *</span>
                        <input type="time" class="input w-full" x-model="n.start_time" :class="err(`ncrs.${k}.start_time`) && 'is-invalid'" :data-error="err(`ncrs.${k}.start_time`) ? 1 : null">
                        <span class="field-err" x-text="err(`ncrs.${k}.start_time`)"></span>
                    </label>
                    <label class="block min-w-0">
                        <span class="label">s/d *</span>
                        <input type="time" class="input w-full" x-model="n.end_time" :class="err(`ncrs.${k}.end_time`) && 'is-invalid'" :data-error="err(`ncrs.${k}.end_time`) ? 1 : null">
                        <span class="field-err" x-text="err(`ncrs.${k}.end_time`)"></span>
                    </label>
                </div>
                <label class="block min-w-0">
                    <span class="label">Uraian pekerjaan <span class="font-normal" style="color:var(--muted)">(opsional)</span></span>
                    <input class="input w-full" x-model="n.description" maxlength="500" placeholder="mis. Repair buffing + poles, ex-downgrade potensi scratch / dent" :class="err(`ncrs.${k}.description`) && 'is-invalid'">
                    <span class="field-err" x-text="err(`ncrs.${k}.description`)"></span>
                </label>
            </div>
        </template>
        <span class="field-err" x-text="err('ncrs')"></span>
        <button type="button" class="btn w-full sm:w-auto" style="border-style:dashed" @click="addNcr()"><x-icon name="plus" :size="16" />Tambah No. NCR</button>

        @include('forms._photos', ['row' => 'f', 'label' => 'Foto laporan (opsional, maks. 10)'])
        <span class="field-err" x-text="err('attachments')"></span>
    </div>

    <div class="card card-pad !py-3 text-[12.5px] flex items-start gap-1.5" style="color:var(--ink-2)">
        <x-icon name="info" :size="14" class="mt-0.5 shrink-0" />
        <span>
            <b>Kolom bertanda * wajib diisi.</b> Satu baris = satu pipa / batch. Ukuran boleh pakai koma, maks. 2 angka di belakang koma (mis. 31,8).
            Jumlah dalam batang (btg). Bila ada <b>NG</b>, keterangan wajib diisi.
        </span>
    </div>

    <template x-for="(it, i) in f.items" :key="i">
        <div :id="'item-' + i" class="card overflow-hidden" :style="hasErr('items.' + i) && 'border-color:var(--st-crit)'">
            <div class="card-pad !py-3 flex items-center gap-3 border-b" style="border-color:var(--border)">
                <span class="grid place-items-center w-8 h-8 rounded-full text-[13px] font-semibold shrink-0" style="background:var(--surface-2)" x-text="i + 1"></span>
                <span class="min-w-0 flex-1 text-[14px] font-semibold truncate" x-text="summary(it)"></span>
                <span class="chip chip-crit" x-show="Number(it.ng_qty) > 0" x-cloak>NG</span>
                <button type="button" class="icon-btn" style="color:var(--st-crit)" x-show="f.items.length > 1" @click="removeItem(i)" :aria-label="'Hapus baris #' + (i + 1)">
                    <x-icon name="trash-2" :size="16" />
                </button>
            </div>
            <div class="card-pad space-y-4">
                <div class="grid grid-cols-2 lg:grid-cols-3 gap-3">
                    <div class="block min-w-0 col-span-2 lg:col-span-1">
                        <span class="label">Customer * <span class="font-normal" style="color:var(--muted)">(cari No. PRO / customer di schedule)</span></span>
                        @include('forms._schedule_search', ['target' => 'it', 'display' => 'it.customer', 'empty' => 'Cari No. PRO / customer', 'error' => '`items.${i}.customer`', 'manual' => 'customer', 'closed' => true])
                        <span class="field-err" x-text="err(`items.${i}.customer`)"></span>
                    </div>
                    <label class="block min-w-0">
                        <span class="label">No. batch *</span>
                        <input class="input w-full" x-model="it.batch_no" maxlength="60" placeholder="mis. 5262821-00" :class="err(`items.${i}.batch_no`) && 'is-invalid'" :data-error="err(`items.${i}.batch_no`) ? 1 : null">
                        <span class="field-err" x-text="err(`items.${i}.batch_no`)"></span>
                    </label>
                    <label class="block min-w-0">
                        <span class="label">Kode material <span class="font-normal" style="color:var(--muted)">(opsional)</span></span>
                        <input class="input w-full" x-model="it.material_code" maxlength="60" placeholder="mis. TCB 23 BEA" :class="err(`items.${i}.material_code`) && 'is-invalid'">
                        <span class="field-err" x-text="err(`items.${i}.material_code`)"></span>
                    </label>
                </div>

                <div class="grid grid-cols-3 sm:grid-cols-5 gap-2">
                    @foreach ([['dia', 'Dia (mm)'], ['thickness_mm', 'Tebal (mm)'], ['length_mm', 'Panjang (mm)']] as [$k, $l])
                        <label class="block min-w-0">
                            <span class="label">{{ $l }} *</span>
                            <input type="text" inputmode="decimal" class="input w-full" x-model="it.{{ $k }}"
                                   @input="it.{{ $k }} = cleanDecimal($event.target.value); $event.target.value = it.{{ $k }}"
                                   :class="err(`items.${i}.{{ $k }}`) && 'is-invalid'" :data-error="err(`items.${i}.{{ $k }}`) ? 1 : null">
                            <span class="field-err" x-text="err(`items.${i}.{{ $k }}`)"></span>
                        </label>
                    @endforeach
                    <label class="block min-w-0">
                        <span class="label">OK (btg) *</span>
                        <input type="number" inputmode="numeric" min="0" class="input w-full" x-model="it.ok_qty" :class="err(`items.${i}.ok_qty`) && 'is-invalid'" :data-error="err(`items.${i}.ok_qty`) ? 1 : null">
                        <span class="field-err" x-text="err(`items.${i}.ok_qty`)"></span>
                    </label>
                    <label class="block min-w-0">
                        <span class="label">NG (btg)</span>
                        <input type="number" inputmode="numeric" min="0" class="input w-full" x-model="it.ng_qty" :class="err(`items.${i}.ng_qty`) && 'is-invalid'" :data-error="err(`items.${i}.ng_qty`) ? 1 : null">
                        <span class="field-err" x-text="err(`items.${i}.ng_qty`)"></span>
                    </label>
                </div>

                <label class="block">
                    <span class="label">Keterangan <span x-show="Number(it.ng_qty) > 0">*</span></span>
                    <input class="input w-full" x-model="it.note" maxlength="255" :placeholder="Number(it.ng_qty) > 0 ? 'Penyebab NG, mis. 9x cacat marking' : 'Opsional'"
                           :class="err(`items.${i}.note`) && 'is-invalid'" :data-error="err(`items.${i}.note`) ? 1 : null">
                    <span class="field-err" x-text="err(`items.${i}.note`)"></span>
                </label>
            </div>
        </div>
    </template>

    <div>
        <button type="button" class="btn w-full sm:w-auto" style="border-style:dashed" @click="addItem()"><x-icon name="plus" :size="16" />Tambah baris</button>
        <p class="text-[12px] mt-2" style="color:var(--muted)">Baris baru otomatis membawa customer, kode material &amp; ukuran dari baris sebelumnya (bisa diganti). No. batch diisi per baris.</p>
    </div>

    <div class="sticky-bar -mx-4 lg:-mx-6 px-4 lg:px-6 py-3 flex flex-wrap items-center gap-x-3 gap-y-2">
        <span class="text-[13px] flex-1 min-w-[150px]" :style="message && 'color:var(--bad)'"
              x-text="message || `${f.items.length} baris · OK ${totalOk()} · NG ${totalNg()} btg`"></span>
        <a href="{{ $report ? route('forms.repair.show', $report) : route('forms.production.index') }}" class="btn">Batal</a>
        <button type="button" class="btn btn-primary !px-6" :disabled="saving" @click="save()">
            <span x-show="!saving">Simpan</span><span x-show="saving" x-cloak>Menyimpan…</span>
        </button>
    </div>
</div>
</x-layouts.app>
