<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use App\Models\FormOption;
use App\Models\PackingCheck;
use App\Models\PackingForm;
use App\Services\Export\PackingSheetExport;
use App\Services\KaruFormService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Form Daily Supervisory Control Kepala Regu Marking Packing & Repair (PDR/PP/14).
 * Alur lihat sama dengan Form Daily Supervisor: tanggal → kartu Packing / Repair (Eksisting / Ekspansi) → lembar gabungan semua karu.
 */
class PackingFormController extends Controller
{
    /** Jam mulai hari produksi (menit): jam cek sebelum ini dianggap lewat tengah malam saat diurutkan. */
    private const DAY_START = 7 * 60;

    public function __construct(private KaruFormService $service) {}

    /** Lembar gabungan satu jenis (packing / repair) + area pada satu tanggal: semua karu, urut shift lalu jam cek. */
    /** Lembar gabungan satu jenis pada satu tanggal: semua area (default) atau satu area packing saja. */
    public function sheet(Request $request, string $kind, string $date, ?string $area = null): View
    {
        $date = $this->parseDate($date);
        $all = $this->sheetChecks($kind, $date);
        $checks = $area ? $all->filter(fn (PackingCheck $c) => $c->form->packing_area === $area)->values() : $all;

        return view('forms.packing.sheet', [
            'kind' => $kind,
            'kindLabel' => PackingForm::KINDS[$kind],
            'date' => Carbon::parse($date),
            'area' => $area,
            'areaLabel' => $area ? PackingForm::AREAS[$area] : 'Semua area',
            'areaCounts' => $all->countBy(fn (PackingCheck $c) => $c->form->packing_area),
            'checks' => $checks,
            'forms' => $checks->pluck('form')->unique('id')->values(),
            'lastCheck' => EvaluationFormController::latestCheckTime($checks->map(fn (PackingCheck $c) => (object) ['shift' => $c->form->shift, 'check_time' => $c->check_time])),
            'canCreate' => $request->user()->hasRole('karu'),
        ]);
    }

    /** Export lembar gabungan ke template PDR/PP/14, link foto di kolom keterangan. */
    public function sheetExport(string $kind, string $date, ?string $area = null): StreamedResponse
    {
        $export = app(PackingSheetExport::class);
        $date = $this->parseDate($date);
        $checks = $this->sheetChecks($kind, $date, $area);
        abort_if($checks->isEmpty(), 404, 'Belum ada pengecekan di lembar ini.');

        return $this->download($export->buildCombined($kind, Carbon::parse($date), $area, $checks), $export->combinedFilename($kind, Carbon::parse($date), $area));
    }

    public function create(Request $request, string $kind): View
    {
        return view('forms.packing.form', [
            'kind' => $kind,
            'form' => null,
            'config' => $this->service->packingConfig($kind),
            'payload' => null,
            'defaults' => [
                'form_date' => rescue(fn () => $request->filled('date') ? $this->parseDate($request->string('date')) : null, null, false),
                'packing_area' => array_key_exists((string) $request->input('area'), PackingForm::AREAS) ? $request->input('area') : null,
            ],
        ]);
    }

    public function store(Request $request, string $kind): JsonResponse
    {
        $form = $this->service->savePacking($request, $kind);

        return response()->json(['redirect' => $this->sheetUrl($form), 'message' => 'Form '.strtolower($form->kindLabel()).' tersimpan.']);
    }

    public function show(Request $request, PackingForm $form): View
    {
        $this->authorizeView($request, $form);
        $form->load(['user.employee', 'creator', 'updater', 'checks.customer', 'checks.packaging', 'checks.repairType', 'checks.options', 'checks.attachments', 'checks.pipePhotos']);

        return view('forms.packing.show', [
            'form' => $form,
            'canEdit' => KaruFormService::canEdit($request->user(), $form),
            'logs' => ActivityLog::where('subject_type', 'packing_form')->where('subject_id', $form->id)->latest('id')->get(),
            'backUrl' => $form->trashed() ? route('forms.evaluation.index') : $this->sheetUrl($form),
        ]);
    }

    /** Unduh satu form dalam template kertas PDR/PP/14 (.xlsx). */
    public function export(Request $request, PackingForm $form, PackingSheetExport $export): StreamedResponse
    {
        $this->authorizeView($request, $form);

        return $this->download($export->build($form), $export->filename($form));
    }

    public function edit(Request $request, PackingForm $form): View
    {
        abort_unless(KaruFormService::canEdit($request->user(), $form), 403, 'Hanya Karu pembuat form atau Admin Master yang bisa mengubah form ini.');
        $form->load(['checks.customer', 'checks.options', 'checks.attachments', 'checks.pipePhotos', 'checks.repairType', 'user']);
        $dec = fn ($v) => $v !== null ? rtrim(rtrim(number_format((float) $v, 2, ',', ''), '0'), ',') : '';
        $opt = fn ($id, $other) => $id ?? ($other ? 'other' : '');

        return view('forms.packing.form', [
            'kind' => $form->kind,
            'form' => $form,
            'config' => $this->service->packingConfig($form->kind),
            'defaults' => null,
            'payload' => [
                'form_date' => $form->form_date->toDateString(),
                'shift' => $form->shift,
                'packing_area' => $form->packing_area,
                'substitute_for_id' => $form->substitute_for_id,
                'operator_name' => $form->operator_name,
                'checks' => $form->checks->map(fn (PackingCheck $c) => [
                    'id' => $c->id,
                    'check_time' => $c->check_time ? substr($c->check_time, 0, 5) : '',
                    'manpower' => $c->manpowerNames() ?: [''],
                    'order_no' => $c->order_no, 'ncr_no' => $c->ncr_no, 'customer' => $c->customer?->name, 'dimension' => $c->dimension,
                    'od_mm' => $dec($c->od_mm), 'thickness_mm' => $dec($c->thickness_mm), 'ib_height_mm' => $dec($c->ib_height_mm),
                    'l1' => $dec($c->l1), 'l2' => $dec($c->l2), 'l3' => $dec($c->l3),
                    'output_qty' => $c->output_qty,
                    'packaging_option_id' => $opt($c->packaging_option_id, $c->packaging_other), 'packaging_other' => $c->packaging_other,
                    'packing_type_ids' => $c->packingTypes()->pluck('id')->values(),
                    'packaging_ok' => $c->packaging_ok,
                    'defect' => $c->repairType?->label ?? ($c->repair_other ? FormOption::OTHER : ''), 'defect_other' => $c->repair_other,
                    'tool_ids' => $c->tools()->pluck('id')->values(),
                    'tool_other_on' => (bool) $c->repair_tool_other, 'tool_other' => $c->repair_tool_other,
                    'department_ids' => $c->departments()->pluck('id')->values(),
                    'department_other_on' => (bool) $c->department_other, 'department_other' => $c->department_other,
                    'ik_ok' => $c->ik_ok, 'ps_ok' => $c->ps_ok,
                    'compliance_ids' => $c->compliances()->pluck('id')->values(),
                    'compliance_other_on' => (bool) $c->compliance_other, 'compliance_other' => $c->compliance_other,
                    'problem' => $c->problem,
                    'photos' => $c->attachments->map(fn ($a) => ['id' => $a->id, 'url' => $a->url()])->values(),
                    'pipe_photos' => $c->pipePhotos->map(fn ($a) => ['id' => $a->id, 'url' => $a->url()])->values(),
                    'pipe_photo_url' => $c->pipe_photo_url,
                ])->values(),
            ],
        ]);
    }

    public function update(Request $request, PackingForm $form): JsonResponse
    {
        abort_unless(KaruFormService::canEdit($request->user(), $form), 403);
        $this->service->savePacking($request, $form->kind, $form);

        return response()->json(['redirect' => $this->sheetUrl($form->fresh()), 'message' => 'Perubahan tersimpan.']);
    }

    public function destroy(Request $request, PackingForm $form): RedirectResponse
    {
        abort_unless(KaruFormService::canEdit($request->user(), $form), 403);
        $back = $this->sheetUrl($form);
        $this->service->delete($request, $form);

        return redirect($back)->with('success', 'Form dihapus. Riwayatnya tetap tersimpan di log aktivitas.');
    }

    /** Hapus satu pengecekan milik sendiri (mis. salah ketik), kembali ke lembar yang sama. */
    public function destroyCheck(Request $request, PackingCheck $check): RedirectResponse
    {
        $form = $check->form;
        abort_unless($form && KaruFormService::canEdit($request->user(), $form), 403, 'Anda hanya bisa menghapus pengecekan yang Anda input sendiri.');
        $back = $this->sheetUrl($form);
        $this->service->deletePackingCheck($request, $check);

        return redirect($back)->with('success', 'Pengecekan dihapus. Riwayatnya tetap tersimpan di log aktivitas.');
    }

    // ------------------------------------------------------------------ helper

    private function sheetUrl(PackingForm $form): string
    {
        return route('forms.packing.sheet', [$form->kind, $form->form_date->toDateString()]);
    }

    /** Karu hanya melihat detail form miliknya; lembar gabungan tetap bisa dilihat semua karu. */
    private function authorizeView(Request $request, PackingForm $form): void
    {
        $u = $request->user();
        abort_if($u->role === 'karu' && $form->user_id !== $u->id, 403, 'Anda hanya bisa melihat form milik Anda sendiri.');
        abort_if($form->trashed() && ! $u->isMaster(), 404);
    }

    private function parseDate(string $date): string
    {
        abort_unless(preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) && strtotime($date), 404);

        return Carbon::parse($date)->toDateString();
    }

    /**
     * Semua pengecekan satu jenis (+ area bila dipilih) pada satu tanggal (form yang tidak dihapus), dari semua karu.
     * Urut shift, lalu jam cek; jam sebelum 07:00 (lewat tengah malam) ditaruh setelah jam malam di shift yang sama.
     *
     * @return Collection<int, PackingCheck>
     */
    private function sheetChecks(string $kind, string $date, ?string $area = null): Collection
    {
        return PackingCheck::query()
            ->whereHas('form', fn ($q) => $q->where('kind', $kind)->whereDate('form_date', $date)->when($area, fn ($q) => $q->where('packing_area', $area)))
            ->with(['form.user.employee', 'form.substituteFor', 'customer', 'packaging', 'repairType', 'options', 'attachments', 'pipePhotos'])
            ->get()
            ->sortBy(function (PackingCheck $c) {
                $time = $c->check_time ? self::minutes($c->check_time) : 0;
                if ($time < self::DAY_START) {
                    $time += 1440;
                }

                return sprintf('%d-%05d-%08d-%04d', $c->form->shift, $time, $c->packing_form_id, $c->seq);
            })
            ->values();
    }

    private static function minutes(string $time): int
    {
        [$h, $m] = array_map('intval', explode(':', $time));

        return $h * 60 + $m;
    }

    private function download(Spreadsheet $book, string $filename): StreamedResponse
    {
        return response()->streamDownload(function () use ($book) {
            IOFactory::createWriter($book, 'Xlsx')->save('php://output');
        }, $filename, ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']);
    }
}
