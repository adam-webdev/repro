{{--
    Satu bagian halaman Performance Mesin seperti sheet Excel GRF: tabel di kiri, grafik di kanan.
    $id = id grafik, $title, $sub, $info (HTML daftar rumus, opsional),
    $cols = [[key, label, jenis: int|kg|pct|dec1|dec3]], $rows = [[label, metrik, tebal?]].
--}}
@php
    $fmt = function ($v, string $kind) {
        if ($v === null) {
            return '–';
        }

        return match ($kind) {
            'pct' => number_format($v, 1, ',', '.').'%',
            'dec1' => number_format($v, 1, ',', '.'),
            'dec3' => number_format($v, 3, ',', '.'),
            default => number_format($v, 0, ',', '.'),
        };
    };
@endphp
<div class="card card-pad perf-section" :class="full === '{{ $id }}' && 'perf-full'">
    <div class="flex items-start justify-between gap-2">
        <div class="min-w-0">
            <div class="card-title flex items-center gap-1">{{ $title }}
                @isset($info)<x-info-tip>{!! $info !!}</x-info-tip>@endisset
            </div>
            <div class="card-sub">{{ $sub }}</div>
        </div>
        <button type="button" class="full-btn" @click="toggleFull('{{ $id }}')" :title="full === '{{ $id }}' ? 'Kecilkan (Esc)' : 'Perbesar grafik'"
                :aria-label="full === '{{ $id }}' ? 'Kecilkan grafik' : 'Perbesar grafik ke layar penuh'">
            <x-icon name="maximize-2" :size="16" x-show="full !== '{{ $id }}'" /><x-icon name="minimize-2" :size="16" x-show="full === '{{ $id }}'" x-cloak />
        </button>
    </div>
    <div class="mt-3 grid grid-cols-1 xl:grid-cols-[minmax(0,5fr)_minmax(0,7fr)] gap-4 items-start" :class="full === '{{ $id }}' && '!grid-cols-1'">
        <div class="overflow-auto max-h-[420px] rounded-lg border perf-table" style="border-color:var(--border)" x-show="full !== '{{ $id }}'">
            <table class="tbl tbl-striped tbl-compact">
                <thead><tr>
                    <th>{{ $firstCol ?? '' }}</th>
                    @foreach ($cols as [$key, $label])<th class="num">{{ $label }}</th>@endforeach
                </tr></thead>
                <tbody>
                    @forelse ($rows as $row)
                        <tr class="{{ ($row[2] ?? false) ? 'perf-total' : '' }}">
                            <td>{{ $row[0] }}</td>
                            @foreach ($cols as [$key, $label, $kind])
                                <td class="num">{{ ($row[1]['hours'] ?? 1) ? $fmt($row[1][$key] ?? null, $kind) : '–' }}</td>
                            @endforeach
                        </tr>
                    @empty
                        <tr><td colspan="{{ count($cols) + 1 }}" class="text-center py-6" style="color:var(--muted)">Belum ada data</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div id="{{ $id }}" class="min-h-[320px] min-w-0"></div>
    </div>
</div>
