<?php

namespace App\Http\Controllers;

use App\Models\Area;
use App\Models\Customer;
use App\Models\Machine;
use App\Models\ProductionSchedule;
use App\Models\ScheduleImport;
use App\Models\ScheduleProStatus;
use App\Services\Export\ScheduleExport;
use App\Services\ScheduleService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Schedule produksi: daftar (dipantau supervisor & karu), import Excel schedule, tambah / edit / hapus baris (supervisor),
 * dan pencarian PRO untuk diisi otomatis di form karu.
 */
class ScheduleController extends Controller
{
    /** Baris schedule per halaman daftar (data tidak diambil sekaligus). */
    private const PER_PAGE = 20;

    public function __construct(private ScheduleService $service) {}

    public function index(Request $request): View
    {
        [$from, $to, $base, $filtered] = $this->filteredQuery($request);
        $totals = (clone $filtered)->toBase()->selectRaw('COUNT(*) as row_count, COUNT(DISTINCT order_no) as pro_count, COALESCE(SUM(COALESCE(daily_planned_qty, planned_qty)), 0) as total_plan,
            COUNT(DISTINCT customer_id) as customer_count, COUNT(DISTINCT machine_id) as machine_count')->first();
        $topCustomer = (clone $filtered)->toBase()->whereNotNull('customer_id')->groupBy('customer_id')
            ->selectRaw('customer_id, SUM(COALESCE(daily_planned_qty, planned_qty)) as plan')->orderByDesc('plan')->first();
        $summary = [
            'rows' => (int) $totals->row_count, 'pros' => (int) $totals->pro_count, 'plan' => (int) $totals->total_plan,
            'customers' => (int) $totals->customer_count, 'machines' => (int) $totals->machine_count,
            'top_customer' => $topCustomer ? ['name' => Customer::whereKey($topCustomer->customer_id)->value('name'), 'plan' => (int) $topCustomer->plan] : null,
            'actual_ok' => $this->service->actualOk(clone $filtered),
        ];
        // jumlah PRO per status tidak ikut filter status, supaya kartu status tetap lengkap saat salah satunya diklik
        $summary['no_pro'] = (clone $base)->whereNull('order_no')->count();
        foreach (['open', 'proses', 'selesai', 'cancel'] as $status) {
            $summary[$status] = $this->service->whereStatus(clone $base, $status)->distinct()->count('order_no');
        }

        $schedules = $filtered->with(['machine:id,code,type', 'area:id,name', 'customer:id,name', 'updater:id,name'])
            ->leftJoin('machines as m', 'm.id', '=', 'production_schedules.machine_id')
            ->orderBy('schedule_date')->orderByRaw('m.code IS NULL')->orderBy('m.code')->orderByRaw('start_at IS NULL')->orderBy('start_at')->orderBy('production_schedules.id')
            ->select('production_schedules.*')->paginate(self::PER_PAGE)->withQueryString();

        return view('schedules.index', [
            'schedules' => $schedules,
            'progress' => $this->service->progress($schedules->getCollection()),
            'dailyPlans' => $this->service->dailyPlans($schedules->getCollection()),
            'summary' => $summary,
            'from' => $from,
            'to' => $to,
            'areas' => Area::orderBy('name')->get(['id', 'name']),
            'machines' => Machine::where('is_active', true)->orderBy('code')->get(['id', 'code', 'type', 'area_id']),
            'customers' => Customer::pickList(),
            'canEdit' => $request->user()->hasRole('produksi'),
            'lastDate' => ProductionSchedule::max('schedule_date'),
        ]);
    }

    public function import(Request $request): RedirectResponse
    {
        $request->validate(['file' => 'required|file|extensions:xlsx,xlsm|max:51200'], [
            'file.required' => 'Pilih file Excel schedule terlebih dahulu.',
            'file.extensions' => $request->file('file')?->getClientOriginalExtension() === 'xlsb'
                ? 'File .xlsb (Excel Binary) belum bisa dibaca. Buka di Excel, lalu File › Save As › pilih Excel Workbook (.xlsx) atau Excel Macro-Enabled Workbook (.xlsm), lalu import file itu.'
                : 'File harus berformat .xlsx atau .xlsm',
            'file.max' => 'Ukuran file maksimal 50 MB',
        ]);
        $file = $request->file('file');
        @set_time_limit(300);
        // file disimpan untuk riwayat import (bisa diunduh ulang), baik tersimpan maupun ditolak
        $safe = preg_replace('/[^A-Za-z0-9._-]/', '_', $file->getClientOriginalName());
        $history = [
            'user_id' => $request->user()->id,
            'file_name' => $file->getClientOriginalName(),
            'file_path' => $file->storeAs('schedule-imports', now()->format('Ymd_His').'_'.$safe, 'local') ?: null,
        ];
        $parsed = $this->service->parse($file->getRealPath());
        if ($parsed['errors']) {
            ScheduleImport::create($history + ['status' => 'failed', 'messages' => $parsed['errors']]);

            return back()->with('importErrors', $parsed['errors'])->with('importFile', $file->getClientOriginalName());
        }
        try {
            $result = $this->service->import($parsed['rows'], $request->user(), $file->getClientOriginalName());
        } catch (ValidationException $e) {
            ScheduleImport::create($history + ['status' => 'failed', 'messages' => collect($e->errors())->flatten()->all()]);

            throw $e;
        }
        $first = $parsed['dates'][0];
        $last = end($parsed['dates']);
        ScheduleImport::create($history + [
            'status' => 'done', 'date_from' => $first, 'date_to' => $last,
            'rows_imported' => $result['inserted'], 'rows_replaced' => $result['replaced'], 'messages' => $parsed['warnings'],
        ]);

        return redirect()->route('schedules.index', ['from' => $first, 'to' => $last])->with('success',
            'Schedule '.Carbon::parse($first)->format('d/m/Y').($first !== $last ? ' – '.Carbon::parse($last)->format('d/m/Y') : '')
            .' tersimpan: '.$result['inserted'].' baris'.($result['replaced'] ? ', menggantikan '.$result['replaced'].' baris lama tanggal yang sama' : '').'.')
            ->with('importWarnings', $parsed['warnings']);
    }

    /** Riwayat import schedule: siapa, kapan, file apa, tanggal & jumlah baris, pesan error / peringatan. */
    public function imports(): View
    {
        return view('schedules.imports', [
            'imports' => ScheduleImport::with('user:id,name,employee_id')->latest()->latest('id')->paginate(20),
        ]);
    }

    /** Unduh ulang file schedule yang pernah diimport. */
    public function importFile(ScheduleImport $scheduleImport): StreamedResponse
    {
        abort_unless($scheduleImport->file_path && Storage::disk('local')->exists($scheduleImport->file_path), 404);

        return Storage::disk('local')->download($scheduleImport->file_path, $scheduleImport->file_name);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request, null);
        $schedule = ProductionSchedule::create($data + ['source' => 'manual', 'created_by' => $request->user()->id, 'updated_by' => $request->user()->id]);

        return $this->backToList($request, ($schedule->order_no ? 'PRO '.$schedule->order_no : 'Baris tanpa No. PRO').' ditambahkan ke schedule.');
    }

    /**
     * Edit satu baris. PRO Selesai / Cancel terkunci. Baris tanggal lalu: tanggal & kolom yang sudah terisi tetap
     * (nilai lama dipakai apa pun isian yang dikirim), hanya kolom yang masih kosong yang bisa diisi.
     */
    public function update(Request $request, ProductionSchedule $schedule): RedirectResponse
    {
        if ($reason = $this->service->lockReason($schedule)) {
            return $this->backToList($request, $reason, 'error');
        }
        if ($this->service->isPast($schedule)) {
            $request->merge(array_filter(self::editableValues($schedule), fn ($v) => $v !== null && $v !== ''));
        }
        $schedule->update($this->validated($request, $schedule) + ['updated_by' => $request->user()->id]);

        return $this->backToList($request, 'Schedule '.($schedule->order_no ? 'PRO '.$schedule->order_no : 'tanpa No. PRO').' diperbarui.');
    }

    /** Hapus satu baris: tidak untuk tanggal lalu atau PRO Selesai / Cancel. */
    public function destroy(Request $request, ProductionSchedule $schedule): RedirectResponse
    {
        if ($reason = $this->service->lockReason($schedule)) {
            return $this->backToList($request, $reason, 'error');
        }
        // tanggal lalu: boleh dihapus hanya bila belum ada hasil produksi untuk PRO, mesin & tanggal itu (mis. baris salah input PPIC)
        if ($this->service->isPast($schedule) && $this->service->hasOutput($schedule)) {
            return $this->backToList($request, 'Schedule tanggal '.$schedule->schedule_date->format('d/m/Y').' sudah ada hasil produksinya dan tidak bisa dihapus. Pakai Cancel / Selesai bila PRO-nya dihentikan.', 'error');
        }
        $schedule->delete();

        return $this->backToList($request, 'Schedule PRO '.$schedule->order_no.' dihapus.');
    }

    /** Supervisor menandai PRO selesai / cancel (tidak muncul lagi di pencarian form karu) atau membukanya lagi. */
    public function status(Request $request): RedirectResponse
    {
        $d = $request->validate([
            'order_no' => ['required', 'string', 'max:20', 'regex:/^\d+$/', 'exists:production_schedules,order_no'],
            'status' => 'required|in:selesai,cancel,open',
            'note' => 'nullable|required_if:status,cancel|string|max:255',
        ], ['note.required_if' => 'Alasan cancel wajib diisi.'], ['note' => 'Keterangan']);
        $note = filled($d['note'] ?? null) ? strip_tags(trim($d['note'])) : null;
        $this->service->setStatus($d['order_no'], $d['status'], $note, $request->user());
        $label = ['selesai' => 'ditandai Selesai', 'cancel' => 'di-cancel', 'open' => 'dibuka lagi'][$d['status']];

        return $this->backToList($request, 'PRO '.$d['order_no'].' '.$label.'.');
    }

    /**
     * Export Excel sesuai filter halaman: sheet DATA (kolom seperti template schedule, kolom actual dari Form Rekapan karu)
     * dan sheet INPUT KARU (semua isian karu pada rentang tanggal itu, termasuk PRO di luar schedule).
     */
    public function export(Request $request, ScheduleExport $export): StreamedResponse|RedirectResponse
    {
        [$from, $to, , $filtered] = $this->filteredQuery($request);
        if (Carbon::parse($from)->diffInDays(Carbon::parse($to)) > ScheduleExport::MAX_DAYS) {
            return back()->with('error', 'Export schedule maksimal '.(ScheduleExport::MAX_DAYS + 1).' hari. Persempit rentang tanggal.');
        }
        $schedules = $filtered->with(['machine:id,code,type', 'area:id,name', 'customer:id,name'])
            ->leftJoin('machines as m', 'm.id', '=', 'production_schedules.machine_id')
            ->orderBy('schedule_date')->orderByRaw('m.code IS NULL')->orderBy('m.code')->orderByRaw('start_at IS NULL')->orderBy('start_at')->orderBy('production_schedules.id')
            ->select('production_schedules.*')->get();
        $book = $export->build($schedules, $from, $to, [
            'area_id' => $request->integer('area_id') ?: null,
            'machine_id' => $request->integer('machine_id') ?: null,
            'types' => config('production.processes.'.$request->input('process'), []),
        ]);

        return response()->streamDownload(function () use ($book) {
            IOFactory::createWriter($book, 'Xlsx')->save('php://output');
        }, $export->filename($from, $to), ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']);
    }

    /**
     * Filter halaman schedule (tanggal, area, mesin, proses, cari, status PRO).
     *
     * @return array{0: string, 1: string, 2: Builder, 3: Builder} [from, to, query tanpa filter status, query lengkap]
     */
    private function filteredQuery(Request $request): array
    {
        $request->validate([
            'from' => 'nullable|date_format:Y-m-d', 'to' => 'nullable|date_format:Y-m-d',
            'area_id' => 'nullable|integer', 'machine_id' => 'nullable|integer', 'process' => 'nullable|string|max:30',
            'q' => 'nullable|string|max:100', 'status' => 'nullable|in:open,proses,selesai,cancel',
        ]);
        $from = $request->input('from') ?: now()->toDateString();
        $to = max($from, $request->input('to') ?: $from);
        $types = config('production.processes.'.$request->input('process'), []);
        $q = trim((string) $request->input('q'));

        $base = ProductionSchedule::query()
            ->whereBetween('schedule_date', [$from, $to])
            ->when($request->input('area_id'), fn ($w, $id) => $w->where('production_schedules.area_id', $id))
            ->when($request->input('machine_id'), fn ($w, $id) => $w->where('production_schedules.machine_id', $id))
            ->when($types, fn ($w) => $w->whereHas('machine', fn ($m) => $m->whereIn('type', $types)))
            ->when($q !== '', fn ($w) => $this->service->whereMatches($w, $q));
        $filtered = (clone $base)->when($request->input('status'), fn ($w, $status) => $this->service->whereStatus($w, $status));

        return [$from, $to, $base, $filtered];
    }

    /** Cari PRO / customer di schedule untuk isian otomatis form karu (JSON); closed=1 ikut PRO selesai / cancel (Packing, Repair). */
    public function search(Request $request): JsonResponse
    {
        $request->validate(['q' => 'nullable|string|max:60', 'date' => 'nullable|date_format:Y-m-d', 'closed' => 'nullable|boolean']);

        return response()->json(['rows' => $this->service->search((string) $request->input('q'), $request->input('date') ?: now()->toDateString(), $request->boolean('closed'))]);
    }

    /**
     * Nilai isian edit sebuah baris (format sama dengan form), untuk mengunci kolom yang sudah terisi pada tanggal lalu.
     *
     * @return array<string, mixed>
     */
    public static function editableValues(ProductionSchedule $s): array
    {
        $dec = function ($v): ?string {
            if ($v === null) {
                return null;
            }
            $text = str_contains((string) $v, '.') ? rtrim(rtrim((string) $v, '0'), '.') : (string) $v;

            return $text === '' ? '0' : $text;
        };

        return [
            'schedule_date' => $s->schedule_date->toDateString(), 'machine_id' => $s->machine_id, 'order_no' => $s->order_no,
            'customer' => $s->customer?->name, 'material_code' => $s->material_code, 'ps' => $s->ps, 'spec' => $s->spec,
            'diameter_mm' => $s->diameter_mm, 'thickness_mm' => $dec($s->thickness_mm), 'length_mm' => $dec($s->length_mm),
            'start_at' => $s->start_at?->format('Y-m-d\TH:i'), 'finish_at' => $s->finish_at?->format('Y-m-d\TH:i'),
            'std_per_hour' => $s->std_per_hour, 'material_lt' => $s->material_lt, 'planned_qty' => $s->planned_qty,
            'daily_planned_qty' => $s->daily_planned_qty,
            'planned_kg' => $dec($s->planned_kg), 'setup_time' => $dec($s->setup_time), 'work_time' => $dec($s->work_time),
            'remarks' => $s->remarks, 'total_hours' => $dec($s->total_hours),
            'ppic_status' => $s->ppic_status ?? '', 'size_code' => $s->size_code, 'running_hours' => $dec($s->running_hours),
            'start_hour' => $dec($s->start_hour), 'stop_hour' => $dec($s->stop_hour),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request, ?ProductionSchedule $schedule): array
    {
        // tidak bisa backdate: tanggal baru hanya hari ini sampai MAX_DAYS_AHEAD hari ke depan (baris tanggal lalu tanggalnya terkunci)
        [$firstDay, $lastDay] = $this->service->dateWindow();
        $keepsPastDate = $schedule && $this->service->isPast($schedule);
        $d = $request->validate([
            'schedule_date' => ['required', 'date_format:Y-m-d', ...($keepsPastDate ? [] : ['after_or_equal:'.$firstDay, 'before_or_equal:'.$lastDay])],
            // No. PRO & mesin boleh kosong dulu (PPIC belum mengisi), dilengkapi belakangan
            'machine_id' => 'nullable|integer|exists:machines,id',
            'order_no' => ['nullable', 'string', 'max:20', 'regex:/^\d+$/'],
            'customer' => ['nullable', 'string', 'max:150', "regex:/^[\pL\pN\s&.,()\/'\-]+$/u"],
            'material_code' => 'nullable|string|max:60',
            'ps' => 'nullable|string|max:30',
            'spec' => 'nullable|string|max:60',
            // D: angka (22,2) atau ukuran pipa kotak (32/32)
            'diameter_mm' => ['nullable', 'string', 'max:20', fn ($attribute, $value, $fail) => ProductionSchedule::normalizeDiameter($value) === false
                ? $fail('D harus angka (mis. 22,2) atau ukuran pipa kotak (mis. 32/32).') : null],
            'thickness_mm' => 'nullable|numeric|min:0|max:1000',
            'length_mm' => 'nullable|numeric|min:0|max:100000',
            'start_at' => 'nullable|date_format:Y-m-d\TH:i|after_or_equal:2000-01-01|before:2100-01-01',
            'finish_at' => 'nullable|date_format:Y-m-d\TH:i|after_or_equal:start_at|after:1999-12-31|before:2100-01-01',
            'std_per_hour' => 'nullable|integer|min:0|max:1000000',
            'material_lt' => 'nullable|string|max:60',
            'planned_qty' => 'nullable|integer|min:0|max:10000000',
            'daily_planned_qty' => 'nullable|integer|min:0|max:10000000',
            'planned_kg' => 'nullable|numeric|min:0|max:9999999999',
            'setup_time' => 'nullable|numeric|min:0|max:99999999',
            'work_time' => 'nullable|numeric|min:0|max:99999999',
            'remarks' => 'nullable|string|max:191',
            'total_hours' => 'nullable|numeric|min:0|max:99999999',
            'ppic_status' => ['nullable', Rule::in(ProductionSchedule::PPIC_STATUSES)],
            'size_code' => 'nullable|string|max:30',
            'running_hours' => 'nullable|numeric|min:0|max:99999999',
            'start_hour' => 'nullable|numeric|min:0|max:99999999',
            'stop_hour' => 'nullable|numeric|min:0|max:99999999',
        ], [
            'order_no.regex' => 'No. PRO hanya boleh berisi angka.',
            'customer.regex' => 'Nama customer hanya boleh berisi huruf, angka, spasi, dan tanda & . , ( ) / -',
            'finish_at.after_or_equal' => 'Finish tidak boleh lebih awal dari Start.',
            'schedule_date.after_or_equal' => 'Tanggal sudah lewat. Schedule hanya bisa ditambah untuk hari ini dan ke depan.',
            'schedule_date.before_or_equal' => 'Tanggal paling jauh '.ScheduleService::MAX_DAYS_AHEAD.' hari ke depan ('.Carbon::parse($lastDay)->format('d/m/Y').').',
            'start_at.after_or_equal' => 'Start tidak valid.', 'start_at.before' => 'Start tidak valid.', 'finish_at.after' => 'Finish tidak valid.', 'finish_at.before' => 'Finish tidak valid.',
        ], [
            'schedule_date' => 'Tanggal', 'machine_id' => 'Mesin', 'order_no' => 'No. PRO', 'material_code' => 'Kode material',
            'diameter_mm' => 'D', 'thickness_mm' => 'T', 'length_mm' => 'L', 'start_at' => 'Start', 'finish_at' => 'Finish',
            'std_per_hour' => 'Pcs / jam', 'material_lt' => 'Bahan LT', 'planned_qty' => 'Planning pcs', 'daily_planned_qty' => 'Qty planning hari',
            'planned_kg' => 'Planning kg', 'setup_time' => 'Set up', 'work_time' => 'Jam kerja', 'remarks' => 'Remarks', 'total_hours' => 'Total jam',
            'ppic_status' => 'Status PPIC', 'size_code' => 'Ukuran', 'running_hours' => 'Running (jam)', 'start_hour' => 'Start (jam ke-)', 'stop_hour' => 'Stop (jam ke-)',
        ]);
        // PRO yang sudah Selesai / Cancel tidak bisa ditambahkan / dipindah ke baris lain
        if (filled($d['order_no'] ?? null) && $d['order_no'] !== $schedule?->order_no
            && ($status = ScheduleProStatus::where('order_no', $d['order_no'])->value('status'))) {
            throw ValidationException::withMessages(['order_no' => 'PRO '.$d['order_no'].' sudah '.ucfirst($status).'. Buka lagi status PRO-nya dulu bila memang perlu dijadwalkan.']);
        }
        $this->ensureOneMachinePerPro($d, $schedule);
        $d['diameter_mm'] = ProductionSchedule::normalizeDiameter($d['diameter_mm'] ?? null) ?: null;
        $name = Customer::normalizeName($d['customer'] ?? null);
        unset($d['customer']);
        foreach (['material_code', 'ps', 'spec', 'material_lt', 'remarks', 'size_code'] as $k) {
            $d[$k] = filled($d[$k] ?? null) ? strip_tags(trim($d[$k])) : null;
        }

        return $d + [
            'customer_id' => $name ? Customer::firstOrCreate(['name' => $name])->id : null,
            'area_id' => filled($d['machine_id'] ?? null) ? Machine::whereKey($d['machine_id'])->value('area_id') : null,
        ];
    }

    /**
     * 1 PRO hanya di 1 mesin per hari: tolak baris baru / editan yang membuat PRO yang sama muncul dua kali pada tanggal itu,
     * kecuali mesinnya boleh berbagi PRO (Machine::canShareOrder, mis. CUTC-522 & CUTC-525). Baris lama yang PRO, mesin & tanggalnya tidak diubah tidak diperiksa ulang.
     *
     * @param  array<string, mixed>  $d
     */
    private function ensureOneMachinePerPro(array $d, ?ProductionSchedule $schedule): void
    {
        $pro = $d['order_no'] ?? null;
        $machineId = filled($d['machine_id'] ?? null) ? (int) $d['machine_id'] : null;
        if (blank($pro) || ($schedule && $schedule->order_no === $pro && $schedule->machine_id === $machineId
            && $schedule->schedule_date->toDateString() === $d['schedule_date'])) {
            return;
        }
        $same = ProductionSchedule::with('machine:id,code,type')->whereDate('schedule_date', $d['schedule_date'])->where('order_no', $pro)
            ->when($schedule, fn ($q) => $q->whereKeyNot($schedule->id))->get();
        if ($same->isEmpty()) {
            return;
        }
        $machine = $machineId ? Machine::find($machineId, ['id', 'code', 'type']) : null;
        if ($machine && ! $same->contains('machine_id', $machineId) && $same->every(fn ($s) => $s->machine)
            && Machine::canShareOrder($same->pluck('machine')->push($machine))) {
            return;
        }
        $day = Carbon::parse($d['schedule_date'])->format('d/m/Y');
        $message = $machineId && $same->contains('machine_id', $machineId)
            ? "PRO $pro di mesin ".$same->firstWhere('machine_id', $machineId)->machine->code." tanggal $day sudah ada di schedule. Edit baris yang sudah ada saja, jangan ditambah lagi."
            : "PRO $pro tanggal $day sudah dijadwalkan di mesin ".($same->map(fn ($s) => $s->machine?->code)->filter()->unique()->join(', ') ?: '(mesin belum diisi)')
                .'. 1 PRO hanya boleh di 1 mesin per hari ('.config('production.shared_pro_machines.note').'). Bila mesinnya mau dipindah, edit baris yang sudah ada.';

        throw ValidationException::withMessages(['order_no' => $message]);
    }

    /** Kembali ke daftar dengan filter yang sedang dipakai; $type success / error. */
    private function backToList(Request $request, string $message, string $type = 'success'): RedirectResponse
    {
        $query = array_filter((array) json_decode((string) $request->input('back'), true), fn ($v) => is_scalar($v) && $v !== '');

        return redirect()->route('schedules.index', array_intersect_key($query, array_flip(['from', 'to', 'area_id', 'machine_id', 'process', 'q', 'status', 'page'])))
            ->with($type, $message);
    }
}
