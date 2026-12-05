@php
    $cfg = [
        'config' => ['customers' => \App\Models\Customer::pickList()],
        'payload' => $payload,
        'today' => now()->toDateString(),
        'action' => $report ? route('forms.repair.update', $report) : route('forms.repair.store'),
        'method' => $report ? 'PUT' : 'POST',
        'karu' => \App\Services\KaruFormService::headerContext(auth()->user(), $report),
        'defaults' => $defaults ?? null,
    ];
    $form = $report; // nama variabel yang dipakai bagian atas form karu
@endphp
<x-layouts.app :title="($report ? 'Edit' : 'Isi').' Laporan Repair'">
<div class="karu max-w-5xl mx-auto space-y-4" x-data="repairReportForm(@js($cfg))">
    <div class="text-[12.5px] px-1" style="color:var(--muted)">Laporan Hasil Sortir / Rework / Repair · QCC/QM/29</div>

    @include('forms._header', ['form' => $report, 'areas' => collect(), 'noArea' => true])

    {{-- kepala laporan, mengikuti lembar kertas --}}
    <div class="card card-pad space-y-4">
        <div class="card-title">Pekerjaan</div>
        <div class="grid grid-cols-2 gap-3">
            <label class="block min-w-0">
                <span class="label">Waktu kerja mulai *</span>
                <input type="time" class="input w-full" x-model="f.start_time" :class="err('start_time') && 'is-invalid'" :data-error="err('start_time') ? 1 : null">
                <span class="field-err" x-text="err('start_time')"></span>
            </label>
            <label class="block min-w-0">
                <span class="label">s/d *</span>
                <input type="time" class="input w-full" x-model="f.end_time" :class="err('end_time') && 'is-invalid'" :data-error="err('end_time') ? 1 : null">
                <span class="field-err" x-text="err('end_time')"></span>
            </label>
        </div>

        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
            <div>
                <span class="label">Jenis pekerjaan *</span>
                <div class="space-y-1" :data-error="err('job_type') || err('job_type_other') ? 1 : null">
                    @foreach (\App\Models\RepairReport::JOB_TYPES as $key => $label)
                        <label class="tick">
                            <input type="checkbox" :checked="f.job_type === '{{ $key }}'" @change="f.job_type = $event.target.checked ? '{{ $key }}' : ''">
                            <span>{{ $label }}</span>
                        </label>
                    @endforeach
                    <input class="input !h-9 !text-[14px] w-full" x-show="f.job_type === 'lain'" x-cloak x-model="f.job_type_other" maxlength="100" placeholder="Tulis jenis pekerjaan…" aria-label="Jenis pekerjaan lain-lain">
                </div>
                <span class="field-err" x-text="err('job_type') || err('job_type_other')"></span>
            </div>
            <div>
                <span class="label">Dari *</span>
                <div class="space-y-1" :data-error="err('source') || err('source_other') ? 1 : null">
                    @foreach (\App\Models\RepairReport::SOURCES as $key => $label)
                        <label class="tick">
                            <input type="checkbox" :checked="f.source === '{{ $key }}'" @change="f.source = $event.target.checked ? '{{ $key }}' : ''">
                            <span>{{ $label }}</span>
                        </label>
                    @endforeach
                    <input class="input !h-9 !text-[14px] w-full" x-show="f.source === 'lain'" x-cloak x-model="f.source_other" maxlength="100" placeholder="Tulis asal barang…" aria-label="Asal barang lainnya">
                </div>
                <span class="field-err" x-text="err('source') || err('source_other')"></span>
            </div>
        </div>

        <div class="grid grid-cols-1 sm:grid-cols-[1fr_2fr] gap-3">
            <label class="block min-w-0">
                <span class="label">No. NCR <span class="font-normal" style="color:var(--muted)">(opsional)</span></span>
                <input class="input w-full" x-model="f.ncr_no" maxlength="60" placeholder="mis. 156/NCR-SEF/XI/2026" :class="err('ncr_no') && 'is-invalid'" :data-error="err('ncr_no') ? 1 : null">
                <span class="field-err" x-text="err('ncr_no')"></span>
            </label>
            <label class="block min-w-0">
                <span class="label">Uraian pekerjaan <span class="font-normal" style="color:var(--muted)">(opsional)</span></span>
                <input class="input w-full" x-model="f.description" maxlength="500" placeholder="mis. Repair buffing + poles, ex-downgrade potensi scratch / dent" :class="err('description') && 'is-invalid'">
                <span class="field-err" x-text="err('description')"></span>
            </label>
        </div>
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
                        <span class="label">Customer *</span>
                        @include('forms._customer_search', ['model' => 'it.customer', 'error' => '`items.${i}.customer`'])
                        <span class="field-err" x-text="err(`items.${i}.customer`)"></span>
                    </div>
                    @foreach ([['order_no', 'No. order', 'mis. 452948'], ['spec', 'Spec', 'mis. JIS G3445'], ['material_code', 'Kode material', 'mis. TCB 23 BEA'], ['batch_no', 'No. batch', 'mis. 5262821-00']] as [$k, $l, $ph])
                        <label class="block min-w-0">
                            <span class="label">{{ $l }} <span class="font-normal" style="color:var(--muted)">(opsional)</span></span>
                            <input class="input w-full" x-model="it.{{ $k }}" maxlength="60" placeholder="{{ $ph }}" :class="err(`items.${i}.{{ $k }}`) && 'is-invalid'">
                            <span class="field-err" x-text="err(`items.${i}.{{ $k }}`)"></span>
                        </label>
                    @endforeach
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
        <p class="text-[12px] mt-2" style="color:var(--muted)">Baris baru otomatis membawa customer, No. order, spec, kode material &amp; ukuran dari baris sebelumnya (bisa diganti).</p>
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
