{{-- Laporan Repair, kartu atas: jenis pekerjaan (boleh dicentang lebih dari satu) & asal barang ("Dari", pilih satu). --}}
<div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
    <div>
        <span class="label">Jenis pekerjaan * <span class="font-normal" style="color:var(--muted)">(boleh lebih dari satu)</span></span>
        <div class="space-y-1" :data-error="err('job_type') || err('job_type_other') ? 1 : null">
            @foreach (\App\Models\RepairReport::JOB_TYPES as $key => $label)
                <label class="tick">
                    <input type="checkbox" value="{{ $key }}" x-model="f.job_type">
                    <span>{{ $label }}</span>
                </label>
            @endforeach
            <input class="input !h-9 !text-[14px] w-full" x-show="f.job_type.includes('lain')" x-cloak x-model="f.job_type_other" maxlength="100" placeholder="Tulis jenis pekerjaan…" aria-label="Jenis pekerjaan lain-lain">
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
