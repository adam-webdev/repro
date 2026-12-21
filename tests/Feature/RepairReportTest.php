<?php

namespace Tests\Feature;

use App\Models\ActivityLog;
use App\Models\Area;
use App\Models\Attachment;
use App\Models\Customer;
use App\Models\Machine;
use App\Models\RepairReport;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Tests\TestCase;

class RepairReportTest extends TestCase
{
    use RefreshDatabase;

    private Machine $machine;

    protected function setUp(): void
    {
        parent::setUp();
        $this->machine = Machine::where('code', 'REP-501')->sole(); // dibuat migrasi mesin packing & repair
    }

    private function user(string $role, string $name): User
    {
        return User::create(['name' => $name, 'username' => strtolower(str_replace(' ', '', $name)), 'password' => 'rahasia123', 'role' => $role, 'is_active' => true]);
    }

    /**
     * Laporan seperti lembar QCC/QM/29: repair buffing, dari Reprocessing, satu baris pipa dengan 1 NG.
     *
     * @return array<string, mixed>
     */
    private function payload(array $overrides = [], array $item = []): array
    {
        return array_merge([
            'form_date' => now()->subDay()->toDateString(), 'shift' => 3, 'machine_id' => $this->machine->id, 'operator_name' => 'Slamet',
            'job_type' => ['repair'], 'source' => 'reprocessing',
            'ncrs' => [['ncr_no' => '156/NCR-SEF/XI/2026', 'start_time' => '18:00', 'end_time' => '22:00', 'description' => 'Repair buffing + poles']],
            'items' => [array_merge([
                'customer' => 'MITSUBISHI MOTORS', 'order_no' => '452948', 'material_code' => 'TCB 23 BEA', 'batch_no' => '5262821-00',
                'dia' => '31,8', 'thickness_mm' => '6,3', 'length_mm' => '7940', 'ok_qty' => 515, 'ng_qty' => 1, 'note' => '9x cacat marking',
            ], $item)],
        ], $overrides);
    }

    public function test_karu_fills_a_repair_report_from_the_repair_card_of_form_rekapan(): void
    {
        $karu = $this->user('karu', 'Kurniawan');
        $date = now()->subDay()->toDateString();

        $this->actingAs($karu)->get(route('forms.production.day', $date))->assertOk()
            ->assertSee('Repair')->assertSee('Belum ada laporan')->assertSee(route('forms.repair.create', ['date' => $date]));
        $this->actingAs($karu)->get(route('forms.repair.create', ['date' => $date]))->assertOk()->assertSee('QCC/QM/29');

        $this->actingAs($karu)->postJson(route('forms.repair.store'), $this->payload())->assertOk()
            ->assertJsonPath('redirect', route('forms.repair.day', $date));

        $report = RepairReport::sole();
        $item = $report->items->sole();
        $this->assertSame(['Repair', 'Reprocessing', '18:00 – 22:00'], [$report->jobTypeText(), $report->sourceText(), $report->workTimeText()]);
        $this->assertSame(['MITSUBISHI MOTORS', 31.8, 6.3, 515, 1], [$item->customer->name, (float) $item->dia, (float) $item->thickness_mm, $item->ok_qty, $item->ng_qty]);
        $this->assertDatabaseHas('activity_logs', ['subject_type' => 'repair_report', 'subject_id' => $report->id, 'action' => 'create']);

        $this->actingAs($karu)->get(route('forms.production.day', $date))->assertOk()->assertSee('1 laporan')->assertSee('OK 515 · NG 1 btg');
        $this->actingAs($karu)->get(route('forms.repair.day', $date))->assertOk()
            ->assertSee('TCB 23 BEA')->assertSee('5262821-00')->assertSee('9x cacat marking')->assertSee('NCR 156/NCR-SEF/XI/2026');
        $this->actingAs($karu)->get(route('forms.repair.show', $report))->assertOk()->assertSee('Operator: Slamet')->assertSee('Repair buffing + poles');
    }

    public function test_supervisor_exports_the_report_in_the_qcc_qm_29_layout_with_blank_signatures(): void
    {
        $karu = $this->user('karu', 'Kurniawan');
        $supervisor = $this->user('produksi', 'Supervisor');
        $this->actingAs($karu)->postJson(route('forms.repair.store'), $this->payload([], ['material_code' => '=1+1']))->assertOk();
        $report = RepairReport::sole();
        $date = $report->form_date->toDateString();

        $this->actingAs($karu)->get(route('forms.repair.export', $report))->assertForbidden();
        $this->actingAs($supervisor)->get(route('forms.repair.show', $report))->assertSee(route('forms.repair.export', $report));
        $this->actingAs($supervisor)->get(route('forms.repair.day', $date))->assertSee(route('forms.repair.day-export', $date));

        $response = $this->actingAs($supervisor)->get(route('forms.repair.export', $report))->assertOk();
        $path = tempnam(sys_get_temp_dir(), 'qcc');
        file_put_contents($path, $response->streamedContent());
        $ws = IOFactory::load($path)->getActiveSheet();
        unlink($path);

        $this->assertSame('LAPORAN HASIL SORTIR / REWORK / REPAIR', $ws->getCell('C3')->getValue());
        $this->assertSame('No Form : QCC/QM/29', $ws->getCell('K1')->getValue());
        $this->assertSame(': '.$report->form_date->format('d-m-Y'), $ws->getCell('C5')->getValue());
        $this->assertSame(': 18:00 s/d 22:00', $ws->getCell('C7')->getValue());
        // shift seperti kertas "I / II / III", yang dipilih (III) tebal
        $runs = collect($ws->getCell('C6')->getValue()->getRichTextElements());
        $this->assertSame(': I / II / III', $ws->getCell('C6')->getValue()->getPlainText());
        $this->assertSame(['III'], $runs->filter(fn ($e) => $e->getFont()?->getBold())->map->getText()->values()->all());
        $this->assertSame('  ☑ REPAIR', $ws->getCell('C10')->getValue());
        $this->assertSame('☑ REPROCESSING', $ws->getCell('K7')->getValue());
        $this->assertSame('156/NCR-SEF/XI/2026', $ws->getCell('F5')->getValue());
        // baris pertama tabel: isian berawalan "=" tetap teks, bukan rumus
        $this->assertSame(['MITSUBISHI MOTORS', '=1+1', 31.8, 515, 1, '9x cacat marking'], [
            $ws->getCell('B15')->getValue(), $ws->getCell('E15')->getValue(), $ws->getCell('G15')->getValue(),
            $ws->getCell('J15')->getValue(), $ws->getCell('K15')->getValue(), $ws->getCell('L15')->getValue(),
        ]);
        // tanda tangan dibiarkan kosong (diisi manual setelah dicetak)
        $this->assertSame(['DITERIMA OLEH', 'DIBUAT OLEH'], [$ws->getCell('A28')->getValue(), $ws->getCell('J28')->getValue()]);
        $this->assertNull($ws->getCell('J29')->getValue());

        $this->actingAs($supervisor)->get(route('forms.repair.day-export', $date))->assertOk()->assertDownload("laporan-repair_{$date}.xlsx");
    }

    public function test_other_job_type_with_a_colon_still_exports(): void
    {
        $karu = $this->user('karu', 'Kurniawan');
        $supervisor = $this->user('produksi', 'Supervisor');
        $this->actingAs($karu)->postJson(route('forms.repair.store'), $this->payload(['job_type' => ['lain'], 'job_type_other' => 'Buffing / poles: ulang']))->assertOk();
        $report = RepairReport::sole();

        $response = $this->actingAs($supervisor)->get(route('forms.repair.export', $report))->assertOk();
        $path = tempnam(sys_get_temp_dir(), 'qcc');
        file_put_contents($path, $response->streamedContent());
        $book = IOFactory::load($path);
        unlink($path);

        $this->assertSame(['1. Shift 3 Lain-lain Buffing po'], $book->getSheetNames()); // ":" dan "/" dilarang di nama lembar Excel
        $this->assertSame('  ☑ LAIN-LAIN : Buffing / poles: ulang', $book->getActiveSheet()->getCell('C11')->getValue());
    }

    public function test_one_report_holds_several_ncrs_each_with_its_own_work_time_and_description(): void
    {
        $karu = $this->user('karu', 'Kurniawan');
        $supervisor = $this->user('produksi', 'Supervisor');
        $this->actingAs($karu)->postJson(route('forms.repair.store'), $this->payload(['ncrs' => [
            ['ncr_no' => '156/NCR-SEF/XI/2026', 'start_time' => '07:00', 'end_time' => '09:00', 'description' => 'Buffing'],
            ['ncr_no' => '157/NCR-SEF/XI/2026', 'start_time' => '10:00', 'end_time' => '12:30', 'description' => null],
        ]]))->assertOk();
        $report = RepairReport::sole();

        $this->assertSame(['07:00 – 09:00, 10:00 – 12:30', '156/NCR-SEF/XI/2026, 157/NCR-SEF/XI/2026'], [$report->workTimeText(), $report->ncrText()]);
        $this->assertSame(['07:00', '12:30'], [substr($report->start_time, 0, 5), substr($report->end_time, 0, 5)]); // ringkasan untuk urutan daftar
        $this->actingAs($karu)->get(route('forms.repair.edit', $report))->assertOk()
            ->assertViewHas('payload', fn (array $p) => count($p['ncrs']) === 2 && $p['ncrs'][1] === ['ncr_no' => '157/NCR-SEF/XI/2026', 'start_time' => '10:00', 'end_time' => '12:30', 'description' => null]);
        $this->actingAs($karu)->get(route('forms.repair.show', $report))->assertOk()->assertSee('NCR 157/NCR-SEF/XI/2026')->assertSee('10:00 – 12:30');

        // edit: NCR kedua dihapus
        $this->actingAs($karu)->putJson(route('forms.repair.update', $report), $this->payload(['ncrs' => [['ncr_no' => '156/NCR-SEF/XI/2026', 'start_time' => '07:00', 'end_time' => '09:00']]]))->assertOk();
        $this->assertSame(['156/NCR-SEF/XI/2026'], $report->ncrs()->pluck('ncr_no')->all());

        $response = $this->actingAs($supervisor)->get(route('forms.repair.export', $report))->assertOk();
        $path = tempnam(sys_get_temp_dir(), 'qcc');
        file_put_contents($path, $response->streamedContent());
        $ws = IOFactory::load($path)->getActiveSheet();
        unlink($path);
        $this->assertSame([': 07:00 s/d 09:00', '156/NCR-SEF/XI/2026'], [$ws->getCell('C7')->getValue(), $ws->getCell('F5')->getValue()]);
    }

    public function test_html_in_a_customer_name_is_not_offered_or_stored(): void
    {
        $karu = $this->user('karu', 'Kurniawan');
        Customer::create(['name' => '<IMG SRC=X ONERROR=ALERT(1)>']); // teks uji dari import lama
        $this->assertNull(Customer::normalizeName('<IMG SRC=X ONERROR=ALERT(1)>'));
        $this->assertSame('RINNAI INDONESIA', Customer::normalizeName('PT. <b>Rinnai</b> Indonesia'));

        $this->actingAs($karu)->get(route('forms.repair.create'))->assertOk()->assertDontSee('ONERROR', false);
    }

    public function test_cards_show_the_last_input_time(): void
    {
        $karu = $this->user('karu', 'Kurniawan');
        $date = now()->subDay()->toDateString();
        $this->travelTo(now()->setTime(9, 41));
        $this->actingAs($karu)->postJson(route('forms.repair.store'), $this->payload())->assertOk();

        $this->actingAs($karu)->get(route('forms.production.day', $date))->assertOk()->assertSee('Running Jam')->assertSee('09:41 WIB');
    }

    public function test_required_fields_other_choices_and_ng_note(): void
    {
        $karu = $this->user('karu', 'Kurniawan');
        $this->actingAs($karu);

        $this->postJson(route('forms.repair.store'), $this->payload(['job_type' => null, 'source' => null, 'ncrs' => [['ncr_no' => 'A/1', 'start_time' => null, 'end_time' => '20:00']], 'items' => []]))
            ->assertStatus(422)->assertJsonValidationErrors(['job_type', 'source', 'ncrs.0.start_time', 'items']);
        $this->postJson(route('forms.repair.store'), $this->payload(['ncrs' => []]))->assertStatus(422)->assertJsonValidationErrors(['ncrs' => 'Isi minimal satu No. NCR / waktu kerja.']);
        $this->postJson(route('forms.repair.store'), $this->payload(['job_type' => ['sortir', 'lain'], 'source' => 'lain', 'ncrs' => [['ncr_no' => '1/NCR', 'start_time' => '07:00', 'end_time' => '09:00'], ['ncr_no' => '2/NCR', 'start_time' => '18:00', 'end_time' => '18:00']]]))
            ->assertStatus(422)->assertJsonValidationErrors([
                'job_type_other' => 'Tulis jenis pekerjaan lain-lain.',
                'source_other' => 'Tulis asal barang lainnya.',
                'ncrs.1.end_time' => 'Jam selesai tidak boleh sama dengan jam mulai.',
            ]);
        $this->postJson(route('forms.repair.store'), $this->payload(['job_type' => ['repair', 'cat']]))
            ->assertStatus(422)->assertJsonValidationErrors(['job_type.1' => 'Jenis pekerjaan tidak valid.']);
        // No. batch wajib, kode material opsional
        $this->postJson(route('forms.repair.store'), $this->payload([], ['customer' => '', 'dia' => '31,812', 'ok_qty' => -1, 'batch_no' => '', 'material_code' => '']))
            ->assertStatus(422)->assertJsonValidationErrors(['items.0.customer', 'items.0.dia', 'items.0.ok_qty', 'items.0.batch_no'])
            ->assertJsonMissingValidationErrors('items.0.material_code');
        $this->postJson(route('forms.repair.store'), $this->payload([], ['note' => '']))
            ->assertStatus(422)->assertJsonValidationErrors(['items.0.note' => 'Keterangan wajib diisi karena ada NG.']);

        // tanpa NG keterangan boleh kosong; jenis pekerjaan boleh lebih dari satu; "Lain-lain" & "Lainnya" tersimpan dengan isiannya
        $this->postJson(route('forms.repair.store'), $this->payload(['job_type' => ['lain', 'sortir', 'repair'], 'job_type_other' => 'Buffing', 'source' => 'lain', 'source_other' => 'Gudang FG'], ['ng_qty' => null, 'note' => '']))->assertOk();
        $this->assertSame(['Sortir, Repair, Lain-lain: Buffing', 'Gudang FG', 0], [RepairReport::sole()->jobTypeText(), RepairReport::sole()->sourceText(), RepairReport::sole()->items->sole()->ng_qty]);
        $this->get(route('forms.repair.edit', RepairReport::sole()))->assertOk()->assertViewHas('payload', fn (array $p) => $p['job_type'] === ['sortir', 'repair', 'lain']);
    }

    public function test_mp_photos_are_optional_kept_on_edit_and_private_to_the_owner(): void
    {
        Storage::fake('local');
        $karu = $this->user('karu', 'Kurniawan');
        $other = $this->user('karu', 'Purwadi');
        $upload = function (User $by): int {
            $path = 'evidence/'.uniqid().'.jpg';
            Storage::disk('local')->put($path, 'foto');

            return DB::table('attachments')->insertGetId(['user_id' => $by->id, 'path' => $path, 'created_at' => now(), 'updated_at' => now()]);
        };

        // tanpa foto tetap bisa disimpan; form hanya menampilkan isian Foto laporan (Foto MP sudah dihapus)
        $this->actingAs($karu)->get(route('forms.repair.create'))->assertOk()->assertSee('Foto laporan')->assertDontSee('Foto MP');
        $this->actingAs($karu)->postJson(route('forms.repair.store'), $this->payload())->assertOk();
        $report = RepairReport::sole();
        $this->assertCount(0, $report->attachments);

        // foto milik karu lain tidak bisa ditempel
        $this->actingAs($karu)->putJson(route('forms.repair.update', $report), $this->payload(['attachments' => [$upload($other)]]))
            ->assertStatus(422)->assertJsonValidationErrors('attachments');

        [$kept, $removed] = [$upload($karu), $upload($karu)];
        $this->actingAs($karu)->putJson(route('forms.repair.update', $report), $this->payload(['attachments' => [$kept, $removed]]))->assertOk();
        $this->assertEqualsCanonicalizing([$kept, $removed], $report->attachments()->pluck('id')->all());
        $this->assertSame(RepairReport::REPORT_PHOTO, Attachment::find($kept)->purpose);

        // edit: foto yang dibuang dihapus beserta filenya, yang tetap tidak berubah
        $removedPath = Attachment::find($removed)->path;
        $this->actingAs($karu)->putJson(route('forms.repair.update', $report), $this->payload(['attachments' => [$kept]]))->assertOk();
        $this->assertSame([$kept], $report->attachments()->pluck('id')->all());
        $this->assertNull(Attachment::find($removed));
        Storage::disk('local')->assertMissing($removedPath);

        $photo = Attachment::find($kept);
        $this->actingAs($karu)->get(route('forms.repair.show', $report))->assertOk()->assertSee($photo->url(), false);
        $this->actingAs($karu)->get($photo->url())->assertOk();
        $this->actingAs($other)->get($photo->url())->assertForbidden();

    }

    public function test_only_the_owner_edits_and_other_karus_cannot_see_the_report(): void
    {
        $karu = $this->user('karu', 'Kurniawan');
        $other = $this->user('karu', 'Purwadi');
        $supervisor = $this->user('produksi', 'Supervisor');
        $this->actingAs($karu)->postJson(route('forms.repair.store'), $this->payload())->assertOk();
        $report = RepairReport::sole();
        $date = $report->form_date->toDateString();

        $this->actingAs($karu)->putJson(route('forms.repair.update', $report), $this->payload([], ['ok_qty' => 500]))->assertOk();
        $this->assertSame(500, $report->items()->sole()->ok_qty);
        $this->assertDatabaseHas('activity_logs', ['subject_type' => 'repair_report', 'subject_id' => $report->id, 'action' => 'update']);

        $this->actingAs($other)->get(route('forms.repair.show', $report))->assertForbidden();
        $this->actingAs($other)->putJson(route('forms.repair.update', $report), $this->payload())->assertForbidden();
        $this->actingAs($other)->get(route('forms.repair.day', $date))->assertOk()->assertDontSee('TCB 23 BEA');

        $this->actingAs($supervisor)->get(route('forms.repair.day', $date))->assertOk()->assertSee('TCB 23 BEA')->assertSee('Kurniawan');
        $this->actingAs($supervisor)->get(route('forms.repair.show', $report))->assertOk()->assertDontSee(route('forms.repair.edit', $report));
        $this->actingAs($supervisor)->get(route('forms.repair.edit', $report))->assertForbidden();

        $this->actingAs($karu)->delete(route('forms.repair.destroy', $report))->assertRedirect(route('forms.repair.day', $date));
        $this->assertSoftDeleted('repair_reports', ['id' => $report->id, 'deleted_by' => $karu->id]);
        $this->assertSame(1, ActivityLog::where('subject_type', 'repair_report')->where('action', 'delete')->count());
    }

    public function test_a_date_with_only_a_repair_report_is_listed_in_form_rekapan(): void
    {
        $karu = $this->user('karu', 'Kurniawan');
        $this->actingAs($karu)->postJson(route('forms.repair.store'), $this->payload())->assertOk();
        $date = now()->subDay();

        $this->actingAs($karu)->get(route('forms.production.index'))->assertOk()
            ->assertSee(route('forms.production.day', $date->toDateString()))
            ->assertSee('Belum ada form rekapan mesin · 1 laporan repair');
        // filter area: laporan repair tidak punya area, jadi tanggalnya tidak ikut
        $this->actingAs($karu)->get(route('forms.production.index', ['area_id' => 1]))->assertOk()
            ->assertDontSee(route('forms.production.day', $date->toDateString()));
        $this->actingAs($this->user('karu', 'Purwadi'))->get(route('forms.production.index'))->assertOk()
            ->assertDontSee(route('forms.production.day', $date->toDateString()));
    }

    public function test_karu_deletes_several_own_reports_at_once(): void
    {
        $karu = $this->user('karu', 'Kurniawan');
        $other = $this->user('karu', 'Purwadi');
        $this->actingAs($karu)->postJson(route('forms.repair.store'), $this->payload())->assertOk();
        $this->actingAs($karu)->postJson(route('forms.repair.store'), $this->payload(['shift' => 1]))->assertOk();
        $this->actingAs($other)->postJson(route('forms.repair.store'), $this->payload(['shift' => 2]))->assertOk();
        [$first, $second, $foreign] = RepairReport::orderBy('id')->get()->all();
        $date = $first->form_date->toDateString();

        $this->actingAs($karu)->get(route('forms.repair.day', $date))->assertOk()
            ->assertSee(route('forms.repair.destroy-many'))->assertSee('value="'.$first->id.'"', false);
        $this->actingAs($karu)->post(route('forms.repair.destroy-many'), ['ids' => [$first->id, $foreign->id]])->assertForbidden();
        $this->assertNotSoftDeleted($first);

        $this->actingAs($karu)->post(route('forms.repair.destroy-many'), ['ids' => [$first->id, $second->id]])
            ->assertRedirect(route('forms.repair.day', $date))->assertSessionHas('success', '2 laporan dihapus. Riwayatnya tetap tersimpan di log aktivitas.');
        $this->assertSoftDeleted($first);
        $this->assertSoftDeleted($second);
        $this->assertNotSoftDeleted($foreign);
        $this->actingAs($karu)->post(route('forms.repair.destroy-many'), ['ids' => []])->assertSessionHasErrors('ids');
    }

    public function test_supervisor_filters_the_day_by_karu_name(): void
    {
        $supervisor = $this->user('produksi', 'Supervisor');
        $friyono = $this->user('karu', 'Friyono');
        $other = $this->user('karu', 'Purwadi');
        $this->actingAs($friyono)->postJson(route('forms.repair.store'), $this->payload([], ['material_code' => 'MAT FRIYONO']))->assertOk();
        $this->actingAs($other)->postJson(route('forms.repair.store'), $this->payload(['shift' => 1], ['material_code' => 'MAT PURWADI']))->assertOk();
        $date = now()->subDay()->toDateString();

        $this->actingAs($supervisor)->get(route('forms.repair.day', $date))->assertOk()
            ->assertSee('MAT FRIYONO')->assertSee('MAT PURWADI')->assertSee('Filter karu')->assertDontSee('karu-filter-btn is-active');
        // sebagian nama, beda huruf besar-kecil; tombol filter tampil aktif
        $this->actingAs($supervisor)->get(route('forms.repair.day', [$date, 'karu' => 'friy']))->assertOk()
            ->assertSee('MAT FRIYONO')->assertDontSee('MAT PURWADI')->assertSee('karu-filter-btn is-active')->assertSee('Karu: friy');
        $this->actingAs($supervisor)->get(route('forms.repair.day', [$date, 'karu' => 'Budi']))->assertOk()
            ->assertSee('Tidak ada laporan repair dari karu')->assertDontSee('MAT FRIYONO');
        // karu hanya melihat laporannya sendiri, tanpa tombol filter
        $this->actingAs($other)->get(route('forms.repair.day', [$date, 'karu' => 'friy']))->assertOk()
            ->assertSee('MAT PURWADI')->assertDontSee('MAT FRIYONO')->assertDontSee('Filter karu');
    }

    public function test_repair_machine_is_required_and_only_repair_machines_are_offered(): void
    {
        $karu = $this->user('karu', 'Kurniawan');
        $packing = Machine::where('code', 'M&P-502')->sole();

        $this->actingAs($karu)->get(route('forms.repair.create'))->assertOk()
            ->assertSee('Mesin repair *')->assertSee('REP-501')->assertDontSee('M&amp;P-502', false);
        // Form Rekapan & Daily Supervisor tidak menawarkan mesin packing / repair
        $area = Area::create(['name' => 'Area 01']);
        $this->actingAs($karu)->get(route('forms.production.create', ['area_id' => $area->id]))->assertOk()->assertDontSee('REP-501')->assertDontSee('M&amp;P-502', false);
        $this->actingAs($karu)->get(route('forms.evaluation.create', ['area_id' => $area->id]))->assertOk()->assertDontSee('REP-501');

        $this->actingAs($karu)->postJson(route('forms.repair.store'), $this->payload(['machine_id' => null]))
            ->assertStatus(422)->assertJsonValidationErrors(['machine_id' => 'Pilih mesin.']);
        $this->actingAs($karu)->postJson(route('forms.repair.store'), $this->payload(['machine_id' => $packing->id]))
            ->assertStatus(422)->assertJsonValidationErrors('machine_id');

        $this->actingAs($karu)->postJson(route('forms.repair.store'), $this->payload())->assertOk();
        $report = RepairReport::sole();
        $this->assertSame($this->machine->id, $report->machine_id);
        $this->actingAs($karu)->get(route('forms.repair.day', $report->form_date->toDateString()))->assertOk()->assertSee('REP-501');
        $this->actingAs($karu)->get(route('forms.repair.edit', $report))->assertOk()->assertViewHas('payload', fn (array $payload) => $payload['machine_id'] === $this->machine->id);
    }
}
