<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use App\Models\RepairReport;
use App\Models\RepairReportItem;
use App\Services\Export\RepairReportExport;
use App\Services\KaruFormService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Laporan Hasil Sortir / Rework / Repair (QCC/QM/29), dibuka dari kartu "Repair" di Form Rekapan.
 * Sama seperti Form Rekapan: karu hanya melihat laporannya sendiri, supervisor melihat semua.
 */
class RepairReportController extends Controller
{
    public function __construct(private KaruFormService $service) {}

    /** Semua laporan pada satu tanggal, urut shift lalu jam mulai. */
    public function day(Request $request, string $date): View
    {
        $date = $this->parseDate($date);
        $user = $request->user();
        $all = RepairReport::query()->whereDate('form_date', $date)
            ->when($user->role === 'karu', fn ($q) => $q->where('user_id', $user->id))
            ->with(['user', 'substituteFor', 'items.customer', 'ncrs', 'machine:id,code'])
            ->orderBy('shift')->orderBy('start_time')->orderBy('id')->get();
        $karu = $user->role === 'karu' ? '' : trim((string) $request->query('karu'));

        return view('forms.repair.day', [
            'date' => Carbon::parse($date),
            'reports' => KaruFormService::filterByKaru($all, $karu),
            'karu' => $karu,
            'karuNames' => KaruFormService::karuNames($all),
            'canCreate' => $user->hasRole('karu'),
        ]);
    }

    /** Unduh satu laporan dalam tata letak lembar QCC/QM/29 (.xlsx); tanda tangan diisi manual setelah dicetak. */
    public function export(Request $request, RepairReport $report, RepairReportExport $export): StreamedResponse
    {
        $this->authorizeView($request, $report);

        return $this->download($export->build($report), $export->filename($report));
    }

    /** Unduh semua laporan satu tanggal: satu lembar QCC/QM/29 per laporan. */
    public function dayExport(string $date, RepairReportExport $export): StreamedResponse
    {
        $date = $this->parseDate($date);
        $reports = RepairReport::whereDate('form_date', $date)->with(['user', 'items.customer', 'ncrs'])->orderBy('shift')->orderBy('start_time')->orderBy('id')->get();
        abort_if($reports->isEmpty(), 404, 'Belum ada laporan repair pada tanggal ini.');

        return $this->download($export->buildMany($reports), $export->dayFilename(Carbon::parse($date)));
    }

    public function create(Request $request): View
    {
        $date = $request->input('date');

        return view('forms.repair.form', [
            'report' => null, 'payload' => null,
            'defaults' => ['form_date' => is_string($date) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) && strtotime($date) ? $date : null],
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $report = $this->service->saveRepairReport($request);

        return response()->json(['redirect' => $this->dayUrl($report), 'message' => 'Laporan '.strtolower($report->jobTypeText()).' tersimpan.']);
    }

    public function show(Request $request, RepairReport $report): View
    {
        $this->authorizeView($request, $report);
        $report->load(['user.employee', 'creator', 'updater', 'substituteFor', 'items.customer', 'attachments', 'ncrs', 'machine:id,code']);

        return view('forms.repair.show', [
            'form' => $report,
            'canEdit' => KaruFormService::canEdit($request->user(), $report),
            'logs' => ActivityLog::where('subject_type', 'repair_report')->where('subject_id', $report->id)->latest('id')->get(),
            'backUrl' => $report->trashed() ? route('forms.production.index') : $this->dayUrl($report),
        ]);
    }

    public function edit(Request $request, RepairReport $report): View
    {
        abort_unless(KaruFormService::canEdit($request->user(), $report), 403, 'Hanya Karu pembuat laporan atau Admin Master yang bisa mengubah laporan ini.');
        $report->load(['items.customer', 'user', 'attachments', 'ncrs']);
        $dec = fn ($v) => $v !== null ? rtrim(rtrim(number_format((float) $v, 2, ',', ''), '0'), ',') : '';

        return view('forms.repair.form', [
            'report' => $report,
            'defaults' => null,
            'payload' => [
                'form_date' => $report->form_date->toDateString(),
                'shift' => $report->shift,
                'machine_id' => $report->machine_id,
                'substitute_for_id' => $report->substitute_for_id,
                'operator_name' => $report->operator_name,
                'photos' => $report->attachments->map(fn ($a) => ['id' => $a->id, 'url' => $a->url()])->values(),
                'ncrs' => $report->ncrs->map(fn ($n) => [
                    'ncr_no' => $n->ncr_no, 'start_time' => substr((string) $n->start_time, 0, 5), 'end_time' => substr((string) $n->end_time, 0, 5), 'description' => $n->description,
                ])->values(),
                'job_type' => $report->jobTypes(), 'job_type_other' => $report->job_type_other,
                'source' => $report->source, 'source_other' => $report->source_other,
                'items' => $report->items->map(fn (RepairReportItem $it) => [
                    'customer' => $it->customer?->name, 'order_no' => $it->order_no,
                    'material_code' => $it->material_code, 'batch_no' => $it->batch_no,
                    'dia' => $dec($it->dia), 'thickness_mm' => $dec($it->thickness_mm), 'length_mm' => $dec($it->length_mm),
                    'ok_qty' => $it->ok_qty, 'ng_qty' => $it->ng_qty ?: '', 'note' => $it->note,
                ])->values(),
            ],
        ]);
    }

    public function update(Request $request, RepairReport $report): JsonResponse
    {
        abort_unless(KaruFormService::canEdit($request->user(), $report), 403);
        $this->service->saveRepairReport($request, $report);

        return response()->json(['redirect' => $this->dayUrl($report->fresh()), 'message' => 'Perubahan tersimpan.']);
    }

    public function destroy(Request $request, RepairReport $report): RedirectResponse
    {
        abort_unless(KaruFormService::canEdit($request->user(), $report), 403);
        $back = $this->dayUrl($report);
        $this->service->delete($request, $report);

        return redirect($back)->with('success', 'Laporan dihapus. Riwayatnya tetap tersimpan di log aktivitas.');
    }

    /** Hapus beberapa laporan sekaligus (ceklis di halaman tanggal), lalu kembali ke halaman tanggal itu. */
    public function destroyMany(Request $request): RedirectResponse
    {
        $data = $request->validate(
            ['ids' => ['required', 'array', 'max:100'], 'ids.*' => ['integer', 'distinct']],
            ['ids.required' => 'Pilih minimal satu laporan yang akan dihapus.'],
        );
        $reports = RepairReport::whereIn('id', $data['ids'])->get();
        abort_if($reports->isEmpty(), 404);
        abort_if($reports->contains(fn (RepairReport $report) => ! KaruFormService::canEdit($request->user(), $report)), 403,
            'Anda hanya bisa menghapus laporan yang Anda input sendiri.');

        $back = $this->dayUrl($reports->first());
        foreach ($reports as $report) {
            $this->service->delete($request, $report);
        }

        return redirect($back)->with('success', $reports->count().' laporan dihapus. Riwayatnya tetap tersimpan di log aktivitas.');
    }

    private function download(Spreadsheet $book, string $filename): StreamedResponse
    {
        return response()->streamDownload(function () use ($book) {
            IOFactory::createWriter($book, 'Xlsx')->save('php://output');
        }, $filename, ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']);
    }

    private function dayUrl(RepairReport $report): string
    {
        return route('forms.repair.day', $report->form_date->toDateString());
    }

    /** Karu hanya melihat laporan miliknya sendiri; laporan terhapus hanya untuk Admin Master. */
    private function authorizeView(Request $request, RepairReport $report): void
    {
        $u = $request->user();
        abort_if($u->role === 'karu' && $report->user_id !== $u->id, 403, 'Anda hanya bisa melihat laporan milik Anda sendiri.');
        abort_if($report->trashed() && ! $u->isMaster(), 404);
    }

    private function parseDate(string $date): string
    {
        abort_unless(preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) && strtotime($date), 404);

        return Carbon::parse($date)->toDateString();
    }
}
