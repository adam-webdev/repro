<?php

namespace App\Services;

use App\Models\ActivityLog;
use App\Models\Attachment;
use App\Models\Customer;
use App\Models\EvaluationCheck;
use App\Models\EvaluationForm;
use App\Models\FormOption;
use App\Models\Machine;
use App\Models\PackingCheck;
use App\Models\PackingForm;
use App\Models\ProductionForm;
use App\Models\RepairReport;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Simpan / ubah / hapus Form Rekapan (produksi), Form Daily Supervisor (evaluasi) & Form Packing / Repair, lengkap dengan audit trail. */
class KaruFormService
{
    /** Form Daily Supervisor, Packing & Repair: "Pengecekan visual pipa" wajib di setiap baris, dengan foto langsung. */
    public const PIPE_REQUIRED = 'Pengecekan visual pipa wajib dicentang.';

    public const PIPE_PHOTO_REQUIRED = 'Foto visual pipa wajib diambil langsung dengan kamera.';

    public static function canEdit(User $user, Model $form): bool
    {
        return ! $form->trashed() && ($user->isMaster() || ($user->role === 'karu' && $form->user_id === $user->id));
    }

    /**
     * Info bagian atas form: akun karu pengganti (area wajib dipilih) & area awal (area tugas karu).
     * Semua karu bisa input di semua area & mesin.
     *
     * userId: draf isian di perangkat dipisah per akun (HP / tablet bisa dipakai bergantian beberapa karu).
     *
     * @return array{substituteAccount: bool, defaultAreaId: ?int, userId: int}
     */
    public static function headerContext(User $user, ?Model $form): array
    {
        $owner = $form?->user ?? $user;

        return [
            'substituteAccount' => $owner->isSubstitute(),
            'defaultAreaId' => $form ? null : $owner->area_id,
            'userId' => $user->id,
        ];
    }

    /** Opsi dropdown & master data untuk halaman form (dikirim ke Alpine). */
    public function formConfig(): array
    {
        $opts = FormOption::where('is_active', true)->orderBy('sort')->get(['id', 'group', 'machine_type', 'label']);

        return [
            'machines' => Machine::where('is_active', true)->orderBy('code')->get(['id', 'code', 'area_id'])
                ->map(fn ($m) => ['id' => $m->id, 'code' => $m->code, 'area_id' => $m->area_id, 'type' => Machine::formType($m->code)])->values(),
            'machineTypes' => collect(config('production.machine_types'))->map(fn ($d, $k) => ['key' => $k, 'label' => $d['label']])->values(),
            'options' => $opts->groupBy('group')->map(fn ($g) => $g->map(fn ($o) => ['id' => $o->id, 'type' => $o->machine_type, 'label' => $o->label])->values()),
            'customers' => Customer::pickList(),
            'visualPipeId' => FormOption::visualPipeId(),
            'jigSizeIds' => FormOption::jigSizeIds(),
            'noJigId' => FormOption::noJigId(),
        ];
    }

    // ------------------------------------------------------------------ Form Produksi

    public function saveProduction(Request $request, ?ProductionForm $form = null): ProductionForm
    {
        $d = $this->validateHeader($request, $form) + $request->validate([
            'items' => 'required|array|min:1|max:40',
            'items.*.machine_id' => 'required|integer|exists:machines,id',
            // jenis mesin tidak dipercaya dari isian: selalu diambil dari kode mesinnya (lihat di bawah)
            'items.*.machine_type' => ['nullable', Rule::in(array_keys(config('production.machine_types')))],
            'items.*.order_no' => ['required', 'string', 'max:20', 'regex:/^\d+$/'],
            'items.*.dimension' => 'required|string|max:60',
            'items.*.planned_start' => 'required|date_format:H:i',
            'items.*.planned_qty' => 'required|integer|min:0|max:10000000', // 0 boleh: PRO tanpa planning tetap bisa diisi hasil OK
            'items.*.working_minutes' => 'required|integer|min:0|max:1440',
            'items.*.cutting_minutes' => 'required|integer|min:0|max:1440',
            'items.*.std_output' => 'required|numeric|gt:0|max:100000',
            'items.*.act_output' => 'required|numeric|min:0|max:100000',
            'items.*.ok_qty' => 'required|integer|min:0|max:10000000',
            'items.*.second_grade_qty' => 'nullable|integer|min:0|max:10000000',
            'items.*.reject_reason' => 'nullable|string|max:255',
            'items.*.nc_qty' => 'nullable|integer|min:0|max:10000000',
            'items.*.nc_reason' => 'nullable|string|max:255',
            'items.*.note' => 'required|string|max:255',
            'items.*.problems' => 'nullable|array|max:30',
            'items.*.problems.*.kind' => ['required', Rule::in(['setup', 'bongkar', 'dt'])],
            'items.*.problems.*.option_id' => 'nullable|integer|exists:form_options,id',
            'items.*.problems.*.other_text' => 'nullable|string|max:150',
            'items.*.problems.*.minutes' => 'required|integer|min:0|max:1440',
            'items.*.attachments' => 'nullable|array|max:20',
            'items.*.attachments.*' => 'integer',
        ], $this->messages(), $this->attributes());

        // jenis mesin dari data mesin (Laser / EXS / lainnya), bukan dari isian, supaya pilihan DT & laporan per jenis mesin benar
        $machines = Machine::whereIn('id', collect($d['items'])->pluck('machine_id'))->get(['id', 'code'])->keyBy('id');
        foreach ($d['items'] as $i => $it) {
            $d['items'][$i]['machine_type'] = Machine::formType($machines[$it['machine_id']]->code);
        }

        // aturan lanjutan: "Lainnya" wajib diketik; opsi harus sesuai jenis (Set Up / DT & jenis mesin)
        $valid = FormOption::get(['id', 'group', 'machine_type'])->keyBy('id');
        $errors = $this->duplicateProductionErrors($d, $form, $machines);
        foreach ($d['items'] as $i => $it) {
            if (($it['cutting_minutes'] ?? 0) > ($it['working_minutes'] ?? PHP_INT_MAX)) {
                $errors["items.$i.cutting_minutes"] = 'Cutting time tidak boleh lebih besar dari waktu kerja.';
            } elseif (($used = self::problemMinutes($it)) > ($spare = (int) $it['working_minutes'] - (int) $it['cutting_minutes'])) {
                $errors["items.$i.problem_minutes"] = "Total menit Set Up + Bongkar + Downtime ({$used} mnt) melebihi sisa waktu kerja − cutting time ({$spare} mnt). "
                    .'Kurangi menit salah satunya.';
            }
            if (($it['second_grade_qty'] ?? 0) > 0 && blank($it['reject_reason'] ?? null)) {
                $errors["items.$i.reject_reason"] = 'Keterangan reject wajib diisi karena ada reject.';
            }
            if (($it['nc_qty'] ?? 0) > 0 && blank($it['nc_reason'] ?? null)) {
                $errors["items.$i.nc_reason"] = 'Keterangan NC wajib diisi karena ada hasil NC.';
            }
            foreach ($it['problems'] ?? [] as $j => $p) {
                $opt = isset($p['option_id']) ? $valid[$p['option_id']] ?? null : null;
                if (! $opt && blank($p['other_text'] ?? null)) {
                    $errors["items.$i.problems.$j.option_id"] = 'Pilih keterangan atau isi "Lainnya".';
                }
                if ($opt && ($opt->group !== $p['kind'] || ($opt->machine_type && $opt->machine_type !== $it['machine_type']))) {
                    $errors["items.$i.problems.$j.option_id"] = 'Keterangan tidak sesuai jenis problem / jenis mesin.';
                }
            }
        }
        $this->ensureAttachments($request, $d['items'], $form, $errors);
        if ($errors) {
            throw ValidationException::withMessages($errors);
        }

        $before = $form?->snapshot();

        return DB::transaction(function () use ($request, $form, $d, $before) {
            $user = $request->user();
            $form ??= new ProductionForm(['user_id' => $user->id, 'employee_id' => $user->employee_id, 'created_by' => $user->id]);
            $form->fill([
                'form_date' => $d['form_date'], 'shift' => $d['shift'], 'area_id' => $d['area_id'] ?? null,
                'by_substitute' => $d['by_substitute'], 'substitute_for_id' => $d['substitute_for_id'], 'operator_name' => $d['operator_name'], 'updated_by' => $user->id,
            ]);
            $isNew = ! $form->exists;
            $form->save();

            $released = $this->detachOld($form->items()->pluck('id'), 'production_item');
            $form->items()->delete();
            foreach (array_values($d['items']) as $i => $it) {
                $item = $form->items()->create([
                    'machine_id' => $it['machine_id'], 'machine_type' => $it['machine_type'], 'order_no' => $it['order_no'] ?? null,
                    'dimension' => $it['dimension'] ?? null,
                    'planned_start' => $it['planned_start'] ?? null, 'planned_qty' => $it['planned_qty'] ?? null,
                    'working_minutes' => $it['working_minutes'] ?? null, 'cutting_minutes' => $it['cutting_minutes'] ?? null,
                    'std_output' => $it['std_output'] ?? null, 'act_output' => $it['act_output'] ?? null,
                    'ok_qty' => $it['ok_qty'] ?? null, 'second_grade_qty' => $it['second_grade_qty'] ?? null, 'nc_qty' => $it['nc_qty'] ?? null,
                    'reject_reason' => ($it['second_grade_qty'] ?? 0) > 0 ? ($it['reject_reason'] ?? null) : null,
                    'nc_reason' => ($it['nc_qty'] ?? 0) > 0 ? ($it['nc_reason'] ?? null) : null,
                    'note' => $it['note'] ?? null, 'sort' => $i,
                ]);
                foreach ($it['problems'] ?? [] as $p) {
                    $item->problems()->create([
                        'kind' => $p['kind'], 'form_option_id' => $p['option_id'] ?? null,
                        'other_text' => empty($p['option_id']) ? ($p['other_text'] ?? null) : null, 'minutes' => $p['minutes'] ?? null,
                    ]);
                }
                $this->attach($it['attachments'] ?? [], 'production_item', $item->id);
            }
            $this->purgeRemoved($released);

            $this->log($isNew, $form, $before, $form->snapshot());
            SummaryBuilder::bumpCache();

            return $form;
        });
    }

    /**
     * Cegah input dobel: mesin + No. PRO yang sama tidak boleh muncul dua kali dalam satu form,
     * dan tidak boleh sudah ada di form rekapan lain (yang belum dihapus) pada tanggal & shift yang sama.
     *
     * @param  array<string, mixed>  $d
     * @return array<string, string>
     */
    private function duplicateProductionErrors(array $d, ?ProductionForm $form, $machines): array
    {
        $errors = [];
        $seen = [];
        foreach ($d['items'] as $i => $it) {
            $key = $it['machine_id'].'|'.trim($it['order_no']);
            if (isset($seen[$key])) {
                $errors["items.$i.order_no"] = 'Mesin '.$machines[$it['machine_id']]->code.' dengan PRO '.$it['order_no'].' sudah ada di baris #'.($seen[$key] + 1).' form ini.';
            }
            $seen[$key] ??= $i;
        }

        $existing = DB::table('production_form_items as i')
            ->join('production_forms as f', 'f.id', '=', 'i.production_form_id')
            ->leftJoin('users as u', 'u.id', '=', 'f.user_id')
            ->whereNull('f.deleted_at')
            ->whereDate('f.form_date', $d['form_date'])->where('f.shift', $d['shift'])
            ->when($form?->exists, fn ($q) => $q->where('f.id', '!=', $form->id))
            ->whereIn('i.machine_id', collect($d['items'])->pluck('machine_id'))
            ->whereIn('i.order_no', collect($d['items'])->pluck('order_no')->map(fn ($v) => trim($v)))
            ->get(['i.machine_id', 'i.order_no', 'u.name']);
        foreach ($d['items'] as $i => $it) {
            $hit = $existing->first(fn ($r) => (int) $r->machine_id === (int) $it['machine_id'] && $r->order_no === trim($it['order_no']));
            if ($hit && ! isset($errors["items.$i.order_no"])) {
                $errors["items.$i.order_no"] = 'Mesin '.$machines[$it['machine_id']]->code.' PRO '.$it['order_no'].' shift '.$d['shift']
                    .' tanggal ini sudah diinput'.($hit->name ? ' oleh '.$hit->name : '').'. Edit form yang sudah ada, jangan input ulang.';
            }
        }

        return $errors;
    }

    // ------------------------------------------------------------------ Form Evaluasi

    public function saveEvaluation(Request $request, ?EvaluationForm $form = null): EvaluationForm
    {
        // Form Daily Supervisor: kolom wajib diisi kecuali foto (opsional). OD lama, panjang lama & planning (pindah ke Form Rekapan)
        // tetap opsional supaya data lama tidak hilang saat diedit. Jam cek wajib (di form terisi jam sekarang WIB, bisa diubah).
        $this->normalizeDecimals($request);
        $twoDecimals = 'regex:/^-?\d+(\.\d{1,2})?$/';
        $dec = ['required', 'numeric', 'min:0.01', 'max:100000', $twoDecimals];
        // panjang: P1 wajib (kecuali data lama yang masih memakai satu kolom panjang), P2 & P3 opsional
        $length = ['nullable', 'numeric', 'min:0.01', 'max:100000', $twoDecimals];
        $d = $this->validateHeader($request, $form) + $request->validate([
            'checks' => 'required|array|min:1|max:40',
            'checks.*.id' => 'nullable|integer',
            'checks.*.check_time' => 'required|date_format:H:i',
            'checks.*.machine_id' => 'required|integer|exists:machines,id',
            'checks.*.customer' => ['required', 'string', 'max:150', "regex:/^[\pL\pN\s&.,()\/'\-]+$/u"],
            'checks.*.dimension' => 'required|string|max:60',
            'checks.*.planned_start' => 'nullable|date_format:H:i',
            'checks.*.od_mm' => 'nullable|numeric|min:0|max:100000', 'checks.*.d1' => $dec, 'checks.*.d2' => $dec, 'checks.*.d3' => $dec, 'checks.*.d4' => $dec,
            'checks.*.thickness_mm' => $dec,
            'checks.*.ib_height_mm' => ['required', 'numeric', 'min:-100000', 'max:100000', $twoDecimals], // Tinggi IB boleh minus
            'checks.*.p1' => ['required_without:checks.*.length_mm', ...$length], 'checks.*.p2' => $length, 'checks.*.p3' => $length,
            'checks.*.length_mm' => 'nullable|numeric|min:0|max:100000',
            'checks.*.jig_option_ids' => 'nullable|array|max:20',
            'checks.*.jig_option_ids.*' => 'integer|exists:form_options,id',
            'checks.*.jig_sizes' => 'nullable|array|max:20',
            'checks.*.jig_sizes.*' => 'nullable|string|max:40',
            'checks.*.jig_other' => 'nullable|string|max:150',
            'checks.*.visual_option_id' => 'nullable|integer|exists:form_options,id',
            'checks.*.visual_other' => 'nullable|string|max:150',
            'checks.*.compliance_option_ids' => 'nullable|array|max:20',
            'checks.*.compliance_option_ids.*' => 'integer|exists:form_options,id',
            'checks.*.compliance_other' => 'nullable|string|max:150',
            'checks.*.actual_cutting' => 'required|integer|min:0|max:10000000',
            'checks.*.planned_qty' => 'nullable|integer|min:0|max:10000000',
            'checks.*.problem' => 'required|string|max:2000',
            'checks.*.attachments' => 'nullable|array|max:20',
            'checks.*.attachments.*' => 'integer',
            'checks.*.pipe_attachments' => 'nullable|array|max:20',
            'checks.*.pipe_attachments.*' => 'integer',
            'checks.*.pipe_photo_url' => 'nullable|url|max:500',
        ], $this->messages(), $this->attributes());

        $groups = FormOption::pluck('group', 'id');
        $visualPipeId = FormOption::visualPipeId();
        $jigSizeIds = FormOption::jigSizeIds();
        $noJigId = FormOption::noJigId();
        $errors = [];
        foreach ($d['checks'] as $i => $c) {
            $visualId = $c['visual_option_id'] ?? null;
            if ($visualId && ($groups[$visualId] ?? null) !== 'visual') {
                $errors["checks.$i.visual_option_id"] = 'Pilihan tidak valid.';
            }
            if (! $visualId && blank($c['visual_other'] ?? null)) {
                $errors["checks.$i.visual_option_id"] = 'Visual wajib dicentang (atau isi Lainnya).';
            }

            // Jig: boleh lebih dari satu; JIG In / JIG Out wajib disertai ukuran jig
            $jigIds = array_map('intval', $c['jig_option_ids'] ?? []);
            if (! $jigIds && blank($c['jig_other'] ?? null)) {
                $errors["checks.$i.jig_option_ids"] = 'Jig wajib dicentang minimal satu (atau isi Lainnya).';
            } elseif ($noJigId && in_array($noJigId, $jigIds, true) && (count($jigIds) > 1 || filled($c['jig_other'] ?? null))) {
                $errors["checks.$i.jig_option_ids"] = 'Tanpa JIG tidak bisa digabung dengan jig lain.';
            }
            foreach ($jigIds as $id) {
                if (($groups[$id] ?? null) !== 'jig') {
                    $errors["checks.$i.jig_option_ids"] = 'Pilihan tidak valid.';
                } elseif (in_array($id, $jigSizeIds, true) && blank($c['jig_sizes'][$id] ?? null)) {
                    $errors["checks.$i.jig_sizes.$id"] = 'Ukuran jig wajib diisi.';
                }
            }

            if (empty($c['compliance_option_ids']) && blank($c['compliance_other'] ?? null)) {
                $errors["checks.$i.compliance_option_ids"] = 'Kontrol kepatuhan wajib dicentang minimal satu.';
            }
            foreach ($c['compliance_option_ids'] ?? [] as $id) {
                if (($groups[$id] ?? null) !== 'compliance') {
                    $errors["checks.$i.compliance_option_ids"] = 'Pilihan tidak valid.';
                }
            }
            // Pengecekan visual pipa wajib dicentang di setiap baris dan wajib foto langsung (link gambar tidak lagi cukup)
            $pipeChecked = $visualPipeId && in_array($visualPipeId, array_map('intval', $c['compliance_option_ids'] ?? []), true);
            if ($visualPipeId && ! $pipeChecked) {
                $errors["checks.$i.compliance_option_ids"] = self::PIPE_REQUIRED;
            } elseif ($pipeChecked && empty($c['pipe_attachments'])) {
                $errors["checks.$i.pipe_attachments"] = self::PIPE_PHOTO_REQUIRED;
            }
        }
        $this->ensureAttachments($request, $d['checks'], $form, $errors, 'checks');
        $pipeOn = fn (array $c) => $visualPipeId && in_array($visualPipeId, array_map('intval', $c['compliance_option_ids'] ?? []), true);
        if ($errors) {
            throw ValidationException::withMessages($errors);
        }

        $before = $form?->snapshot();

        return DB::transaction(function () use ($request, $form, $d, $before, $pipeOn, $jigSizeIds) {
            $user = $request->user();
            $form ??= new EvaluationForm(['user_id' => $user->id, 'employee_id' => $user->employee_id, 'created_by' => $user->id]);
            $form->fill([
                'form_date' => $d['form_date'], 'shift' => $d['shift'], 'area_id' => $d['area_id'] ?? null,
                'by_substitute' => $d['by_substitute'], 'substitute_for_id' => $d['substitute_for_id'], 'operator_name' => $d['operator_name'], 'updated_by' => $user->id,
            ]);
            $isNew = ! $form->exists;
            $form->save();

            // pengecekan lama diperbarui di tempat (id tetap, link & riwayat stabil); yang dibuang dihapus, yang baru dibuat
            $existing = $form->checks()->get()->keyBy('id');
            $released = $this->detachOld($existing->keys(), 'evaluation_check');
            $keptIds = collect($d['checks'])->pluck('id')->filter()->map(fn ($id) => (int) $id)->intersect($existing->keys());
            $form->checks()->whereNotIn('id', $keptIds)->delete();
            foreach (array_values($d['checks']) as $i => $c) {
                $customerName = Customer::normalizeName($c['customer'] ?? null);
                $check = $existing->get((int) ($c['id'] ?? 0)) ?? $form->checks()->make();
                $check->fill([
                    'seq' => $i + 1,
                    'check_time' => $c['check_time'],
                    'machine_id' => $c['machine_id'],
                    'customer_id' => $customerName ? Customer::firstOrCreate(['name' => $customerName])->id : null,
                    'dimension' => $c['dimension'] ?? null,
                    'planned_start' => $c['planned_start'] ?? null,
                    'od_mm' => $c['od_mm'] ?? null, 'd1' => $c['d1'] ?? null, 'd2' => $c['d2'] ?? null, 'd3' => $c['d3'] ?? null, 'd4' => $c['d4'] ?? null,
                    'thickness_mm' => $c['thickness_mm'] ?? null, 'ib_height_mm' => $c['ib_height_mm'] ?? null, 'length_mm' => $c['length_mm'] ?? null,
                    'p1' => $c['p1'] ?? null, 'p2' => $c['p2'] ?? null, 'p3' => $c['p3'] ?? null,
                    'jig_option_id' => null, 'jig_other' => $c['jig_other'] ?? null,
                    'visual_option_id' => $c['visual_option_id'] ?? null, 'visual_other' => empty($c['visual_option_id']) ? ($c['visual_other'] ?? null) : null,
                    'compliance_other' => $c['compliance_other'] ?? null,
                    'pipe_photo_url' => $pipeOn($c) ? ($c['pipe_photo_url'] ?? null) : null,
                    'actual_cutting' => $c['actual_cutting'] ?? null,
                    'planned_qty' => $c['planned_qty'] ?? null,
                    'problem' => $c['problem'] ?? null,
                ])->save();
                $check->compliances()->sync(array_unique($c['compliance_option_ids'] ?? []));
                $check->jigs()->sync(collect($c['jig_option_ids'] ?? [])->map(fn ($id) => (int) $id)->unique()->mapWithKeys(fn ($id) => [
                    $id => ['size' => in_array($id, $jigSizeIds, true) ? (trim((string) ($c['jig_sizes'][$id] ?? '')) ?: null) : null],
                ])->all());
                $this->attach($c['attachments'] ?? [], 'evaluation_check', $check->id);
                if ($pipeOn($c)) {
                    $this->attach($c['pipe_attachments'] ?? [], 'evaluation_check', $check->id, Attachment::VISUAL_PIPE);
                }
            }
            $this->purgeRemoved($released);

            $this->log($isNew, $form, $before, $form->snapshot());
            SummaryBuilder::bumpCache();

            return $form;
        });
    }

    // ------------------------------------------------------------------ Form Packing / Repair

    /** Opsi dropdown untuk Form Packing / Repair (dikirim ke Alpine). */
    public function packingConfig(string $kind): array
    {
        $groups = ['packaging', 'packing_type', 'packing_compliance', 'repair_compliance', 'repair_type', 'repair_tool', 'repair_department'];
        $opts = FormOption::where('is_active', true)->whereIn('group', $groups)->orderBy('sort')->get(['id', 'group', 'label']);
        $complianceGroup = self::packingComplianceGroup($kind);

        return [
            'kind' => $kind,
            'maxManpower' => PackingForm::MAX_MANPOWER[$kind],
            'options' => $opts->groupBy('group')->map(fn ($g) => $g->map(fn ($o) => ['id' => $o->id, 'label' => $o->label])->values()),
            'customers' => Customer::pickList(),
            'complianceGroup' => $complianceGroup,
            'visualPipeId' => FormOption::visualPipeId($complianceGroup),
            'otherLabel' => FormOption::OTHER,
        ];
    }

    /** Kontrol kepatuhan packing & repair punya daftar sendiri. */
    public static function packingComplianceGroup(string $kind): string
    {
        return $kind === 'repair' ? 'repair_compliance' : 'packing_compliance';
    }

    /**
     * Simpan Form Packing / Repair. Jam cek diisi karu (otomatis terisi jam sekarang, bisa diubah).
     * Packing: 1 MP, jenis & kondisi packaging (OK / NG), jenis packing dan kesesuaian proses IK / PS wajib, Tinggi IB boleh kosong ("-").
     * Repair: 1–6 MP, tanpa jenis packaging / jenis packing / Tinggi IB / kesesuaian proses IK / PS; No. PRO opsional, No. NCR wajib; jenis problem / defect
     *         (pilih dari daftar, atau "Lain-lain" + isian), alat bantu (centang, boleh lebih dari 1, + Lain-lain)
     *         dan requesting departemen wajib.
     */
    public function savePacking(Request $request, string $kind, ?PackingForm $form = null): PackingForm
    {
        $this->normalizeDecimals($request);
        $isRepair = $kind === 'repair';
        $twoDecimals = 'regex:/^-?\d+(\.\d{1,2})?$/';
        $dec = ['required', 'numeric', 'min:0.01', 'max:100000', $twoDecimals];
        $d = $this->validateHeader($request, $form, false) + $request->validate([
            'packing_area' => ['required', Rule::in(array_keys(PackingForm::AREAS))],
            'checks' => 'required|array|min:1|max:60',
            'checks.*.id' => 'nullable|integer',
            'checks.*.check_time' => 'required|date_format:H:i',
            'checks.*.manpower' => ['required', 'array', 'min:1', 'max:'.PackingForm::MAX_MANPOWER[$kind]],
            'checks.*.manpower.*' => 'required|string|max:80',
            'checks.*.order_no' => [$isRepair ? 'nullable' : 'required', 'string', 'max:20', 'regex:/^\d+$/'],
            'checks.*.ncr_no' => [Rule::requiredIf($isRepair), 'nullable', 'string', 'max:30', 'regex:/^[A-Za-z0-9\/.\-]+$/'],
            'checks.*.customer' => ['required', 'string', 'max:150', "regex:/^[\pL\pN\s&.,()\/'\-]+$/u"],
            'checks.*.dimension' => 'required|string|max:60',
            'checks.*.od_mm' => $dec, 'checks.*.thickness_mm' => $dec,
            'checks.*.ib_height_mm' => ['nullable', 'numeric', 'min:-100000', 'max:100000', $twoDecimals],
            'checks.*.l1' => $dec, 'checks.*.l2' => $dec, 'checks.*.l3' => $dec,
            'checks.*.output_qty' => 'required|integer|min:0|max:10000000',
            'checks.*.packaging_option_id' => 'nullable|integer|exists:form_options,id',
            'checks.*.packaging_other' => 'nullable|string|max:150',
            'checks.*.packaging_ok' => [Rule::requiredIf(! $isRepair), 'nullable', 'boolean'],
            'checks.*.packing_type_ids' => 'nullable|array|max:10',
            'checks.*.packing_type_ids.*' => 'integer',
            'checks.*.defect' => [Rule::requiredIf($isRepair), 'nullable', 'string', 'max:150'],
            'checks.*.defect_other' => 'nullable|string|max:150',
            'checks.*.tool_ids' => 'nullable|array|max:20',
            'checks.*.tool_ids.*' => 'integer',
            'checks.*.tool_other' => 'nullable|string|max:150',
            'checks.*.department_ids' => 'nullable|array|max:10',
            'checks.*.department_ids.*' => 'integer',
            'checks.*.department_other' => 'nullable|string|max:150',
            'checks.*.ik_ok' => [Rule::requiredIf(! $isRepair), 'nullable', 'boolean'],
            'checks.*.ps_ok' => [Rule::requiredIf(! $isRepair), 'nullable', 'boolean'],
            'checks.*.compliance_option_ids' => 'nullable|array|max:20',
            'checks.*.compliance_option_ids.*' => 'integer',
            'checks.*.compliance_other' => 'nullable|string|max:150',
            'checks.*.problem' => 'required|string|max:2000',
            'checks.*.attachments' => 'nullable|array|max:20',
            'checks.*.attachments.*' => 'integer',
            'checks.*.pipe_attachments' => 'nullable|array|max:20',
            'checks.*.pipe_attachments.*' => 'integer',
            'checks.*.pipe_photo_url' => 'nullable|url|max:500',
        ], $this->messages() + [
            'packing_area.required' => 'Pilih area packing (Eksisting / Ekspansi).',
            'checks.*.packaging_ok.required' => 'Pilih kondisi packaging OK / NG.',
            'checks.*.defect.required' => 'Pilih jenis problem / defect.',
            'checks.*.manpower.required' => 'Nama MP wajib diisi.',
            'checks.*.manpower.max' => 'Nama MP maksimal :max orang.',
            'checks.*.ncr_no.required' => 'No. NCR wajib diisi.',
            'checks.*.ik_ok.required' => 'Pilih Sesuai / Tidak sesuai.',
            'checks.*.ps_ok.required' => 'Pilih Sesuai / Tidak sesuai.',
        ], $this->attributes());

        $groups = FormOption::pluck('group', 'id');
        $inGroup = fn ($id, string $group) => ($groups[(int) $id] ?? null) === $group;
        $complianceGroup = self::packingComplianceGroup($kind);
        $visualPipeId = FormOption::visualPipeId($complianceGroup);
        $pipeOn = fn (array $c) => $visualPipeId && in_array($visualPipeId, array_map('intval', $c['compliance_option_ids'] ?? []), true);
        // jenis defect: harus salah satu pilihan, atau "Lain-lain" disertai isian
        $defects = FormOption::where('group', 'repair_type')->pluck('id', 'label')->mapWithKeys(fn ($id, $label) => [mb_strtolower(trim($label)) => (int) $id]);
        $isOtherDefect = fn (array $c) => mb_strtolower(trim((string) ($c['defect'] ?? ''))) === mb_strtolower(FormOption::OTHER);
        $errors = [];
        foreach ($d['checks'] as $i => $c) {
            if ($isRepair) {
                if ($isOtherDefect($c)) {
                    if (blank($c['defect_other'] ?? null)) {
                        $errors["checks.$i.defect"] = 'Jenis problem Lain-lain: tulis jenis problemnya.';
                    }
                } elseif (! isset($defects[mb_strtolower(trim((string) $c['defect']))])) {
                    $errors["checks.$i.defect"] = 'Pilih jenis problem / defect dari daftar (atau Lain-lain).';
                }
                if (empty($c['tool_ids']) && blank($c['tool_other'] ?? null)) {
                    $errors["checks.$i.tool_ids"] = 'Alat bantu / bahan repair wajib dicentang minimal satu (atau isi Lain-lain).';
                }
                foreach ($c['tool_ids'] ?? [] as $id) {
                    if (! $inGroup($id, 'repair_tool')) {
                        $errors["checks.$i.tool_ids"] = 'Pilihan tidak valid.';
                    }
                }
                if (empty($c['department_ids']) && blank($c['department_other'] ?? null)) {
                    $errors["checks.$i.department_ids"] = 'Requesting departemen wajib dicentang minimal satu (atau isi Lainnya).';
                }
                foreach ($c['department_ids'] ?? [] as $id) {
                    if (! $inGroup($id, 'repair_department')) {
                        $errors["checks.$i.department_ids"] = 'Pilihan tidak valid.';
                    }
                }
            } else {
                if (empty($c['packaging_option_id']) && blank($c['packaging_other'] ?? null)) {
                    $errors["checks.$i.packaging_option_id"] = 'Jenis packaging wajib dipilih (atau isi Lain-lain).';
                } elseif (! empty($c['packaging_option_id']) && ! $inGroup($c['packaging_option_id'], 'packaging')) {
                    $errors["checks.$i.packaging_option_id"] = 'Pilihan tidak valid.';
                }
                if (empty($c['packing_type_ids'])) {
                    $errors["checks.$i.packing_type_ids"] = 'Jenis packing wajib dicentang minimal satu.';
                }
                foreach ($c['packing_type_ids'] ?? [] as $id) {
                    if (! $inGroup($id, 'packing_type')) {
                        $errors["checks.$i.packing_type_ids"] = 'Pilihan tidak valid.';
                    }
                }
            }
            if (empty($c['compliance_option_ids']) && blank($c['compliance_other'] ?? null)) {
                $errors["checks.$i.compliance_option_ids"] = 'Kontrol kepatuhan wajib dicentang minimal satu.';
            }
            foreach ($c['compliance_option_ids'] ?? [] as $id) {
                if (! $inGroup($id, $complianceGroup)) {
                    $errors["checks.$i.compliance_option_ids"] = 'Pilihan tidak valid.';
                }
            }
            if ($visualPipeId && ! $pipeOn($c)) {
                $errors["checks.$i.compliance_option_ids"] = self::PIPE_REQUIRED;
            } elseif ($pipeOn($c) && empty($c['pipe_attachments'])) {
                $errors["checks.$i.pipe_attachments"] = self::PIPE_PHOTO_REQUIRED;
            }
        }
        $this->ensureAttachments($request, $d['checks'], $form, $errors, 'checks', 'packing_check');
        if ($errors) {
            throw ValidationException::withMessages($errors);
        }

        $before = $form?->snapshot();

        return DB::transaction(function () use ($request, $kind, $isRepair, $form, $d, $before, $pipeOn, $defects, $isOtherDefect) {
            $user = $request->user();
            $form ??= new PackingForm(['kind' => $kind, 'user_id' => $user->id, 'employee_id' => $user->employee_id, 'created_by' => $user->id]);
            $form->fill([
                'form_date' => $d['form_date'], 'shift' => $d['shift'], 'packing_area' => $d['packing_area'],
                'by_substitute' => $d['by_substitute'], 'substitute_for_id' => $d['substitute_for_id'], 'operator_name' => $d['operator_name'], 'updated_by' => $user->id,
            ]);
            $isNew = ! $form->exists;
            $form->save();

            // pengecekan lama diperbarui di tempat (id tetap, link & riwayat stabil); yang dibuang dihapus, yang baru dibuat
            $existing = $form->checks()->get()->keyBy('id');
            $released = $this->detachOld($existing->keys(), 'packing_check');
            $keptIds = collect($d['checks'])->pluck('id')->filter()->map(fn ($id) => (int) $id)->intersect($existing->keys());
            $form->checks()->whereNotIn('id', $keptIds)->delete();
            foreach (array_values($d['checks']) as $i => $c) {
                $customerName = Customer::normalizeName($c['customer'] ?? null);
                $otherDefect = $isRepair && $isOtherDefect($c);
                $defectId = $isRepair && ! $otherDefect ? $defects[mb_strtolower(trim((string) $c['defect']))] : null;
                $check = $existing->get((int) ($c['id'] ?? 0)) ?? $form->checks()->make();
                $check->fill([
                    'seq' => $i + 1,
                    'check_time' => $c['check_time'],
                    'manpower' => array_values(array_filter(array_map('trim', $c['manpower']))),
                    'order_no' => filled($c['order_no'] ?? null) ? trim($c['order_no']) : null,
                    'ncr_no' => $isRepair && filled($c['ncr_no'] ?? null) ? trim($c['ncr_no']) : null,
                    'customer_id' => $customerName ? Customer::firstOrCreate(['name' => $customerName])->id : null,
                    'dimension' => $c['dimension'],
                    'od_mm' => $c['od_mm'], 'thickness_mm' => $c['thickness_mm'],
                    'ib_height_mm' => $isRepair ? null : ($c['ib_height_mm'] ?? null),
                    'l1' => $c['l1'], 'l2' => $c['l2'], 'l3' => $c['l3'],
                    'output_qty' => $c['output_qty'],
                    'packaging_option_id' => $isRepair ? null : ($c['packaging_option_id'] ?? null),
                    'packaging_other' => $isRepair || ! empty($c['packaging_option_id']) ? null : ($c['packaging_other'] ?? null),
                    'packaging_ok' => $isRepair ? null : (bool) $c['packaging_ok'],
                    'repair_option_id' => $defectId, 'repair_other' => $otherDefect ? trim($c['defect_other']) : null,
                    'repair_tool_other' => $isRepair && filled($c['tool_other'] ?? null) ? trim($c['tool_other']) : null,
                    'department_other' => $isRepair ? ($c['department_other'] ?? null) : null,
                    'ik_ok' => $isRepair ? null : (bool) $c['ik_ok'], 'ps_ok' => $isRepair ? null : (bool) $c['ps_ok'],
                    'compliance_other' => $c['compliance_other'] ?? null,
                    'pipe_photo_url' => $pipeOn($c) ? ($c['pipe_photo_url'] ?? null) : null,
                    'problem' => $c['problem'],
                ])->save();
                $check->options()->sync(array_values(array_unique(array_map('intval', [
                    ...($isRepair ? [] : ($c['packing_type_ids'] ?? [])),
                    ...($isRepair ? ($c['department_ids'] ?? []) : []),
                    ...($isRepair ? ($c['tool_ids'] ?? []) : []),
                    ...($c['compliance_option_ids'] ?? []),
                ]))));
                $this->attach($c['attachments'] ?? [], 'packing_check', $check->id);
                if ($pipeOn($c)) {
                    $this->attach($c['pipe_attachments'] ?? [], 'packing_check', $check->id, Attachment::VISUAL_PIPE);
                }
            }
            $this->purgeRemoved($released);

            $this->log($isNew, $form, $before, $form->snapshot());

            return $form;
        });
    }

    // ------------------------------------------------------------------ Laporan Sortir / Rework / Repair (QCC/QM/29)

    /**
     * Simpan Laporan Hasil Sortir / Rework / Repair: kepala laporan (waktu kerja, jenis pekerjaan, NCR, asal barang)
     * + baris pipa (customer, order, spec, kode material, batch, ukuran, OK / NG). Keterangan wajib bila ada NG.
     */
    public function saveRepairReport(Request $request, ?RepairReport $report = null): RepairReport
    {
        // angka ukur boleh diketik dengan koma (mis. 31,8)
        $items = $request->input('items');
        if (is_array($items)) {
            foreach ($items as $i => $it) {
                foreach (['dia', 'thickness_mm', 'length_mm'] as $k) {
                    if (is_array($it) && is_string($it[$k] ?? null)) {
                        $v = str_replace(',', '.', preg_replace('/\s+/', '', $it[$k]));
                        $items[$i][$k] = $v === '' ? null : $v;
                    }
                }
            }
            $request->merge(['items' => $items]);
        }

        $dec = ['required', 'numeric', 'min:0.01', 'max:100000', 'regex:/^\d+(\.\d{1,2})?$/'];
        $code = ['nullable', 'string', 'max:60'];
        $d = $this->validateHeader($request, $report, false) + $request->validate([
            'start_time' => 'required|date_format:H:i',
            'end_time' => 'required|date_format:H:i|different:start_time',
            'job_type' => ['required', Rule::in(array_keys(RepairReport::JOB_TYPES))],
            'job_type_other' => 'required_if:job_type,lain|nullable|string|max:100',
            'ncr_no' => ['nullable', 'string', 'max:60', 'regex:/^[A-Za-z0-9\/.\-\s]+$/'],
            'description' => 'nullable|string|max:500',
            'source' => ['required', Rule::in(array_keys(RepairReport::SOURCES))],
            'source_other' => 'required_if:source,lain|nullable|string|max:100',
            'items' => 'required|array|min:1|max:60',
            'items.*.customer' => ['required', 'string', 'max:150', "regex:/^[\pL\pN\s&.,()\/'\-]+$/u"],
            'items.*.order_no' => $code, 'items.*.spec' => $code, 'items.*.material_code' => $code, 'items.*.batch_no' => $code,
            'items.*.dia' => $dec, 'items.*.thickness_mm' => $dec, 'items.*.length_mm' => $dec,
            'items.*.ok_qty' => 'required|integer|min:0|max:10000000',
            'items.*.ng_qty' => 'nullable|integer|min:0|max:10000000',
            'items.*.note' => 'nullable|string|max:255',
        ], [
            'items.required' => 'Tambahkan minimal satu baris pipa.',
            'end_time.different' => 'Jam selesai tidak boleh sama dengan jam mulai.',
            'job_type.required' => 'Pilih jenis pekerjaan.',
            'job_type_other.required_if' => 'Tulis jenis pekerjaan lain-lain.',
            'source.required' => 'Pilih asal barang (Dari).',
            'source_other.required_if' => 'Tulis asal barang lainnya.',
            'ncr_no.regex' => 'No. NCR hanya boleh berisi huruf, angka, spasi, dan tanda - / .',
            'items.*.customer.regex' => 'Nama customer hanya boleh berisi huruf, angka, spasi, dan tanda & . , ( ) / -',
            'items.*.dia.min' => ':attribute harus lebih dari 0.',
            'items.*.thickness_mm.min' => ':attribute harus lebih dari 0.',
            'items.*.length_mm.min' => ':attribute harus lebih dari 0.',
        ] + $this->messages(), [
            'start_time' => 'Jam mulai', 'end_time' => 'Jam selesai', 'ncr_no' => 'No. NCR', 'description' => 'Uraian pekerjaan',
            'items.*.customer' => 'Customer', 'items.*.order_no' => 'No. order', 'items.*.spec' => 'Spec', 'items.*.material_code' => 'Kode material',
            'items.*.batch_no' => 'No. batch', 'items.*.dia' => 'Dia', 'items.*.thickness_mm' => 'Tebal', 'items.*.length_mm' => 'Panjang',
            'items.*.ok_qty' => 'Jumlah OK', 'items.*.ng_qty' => 'Jumlah NG', 'items.*.note' => 'Keterangan',
        ] + $this->attributes());

        $errors = [];
        foreach ($d['items'] as $i => $it) {
            if ((int) ($it['ng_qty'] ?? 0) > 0 && blank($it['note'] ?? null)) {
                $errors["items.$i.note"] = 'Keterangan wajib diisi karena ada NG.';
            }
        }
        if ($errors) {
            throw ValidationException::withMessages($errors);
        }

        $before = $report?->snapshot();

        return DB::transaction(function () use ($request, $report, $d, $before) {
            $user = $request->user();
            $report ??= new RepairReport(['user_id' => $user->id, 'employee_id' => $user->employee_id, 'created_by' => $user->id]);
            $text = fn (?string $v) => filled($v) ? trim($v) : null;
            $report->fill([
                'form_date' => $d['form_date'], 'shift' => $d['shift'],
                'start_time' => $d['start_time'], 'end_time' => $d['end_time'],
                'job_type' => $d['job_type'], 'job_type_other' => $d['job_type'] === 'lain' ? $text($d['job_type_other'] ?? null) : null,
                'ncr_no' => $text($d['ncr_no'] ?? null), 'description' => $text($d['description'] ?? null),
                'source' => $d['source'], 'source_other' => $d['source'] === 'lain' ? $text($d['source_other'] ?? null) : null,
                'by_substitute' => $d['by_substitute'], 'substitute_for_id' => $d['substitute_for_id'], 'operator_name' => $d['operator_name'], 'updated_by' => $user->id,
            ]);
            $isNew = ! $report->exists;
            $report->save();

            // baris pipa disimpan ulang sesuai urutan isian (tidak punya foto / tautan, jadi aman dibuat ulang)
            $report->items()->delete();
            foreach (array_values($d['items']) as $i => $it) {
                $customerName = Customer::normalizeName($it['customer'] ?? null);
                $report->items()->create([
                    'seq' => $i + 1,
                    'customer_id' => $customerName ? Customer::firstOrCreate(['name' => $customerName])->id : null,
                    'order_no' => $text($it['order_no'] ?? null), 'spec' => $text($it['spec'] ?? null),
                    'material_code' => $text($it['material_code'] ?? null), 'batch_no' => $text($it['batch_no'] ?? null),
                    'dia' => $it['dia'], 'thickness_mm' => $it['thickness_mm'], 'length_mm' => $it['length_mm'],
                    'ok_qty' => (int) $it['ok_qty'], 'ng_qty' => (int) ($it['ng_qty'] ?? 0),
                    'note' => $text($it['note'] ?? null),
                ]);
            }

            $this->log($isNew, $report, $before, $report->snapshot());

            return $report;
        });
    }

    /** Hapus satu pengecekan Packing / Repair; jika itu pengecekan terakhir, form ikut dihapus (soft delete). */
    public function deletePackingCheck(Request $request, PackingCheck $check): void
    {
        $form = $check->form;
        if ($form->checks()->count() <= 1) {
            $this->delete($request, $form);

            return;
        }

        $before = $form->snapshot();
        DB::transaction(function () use ($request, $form, $check, $before) {
            $this->detachOld(collect([$check->id]), 'packing_check');
            $check->delete();
            foreach ($form->checks()->get() as $i => $c) {
                $c->update(['seq' => $i + 1]);
            }
            $form->forceFill(['updated_by' => $request->user()->id])->save();
            $this->log(false, $form, $before, $form->snapshot());
        });
    }

    // ------------------------------------------------------------------ hapus (soft delete)

    public function delete(Request $request, Model $form): void
    {
        DB::transaction(function () use ($request, $form) {
            $form->forceFill(['deleted_by' => $request->user()->id])->saveQuietly();
            $form->delete();
            ActivityLog::record('delete', $form, ActivityLog::summaryPairs(['Keterangan' => 'Data tetap disimpan dan ditandai terhapus', 'Isi terakhir' => count($form->snapshot()).' kolom']));
        });
        SummaryBuilder::bumpCache();
    }

    /**
     * Hapus satu pengecekan (mis. salah ketik). Jika itu pengecekan terakhir di form, form ikut dihapus (soft delete).
     * Perubahan tercatat di log aktivitas; foto dilepas tapi filenya tetap disimpan.
     */
    public function deleteCheck(Request $request, EvaluationCheck $check): void
    {
        $form = $check->form;
        if ($form->checks()->count() <= 1) {
            $this->delete($request, $form);

            return;
        }

        $before = $form->snapshot();
        DB::transaction(function () use ($request, $form, $check, $before) {
            $this->detachOld(collect([$check->id]), 'evaluation_check');
            $check->delete();
            foreach ($form->checks()->get() as $i => $c) {
                $c->update(['seq' => $i + 1]);
            }
            $form->forceFill(['updated_by' => $request->user()->id])->save();
            $this->log(false, $form, $before, $form->snapshot());
        });
        SummaryBuilder::bumpCache();
    }

    // ------------------------------------------------------------------ helper

    /**
     * Tanggal, shift, area & keterangan pengganti. Semua karu bebas memilih area.
     * Akun karu pengganti wajib memilih area; karu mana pun boleh mengisi "Menggantikan" bila menggantikan karu yang tidak masuk.
     *
     * $withArea = false untuk Form Packing / Repair (areanya Eksisting / Ekspansi, bukan area mesin).
     *
     * Nama operator wajib (menggantikan isian "Menggantikan karu" yang lama; substitute_for_id form lama tetap disimpan).
     *
     * @return array{form_date: string, shift: int, area_id?: ?int, by_substitute: bool, substitute_for_id: ?int, operator_name: string}
     */
    private function validateHeader(Request $request, ?Model $form, bool $withArea = true): array
    {
        $owner = $form?->user ?? $request->user();
        $substituteAccount = $owner->isSubstitute();

        // batas bawah tanggal: N hari ke belakang; form lama yang diedit boleh tetap memakai tanggal aslinya
        $minDate = self::minFormDate();
        $keepsOldDate = $form?->exists && $request->input('form_date') === $form->form_date?->toDateString();
        $d = $request->validate([
            'form_date' => ['required', 'date_format:Y-m-d', 'before_or_equal:today', ...($keepsOldDate ? [] : ['after_or_equal:'.$minDate])],
            'shift' => ['required', 'integer', Rule::in(array_keys(config('production.karu_shifts')))],
            ...($withArea ? ['area_id' => [$substituteAccount ? 'required' : 'nullable', 'integer', 'exists:areas,id']] : []),
            'substitute_for_id' => ['nullable', 'integer', Rule::notIn([$owner->id]), Rule::exists('users', 'id')->where('role', 'karu')],
            'operator_name' => ['required', 'string', 'max:100'],
        ], [
            'operator_name.required' => 'Nama operator wajib diisi.',
            'form_date.before_or_equal' => 'Tanggal tidak boleh melebihi hari ini.',
            'form_date.after_or_equal' => 'Tanggal paling lama '.config('production.karu_backdate_days').' hari ke belakang ('.Carbon::parse($minDate)->format('d/m/Y').').',
            'form_date.date_format' => 'Format tanggal tidak valid.',
            'shift.required' => 'Pilih shift.',
            'area_id.required' => 'Pilih area yang Anda gantikan.',
            'substitute_for_id.not_in' => 'Tidak bisa menggantikan diri sendiri.',
        ], $this->attributes());

        $d['substitute_for_id'] ??= null;
        $d['operator_name'] = trim($d['operator_name']);
        $d['by_substitute'] = $substituteAccount || $d['substitute_for_id'] !== null;

        return $d;
    }

    /** Tanggal form paling lama yang boleh diisi (Y-m-d), sesuai config production.karu_backdate_days. */
    public static function minFormDate(): string
    {
        return now()->subDays((int) config('production.karu_backdate_days'))->toDateString();
    }

    /** Total menit Set Up + Bongkar + Downtime satu PRO. */
    private static function problemMinutes(array $item): int
    {
        return (int) collect($item['problems'] ?? [])->sum(fn ($p) => (int) ($p['minutes'] ?? 0));
    }

    /** Angka ukur boleh diketik dengan koma (mis. 28,12): ubah ke titik sebelum divalidasi. */
    private function normalizeDecimals(Request $request): void
    {
        $checks = $request->input('checks');
        if (! is_array($checks)) {
            return;
        }
        foreach ($checks as $i => $c) {
            foreach (['od_mm', 'd1', 'd2', 'd3', 'd4', 'thickness_mm', 'ib_height_mm', 'length_mm', 'p1', 'p2', 'p3', 'l1', 'l2', 'l3'] as $k) {
                if (is_array($c) && is_string($c[$k] ?? null)) {
                    $v = str_replace(',', '.', preg_replace('/\s+/', '', $c[$k]));
                    $checks[$i][$k] = $v === '' ? null : $v;
                }
            }
        }
        $request->merge(['checks' => $checks]);
    }

    /** Foto harus milik pengguna ini (baru diunggah) atau sudah menempel di form yang sama. */
    private function ensureAttachments(Request $request, array $rows, ?Model $form, array &$errors, string $key = 'items', ?string $type = null): void
    {
        $ids = collect($rows)->flatMap(fn ($r) => [...($r['attachments'] ?? []), ...($r['pipe_attachments'] ?? [])])->filter()->unique();
        if ($ids->isEmpty()) {
            return;
        }
        $type ??= $key === 'items' ? 'production_item' : 'evaluation_check';
        $ownChildIds = $form ? ($key === 'items' ? $form->items()->pluck('id') : $form->checks()->pluck('id')) : collect();
        $ok = Attachment::whereIn('id', $ids)->where(function ($q) use ($request, $type, $ownChildIds) {
            $q->where(fn ($w) => $w->whereNull('attachable_id')->where('user_id', $request->user()->id))
                ->orWhere(fn ($w) => $w->where('attachable_type', $type)->whereIn('attachable_id', $ownChildIds));
        })->count();
        if ($ok !== $ids->count()) {
            $errors[$key] = 'Sebagian foto tidak valid. Muat ulang halaman lalu unggah ulang fotonya.';
        }
    }

    /**
     * Foto lama dilepas dulu, lalu yang masih dipakai ditempel ke baris baru.
     *
     * @return array<int, int> id foto yang dilepas
     */
    private function detachOld($childIds, string $type): array
    {
        if ($childIds->isEmpty()) {
            return [];
        }
        $query = Attachment::where('attachable_type', $type)->whereIn('attachable_id', $childIds);
        $ids = (clone $query)->pluck('id')->all();
        $query->update(['attachable_type' => null, 'attachable_id' => null, 'purpose' => null]);

        return $ids;
    }

    /**
     * Saat form diubah: foto yang dibuang / diganti karu (dilepas & tidak ditempel lagi) dihapus beserta filenya,
     * supaya foto lama tidak menumpuk. File baru dihapus setelah transaksi berhasil.
     *
     * @param  array<int, int>  $releasedIds
     */
    private function purgeRemoved(array $releasedIds): void
    {
        if (! $releasedIds) {
            return;
        }
        $removed = Attachment::whereIn('id', $releasedIds)->whereNull('attachable_id')->get(['id', 'path']);
        if ($removed->isEmpty()) {
            return;
        }
        Attachment::whereIn('id', $removed->pluck('id'))->delete();
        DB::afterCommit(fn () => Storage::disk('local')->delete($removed->pluck('path')->filter()->all()));
    }

    private function attach(array $ids, string $type, int $id, ?string $purpose = null): void
    {
        if ($ids) {
            Attachment::whereIn('id', $ids)->update(['attachable_type' => $type, 'attachable_id' => $id, 'purpose' => $purpose]);
        }
    }

    private function log(bool $isNew, Model $form, ?array $before, array $after): void
    {
        if ($isNew) {
            ActivityLog::record('create', $form, ['new' => $after]);

            return;
        }
        $keys = array_unique(array_merge(array_keys($before ?? []), array_keys($after)));
        $old = $new = [];
        foreach ($keys as $k) {
            $o = $before[$k] ?? null;
            $n = $after[$k] ?? null;
            if ((string) $o !== (string) $n) {
                $old[$k] = $o;
                $new[$k] = $n;
            }
        }
        if ($new) {
            ActivityLog::record('update', $form, ['old' => $old, 'new' => $new]);
        }
    }

    private function messages(): array
    {
        return [
            'items.required' => 'Tambahkan minimal satu mesin.',
            'checks.required' => 'Tambahkan minimal satu pengecekan.',
            'required' => ':attribute wajib diisi.',
            'required_without' => ':attribute wajib diisi.',
            'exists' => ':attribute tidak ditemukan.',
            'numeric' => ':attribute harus angka.',
            'integer' => ':attribute harus angka bulat.',
            'min' => ['numeric' => ':attribute tidak boleh negatif.', 'array' => ':attribute wajib diisi minimal :min.', 'string' => ':attribute minimal :min karakter.'],
            'regex' => ':attribute maksimal 2 angka di belakang koma (mis. 28,12).',
            'date_format' => 'Format jam tidak valid.',
            'checks.*.od_mm.min' => ':attribute harus lebih dari 0.',
            'checks.*.thickness_mm.min' => ':attribute harus lebih dari 0.',
            'checks.*.l1.min' => ':attribute harus lebih dari 0.',
            'checks.*.l2.min' => ':attribute harus lebih dari 0.',
            'checks.*.l3.min' => ':attribute harus lebih dari 0.',
            'checks.*.d1.min' => ':attribute harus lebih dari 0.',
            'checks.*.d2.min' => ':attribute harus lebih dari 0.',
            'checks.*.d3.min' => ':attribute harus lebih dari 0.',
            'checks.*.d4.min' => ':attribute harus lebih dari 0.',
            'checks.*.p1.min' => ':attribute harus lebih dari 0.',
            'checks.*.p2.min' => ':attribute harus lebih dari 0.',
            'checks.*.p3.min' => ':attribute harus lebih dari 0.',
            'checks.*.order_no.regex' => 'No. PRO hanya boleh berisi angka.',
            'items.*.order_no.regex' => 'No. PRO hanya boleh berisi angka.',
            'items.*.std_output.gt' => 'Std output harus lebih dari 0.',
            'checks.*.ncr_no.regex' => 'No. NCR hanya boleh berisi huruf, angka, dan tanda - / .',
            'checks.*.customer.regex' => 'Nama customer hanya boleh berisi huruf, angka, spasi, dan tanda & . , ( ) / -',
            'checks.*.pipe_photo_url.url' => 'Link gambar harus berupa URL lengkap, mis. https://…',
        ];
    }

    private function attributes(): array
    {
        return [
            'form_date' => 'Tanggal', 'shift' => 'Shift', 'area_id' => 'Area', 'substitute_for_id' => 'Menggantikan', 'operator_name' => 'Nama operator',
            'items.*.machine_id' => 'Mesin', 'items.*.order_no' => 'No. PRO', 'checks.*.machine_id' => 'Mesin', 'items.*.machine_type' => 'Jenis mesin',
            'items.*.working_minutes' => 'Waktu kerja', 'items.*.cutting_minutes' => 'Cutting time',
            'items.*.std_output' => 'Std output', 'items.*.act_output' => 'Act output', 'items.*.ok_qty' => 'Hasil OK',
            'items.*.second_grade_qty' => 'Reject', 'items.*.reject_reason' => 'Keterangan reject', 'items.*.nc_qty' => 'Hasil NC', 'items.*.nc_reason' => 'Keterangan NC', 'items.*.note' => 'Keterangan', 'items.*.problems.*.minutes' => 'Menit',
            'items.*.problems.*.kind' => 'Jenis problem', 'items.*.dimension' => 'Dimensi',
            'items.*.planned_start' => 'Start jam planning', 'items.*.planned_qty' => 'Qty planning',
            'checks.*.check_time' => 'Jam cek', 'checks.*.ncr_no' => 'No. NCR', 'checks.*.defect' => 'Jenis problem / defect', 'checks.*.defect_other' => 'Jenis problem lain-lain', 'checks.*.tool_ids' => 'Alat bantu / bahan repair', 'checks.*.tool_other' => 'Alat bantu lain-lain', 'checks.*.customer' => 'Customer', 'checks.*.dimension' => 'Size / dimensi',
            'checks.*.planned_start' => 'Start jam planning', 'checks.*.planned_qty' => 'Qty planning',
            'checks.*.d1' => 'D1', 'checks.*.d2' => 'D2', 'checks.*.d3' => 'D3', 'checks.*.d4' => 'D4',
            'checks.*.thickness_mm' => 'Tebal', 'checks.*.ib_height_mm' => 'Tinggi IB', 'checks.*.length_mm' => 'Panjang',
            'checks.*.p1' => 'P1', 'checks.*.p2' => 'P2', 'checks.*.p3' => 'P3', 'checks.*.jig_sizes.*' => 'Ukuran jig',
            'checks.*.actual_cutting' => 'Actual cutting', 'checks.*.problem' => 'Problem / keterangan',
            'packing_area' => 'Area packing', 'checks.*.manpower' => 'Nama MP', 'checks.*.manpower.*' => 'Nama MP', 'checks.*.order_no' => 'No. PRO',
            'checks.*.od_mm' => 'OD', 'checks.*.l1' => 'Ln1', 'checks.*.l2' => 'Ln2', 'checks.*.l3' => 'Ln3', 'checks.*.output_qty' => 'Actual hasil',
            'checks.*.ik_ok' => 'IK', 'checks.*.ps_ok' => 'PS',
        ];
    }
}
