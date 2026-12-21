<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use App\Models\Area;
use App\Models\FormOption;
use App\Models\Machine;
use App\Models\PackingVerification;
use App\Models\ProductionForm;
use App\Models\ProductionSchedule;
use App\Models\RepairReport;
use App\Models\User;
use App\Services\Export\SafeRow;
use App\Services\KaruFormService;
use App\Services\MonitoringDailyService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Writer\XLSX\Writer;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Form Rekapan (dulu Form Produksi) yang diisi Karu. */
class ProductionFormController extends Controller
{
    /** Filter halaman daftar yang dibawa kembali setelah hapus. */
    private const LIST_FILTERS = ['from', 'to', 'shift', 'area_id', 'user_id', 'machine_id', 'dt', 'page'];

    /** Nilai filter area untuk form yang diisi "Semua area" (tanpa area). */
    public const NO_AREA = 'semua';

    public function __construct(private KaruFormService $service) {}

    /** Daftar tanggal yang punya Form Rekapan (sesuai filter), seperti Form Daily Supervisor: tanggal → area → data. */
    public function index(Request $request): View
    {
        $user = $request->user();
        [$query, $from, $to] = $this->filtered($request);

        $forms = $query->select(['production_forms.form_date', 'production_forms.area_id', 'production_forms.user_id'])
            ->selectRaw("'form' kind")
            ->addSelect(['dt_minutes' => ProductionForm::dtMinutesQuery()]);
        // tanggal yang baru berisi laporan Repair / verifikasi Packing ikut tampil (tidak perlu menunggu form rekapan mesin);
        // dilewati bila difilter area, mesin atau level DT karena kedua laporan itu tidak punya area / mesin / DT
        if (! collect(['area_id', 'machine_id', 'dt'])->contains(fn ($k) => self::queryText($request, $k) !== null)) {
            foreach (['repair' => RepairReport::query(), 'packing' => PackingVerification::query()] as $kind => $other) {
                $table = $other->getModel()->getTable();
                $forms->unionAll($other->whereDate('form_date', '>=', $from)->whereDate('form_date', '<=', $to)
                    ->when($user->role === 'karu', fn ($q) => $q->where('user_id', $user->id))
                    ->when($request->filled('shift'), fn ($q) => $q->where('shift', $request->integer('shift')))
                    ->when($request->filled('user_id') && $user->role !== 'karu', fn ($q) => $q->where('user_id', $request->integer('user_id')))
                    ->selectRaw("{$table}.form_date, NULL area_id, NULL user_id, '{$kind}' kind, 0 dt_minutes"));
            }
        }
        $days = DB::query()->fromSub($forms, 'x')
            ->selectRaw("form_date, SUM(kind = 'form') forms, COUNT(DISTINCT CASE WHEN kind = 'form' THEN COALESCE(area_id, 0) END) areas,
                COUNT(DISTINCT user_id) karus, SUM(dt_minutes) dt, SUM(kind = 'repair') repairs, SUM(kind = 'packing') packings")
            ->groupBy('form_date')->orderByDesc('form_date')
            ->paginate(31)->withQueryString();

        return view('forms.production.index', [
            'days' => $days, 'from' => $from, 'to' => $to,
            'areas' => Area::orderBy('name')->get(['id', 'name']),
            'machines' => Machine::orderBy('code')->get(['id', 'code']),
            'karus' => User::where('role', 'karu')->orderBy('name')->get(['id', 'name']),
            'canCreate' => $user->hasRole('karu'),
        ]);
    }

    /** Kartu area pada satu tanggal (filter lain tetap berlaku). */
    public function day(Request $request, string $date): View
    {
        $date = $this->parseDate($date);
        $user = $request->user();
        // kartu Repair: Laporan Hasil Sortir / Rework / Repair (karu hanya laporannya sendiri, seperti Form Rekapan)
        $repairs = RepairReport::whereDate('form_date', $date)
            ->when($user->role === 'karu', fn ($q) => $q->where('user_id', $user->id))
            ->withSum('items', 'ok_qty')->withSum('items', 'ng_qty')->get(['id', 'shift', 'created_at']);
        // kartu Packing: Verifikasi Quantity Hasil Packing (PRD/PP/27), karu hanya form miliknya
        $packings = PackingVerification::whereDate('form_date', $date)
            ->when($user->role === 'karu', fn ($q) => $q->where('user_id', $user->id))
            ->withCount('items')->withSum('items', 'qty')->get(['id', 'shift', 'created_at']);

        return view('forms.production.day', [
            'date' => Carbon::parse($date),
            'cards' => $this->areaCards($request, $date),
            'repair' => [
                'reports' => $repairs->count(),
                'shifts' => $repairs->pluck('shift')->unique()->sort()->values()->all(),
                'ok' => (int) $repairs->sum('items_sum_ok_qty'),
                'ng' => (int) $repairs->sum('items_sum_ng_qty'),
                'last' => $repairs->max('created_at')?->format('H:i'),
            ],
            'packing' => [
                'forms' => $packings->count(),
                'shifts' => $packings->pluck('shift')->unique()->sort()->values()->all(),
                'boxes' => (int) $packings->sum('items_count'),
                'qty' => (int) $packings->sum('items_sum_qty'),
                'last' => $packings->max('created_at')?->format('H:i'),
            ],
            'canCreate' => $user->hasRole('karu'),
        ]);
    }

    /** Semua Form Rekapan satu area pada satu tanggal (filter lain tetap berlaku), urut shift. */
    public function area(Request $request, string $date, string $area): View
    {
        $date = $this->parseDate($date);
        $areaModel = $this->resolveArea($area);
        [$query] = $this->filtered($request, $date, $area);
        $forms = $query
            ->with(['user.employee', 'substituteFor', 'area', 'creator', 'updater', 'items.machine:id,code', 'items.problems', 'items' => fn ($q) => $q->withCount('attachments')])
            ->orderBy('shift')->orderBy('id')->get();
        $orders = $forms->flatMap->items->pluck('order_no')->filter()->unique()->values();

        return view('forms.production.area', [
            'date' => Carbon::parse($date),
            'area' => $areaModel,
            'areaKey' => $area,
            'forms' => $forms,
            // kode material per PRO dari schedule produksi (Form Rekapan tidak menyimpan material)
            'materials' => $orders->isEmpty() ? collect() : ProductionSchedule::whereIn('order_no', $orders)->whereNotNull('material_code')
                ->orderByDesc('schedule_date')->get(['order_no', 'material_code'])->unique('order_no')->pluck('material_code', 'order_no'),
            'canCreate' => $request->user()->hasRole('karu'),
        ]);
    }

    /** Export Excel Form Rekapan sesuai filter: satu baris = satu PRO, link foto di kolom keterangan. */
    public function export(Request $request): StreamedResponse
    {
        [$query, $from, $to] = $this->filtered($request);
        $query->with(['user', 'substituteFor', 'area', 'items.machine:id,code', 'items.problems.option', 'items.problems.attachments', 'items.attachments'])
            ->orderBy('form_date')->orderBy('shift')->orderBy('id');

        return response()->streamDownload(function () use ($query) {
            $writer = new Writer;
            $writer->openToFile('php://output');
            $writer->addRow(Row::fromValuesWithStyle([
                'Tanggal', 'Shift', 'Karu', 'Area', 'Mesin', 'Jenis Mesin', 'No. PRO', 'Sumber PRO', 'Dimensi', 'Start Jam Planning', 'Qty Planning (pcs)',
                'Waktu Kerja (mnt)', 'Cutting Time (mnt)', 'Std Output (pcs/jam)', 'Act Output (pcs/jam)', 'Hasil OK (pcs)',
                'Reject (pcs)', 'Keterangan Reject', 'Hasil NC (pcs)', 'Keterangan NC', 'Productivity %', 'Set Up (mnt)', 'Bongkar (mnt)', 'Downtime (mnt)',
                'Rincian Set Up / Bongkar / DT', 'Keterangan',
            ], (new Style)->withFontBold(true)));

            $types = collect(config('production.machine_types'))->map(fn ($t) => $t['label']);
            $query->lazy(200)->each(function (ProductionForm $form) use ($writer, $types) {
                foreach ($form->items as $it) {
                    $minutes = fn (string $kind) => (int) $it->problems->where('kind', $kind)->sum('minutes');
                    $pcs = (int) $it->ok_qty + (int) $it->second_grade_qty + (int) $it->nc_qty;
                    $notes = array_filter([$it->note, ...$it->attachments->map(fn ($a) => 'Foto: '.$a->url())->all()]);
                    $writer->addRow(SafeRow::fromValues([
                        $form->form_date->format('Y-m-d'), $form->shift, $form->karuLabel(), $form->area?->name ?? 'Semua area',
                        $it->machine?->code, $types[$it->machine_type] ?? $it->machine_type, $it->order_no,
                        match ($it->pro_manual) {
                            true => 'Manual karu', false => 'Jadwal', default => null
                        }, $it->dimension,
                        $it->planned_start ? substr($it->planned_start, 0, 5) : null, $it->planned_qty,
                        $it->working_minutes, $it->cutting_minutes,
                        $it->std_output !== null ? (float) $it->std_output : null, $it->act_output !== null ? (float) $it->act_output : null,
                        $it->ok_qty, $it->second_grade_qty, $it->reject_reason, $it->nc_qty, $it->nc_reason,
                        MonitoringDailyService::productivity($pcs, (float) $it->planned_qty),
                        $minutes('setup'), $minutes('bongkar'), $minutes('dt'),
                        $it->problems->map(fn ($p) => (['setup' => 'Set Up', 'bongkar' => 'Bongkar'][$p->kind] ?? 'DT').': '
                            .FormOption::display($p->option, $p->other_text).' ('.($p->minutes ?? 0).' mnt)'
                            .($p->hasFollowUp() ? ' · Root cause: '.$p->root_cause.' · Tindakan: '.$p->corrective_action.' · PIC: '.$p->pic.' · Status: '.$p->statusLabel()
                                .$p->attachments->map(fn ($a) => ' · Foto: '.$a->url())->join('') : ''))->join("\n"),
                        $notes ? implode("\n", $notes) : null,
                    ]));
                }
            });
            $writer->close();
        }, "form-rekapan_{$from}_{$to}.xlsx", ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']);
    }

    /**
     * Form baru hanya dari tombol + / "Isi form" di kartu area: tanggal & area sudah terisi dan terkunci.
     * Tanpa area yang valid diarahkan ke kartu area tanggal itu (atau hari ini) untuk memilih area dulu.
     */
    public function create(Request $request): View|RedirectResponse
    {
        $date = self::validDate(self::queryText($request, 'date'));
        $areaId = Area::whereKey($request->integer('area_id'))->value('id');
        if (! $areaId) {
            return redirect()->route('forms.production.day', $date ?? now()->toDateString())
                ->with('success', 'Pilih kartu area dulu (tombol + di kartu) untuk mengisi Form Rekapan.');
        }

        return view('forms.production.form', [
            'form' => null, 'config' => $this->service->formConfig(), 'payload' => null,
            'defaults' => ['form_date' => $date, 'area_id' => $areaId],
        ]);
    }

    public function store(Request $request)
    {
        $form = $this->service->saveProduction($request);

        return response()->json(['redirect' => route('forms.production.show', $form), 'message' => 'Form rekapan tersimpan.']);
    }

    public function show(Request $request, ProductionForm $form)
    {
        $this->authorizeView($request, $form);
        $form->load(['user.employee', 'area', 'creator', 'updater', 'items.machine', 'items.problems.option', 'items.problems.attachments', 'items.attachments']);

        return view('forms.production.show', [
            'form' => $form,
            'canEdit' => KaruFormService::canEdit($request->user(), $form),
            'logs' => ActivityLog::where('subject_type', 'production_form')->where('subject_id', $form->id)->latest('id')->get(),
        ]);
    }

    public function edit(Request $request, ProductionForm $form)
    {
        abort_unless(KaruFormService::canEdit($request->user(), $form), 403, 'Hanya Karu pembuat form atau Admin Master yang bisa mengubah form ini.');
        $form->load(['items.problems.option', 'items.problems.attachments', 'items.attachments', 'user']);

        return view('forms.production.form', [
            'form' => $form,
            'config' => $this->service->formConfig(),
            'payload' => [
                'form_date' => $form->form_date->toDateString(),
                'shift' => $form->shift,
                'area_id' => $form->area_id,
                'substitute_for_id' => $form->substitute_for_id,
                'operator_name' => $form->operator_name,
                'items' => $form->items->map(fn ($it) => [
                    'machine_type' => $it->machine_type, 'machine_id' => $it->machine_id, 'order_no' => $it->order_no, 'dimension' => $it->dimension,
                    'planned_start' => $it->planned_start ? substr($it->planned_start, 0, 5) : '', 'planned_qty' => $it->planned_qty,
                    'working_minutes' => $it->working_minutes, 'cutting_minutes' => $it->cutting_minutes,
                    'std_output' => $it->std_output !== null ? (float) $it->std_output : null,
                    'act_output' => $it->act_output !== null ? (float) $it->act_output : null,
                    'ok_qty' => $it->ok_qty, 'second_grade_qty' => $it->second_grade_qty, 'reject_reason' => $it->reject_reason, 'nc_qty' => $it->nc_qty, 'nc_reason' => $it->nc_reason, 'note' => $it->note,
                    'problems' => $it->problems->map(fn ($p) => [
                        'kind' => $p->kind, 'option_id' => $p->form_option_id ?? ($p->other_text ? 'other' : ''),
                        'other_text' => $p->other_text, 'minutes' => $p->minutes,
                        'root_cause' => $p->root_cause ?? '', 'corrective_action' => $p->corrective_action ?? '', 'pic' => $p->pic ?? '', 'status' => $p->status ?? '',
                        'photos' => $p->attachments->map(fn ($a) => ['id' => $a->id, 'url' => $a->url()])->values(),
                    ])->values(),
                    // pilihan yang sudah tersimpan tapi kini nonaktif / bukan untuk jenis mesin ini: tetap tampil & boleh disimpan ulang
                    'kept_options' => $it->problems->pluck('option')->filter()
                        ->reject(fn ($o) => $o->is_active && $o->fitsMachineType($it->machine_type))
                        ->unique('id')->map(fn ($o) => ['id' => $o->id, 'group' => $o->group, 'label' => $o->label])->values(),
                    'photos' => $it->attachments->map(fn ($a) => ['id' => $a->id, 'url' => $a->url()])->values(),
                ])->values(),
            ],
        ]);
    }

    public function update(Request $request, ProductionForm $form)
    {
        abort_unless(KaruFormService::canEdit($request->user(), $form), 403);
        $this->service->saveProduction($request, $form);

        return response()->json(['redirect' => route('forms.production.show', $form), 'message' => 'Perubahan tersimpan.']);
    }

    public function destroy(Request $request, ProductionForm $form)
    {
        abort_unless(KaruFormService::canEdit($request->user(), $form), 403);
        $this->service->delete($request, $form);

        return redirect($this->listUrl($request))->with('success', 'Form dihapus. Riwayatnya tetap tersimpan di log aktivitas.');
    }

    /** Hapus beberapa form sekaligus (ceklis di daftar), lalu kembali ke daftar dengan filter yang sama. */
    public function destroyMany(Request $request): RedirectResponse
    {
        $data = $request->validate(
            ['ids' => ['required', 'array', 'max:100'], 'ids.*' => ['integer', 'distinct']],
            ['ids.required' => 'Pilih minimal satu form yang akan dihapus.'],
        );
        $forms = ProductionForm::whereIn('id', $data['ids'])->get();
        abort_if($forms->contains(fn (ProductionForm $form) => ! KaruFormService::canEdit($request->user(), $form)), 403,
            'Anda hanya bisa menghapus form yang Anda input sendiri.');

        foreach ($forms as $form) {
            $this->service->delete($request, $form);
        }

        return redirect($this->listUrl($request))->with('success', $forms->count().' form dihapus. Riwayatnya tetap tersimpan di log aktivitas.');
    }

    /** Daftar Form Rekapan dengan filter (tanggal, shift, area, ...) dan halaman yang sedang dibuka. */
    private function listUrl(Request $request): string
    {
        // dari halaman area (tanggal + area): kembali ke halaman itu; hanya alamat halaman area Form Rekapan sendiri yang diterima
        $back = self::queryText($request, 'back');
        $pattern = '#^'.preg_quote(route('forms.production.index'), '#').'/hari/\d{4}-\d{2}-\d{2}/(\d+|'.self::NO_AREA.')(\?[A-Za-z0-9_=&%.\-]*)?$#D';
        if ($back !== null && preg_match($pattern, $back)) {
            return $back;
        }

        return route('forms.production.index', array_filter($request->only(self::LIST_FILTERS), fn ($v) => $v !== null && $v !== ''));
    }

    /**
     * Kartu per area pada satu tanggal (seperti Form Daily Supervisor): jumlah form, karu, shift & total DT.
     *
     * @return Collection<int, array{key: string, name: string, forms: int, karus: int, shifts: array<int, int>, dt: int, last: ?string}>
     */
    private function areaCards(Request $request, string $date): Collection
    {
        [$query] = $this->filtered($request, $date, false);
        $rows = $query->select(['production_forms.id', 'production_forms.area_id', 'production_forms.user_id', 'production_forms.shift', 'production_forms.created_at'])
            ->addSelect(['dt_minutes' => ProductionForm::dtMinutesQuery()])
            ->get()
            ->groupBy(fn ($f) => $f->area_id ?? self::NO_AREA);

        $card = function (string $key, string $name) use ($rows) {
            $forms = $rows->get($key, collect());

            return [
                'key' => $key, 'name' => $name,
                'forms' => $forms->count(),
                'karus' => $forms->pluck('user_id')->unique()->count(),
                'shifts' => $forms->pluck('shift')->unique()->sort()->values()->all(),
                'dt' => (int) $forms->sum('dt_minutes'),
                // terakhir pengecekan = jam (WIB) form rekapan terakhir diinput di area ini
                'last' => $forms->max('created_at')?->format('H:i'),
            ];
        };

        $cards = Area::orderBy('name')->get(['id', 'name'])->map(fn (Area $a) => $card((string) $a->id, $a->name));
        if ($rows->has(self::NO_AREA)) {
            $cards->push($card(self::NO_AREA, 'Semua area'));
        }

        return $cards->values();
    }

    /**
     * Query Form Rekapan sesuai filter (karu hanya miliknya sendiri).
     * $date: satu tanggal saja; $area: kunci area dari URL, false = tanpa filter area, null = dari isian filter.
     *
     * @return array{0: Builder<ProductionForm>, 1: string, 2: string}
     */
    private function filtered(Request $request, ?string $date = null, string|false|null $area = null): array
    {
        $user = $request->user();
        // isian filter dari URL: hanya teks & tanggal yang valid dipakai (array / tanggal ngawur diabaikan, tidak error)
        $to = $date ?? self::validDate(self::queryText($request, 'to')) ?? now()->toDateString();
        $from = $date ?? self::validDate(self::queryText($request, 'from')) ?? now()->subDays(29)->toDateString();
        $area ??= self::queryText($request, 'area_id') ?? '';
        $dt = self::queryText($request, 'dt') ?? '';

        $query = ProductionForm::query()
            ->whereDate('form_date', '>=', $from)->whereDate('form_date', '<=', $to)
            ->when($user->role === 'karu', fn ($q) => $q->where('user_id', $user->id))
            ->when($request->filled('shift'), fn ($q) => $q->where('shift', $request->integer('shift')))
            ->when($area === self::NO_AREA, fn ($q) => $q->whereNull('area_id'))
            ->when(is_string($area) && ctype_digit($area), fn ($q) => $q->where('area_id', (int) $area))
            ->when($request->filled('user_id') && $user->role !== 'karu', fn ($q) => $q->where('user_id', $request->integer('user_id')))
            ->when($request->filled('machine_id'), fn ($q) => $q->whereHas('items', fn ($i) => $i->where('machine_id', $request->integer('machine_id'))))
            ->when(isset(ProductionForm::DT_LEVELS[$dt]), function ($q) use ($dt) {
                $levels = config('production.dt_levels');
                match ($dt) {
                    'good' => $q->where(ProductionForm::dtMinutesQuery(), '<=', $levels['good_max']),
                    'warn' => $q->where(ProductionForm::dtMinutesQuery(), '>', $levels['good_max'])->where(ProductionForm::dtMinutesQuery(), '<', $levels['crit_min']),
                    'crit' => $q->where(ProductionForm::dtMinutesQuery(), '>=', $levels['crit_min']),
                };
            });

        return [$query, $from, $to];
    }

    private function parseDate(string $date): string
    {
        $valid = self::validDate($date);
        abort_unless($valid, 404);

        return $valid;
    }

    /** Tanggal Y-m-d yang benar-benar ada (2026-02-31 ditolak), selain itu null. */
    private static function validDate(?string $date): ?string
    {
        if ($date === null || ! preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $date, $m) || ! checkdate((int) $m[2], (int) $m[3], (int) $m[1])) {
            return null;
        }

        return $date;
    }

    /** Isian teks dari request; array atau kosong dianggap tidak diisi. */
    private static function queryText(Request $request, string $key): ?string
    {
        $value = $request->input($key);

        return is_string($value) && $value !== '' ? $value : null;
    }

    private function resolveArea(string $area): ?Area
    {
        abort_unless($area === self::NO_AREA || ctype_digit($area), 404);

        return $area === self::NO_AREA ? null : Area::findOrFail((int) $area);
    }

    private function authorizeView(Request $request, ProductionForm $form): void
    {
        $u = $request->user();
        abort_if($u->role === 'karu' && $form->user_id !== $u->id, 403, 'Anda hanya bisa melihat form milik Anda sendiri.');
        abort_if($form->trashed() && ! $u->isMaster(), 404);
    }
}
