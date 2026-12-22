<x-layouts.app title="Riwayat Import Schedule">
@php $num = fn ($v) => number_format((int) $v, 0, ',', '.'); @endphp
<div class="card">
    <div class="card-pad !pb-2 flex flex-wrap items-center gap-3">
        <div class="flex-1 min-w-[220px]">
            <div class="card-title">Riwayat import schedule</div>
            <div class="card-sub">Setiap upload file schedule tercatat: siapa, kapan, file apa, tanggal jadwal, jumlah baris, dan pesan error / peringatannya. File bisa diunduh ulang.</div>
        </div>
        <a href="{{ route('schedules.index') }}" class="btn"><x-icon name="calendar-days" :size="16" />Kembali ke jadwal</a>
    </div>
    <div class="overflow-x-auto px-2 pb-2">
        <table class="tbl">
            <thead><tr><th>Waktu</th><th>File</th><th>Oleh</th><th>Tanggal jadwal</th><th class="num">Baris</th><th class="num">Diganti</th><th>Status</th><th>Pesan</th></tr></thead>
            <tbody>
            @forelse ($imports as $i)
                <tr>
                    <td class="whitespace-nowrap">{{ $i->created_at->format('d/m/Y H:i') }}</td>
                    <td class="max-w-[280px]">
                        @if ($i->file_path)
                            <a href="{{ route('schedules.imports.file', $i) }}" class="inline-flex items-center gap-1 underline underline-offset-2 truncate max-w-full" title="Unduh {{ $i->file_name }}">
                                <x-icon name="download" :size="14" /><span class="truncate">{{ $i->file_name }}</span>
                            </a>
                        @else
                            <span class="truncate">{{ $i->file_name }}</span>
                        @endif
                    </td>
                    <td><x-user-link :employee="$i->user?->employee_id" :name="$i->user?->name ?? '–'" /></td>
                    <td class="whitespace-nowrap">
                        @if ($i->date_from)
                            <a href="{{ route('schedules.index', ['from' => $i->date_from->toDateString(), 'to' => $i->date_to->toDateString()]) }}" class="underline underline-offset-2">
                                {{ $i->date_from->format('d/m/Y') }}{{ $i->date_to->ne($i->date_from) ? ' – '.$i->date_to->format('d/m/Y') : '' }}
                            </a>
                        @else
                            –
                        @endif
                    </td>
                    <td class="num">{{ $i->status === 'done' ? $num($i->rows_imported) : '–' }}</td>
                    <td class="num">{{ $i->rows_replaced ? $num($i->rows_replaced) : '–' }}</td>
                    <td><span class="chip {{ $i->status === 'done' ? 'chip-ok' : 'chip-crit' }}">{{ \App\Models\ScheduleImport::STATUSES[$i->status] ?? $i->status }}</span></td>
                    <td class="min-w-[220px]">
                        @if ($i->messages)
                            <details>
                                <summary class="cursor-pointer text-[12.5px]">{{ count($i->messages) }} {{ $i->status === 'done' ? 'peringatan' : 'error' }}</summary>
                                <ul class="list-disc pl-5 mt-1 space-y-0.5 text-[12.5px] max-h-56 overflow-y-auto">
                                    @foreach ($i->messages as $m)<li>{{ $m }}</li>@endforeach
                                </ul>
                            </details>
                        @else
                            <span style="color:var(--muted)">–</span>
                        @endif
                    </td>
                </tr>
            @empty
                <tr><td colspan="8" class="text-center !py-8" style="color:var(--muted)">Belum ada import schedule.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
    <div class="px-4 pb-3">{{ $imports->links() }}</div>
</div>
</x-layouts.app>
