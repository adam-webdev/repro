{{--
    Check sheet CS MTM (mesin EXSW) untuk satu pengecekan `c` (indeks `i`), mengikuti kolom J–U kertas 01/CS/MTM/I/2023:
    No · Inspection item · Standard (nominal, toleransi) · Instrument · titik · hasil ukur 1–5 · Judge OK / NG.
    Item 1–10 wajib (5 angka desimal + judge), appearance 11–15 hanya judge (opsional).
--}}
<div class="cs-sheet space-y-3 w-full md:w-max md:max-w-full">
    <div class="flex flex-wrap items-center gap-2">
        <span class="text-[13px] font-semibold">Check sheet CS MTM</span>
        <span class="text-[12px]" style="color:var(--muted)" x-text="cfg.csMtm.part + ' · 01/CS/MTM/I/2023'"></span>
        <span class="chip chip-muted !text-[11.5px] tabular-nums" x-text="sheetProgress(c).done + '/' + sheetProgress(c).total + ' terisi'"></span>
        <span class="chip chip-crit !text-[11.5px]" x-show="sheetProgress(c).ng" x-cloak x-text="sheetProgress(c).ng + ' NG'"></span>
    </div>
    <p class="text-[12px]" style="color:var(--ink-2)">Item 1–10: hasil ukur no. 1–5 wajib angka desimal (boleh 0, maks. 2 angka di belakang koma, mis. 26,45) dan Judge wajib OK / NG. Appearance 11–15 opsional.</p>
    <span class="field-err" :data-error="sheetErrCount(i) ? 1 : null" x-show="sheetErrCount(i)" x-cloak
          x-text="err(`checks.${i}.check_sheet`) || (sheetErrCount(i) + ' isian check sheet belum lengkap / salah (ditandai merah).')"></span>

    <div class="rounded-lg border overflow-hidden" style="border-color:var(--border)">
        <div class="hidden md:grid grid-cols-[210px_repeat(5,64px)_100px] gap-2 px-3 py-2 text-[11.5px] font-semibold uppercase tracking-wider" style="background:var(--surface-2);color:var(--muted)">
            <span>A. Dimension · standar · alat</span>
            <template x-for="n in cfg.csMtm.samples" :key="n"><span class="text-center" x-text="n"></span></template>
            <span class="text-center">Judge</span>
        </div>
        <template x-for="r in cfg.csMtm.rows" :key="r.key">
            <div class="grid grid-cols-1 md:grid-cols-[210px_repeat(5,64px)_100px] gap-2 px-3 py-2 md:items-center"
                 :class="r.first && 'border-t'" style="border-color:var(--border)">
                <div class="min-w-0 text-[13px] leading-snug">
                    <template x-if="r.first">
                        <div>
                            <span class="font-semibold" x-text="r.no + '. ' + r.item"></span>
                            <span class="block text-[11.5px]" style="color:var(--muted)" x-text="r.nominal + ' (' + r.tolerance + ') · ' + r.instrument"></span>
                        </div>
                    </template>
                    <span class="chip chip-muted !text-[11px] mt-0.5" x-show="r.point" x-text="'Titik ' + r.point"></span>
                </div>
                <div class="grid grid-cols-5 md:contents gap-1.5">
                    <template x-for="(v, n) in c.check_sheet.dimension[r.key].values" :key="n">
                        <input type="text" inputmode="decimal" class="input sheet-num !px-1 !text-[14px] md:!text-[15px] text-center w-full tabular-nums" placeholder="0,00"
                               :value="v" @input="c.check_sheet.dimension[r.key].values[n] = cleanDecimal($event.target.value); $event.target.value = c.check_sheet.dimension[r.key].values[n]"
                               :aria-label="r.no + ' ' + r.item + ' ' + r.point + ' no. ' + (n + 1)"
                               :class="err(`checks.${i}.check_sheet.dimension.${r.key}.values.${n}`) && 'is-invalid'"
                               :data-error="err(`checks.${i}.check_sheet.dimension.${r.key}.values.${n}`) ? 1 : null"
                               :title="err(`checks.${i}.check_sheet.dimension.${r.key}.values.${n}`)">
                    </template>
                    <div class="seg-lg !p-[2px] col-span-5 md:col-span-1" role="group" :aria-label="'Judge ' + r.no + ' ' + r.point"
                         :class="err(`checks.${i}.check_sheet.dimension.${r.key}.judge`) && 'is-invalid border'"
                         :data-error="err(`checks.${i}.check_sheet.dimension.${r.key}.judge`) ? 1 : null"
                         :title="err(`checks.${i}.check_sheet.dimension.${r.key}.judge`)">
                        <button type="button" class="!h-8 !text-[13px] conform-ok" :class="c.check_sheet.dimension[r.key].judge === 'OK' && 'on'" @click="c.check_sheet.dimension[r.key].judge = 'OK'">OK</button>
                        <button type="button" class="!h-8 !text-[13px] conform-ng" :class="c.check_sheet.dimension[r.key].judge === 'NG' && 'on'" @click="c.check_sheet.dimension[r.key].judge = 'NG'">NG</button>
                    </div>
                </div>
            </div>
        </template>

        <div class="px-3 py-2 text-[11.5px] font-semibold uppercase tracking-wider border-t" style="background:var(--surface-2);color:var(--muted);border-color:var(--border)">B. Appearance · Visual <span class="normal-case font-normal">(opsional)</span></div>
        <div class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-3">
            <template x-for="a in cfg.csMtm.appearance" :key="a.no">
                <div class="flex items-center gap-3 px-3 py-2 border-t" style="border-color:var(--border)">
                    <div class="min-w-0 flex-1 text-[13px] leading-snug">
                        <span class="font-semibold" x-text="a.no + '. ' + a.item"></span>
                        <span class="block text-[11.5px]" style="color:var(--muted)" x-text="a.standard"></span>
                    </div>
                    <div class="seg-lg !p-[2px] w-[104px] shrink-0" role="group" :aria-label="'Judge ' + a.no + ' ' + a.item"
                         :class="err(`checks.${i}.check_sheet.appearance.${a.no}`) && 'is-invalid border'" :data-error="err(`checks.${i}.check_sheet.appearance.${a.no}`) ? 1 : null">
                        <button type="button" class="!h-8 !text-[13px] conform-ok" :class="c.check_sheet.appearance[a.no] === 'OK' && 'on'" @click="setJudge(c.check_sheet.appearance, a.no, 'OK')">OK</button>
                        <button type="button" class="!h-8 !text-[13px] conform-ng" :class="c.check_sheet.appearance[a.no] === 'NG' && 'on'" @click="setJudge(c.check_sheet.appearance, a.no, 'NG')">NG</button>
                    </div>
                </div>
            </template>
        </div>
    </div>
</div>
