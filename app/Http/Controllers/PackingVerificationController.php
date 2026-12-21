<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use App\Models\PackingVerification;
use App\Models\PackingVerificationItem;
use App\Services\Export\PackingVerificationExport;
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
 * Form Verifikasi Quantity Hasil Packing (PRD/PP/27), dibuka dari kartu "Packing" di Form Rekapan.
 * Sama seperti Form Rekapan: karu hanya melihat form miliknya sendiri, supervisor melihat semua.
 */
class PackingVerificationController extends Controller
{
    public function __construct(private KaruFormService $service) {}

    /** Semua form pada satu tanggal, urut shift. */
    public function day(Request $request, string $date): View
    {
        $date = $this->parseDate($date);
        $user = $request->user();
        $all = PackingVerification::query()->whereDate('form_date', $date)
            ->when($user->role === 'karu', fn ($q) => $q->where('user_id', $user->id))
            ->with(['user', 'substituteFor', 'machine:id,code', 'items.customer', 'items' => fn ($q) => $q->withCount('attachments')])
            ->orderBy('shift')->orderBy('id')->get();
        $karu = $user->role === 'karu' ? '' : trim((string) $request->query('karu'));

        return view('forms.packing-verification.day', [
            'date' => Carbon::parse($date),
            'forms' => KaruFormService::filterByKaru($all, $karu),
            'karu' => $karu,
            'karuNames' => KaruFormService::karuNames($all),
            'canCreate' => $user->hasRole('karu'),
        ]);
    }

    /** Unduh satu form dalam tata letak lembar PRD/PP/27 (.xlsx). */
    public function export(Request $request, PackingVerification $form, PackingVerificationExport $export): StreamedResponse
    {
        $this->authorizeView($request, $form);

        return $this->download($export->build($form), $export->filename($form));
    }

    /** Unduh semua form satu tanggal: satu lembar PRD/PP/27 per form. */
    public function dayExport(string $date, PackingVerificationExport $export): StreamedResponse
    {
        $date = $this->parseDate($date);
        $forms = PackingVerification::whereDate('form_date', $date)->with(['user', 'items.customer'])->orderBy('shift')->orderBy('id')->get();
        abort_if($forms->isEmpty(), 404, 'Belum ada form verifikasi packing pada tanggal ini.');

        return $this->download($export->buildMany($forms), $export->dayFilename(Carbon::parse($date)));
    }

    public function create(Request $request): View
    {
        $date = $request->input('date');

        return view('forms.packing-verification.form', [
            'form' => null, 'payload' => null,
            'defaults' => ['form_date' => is_string($date) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) && strtotime($date) ? $date : null],
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $form = $this->service->savePackingVerification($request);

        return response()->json(['redirect' => $this->dayUrl($form), 'message' => 'Verifikasi packing tersimpan.']);
    }

    public function show(Request $request, PackingVerification $form): View
    {
        $this->authorizeView($request, $form);
        $form->load(['user.employee', 'creator', 'updater', 'substituteFor', 'items.customer', 'items.attachments', 'machine:id,code']);

        return view('forms.packing-verification.show', [
            'form' => $form,
            'canEdit' => KaruFormService::canEdit($request->user(), $form),
            'logs' => ActivityLog::where('subject_type', 'packing_verification')->where('subject_id', $form->id)->latest('id')->get(),
            'backUrl' => $form->trashed() ? route('forms.production.index') : $this->dayUrl($form),
        ]);
    }

    public function edit(Request $request, PackingVerification $form): View
    {
        abort_unless(KaruFormService::canEdit($request->user(), $form), 403, 'Hanya Karu pembuat form atau Admin Master yang bisa mengubah form ini.');
        $form->load(['items.customer', 'items.attachments', 'user']);
        $dec = fn ($v) => $v !== null ? rtrim(rtrim(number_format((float) $v, 2, ',', ''), '0'), ',') : '';

        return view('forms.packing-verification.form', [
            'form' => $form,
            'defaults' => null,
            'payload' => [
                'form_date' => $form->form_date->toDateString(),
                'shift' => $form->shift,
                'machine_id' => $form->machine_id,
                'substitute_for_id' => $form->substitute_for_id,
                'items' => $form->items->map(fn (PackingVerificationItem $it) => [
                    'customer' => $it->customer?->name, 'order_no' => $it->order_no, 'material_code' => $it->material_code,
                    'dia' => str_replace('.', ',', $it->dia), 'thickness_mm' => $dec($it->thickness_mm), 'length_mm' => $dec($it->length_mm),
                    'rows' => $it->rows, 'columns' => $it->columns,
                    ...collect(PackingVerificationItem::SHAFTS)->mapWithKeys(fn ($col) => [$col => $it->{$col} ?? ''])->all(),
                    'unset_qty' => $it->unset_qty ?? '', 'edge_qty' => $it->edge_qty ?? '',
                    'box_no' => $it->box_no, 'operator' => $it->operator, 'checker' => $it->checker,
                    'photos' => $it->attachments->map(fn ($a) => ['id' => $a->id, 'url' => $a->url()])->values(),
                ])->values(),
            ],
        ]);
    }

    public function update(Request $request, PackingVerification $form): JsonResponse
    {
        abort_unless(KaruFormService::canEdit($request->user(), $form), 403);
        $this->service->savePackingVerification($request, $form);

        return response()->json(['redirect' => $this->dayUrl($form->fresh()), 'message' => 'Perubahan tersimpan.']);
    }

    public function destroy(Request $request, PackingVerification $form): RedirectResponse
    {
        abort_unless(KaruFormService::canEdit($request->user(), $form), 403);
        $back = $this->dayUrl($form);
        $this->service->delete($request, $form);

        return redirect($back)->with('success', 'Form dihapus. Riwayatnya tetap tersimpan di log aktivitas.');
    }

    /** Hapus beberapa form sekaligus (ceklis di halaman tanggal), lalu kembali ke halaman tanggal itu. */
    public function destroyMany(Request $request): RedirectResponse
    {
        $data = $request->validate(
            ['ids' => ['required', 'array', 'max:100'], 'ids.*' => ['integer', 'distinct']],
            ['ids.required' => 'Pilih minimal satu form yang akan dihapus.'],
        );
        $forms = PackingVerification::whereIn('id', $data['ids'])->get();
        abort_if($forms->isEmpty(), 404);
        abort_if($forms->contains(fn (PackingVerification $form) => ! KaruFormService::canEdit($request->user(), $form)), 403,
            'Anda hanya bisa menghapus form yang Anda input sendiri.');

        $back = $this->dayUrl($forms->first());
        foreach ($forms as $form) {
            $this->service->delete($request, $form);
        }

        return redirect($back)->with('success', $forms->count().' form dihapus. Riwayatnya tetap tersimpan di log aktivitas.');
    }

    private function download(Spreadsheet $book, string $filename): StreamedResponse
    {
        return response()->streamDownload(function () use ($book) {
            IOFactory::createWriter($book, 'Xlsx')->save('php://output');
        }, $filename, ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']);
    }

    private function dayUrl(PackingVerification $form): string
    {
        return route('forms.packing-verification.day', $form->form_date->toDateString());
    }

    /** Karu hanya melihat form miliknya sendiri; form terhapus hanya untuk Admin Master. */
    private function authorizeView(Request $request, PackingVerification $form): void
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
}
