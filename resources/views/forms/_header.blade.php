{{-- Bagian atas form karu: tanggal (boleh mundur), shift, area, nama karu otomatis dari akun login. --}}
@php
    $owner = $form?->user ?? auth()->user();
    $ctx = \App\Services\KaruFormService::headerContext(auth()->user(), $form);
@endphp
<div class="card card-pad !py-3 flex flex-wrap items-center gap-3" x-show="draftRestored" x-cloak style="border-color:var(--warn, #d97706)">
    <span class="text-[13px] flex-1 min-w-0">Isian yang belum tersimpan sebelumnya dipulihkan. Periksa lalu tekan <b>Simpan</b>.</span>
    <button type="button" class="btn !h-8" @click="discardDraft()">Mulai dari awal</button>
    <button type="button" class="btn !h-8" @click="draftRestored = false">Tutup</button>
</div>
<div class="card card-pad space-y-3">
    <div class="flex items-center justify-between gap-2">
        <div class="card-title">Informasi pengisian</div>
        <span class="flex flex-wrap justify-end gap-1.5">
            <span class="chip chip-muted">{{ $owner->name }}{{ $owner->employee?->code ? ' · '.$owner->employee->code : '' }}</span>
            @if ($ctx['substituteAccount'])<span class="chip chip-warn">Karu pengganti</span>@else<span class="chip chip-warn" x-show="f.substitute_for_id" x-cloak>Pengganti</span>@endif
        </span>
    </div>
    <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
        <label class="block">
            <span class="label">Tanggal *</span>
            @php
                // batas pilih tanggal: N hari ke belakang; form lama yang diedit tetap bisa memakai tanggal aslinya
                $minDate = \App\Services\KaruFormService::minFormDate();
                $oldDate = $form?->form_date?->toDateString();
            @endphp
            <input type="date" class="input" x-model="f.form_date" max="{{ now()->toDateString() }}" min="{{ $oldDate && $oldDate < $minDate ? $oldDate : $minDate }}" :class="err('form_date') && 'is-invalid'" :data-error="err('form_date') ? 1 : null">
            <span class="field-err" x-text="err('form_date')"></span>
        </label>
        <label class="block">
            <span class="label">Shift *</span>
            <select class="input w-full" x-model="f.shift" :class="err('shift') && 'is-invalid'" :data-error="err('shift') ? 1 : null">
                <option value="">Pilih shift</option>
                @foreach (config('production.karu_shifts') as $s => $label)
                    <option value="{{ $s }}">{{ $label }}</option>
                @endforeach
            </select>
            <span class="field-err" x-text="err('shift')"></span>
        </label>
        @if (isset($packingAreas))
            {{-- Form Packing / Repair: area packing Eksisting / Ekspansi (bukan area mesin) --}}
            <div>
                <span class="label">{{ $packingAreaLabel ?? 'Area packing' }} *</span>
                <div class="seg-lg" :class="err('packing_area') && 'is-invalid'" :data-error="err('packing_area') ? 1 : null">
                    @foreach ($packingAreas as $key => $label)
                        <button type="button" :class="f.packing_area === '{{ $key }}' && 'on'" @click="f.packing_area = '{{ $key }}'">{{ $label }}</button>
                    @endforeach
                </div>
                <span class="field-err" x-text="err('packing_area')"></span>
            </div>
        @elseif (isset($processMachines))
            {{-- Verifikasi Packing / Laporan Repair: mesin packing (M&P) / mesin repair (REP), terpisah dari area produksi --}}
            <label class="block">
                <span class="label">{{ $processMachineLabel }} *</span>
                <select class="input w-full" x-model="f.machine_id" :class="err('machine_id') && 'is-invalid'" :data-error="err('machine_id') ? 1 : null">
                    <option value="">Pilih mesin</option>
                    @foreach ($processMachines as $m)<option value="{{ $m->id }}">{{ $m->code }}</option>@endforeach
                </select>
                <span class="field-err" x-text="err('machine_id')"></span>
            </label>
        @elseif (! empty($fixedArea))
            {{-- $fixedArea: form dibuka dari kartu area (atau form lama ber-area): area tetap, tanpa dropdown; area lain lewat kartu area lain --}}
            <div>
                <span class="label">Area</span>
                <div class="input flex items-center gap-2 font-medium" style="background:var(--surface-2)" aria-readonly="true"><x-icon name="map-pin" :size="15" />{{ $fixedArea->name }}</div>
                <span class="block text-[12px] mt-1" style="color:var(--muted)">Mesin hanya dari {{ $fixedArea->name }}. Untuk area lain, buka kartu area tersebut.</span>
            </div>
        @elseif (empty($noArea)) {{-- $noArea: laporan tanpa area (mis. Laporan Sortir / Rework / Repair) --}}
            <label class="block">
                <span class="label">Area{{ $ctx['substituteAccount'] ? ' *' : '' }}</span>
                <select class="input" x-model="f.area_id" :class="err('area_id') && 'is-invalid'" :data-error="err('area_id') ? 1 : null"@if (! empty($areaMachines)) :disabled="areaLocked()"@endif>
                    <option value="">{{ $ctx['substituteAccount'] ? 'Pilih area' : 'Semua area' }}</option>
                    @foreach ($areas as $a)<option value="{{ $a->id }}">{{ $a->name }}</option>@endforeach
                </select>
                <span class="field-err" x-text="err('area_id')"></span>
                {{-- $areaMachines: daftar mesin mengikuti area (Form Daily Supervisor); area terkunci setelah mesin dipilih --}}
                @if (! empty($areaMachines))
                    <span class="block text-[12px] mt-1" style="color:var(--muted)" x-show="areaLocked()" x-cloak>Terkunci karena mesin sudah dipilih. <button type="button" class="underline underline-offset-2" style="color:var(--ink-2)" @click="unlockArea()">Ganti area</button></span>
                    <span class="block text-[12px] mt-1" style="color:var(--muted)" x-show="!areaLocked()">Daftar mesin hanya mesin di area yang dipilih.</span>
                @endif
            </label>
        @endif
    </div>
    {{-- Form Packing / Repair: isian Batch; form lain: Nama operator --}}
    @php($personField = isset($packingAreas) ? ['key' => 'batch', 'label' => 'Batch', 'max' => 60, 'hint' => 'Tulis nomor batch'] : ['key' => 'operator_name', 'label' => 'Nama operator', 'max' => 100, 'hint' => 'Tulis nama operator'])
    {{-- $noPerson: operator diisi per baris (mis. Verifikasi Quantity Packing) --}}
    @if (empty($noPerson))
    <label class="block">
        <span class="label">{{ $personField['label'] }} *</span>
        {{-- Nama operator: pilihan dari Data master › Operator (masih bisa diketik bila nama belum terdaftar) --}}
        @php($operatorNames = $personField['key'] === 'operator_name' ? \App\Models\Operator::pickList() : collect())
        <input class="input w-full" x-model="f.{{ $personField['key'] }}" maxlength="{{ $personField['max'] }}" autocomplete="off"
               placeholder="{{ $operatorNames->isNotEmpty() ? 'Pilih atau ketik nama operator' : $personField['hint'] }}" @if ($operatorNames->isNotEmpty()) list="operator-names" @endif
               :class="err('{{ $personField['key'] }}') && 'is-invalid'" :data-error="err('{{ $personField['key'] }}') ? 1 : null">
        @if ($operatorNames->isNotEmpty())
            <datalist id="operator-names">@foreach ($operatorNames as $name)<option value="{{ $name }}"></option>@endforeach</datalist>
        @endif
        <span class="field-err" x-text="err('{{ $personField['key'] }}')"></span>
    </label>
    @endif
    {{-- isian tambahan khusus form tertentu di kartu atas, mis. jenis pekerjaan & asal barang Laporan Repair --}}
    @isset($headerExtra)
        @include($headerExtra)
    @endisset
    <p class="text-[12px]" style="color:var(--muted)">Kepala Regu terisi otomatis dari akun yang login. Tanggal boleh diisi mundur (back date). Semua karu bisa input di semua area &amp; mesin{{ ! empty($areaMachines) || ! empty($fixedArea) ? ' (mesin sesuai area yang dipilih)' : '' }}{!! empty($noPerson) ? '; <b>'.e($personField['label']).'</b> wajib diisi' : '' !!}.</p>
</div>
