@php
    $cfg = [
        'config' => [
            'customers' => \App\Models\Customer::pickList(),
            'maxItems' => \App\Models\PackingVerification::MAX_ITEMS,
            'maxRows' => \App\Models\PackingVerificationItem::MAX_ROWS,
            'maxColumns' => \App\Models\PackingVerificationItem::MAX_COLUMNS,
        ],
        'payload' => $payload,
        'today' => now()->toDateString(),
        'action' => $form ? route('forms.packing-verification.update', $form) : route('forms.packing-verification.store'),
        'method' => $form ? 'PUT' : 'POST',
        'karu' => \App\Services\KaruFormService::headerContext(auth()->user(), $form),
        'defaults' => $defaults ?? null,
        'uploadUrl' => route('attachments.store'),
        'scheduleUrl' => route('schedules.search'),
    ];
    $shafts = \App\Models\PackingVerificationItem::SHAFTS;
@endphp
<x-layouts.app :title="($form ? 'Edit' : 'Isi').' Verifikasi Packing'">
<div class="karu max-w-5xl mx-auto space-y-4" x-data="packingVerificationForm(@js($cfg))">
    <div class="text-[12.5px] px-1" style="color:var(--muted)">Form Verifikasi Quantity Hasil Packing · PRD/PP/27</div>

    @include('forms._header', ['form' => $form, 'areas' => collect(), 'noArea' => true, 'noPerson' => true])

    <div class="card card-pad !py-3 text-[12.5px] flex items-start gap-1.5" style="color:var(--ink-2)">
        <x-icon name="info" :size="14" class="mt-0.5 shrink-0" />
        <span>
            <b>Kolom bertanda * wajib diisi.</b> Satu baris = satu box. PRO tidak wajib; bila PRO dipilih dari schedule, customer &amp; ukuran terisi otomatis.
            <b>Row × column</b> = isi 1 shaft (column selang-seling ditulis mis. <b>29/28</b>). <b>Shaft</b> A–E = susunan shaft pertama s/d kelima,
            <b>unset</b> = sisa di shaft teratas yang belum penuh, <b>pinggir</b> = pipa di luar row, column &amp; shaft.
            <b>Qty</b> dihitung otomatis. Foto box wajib, meliputi kondisi packaging, label &amp; susunan packing.
        </span>
    </div>

    <template x-for="(it, i) in f.items" :key="i">
        <div :id="'item-' + i" class="card overflow-hidden" :style="hasErr('items.' + i) && 'border-color:var(--st-crit)'">
            <div class="card-pad !py-3 flex items-center gap-3 border-b" style="border-color:var(--border)">
                <span class="grid place-items-center w-8 h-8 rounded-full text-[13px] font-semibold shrink-0" style="background:var(--surface-2)" x-text="i + 1"></span>
                <span class="min-w-0 flex-1 text-[14px] font-semibold truncate" x-text="summary(it)"></span>
                <span class="chip chip-ok tabular-nums" x-show="qty(it) > 0" x-cloak x-text="nfmt(qty(it)) + ' pcs'"></span>
                <button type="button" class="icon-btn" style="color:var(--st-crit)" x-show="f.items.length > 1" @click="removeItem(i)" :aria-label="'Hapus baris #' + (i + 1)">
                    <x-icon name="trash-2" :size="16" />
                </button>
            </div>
            <div class="card-pad space-y-4">
                <div class="grid grid-cols-1 lg:grid-cols-2 gap-3">
                    <div class="block min-w-0">
                        <span class="label">Customer * <span class="font-normal" style="color:var(--muted)">(cari No. PRO / customer di schedule)</span></span>
                        @include('forms._schedule_search', ['target' => 'it', 'display' => 'it.customer', 'empty' => 'Cari No. PRO / customer', 'error' => '`items.${i}.customer`', 'manual' => 'customer', 'closed' => true])
                        <span class="field-err" x-text="err(`items.${i}.customer`) || err(`items.${i}.order_no`)"></span>
                        <span class="flex items-center gap-2 text-[12px] mt-1" style="color:var(--muted)" x-show="it.order_no" x-cloak>
                            <span x-text="'PRO ' + it.order_no + (it.material_code ? ' · ' + it.material_code : '')"></span>
                            <button type="button" class="underline" @click="it.order_no = ''; it.material_code = ''">Hapus PRO</button>
                        </span>
                    </div>
                    <div class="grid grid-cols-3 gap-2">
                        @foreach ([['dia', 'Dia (mm)', 'mis. 42,7 / 40/20'], ['thickness_mm', 'Tebal (mm)', ''], ['length_mm', 'Panjang (mm)', '']] as [$k, $l, $ph])
                            <label class="block min-w-0">
                                <span class="label">{{ $l }} *</span>
                                <input type="text" inputmode="decimal" class="input w-full" x-model="it.{{ $k }}" maxlength="20" placeholder="{{ $ph }}"
                                       @if ($k !== 'dia') @input="it.{{ $k }} = cleanDecimal($event.target.value); $event.target.value = it.{{ $k }}" @endif
                                       :class="err(`items.${i}.{{ $k }}`) && 'is-invalid'" :data-error="err(`items.${i}.{{ $k }}`) ? 1 : null">
                                <span class="field-err" x-text="err(`items.${i}.{{ $k }}`)"></span>
                            </label>
                        @endforeach
                    </div>
                </div>

                {{-- susunan: row × column = isi 1 shaft --}}
                <div class="rounded-xl p-3 space-y-3" style="background:var(--surface-2)">
                    <div class="grid grid-cols-2 sm:grid-cols-[1fr_1fr_2fr] gap-3 items-end">
                        <label class="block min-w-0">
                            <span class="label">Row *</span>
                            <input type="number" inputmode="numeric" min="1" :max="cfg.maxRows" class="input w-full" x-model="it.rows" @input="refillShafts(it)"
                                   :class="err(`items.${i}.rows`) && 'is-invalid'" :data-error="err(`items.${i}.rows`) ? 1 : null">
                            <span class="field-err" x-text="err(`items.${i}.rows`)"></span>
                        </label>
                        <label class="block min-w-0">
                            <span class="label">Column *</span>
                            <input type="text" inputmode="numeric" class="input w-full" x-model="it.columns" maxlength="15" placeholder="16 / 29/28"
                                   @input="it.columns = $event.target.value.replace(/[^\d\/]/g, ''); $event.target.value = it.columns; refillShafts(it)"
                                   :class="err(`items.${i}.columns`) && 'is-invalid'" :data-error="err(`items.${i}.columns`) ? 1 : null">
                            <span class="field-err" x-text="err(`items.${i}.columns`)"></span>
                        </label>
                        <div class="col-span-2 sm:col-span-1 text-[13px] pb-2.5" style="color:var(--ink-2)">
                            <span x-show="perShaft(it)">Isi 1 shaft = <b class="tabular-nums" x-text="nfmt(perShaft(it)) + ' pcs'"></b>
                                <span x-show="String(it.columns).includes('/')" style="color:var(--muted)" x-text="'(selang-seling ' + it.columns + ')'"></span></span>
                            <span x-show="!perShaft(it)" style="color:var(--muted)">Isi row &amp; column untuk menghitung isi 1 shaft.</span>
                        </div>
                    </div>

                    <div>
                        <div class="flex flex-wrap items-center gap-2 mb-1.5">
                            <span class="label !mb-0">Shaft * <span class="font-normal" style="color:var(--muted)">(jumlah shaft penuh)</span></span>
                            <div class="seg">
                                <template x-for="n in 5" :key="n">
                                    <button type="button" :class="it.shaft_count === n && 'on'" :disabled="!perShaft(it)" @click="fillShafts(it, n)" x-text="n"></button>
                                </template>
                            </div>
                        </div>
                        <div class="grid grid-cols-5 gap-2">
                            @foreach ($shafts as $label => $col)
                                <label class="block min-w-0">
                                    <span class="label text-center">{{ $label }}</span>
                                    <input type="number" inputmode="numeric" min="0" class="input w-full text-center" x-model="it.{{ $col }}" @input="it.shaft_count = 0"
                                           :class="err(`items.${i}.{{ $col }}`) && 'is-invalid'" :data-error="err(`items.${i}.{{ $col }}`) ? 1 : null">
                                </label>
                            @endforeach
                        </div>
                        <span class="field-err" x-text="{{ collect($shafts)->map(fn ($c) => "err(`items.\${i}.$c`)")->join(' || ') }}"></span>
                    </div>

                    <div class="grid grid-cols-3 gap-3">
                        <label class="block min-w-0">
                            <span class="label">Unset</span>
                            <input type="number" inputmode="numeric" min="0" class="input w-full" x-model="it.unset_qty" placeholder="0"
                                   :class="err(`items.${i}.unset_qty`) && 'is-invalid'" :data-error="err(`items.${i}.unset_qty`) ? 1 : null">
                        </label>
                        <label class="block min-w-0">
                            <span class="label">Pinggir</span>
                            <input type="number" inputmode="numeric" min="0" class="input w-full" x-model="it.edge_qty" placeholder="0"
                                   :class="err(`items.${i}.edge_qty`) && 'is-invalid'" :data-error="err(`items.${i}.edge_qty`) ? 1 : null">
                        </label>
                        <div class="min-w-0">
                            <span class="label">Qty (otomatis)</span>
                            <div class="input w-full font-semibold tabular-nums flex items-center" style="background:var(--surface)" x-text="nfmt(qty(it)) + ' pcs'"></div>
                        </div>
                    </div>
                    <span class="field-err" x-text="err(`items.${i}.unset_qty`) || err(`items.${i}.edge_qty`)"></span>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                    <label class="block min-w-0">
                        <span class="label">No. box *</span>
                        <input class="input w-full" x-model="it.box_no" maxlength="30" placeholder="mis. 821"
                               :class="err(`items.${i}.box_no`) && 'is-invalid'" :data-error="err(`items.${i}.box_no`) ? 1 : null">
                        <span class="field-err" x-text="err(`items.${i}.box_no`)"></span>
                    </label>
                    <label class="block min-w-0">
                        <span class="label">Operator *</span>
                        <input class="input w-full" x-model="it.operator" maxlength="150" placeholder="mis. Ridwan, Ilham"
                               :class="err(`items.${i}.operator`) && 'is-invalid'" :data-error="err(`items.${i}.operator`) ? 1 : null">
                        <span class="field-err" x-text="err(`items.${i}.operator`)"></span>
                    </label>
                    <label class="block min-w-0">
                        <span class="label">Checker *</span>
                        <input class="input w-full" x-model="it.checker" maxlength="100" placeholder="Nama checker"
                               :class="err(`items.${i}.checker`) && 'is-invalid'" :data-error="err(`items.${i}.checker`) ? 1 : null">
                        <span class="field-err" x-text="err(`items.${i}.checker`)"></span>
                    </label>
                </div>

                <div :data-error="err(`items.${i}.attachments`) ? 1 : null">
                    @include('forms._photos', ['row' => 'it', 'label' => 'Foto box * (kondisi packaging, label & susunan packing; maks. 5)'])
                    <span class="field-err" x-text="err(`items.${i}.attachments`)"></span>
                </div>
            </div>
        </div>
    </template>

    <div>
        <button type="button" class="btn w-full sm:w-auto" style="border-style:dashed" @click="addItem()" :disabled="f.items.length >= cfg.maxItems">
            <x-icon name="plus" :size="16" />Tambah box
        </button>
        <p class="text-[12px] mt-2" style="color:var(--muted)">
            Box baru otomatis membawa customer, PRO, ukuran, row, column, operator &amp; checker dari baris sebelumnya (bisa diganti).
            Maks. <span x-text="cfg.maxItems"></span> box per form (satu lembar PRD/PP/27); box berikutnya diisi di form baru.
        </p>
        <span class="field-err" x-text="err('items')"></span>
    </div>

    <div class="sticky-bar -mx-4 lg:-mx-6 px-4 lg:px-6 py-3 flex flex-wrap items-center gap-x-3 gap-y-2">
        <span class="text-[13px] flex-1 min-w-[150px]" :style="message && 'color:var(--bad)'"
              x-text="message || `${f.items.length} box · Qty ${nfmt(totalQty())} pcs`"></span>
        <a href="{{ $form ? route('forms.packing-verification.show', $form) : route('forms.production.index') }}" class="btn">Batal</a>
        <button type="button" class="btn btn-primary !px-6" :disabled="saving" @click="save()">
            <span x-show="!saving">Simpan</span><span x-show="saving" x-cloak>Menyimpan…</span>
        </button>
    </div>
</div>
</x-layouts.app>
