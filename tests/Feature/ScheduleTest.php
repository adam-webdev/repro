<?php

namespace Tests\Feature;

use App\Models\Area;
use App\Models\Customer;
use App\Models\Machine;
use App\Models\ProductionForm;
use App\Models\ProductionSchedule;
use App\Models\ScheduleImport;
use App\Models\ScheduleProStatus;
use App\Models\User;
use App\Services\ScheduleService;
use DateTimeImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Writer\XLSX\Writer;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx as XlsxWriter;
use Tests\TestCase;

class ScheduleTest extends TestCase
{
    use RefreshDatabase;

    private Area $area;

    private Machine $haven;

    protected function setUp(): void
    {
        parent::setUp();
        // "hari ini" = 1 Des 2026 (46357 di Excel), supaya tanggal di file uji tidak dianggap sudah lewat
        $this->travelTo(Carbon::parse('2026-12-01 08:00'));
        $this->area = Area::create(['name' => 'Area 02']);
        $this->haven = Machine::create(['code' => 'CUTP-501', 'type' => 'CUTP', 'area_id' => $this->area->id]);
    }

    private function supervisor(): User
    {
        return User::create(['name' => 'Supervisor', 'username' => 'spv1', 'password' => 'rahasia123', 'role' => 'produksi', 'is_active' => true]);
    }

    private function karu(): User
    {
        return User::create(['name' => 'Syarif', 'username' => 'syarif', 'password' => 'rahasia123', 'role' => 'karu', 'area_id' => $this->area->id, 'is_active' => true]);
    }

    /** Excel tanggal/jam = angka serial (46357 = 1 Des 2026). Header di baris 3 seperti template (baris total di atasnya). */
    private function scheduleFile(array $rows, string $name = 'schedule.xlsm'): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'sch').'.xlsx';
        $writer = new Writer;
        $writer->openToFile($path);
        $writer->getCurrentSheet()->setName('DATA');
        $writer->addRow(Row::fromValues(['', 'TOTAL', 99999]));
        $writer->addRow(Row::fromValues(['', 'Schedule PPIC']));
        $writer->addRow(Row::fromValues(['', 'TANGGAL', 'AREA', 'CUSTOMER', 'PROSES', 'WORK CENTER', 'NO PRO', 'KODE MATERIAL', 'PS', 'SPEC', 'D', 'T', 'L',
            'Start', 'Finish', 'STD PC/JAM', 'Bahan LT', 'PLANNING', 'TOTAL STD', 'OK', 'NG']));
        foreach ($rows as $r) {
            $writer->addRow(Row::fromValues(['', ...$r]));
        }
        $writer->close();

        return new UploadedFile($path, $name, null, null, true);
    }

    /** File template PPIC terbaru: header di baris 6, kolom B–U (TANGGAL … PCS / JAM), lalu kolom aktual seperti di Excel. */
    private function ppicFile(array $rows): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'sch').'.xlsx';
        $writer = new Writer;
        $writer->openToFile($path);
        $writer->getCurrentSheet()->setName('DATA');
        foreach ([[], [], [], ['', '', '', '', '', '', '', '', '', '', '', '', '', 99999], []] as $top) {
            $writer->addRow(Row::fromValues($top));
        }
        $writer->addRow(Row::fromValues(['', 'TANGGAL', 'AREA', 'CUSTOMER', 'PROSES', 'WORK CENTER', 'NO PRO', 'KODE MATERIAL', 'PS', 'SPEC', 'D', 'T', 'L',
            'PLANNING PCS', 'PLANNING KG', 'Bahan LT', 'SET UP', 'JAM KERJA', 'REMARKS', 'TOTAL JAM', 'PCS / JAM', 'TOTAL STD', 'ACT/JAM (CT)', 'ACT/PLAN', 'OK', 'QTY PLANING HARI']));
        foreach ($rows as $r) {
            $writer->addRow(Row::fromValues(['', ...$r]));
        }
        $writer->close();

        return new UploadedFile($path, 'tamplate schedule sesuai pro.xlsm', null, null, true);
    }

    /** @return list<mixed> */
    private function row(float $date, string $machine, string|int $pro, string $customer, ?float $start, ?float $finish, int|float|string $plan): array
    {
        return [$date, '=VLOOKUP(F7)', $customer, '=VLOOKUP(F7)', $machine, $pro, 'XCB11AOA0150+02100', 0, 'STAM 390', 22.2, 1.5, 210,
            $start, $finish, 1430, '', $plan, '=P7/60*AC7', 4391, 5];
    }

    public function test_supervisor_imports_the_schedule_sheet_and_reimporting_replaces_only_the_dates_in_the_file(): void
    {
        $spv = $this->supervisor();
        $file = $this->scheduleFile([
            $this->row(46357, 'cutp-501', 500000451041, 'PT. GUNA SENAPUTRA SEJAHTERA', 46357.291666667, 46357.389452214, 2641),
            $this->row(46357, 'CUTP-501', '500000451529', 'SETIA GUNA SELARAS', 46357.389452214, 0.295658508, ''), // finish jam saja: lewat tengah malam
            ['', '', '', '', '', '', '', '', '', '', '', '', '', '', '', '', 12345], // baris total
            $this->row(46358, 'CUTP-501', '500000451529', 'SETIA GUNA SELARAS', 46358.0, 46358.25, 1200),
        ]);

        $this->actingAs($spv)->post('/schedules/import', ['file' => $file])
            ->assertRedirect(route('schedules.index', ['from' => '2026-12-01', 'to' => '2026-12-02']))->assertSessionHas('success');

        $first = ProductionSchedule::where('order_no', '500000451041')->firstOrFail();
        $this->assertSame(['2026-12-01', $this->haven->id, $this->area->id, 'GUNA SENAPUTRA SEJAHTERA', '2026-12-01 07:00', '2026-12-01 09:20', 2641, null, 'Ø22,2 × 1,5 × 210'],
            [$first->schedule_date->toDateString(), $first->machine_id, $first->area_id, $first->customer->name, $first->start_at->format('Y-m-d H:i'),
                $first->finish_at->format('Y-m-d H:i'), $first->planned_qty, $first->ps, $first->dimensionText()]);
        $overnight = ProductionSchedule::whereDate('schedule_date', '2026-12-01')->where('order_no', '500000451529')->firstOrFail();
        $this->assertSame(['2026-12-02 07:05', null], [$overnight->finish_at->format('Y-m-d H:i'), $overnight->planned_qty]);
        $this->assertSame(3, ProductionSchedule::count());

        // file revisi hanya berisi 2 Des: schedule 1 Des tetap, 2 Des diganti
        $this->actingAs($spv)->post('/schedules/import', ['file' => $this->scheduleFile([
            $this->row(46358, 'CUTP-501', '500000459999', 'RINNAI INDONESIA', null, null, 500),
        ])])->assertSessionHas('success');

        $this->assertSame(['500000451041', '500000451529', '500000459999'], ProductionSchedule::orderBy('order_no')->pluck('order_no')->all());
        $this->assertSame(['500000459999'], ProductionSchedule::whereDate('schedule_date', '2026-12-02')->pluck('order_no')->all());
    }

    public function test_supervisor_imports_the_new_ppic_template_columns_b_to_u(): void
    {
        $spv = $this->supervisor();
        $this->actingAs($spv)->post('/schedules/import', ['file' => $this->ppicFile([
            [46357, 'AREA 02', 'RINNAI INDONESIA', 10, 'CUTP-501', 500000454185, 'X1B13AIA0100+09280', 'F008', '', 12.7, 1, 928,
                3175.4, 1017.44, 'LT-01', 15, 7.5, 'Prioritas kirim', 3.02, 1050, '=U7/60*AF7', 1433.9, 3.77, 11913, 850.4],
            // nilai yang bukan angka (mis. tanggal tersalin ke PLANNING KG) dikosongkan dengan peringatan, baris tetap masuk
            [46357, '#N/A', 'RINNAI INDONESIA', 13, 'CUTP-501', 500000451278, 'X1B13AIA0100+09280', '', '', 12.7, 1, 928, 500, 'kemarin', '', '', '', '', '', 900],
        ])])->assertSessionHas('success')->assertSessionHas('importWarnings', fn (array $w) => str_contains(implode(' ', $w), 'PLANNING KG "kemarin" bukan angka yang valid'));

        $s = ProductionSchedule::where('order_no', '500000454185')->sole();
        $this->assertSame([3175, 850, 1017.44, 15.0, 7.5, 'Prioritas kirim', 3.02, 'LT-01', 'Ø12,7 × 1 × 928', null],
            [$s->planned_qty, $s->daily_planned_qty, $s->planned_kg, $s->setup_time, $s->work_time, $s->remarks, $s->total_hours, $s->material_lt, $s->dimensionText(), $s->start_at]);
        $second = ProductionSchedule::where('order_no', '500000451278')->sole();
        $this->assertSame([500, null, 900, null], [$second->planned_qty, $second->daily_planned_qty, $second->std_per_hour, $second->planned_kg]);

        $this->actingAs($spv)->get('/schedules?from=2026-12-01&to=2026-12-01')->assertOk()
            ->assertSee('Planning kg')->assertSee('Qty planning hari')->assertSee('1017,44')->assertSee('Prioritas kirim')->assertDontSee('<th>Start</th>', false);
    }

    /** Template per tanggal (sheet SCHEDULE "SCHEDULE HAVEN DES"): blok PLAN / ACT / NG per PRO, judul kolom tanggal berisi qty planning hari itu. */
    private function dailyFile(array $rows, array $dates, string $name = 'SCHEDULE HAVEN DES.xlsx'): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'sch').'.xlsx';
        $writer = new Writer;
        $writer->openToFile($path);
        $writer->getCurrentSheet()->setName('SCHEDULE');
        $writer->addRow(Row::fromValues([46357]));
        $writer->addRow(Row::fromValues(['', '11AC', '', 'ALL AREA', 'NO', 'MESIN', 'AREA', ...$dates]));
        $writer->addRow(Row::fromValues(['STATUS', 'MESIN', 'NO.', 'CUSTOMER', 'PROS', 'WORK CENTER', 'NO PRO', 'KODE MATERIAL', 'PS', 'SPEC', 'D', 'T', 'L',
            'PCS', 'KG', 'LOG TUBE', 'SET UP', 'Jam Kerja', 'REMARKS', ' Total (jam)', 'Pcs/ Jam', 'Ukuran', 'Running (jam)', ' Total (jam)', 'Start', 'Stop', 'DATA', 'TOTAL', ...$dates]));
        foreach ($rows as $r) {
            $writer->addRow(Row::fromValues($r));
        }
        $writer->close();

        return new UploadedFile($path, $name, null, null, true);
    }

    /** @return list<mixed> baris PLAN: kolom A–AB lalu qty per kolom tanggal */
    private function planRow(string $machine, ?int $pro, string $customer, int $pcs, float|DateTimeImmutable|null $start, array $daily, string $kind = 'PLAN'): array
    {
        return ['OPEN', 1, 1, $customer, 10, $machine, $pro, 'XCB11AOA0150+02100', '3209', 'STAM 390', 12.7, 0.8, 438,
            $pcs, 2056.53, 4990, 0.5, $start, '', 16.5, 1250, '12,70,8438', 16, 16.5, 0.5, 17, $kind, $pcs, ...$daily];
    }

    public function test_supervisor_imports_the_per_date_schedule_template_with_the_daily_qty_from_the_date_columns(): void
    {
        $spv = $this->supervisor();
        Machine::create(['code' => 'CUTP-502', 'type' => 'CUTP', 'area_id' => $this->area->id]);
        $circle = Machine::create(['code' => 'CUTC-521', 'type' => 'CUTC', 'area_id' => $this->area->id]);
        $old = fn (Machine $m, string $pro) => ProductionSchedule::create(['schedule_date' => '2026-12-01', 'machine_id' => $m->id, 'area_id' => $this->area->id, 'order_no' => $pro, 'planned_qty' => 10]);
        $old($this->haven, '500000400001'); // Haven 1 Des lama: diganti file Haven
        $old($circle, '500000400002'); // Circle tidak ada di file: tetap
        $dates = [new DateTimeImmutable('2026-11-30'), new DateTimeImmutable('2026-12-01'), new DateTimeImmutable('2026-12-02'), new DateTimeImmutable('2027-03-01')];

        $this->actingAs($spv)->post('/schedules/import', ['file' => $this->dailyFile([
            ['OPEN', 1, 'MESIN HAVEN 501', '', '', '', '', '', '', '', '', '', '', '', '', '', '', '', '', '', '', '', '', '', '', '', '', '', 7.6, 14.3, 14.2, 0],
            // PRO jalan 3 hari mulai 30 Nov 07:00: PCS 20000 = total PRO, pecahan dibulatkan kumulatif (2232 + 12500 + 5268)
            $this->planRow('CUTP-501', 500000454683, 'RINNAI INDONESIA', 20000, new DateTimeImmutable('2026-11-30 07:00'), [2231.6, 12500.2, 5268.2, 0]),
            ['CLOSE', 1, '', '', 13, 'M&P-502', 500000447912, '', '', '', '', '', '', '', '', '', '', '', '', '', '', '', '', '', '', '', 'ACT', 2000, 2000, 0, 0, 0],
            ['CLOSE', 1, '', '', 'X', '', '', '', '', '', '', '', '', '', '', '', '', '', '', '', '', '', '', '', '', '', 'NG', 5, 5, 0, 0, 0],
            // PRO dipecah 2 blok di mesin & hari yang sama: qty hari dijumlah, total PRO = 1400 + 600; jatah > 60 hari ke depan dilewati
            $this->planRow('CUTP-502', 500000454843, 'RODA PRIMA LANCAR', 1400, 46357.4606, [0, 1000, 0, 400]),
            $this->planRow('CUTP-502', 500000454843, 'RODA PRIMA LANCAR', 600, null, [0, 600, 0, 0]),
            ['', '', '', '', '', '', '', '', '', '', '', '', '', '', '', '', '', '', '', '', '', '', '', '', '', '', 'PLAN', 99999, 0, 99999, 0, 0], // baris total
        ], $dates)])->assertSessionHas('success')->assertSessionHas('importWarnings', fn (array $w) => str_contains(implode(' ', $w), '1 qty planning hari sebelum 01/12/2026')
            && str_contains(implode(' ', $w), 'tanggal 01/03/2027 dilewati'));

        $rows = ProductionSchedule::with('machine')->orderBy('schedule_date')->orderBy('order_no')->get();
        $this->assertSame([
            ['2026-12-01', 'CUTC-521', '500000400002', 10, null, null],
            ['2026-12-01', 'CUTP-501', '500000454683', 20000, 12500, null],
            ['2026-12-01', 'CUTP-502', '500000454843', 2000, 1600, '2026-12-01 11:03'],
            ['2026-12-02', 'CUTP-501', '500000454683', 20000, 5268, null],
        ], $rows->map(fn ($s) => [$s->schedule_date->toDateString(), $s->machine->code, $s->order_no, $s->planned_qty, $s->daily_planned_qty, $s->start_at?->format('Y-m-d H:i')])->all());
        $first = $rows->firstWhere('order_no', '500000454683');
        $this->assertSame(['RINNAI INDONESIA', 'XCB11AOA0150+02100', '3209', 'STAM 390', 'Ø12,7 × 0,8 × 438', 2056.53, '4990', 0.5, null, 16.5, 1250],
            [$first->customer->name, $first->material_code, $first->ps, $first->spec, $first->dimensionText(), $first->planned_kg, $first->material_lt,
                $first->setup_time, $first->work_time, $first->total_hours, $first->std_per_hour]);
        // kolom tambahan file PPIC: STATUS, Ukuran, Running (jam), Start & Stop (jam ke-)
        $this->assertSame(['OPEN', '12,70,8438', 16.0, 0.5, 17.0], [$first->ppic_status, $first->size_code, $first->running_hours, $first->start_hour, $first->stop_hour]);

        // tabel Jadwal Produksi menampilkan kolom tambahan & rincian qty per tanggal PRO yang berjalan beberapa hari
        $this->actingAs($spv)->get('/schedules?from=2026-12-01&to=2026-12-02')->assertOk()
            ->assertSeeInOrder(['Status PPIC', 'Qty planning hari', 'Ukuran', 'Running (jam)', 'Start (jam ke-)', 'Stop (jam ke-)'])
            ->assertSeeInOrder(['OPEN', '500000454683', '20.000', '12.500', '01/12 · 12.500', '02/12 · 5.268', '12,70,8438', '16', '0,5', '17']);

        // semua qty planning hari di tanggal lalu: file ditolak dengan pesan yang jelas
        $this->actingAs($spv)->post('/schedules/import', ['file' => $this->dailyFile([
            $this->planRow('CUTP-501', 500000454999, 'RINNAI INDONESIA', 500, null, [500, 0, 0, 0]),
        ], $dates)])->assertSessionHas('importErrors', fn (array $e) => str_contains($e[0], 'semua tanggalnya sudah lewat'));
    }

    public function test_per_date_template_whose_dates_and_qty_are_formulas_is_read_from_the_values_saved_in_the_file(): void
    {
        $spv = $this->supervisor();
        $book = new Spreadsheet;
        $sheet = $book->getActiveSheet()->setTitle('SCHEDULE');
        $sheet->fromArray(['STATUS', 'MESIN', 'NO.', 'CUSTOMER', 'PROS', 'WORK CENTER', 'NO PRO', 'KODE MATERIAL', 'PS', 'SPEC', 'D', 'T', 'L',
            'PCS', 'KG', 'LOG TUBE', 'SET UP', 'Jam Kerja', 'REMARKS', ' Total (jam)', 'Pcs/ Jam', 'Ukuran', 'Running (jam)', ' Total (jam)', 'Start', 'Stop', 'DATA', 'TOTAL'], null, 'A3');
        // seperti file PPIC .xlsm: hanya tanggal pertama diketik, tanggal berikutnya & qty per tanggal berupa rumus
        $sheet->setCellValue('AC3', ExcelDate::PHPToExcel(new DateTimeImmutable('2026-12-01')));
        $sheet->setCellValueExplicit('AD3', '=+AC3+1', DataType::TYPE_FORMULA);
        $sheet->getStyle('AC3:AD3')->getNumberFormat()->setFormatCode('dd/mm/yyyy');
        $sheet->fromArray($this->planRow('CUTP-501', 500000454683, 'RINNAI INDONESIA', 20000, null, [0, 0]), null, 'A4');
        $sheet->setCellValueExplicit('AC4', '=N4-AD4', DataType::TYPE_FORMULA);
        $sheet->setCellValueExplicit('AD4', '=ROUND(N4*0.3,0)', DataType::TYPE_FORMULA);
        $path = tempnam(sys_get_temp_dir(), 'sch').'.xlsx';
        (new XlsxWriter($book))->save($path);

        $this->actingAs($spv)->post('/schedules/import', ['file' => new UploadedFile($path, 'SCHEDULE HAVEN DES.xlsm', null, null, true)])
            ->assertSessionHas('success');

        $this->assertSame([['2026-12-01', 14000], ['2026-12-02', 6000]], ProductionSchedule::orderBy('schedule_date')->get()
            ->map(fn ($s) => [$s->schedule_date->toDateString(), $s->daily_planned_qty])->all());
    }

    public function test_an_xlsb_schedule_file_is_rejected_with_a_save_as_hint(): void
    {
        $this->actingAs($this->supervisor())->post('/schedules/import', ['file' => UploadedFile::fake()->create('SCHEDULE HAVEN DES 3 baru.xlsb', 10)])
            ->assertSessionHasErrors(['file' => 'File .xlsb (Excel Binary) belum bisa dibaca. Buka di Excel, lalu File › Save As › pilih Excel Workbook (.xlsx) atau Excel Macro-Enabled Workbook (.xlsm), lalu import file itu.']);
    }

    public function test_an_unknown_machine_or_bad_pro_is_imported_empty_with_a_warning_instead_of_rejecting_the_file(): void
    {
        $spv = $this->supervisor();
        $this->actingAs($spv)->from('/schedules')->post('/schedules/import', ['file' => $this->scheduleFile([
            $this->row(46357, 'CUTP-501', 500000451041, 'RINNAI', 46357.3, 46357.4, 100),
            $this->row(46357, 'CUTX-999', 500000451042, 'RINNAI', 46357.3, 46357.4, 100),
            $this->row(46357, 'CUTP-501', 'ABC', 'RINNAI', 46357.3, 46357.4, 100),
        ])])->assertSessionMissing('importErrors')->assertSessionHas('importWarnings', fn (array $w) => array_slice($w, 1) === [
            'Baris 5: mesin "CUTX-999" tidak ada di master mesin, dikosongkan (baris tetap disimpan, perbaiki lewat Edit).',
            'Baris 6: NO PRO "ABC" bukan angka, dikosongkan (baris tetap disimpan, perbaiki lewat Edit).',
        ]);

        $this->assertSame([['500000451041', $this->haven->id], ['500000451042', null], [null, $this->haven->id]],
            ProductionSchedule::orderBy('id')->get()->map(fn ($s) => [$s->order_no, $s->machine_id])->all());

        $this->actingAs($spv)->post('/schedules/import', ['file' => UploadedFile::fake()->create('schedule.pdf', 10)])
            ->assertSessionHasErrors('file');
    }

    public function test_rows_without_pro_or_machine_are_imported_searchable_by_customer_or_material_and_completed_later_by_edit(): void
    {
        $spv = $this->supervisor();
        $this->actingAs($spv)->post('/schedules/import', ['file' => $this->scheduleFile([
            $this->row(46357, 'CUTP-501', 500000451041, 'RINNAI', 46357.3, 46357.4, 100),
            $this->row(46357, 'CUTP-501', '', 'YUTAKA MANUFACTURING', 46357.4, 46357.5, 300), // PRO belum ada dari PPIC
            $this->row(46357, '-', '-', 'YUTAKA MANUFACTURING', null, null, 200),             // mesin & PRO belum ada
        ])])->assertSessionHas('success')
            ->assertSessionHas('importWarnings', fn (array $w) => $w[0] === '2 baris belum ada No. PRO & 1 baris belum ada mesin: tetap disimpan dan bisa dicari lewat customer / kode material. Lengkapi lewat tombol Edit bila sudah ada.');
        $this->assertSame(3, ProductionSchedule::count());
        $noPro = ProductionSchedule::whereNull('order_no')->whereNotNull('machine_id')->sole();

        // tampil di daftar (status open, kartu ringkasan menghitung baris tanpa PRO) & bisa dicari lewat customer / kode material / mesin
        $this->actingAs($spv)->get('/schedules?from=2026-12-01&status=open')->assertOk()->assertSee('Belum ada')
            ->assertViewHas('summary', fn (array $s) => $s['no_pro'] === 2 && $s['open'] === 1)
            ->assertViewHas('schedules', fn ($p) => $p->total() === 3);
        $karu = $this->karu();
        foreach (['yutaka', 'XCB11AOA', 'cutp-501 yutaka'] as $q) {
            $rows = $this->actingAs($karu)->getJson('/schedules/search?'.http_build_query(['q' => $q, 'date' => '2026-12-01']))->assertOk()->json('rows');
            $this->assertContains($noPro->id, array_column($rows, 'id'), "cari: $q");
        }
        $this->assertSame([null, 'open', 300], [$rows[0]['order_no'], $rows[0]['status'], $rows[0]['fill_qty']]);

        // dilengkapi lewat Edit; input manual juga boleh tanpa PRO & mesin
        $this->actingAs($spv)->put("/schedules/{$noPro->id}", ['schedule_date' => '2026-12-01', 'machine_id' => $this->haven->id, 'order_no' => '500000451099'])->assertSessionHasNoErrors();
        $this->assertSame('500000451099', $noPro->fresh()->order_no);
        $this->actingAs($spv)->post('/schedules', ['schedule_date' => '2026-12-02', 'customer' => 'RINNAI'])->assertSessionHasNoErrors();
        $manual = ProductionSchedule::whereDate('schedule_date', '2026-12-02')->sole();
        $this->assertSame([null, null, null], [$manual->order_no, $manual->machine_id, $manual->area_id]);
    }

    public function test_import_rejects_past_or_far_future_dates_and_never_replaces_past_or_closed_pro_schedules(): void
    {
        $spv = $this->supervisor();
        $this->actingAs($spv)->post('/schedules/import', ['file' => $this->scheduleFile([
            $this->row(46357, 'CUTP-501', 500000451041, 'RINNAI', 46357.3, 46357.4, 100),
            $this->row(46358, 'CUTP-501', 500000451042, 'RINNAI', 46358.3, 46358.4, 200),
            $this->row(46358, 'CUTP-501', 500000451043, 'RINNAI', 46358.4, 46358.5, 300),
        ])])->assertSessionHas('success');
        ScheduleProStatus::create(['order_no' => '500000451043', 'status' => 'selesai', 'user_id' => $spv->id]);

        // besoknya (2 Des): file berisi 1 Des (sudah lewat) ditolak seluruhnya, tidak ada yang terhapus
        $this->travelTo(Carbon::parse('2026-12-02 08:00'));
        $this->actingAs($spv)->from('/schedules')->post('/schedules/import', ['file' => $this->scheduleFile([
            $this->row(46357, 'CUTP-501', 500000459999, 'RINNAI', null, null, 1),
            $this->row(46358, 'CUTP-501', 500000459998, 'RINNAI', null, null, 1),
            $this->row(46420, 'CUTP-501', 500000459997, 'RINNAI', null, null, 1), // 2 Feb 2027: > 60 hari
        ])])->assertRedirect('/schedules')->assertSessionHas('importErrors', [
            'Baris 4: TANGGAL 01/12/2026 sudah lewat. Schedule hanya bisa diimport untuk hari ini dan ke depan; perubahan tanggal lalu lewat tombol Edit.',
            'Baris 6: TANGGAL 02/02/2027 lebih dari 60 hari ke depan. Periksa tahun / bulannya.',
        ]);
        $this->assertSame(['500000451041', '500000451042', '500000451043'], ProductionSchedule::orderBy('order_no')->pluck('order_no')->all());

        // file 2 Des yang benar: baris lama 2 Des diganti, kecuali PRO yang sudah Selesai (tetap, baris di file diabaikan)
        $this->actingAs($spv)->post('/schedules/import', ['file' => $this->scheduleFile([
            $this->row(46358, 'CUTP-501', 500000451043, 'RINNAI', null, null, 999),
            $this->row(46358, 'CUTP-501', 500000451050, 'RINNAI', null, null, 50),
        ])])->assertSessionHas('success')
            ->assertSessionHas('importWarnings', fn (array $w) => str_contains($w[0], 'PRO 500000451043 sudah Selesai, baris ini diabaikan'));
        $this->assertSame(['500000451041', '500000451043', '500000451050'], ProductionSchedule::orderBy('order_no')->pluck('order_no')->all());
        $this->assertSame(300, ProductionSchedule::where('order_no', '500000451043')->value('planned_qty'));

        // pengaman di import() sendiri: baris tanggal lalu tidak pernah diproses walau lolos parse
        $this->expectException(ValidationException::class);
        app(ScheduleService::class)->import([['schedule_date' => '2026-12-01', 'order_no' => '1', 'machine_id' => null, 'area_id' => null, 'customer' => null]], $spv, 'x.xlsx');
    }

    public function test_manual_schedule_cannot_be_backdated_past_rows_only_fill_empty_fields_and_closed_pros_are_locked(): void
    {
        $spv = $this->supervisor();
        $base = ['schedule_date' => '2026-12-01', 'machine_id' => $this->haven->id, 'order_no' => '500000451041', 'planned_qty' => '1000'];
        $this->actingAs($spv)->post('/schedules', $base)->assertSessionHasNoErrors();
        $this->actingAs($spv)->post('/schedules', ['schedule_date' => '2026-12-01', 'customer' => 'RINNAI'])->assertSessionHasNoErrors(); // tanpa PRO & mesin
        [$row, $blank] = [ProductionSchedule::whereNotNull('order_no')->sole(), ProductionSchedule::whereNull('order_no')->sole()];

        $this->travelTo(Carbon::parse('2026-12-02 08:00'));
        // tambah baru: tidak bisa backdate / terlalu jauh
        $this->actingAs($spv)->post('/schedules', ['schedule_date' => '2026-12-01'] + $base)
            ->assertSessionHasErrors(['schedule_date' => 'Tanggal sudah lewat. Schedule hanya bisa ditambah untuk hari ini dan ke depan.']);
        $this->actingAs($spv)->post('/schedules', ['schedule_date' => '2027-02-01'] + $base)->assertSessionHasErrors('schedule_date');

        // baris tanggal lalu yang sudah ada hasil produksinya: tidak bisa dihapus; kolom terisi & tanggal tetap, kolom kosong bisa diisi
        DB::table('production_reports')->insert(['production_date' => '2026-12-01', 'shift' => 1, 'machine_id' => $this->haven->id, 'order_no' => '500000451041', 'ok_qty' => 0]);
        $this->actingAs($spv)->delete("/schedules/{$row->id}")
            ->assertSessionHas('error', 'Schedule tanggal 01/12/2026 sudah ada hasil produksinya dan tidak bisa dihapus. Pakai Cancel / Selesai bila PRO-nya dihentikan.');
        // baris tanggal lalu tanpa hasil (salah input PPIC, mis. mesin keliru) masih bisa dihapus
        $wrong = ProductionSchedule::create(['schedule_date' => '2026-12-01', 'machine_id' => $this->haven->id, 'order_no' => '500000451099', 'source' => 'import']);
        $this->actingAs($spv)->delete("/schedules/{$wrong->id}")->assertSessionHas('success');
        $this->assertModelMissing($wrong);
        $this->actingAs($spv)->put("/schedules/{$row->id}", ['schedule_date' => '2026-12-05', 'machine_id' => '', 'order_no' => '999', 'planned_qty' => '5', 'spec' => 'STAM 390'])
            ->assertSessionHasNoErrors();
        $row->refresh();
        $this->assertSame(['2026-12-01', $this->haven->id, '500000451041', 1000, 'STAM 390'], [$row->schedule_date->toDateString(), $row->machine_id, $row->order_no, $row->planned_qty, $row->spec]);
        $this->actingAs($spv)->put("/schedules/{$blank->id}", ['schedule_date' => '2026-12-01', 'machine_id' => $this->haven->id, 'order_no' => '500000451077', 'customer' => 'YUTAKA'])
            ->assertSessionHasNoErrors();
        $blank->refresh();
        $this->assertSame(['500000451077', $this->haven->id, 'RINNAI'], [$blank->order_no, $blank->machine_id, $blank->customer->name]);

        // PRO Selesai: tidak bisa diedit / dihapus / dijadwalkan lagi sampai status dibuka
        ScheduleProStatus::create(['order_no' => '500000451041', 'status' => 'selesai', 'user_id' => $spv->id]);
        $future = ProductionSchedule::create(['schedule_date' => '2026-12-03', 'order_no' => '500000451041', 'machine_id' => $this->haven->id, 'source' => 'manual']);
        $this->actingAs($spv)->put("/schedules/{$future->id}", ['schedule_date' => '2026-12-03', 'order_no' => '500000451041', 'planned_qty' => '1'])
            ->assertSessionHas('error', fn ($m) => str_contains($m, 'sudah Selesai'));
        $this->actingAs($spv)->delete("/schedules/{$future->id}")->assertSessionHas('error');
        $this->actingAs($spv)->post('/schedules', ['schedule_date' => '2026-12-04', 'order_no' => '500000451041'])
            ->assertSessionHasErrors(['order_no' => 'PRO 500000451041 sudah Selesai. Buka lagi status PRO-nya dulu bila memang perlu dijadwalkan.']);
        $this->assertNull($future->fresh()->planned_qty);
        $this->actingAs($spv)->get('/schedules?from=2026-12-01&to=2026-12-03')->assertOk()->assertSee('schedule terkunci');
    }

    public function test_values_that_do_not_fit_the_schedule_columns_are_emptied_with_a_warning_but_a_bad_date_still_rejects_the_file(): void
    {
        $spv = $this->supervisor();
        $long = $this->row(46357, 'CUTP-501', 500000451041, str_repeat('X', 151), 46357.3, 46357.4, 100);
        $huge = $this->row(46357, 'CUTP-501', 500000451042, 'RINNAI', 46357.3, 46357.4, 10000001);
        $huge[9] = 9999999;
        $text = $this->row(46357, 'CUTP-501', 500000451043, 'RINNAI', 46357.3, 46357.4, 100);
        $text[6] = str_repeat('M', 61);
        $text[9] = '32/32'; // pipa kotak
        $long[9] = '40 x 20';
        $badTime = $this->row(46357, 'CUTP-501', 500000451044, 'RINNAI', null, 46357.4, 100);
        $badTime[9] = 'Ø 22';
        $badTime[12] = 'besok pagi';
        $timeAsDate = $this->row(0.5, 'CUTP-501', 500000451045, 'RINNAI', 46357.3, 46357.4, 100);

        // TANGGAL tetap wajib & valid: satu baris salah tanggal = seluruh file batal
        $this->actingAs($spv)->from('/schedules')->post('/schedules/import', ['file' => $this->scheduleFile([$long, $huge, $text, $badTime, $timeAsDate])])
            ->assertRedirect('/schedules')->assertSessionHas('importErrors', ['Baris 8: TANGGAL kosong / tidak valid.']);
        $this->assertSame([0, 0], [ProductionSchedule::count(), Customer::count()]);

        $this->actingAs($spv)->from('/schedules')->post('/schedules/import', ['file' => $this->scheduleFile([$long, $huge, $text, $badTime])])
            ->assertSessionMissing('importErrors')->assertSessionHas('importWarnings', [
                'Baris 4: CUSTOMER dipotong jadi 150 karakter (baris tetap disimpan, perbaiki lewat Edit).',
                'Baris 5: PLANNING PCS "10000001" bukan angka yang valid, dikosongkan; D "9999999" bukan angka / ukuran kotak (mis. 22,2 atau 32/32), dikosongkan (baris tetap disimpan, perbaiki lewat Edit).',
                'Baris 6: KODE MATERIAL dipotong jadi 60 karakter (baris tetap disimpan, perbaiki lewat Edit).',
                'Baris 7: D "Ø 22" bukan angka / ukuran kotak (mis. 22,2 atau 32/32), dikosongkan; START bukan tanggal / jam yang valid, dikosongkan (baris tetap disimpan, perbaiki lewat Edit).',
            ]);

        $rows = ProductionSchedule::orderBy('id')->get();
        $this->assertSame(4, $rows->count());
        $this->assertSame([150, '40/20', null, null, 60, '32/32', null, null], [mb_strlen($rows[0]->customer->name), $rows[0]->diameter_mm, $rows[1]->diameter_mm, $rows[1]->planned_qty,
            mb_strlen($rows[2]->material_code), $rows[2]->diameter_mm, $rows[3]->diameter_mm, $rows[3]->start_at]);
        $this->assertStringStartsWith('32/32 × ', $rows[2]->dimensionText());
    }

    public function test_every_schedule_upload_is_kept_in_the_import_history_with_its_file_for_supervisors_only(): void
    {
        Storage::fake('local');
        $spv = $this->supervisor();
        $this->actingAs($spv)->post('/schedules/import', ['file' => $this->scheduleFile([
            $this->row(46357, 'CUTP-501', 500000451041, 'RINNAI', null, null, 100),
            $this->row(46358, 'CUTP-501', 500000451041, 'RINNAI', null, null, 100),
        ], 'SCHEDULE HAVEN DES.xlsm')])->assertSessionHas('success');
        $this->travel(1)->minutes();
        $broken = tempnam(sys_get_temp_dir(), 'sch');
        file_put_contents($broken, 'bukan file excel');
        $this->actingAs($spv)->post('/schedules/import', ['file' => new UploadedFile($broken, 'rusak.xlsx', null, null, true)])->assertSessionHas('importErrors');

        [$failed, $done] = ScheduleImport::orderByDesc('id')->get()->all();
        $this->assertSame(['SCHEDULE HAVEN DES.xlsm', 'done', '2026-12-01', '2026-12-02', 2, 0, $spv->id],
            [$done->file_name, $done->status, $done->date_from->toDateString(), $done->date_to->toDateString(), $done->rows_imported, $done->rows_replaced, $done->user_id]);
        $this->assertSame(['rusak.xlsx', 'failed', ['File tidak bisa dibaca sebagai Excel. Simpan ulang file dari Excel sebagai .xlsx / .xlsm lalu import lagi.']],
            [$failed->file_name, $failed->status, $failed->messages]);

        $this->actingAs($spv)->get('/schedules/imports')->assertOk()
            ->assertSeeInOrder(['rusak.xlsx', 'Ditolak', '1 error', 'SCHEDULE HAVEN DES.xlsm', '01/12/2026 – 02/12/2026', 'Tersimpan']);
        $this->assertSame('bukan file excel', $this->actingAs($spv)->get(route('schedules.imports.file', $failed))->assertOk()->streamedContent());

        $karu = $this->karu();
        $this->actingAs($karu)->get('/schedules/imports')->assertForbidden();
        $this->actingAs($karu)->get(route('schedules.imports.file', $done))->assertForbidden();
    }

    public function test_a_file_that_is_not_a_real_excel_workbook_is_rejected_with_a_message(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'sch');
        file_put_contents($path, 'bukan file excel');

        $this->actingAs($this->supervisor())->from('/schedules')
            ->post('/schedules/import', ['file' => new UploadedFile($path, 'schedule.xlsx', null, null, true)])
            ->assertRedirect('/schedules')
            ->assertSessionHas('importErrors', ['File tidak bisa dibaca sebagai Excel. Simpan ulang file dari Excel sebagai .xlsx / .xlsm lalu import lagi.']);
    }

    public function test_import_links_rows_to_existing_customers_and_reimporting_creates_no_duplicates(): void
    {
        $spv = $this->supervisor();
        $rinnai = Customer::create(['name' => 'RINNAI INDONESIA']);
        $file = fn () => $this->scheduleFile([
            $this->row(46357, 'CUTP-501', 500000451041, 'PT.RINNAI INDONESIA', 46357.3, 46357.4, 100),
            $this->row(46357, 'CUTP-501', 500000451042, 'pt. rinnai indonesia tbk', 46357.4, 46357.5, 100),
            $this->row(46357, 'CUTP-501', 500000451043, 'YUTAKA MANUFACTURING', 46357.5, 46357.6, 100),
        ]);

        $this->actingAs($spv)->post('/schedules/import', ['file' => $file()])->assertSessionHas('success');
        $this->actingAs($spv)->post('/schedules/import', ['file' => $file()])->assertSessionHas('success');

        $this->assertSame(['RINNAI INDONESIA', 'YUTAKA MANUFACTURING'], Customer::orderBy('name')->pluck('name')->all());
        $this->assertSame(2, ProductionSchedule::where('customer_id', $rinnai->id)->count());
    }

    public function test_karu_sees_the_schedule_list_with_progress_from_form_rekapan_but_cannot_change_it(): void
    {
        $karu = $this->karu();
        $customer = Customer::create(['name' => 'RINNAI INDONESIA']);
        $schedule = ProductionSchedule::create(['schedule_date' => '2026-12-01', 'machine_id' => $this->haven->id, 'area_id' => $this->area->id,
            'customer_id' => $customer->id, 'order_no' => '500000451683', 'planned_qty' => 1000, 'start_at' => '2026-12-01 07:00']);
        $this->formItem($karu, '2026-12-01', '500000451683', 600);
        $this->formItem($karu, '2026-12-02', '500000451683', 500); // lanjut hari berikutnya: ikut total PRO

        $this->actingAs($karu)->get('/schedules?from=2026-12-01&to=2026-12-01')->assertOk()
            ->assertSeeInOrder(['RINNAI INDONESIA', 'Haven', 'CUTP-501', '500000451683', '1.000', '600', 'Proses', '110%', '1.100 / 1.000 pcs'])
            ->assertDontSee('Import schedule');
        // OK melebihi planning tetap Proses: Selesai hanya bila supervisor menutup PRO
        $this->actingAs($karu)->get('/schedules?from=2026-12-01&to=2026-12-01&status=selesai')->assertOk()->assertSee('Belum ada schedule');
        $this->actingAs($karu)->get('/schedules?from=2026-12-01&to=2026-12-01&status=proses')->assertOk()->assertSee('500000451683');

        $this->actingAs($karu)->post('/schedules/import')->assertForbidden();
        $this->actingAs($karu)->put("/schedules/{$schedule->id}", ['planned_qty' => 1])->assertForbidden();
        $this->actingAs($karu)->delete("/schedules/{$schedule->id}")->assertForbidden();
        $this->actingAs($karu)->post('/schedules/status', ['order_no' => '500000451683', 'status' => 'selesai'])->assertForbidden();
    }

    public function test_the_list_shows_twenty_rows_per_page_while_the_summary_and_status_filter_cover_every_matching_row(): void
    {
        $karu = $this->karu();
        foreach (range(1, 25) as $n) {
            ProductionSchedule::create(['schedule_date' => '2026-12-01', 'machine_id' => $this->haven->id, 'area_id' => $this->area->id,
                'order_no' => (string) (500000460000 + $n), 'planned_qty' => 100, 'start_at' => sprintf('2026-12-01 %02d:00', intdiv($n, 2))]);
        }
        $this->formItem($karu, '2026-12-01', '500000460025', 10);

        $page1 = $this->actingAs($karu)->get('/schedules?from=2026-12-01&to=2026-12-01')->assertOk();
        $this->assertSame(20, $page1->viewData('schedules')->count());
        $this->assertSame(['rows' => 25, 'pros' => 25, 'plan' => 2500, 'customers' => 0, 'machines' => 1, 'top_customer' => null, 'actual_ok' => 10, 'no_pro' => 0,
            'open' => 24, 'proses' => 1, 'selesai' => 0, 'cancel' => 0], $page1->viewData('summary'));
        $page1->assertSee('Sedang proses')->assertSee('0% dari planning');
        $page1->assertSee('500000460001')->assertDontSee('500000460025')->assertSee('page=2', false);

        $page2 = $this->actingAs($karu)->get('/schedules?from=2026-12-01&to=2026-12-01&page=2')->assertOk();
        $this->assertSame(5, $page2->viewData('schedules')->count());
        $page2->assertSee('500000460025');

        $proses = $this->actingAs($karu)->get('/schedules?from=2026-12-01&to=2026-12-01&status=proses')->assertOk();
        $this->assertSame(['500000460025'], $proses->viewData('schedules')->pluck('order_no')->all());
        $openOnly = $this->actingAs($karu)->get('/schedules?from=2026-12-01&to=2026-12-01&status=open')->viewData('summary');
        $this->assertSame([24, 24, 1], [$openOnly['rows'], $openOnly['open'], $openOnly['proses']]); // kartu status tetap lengkap
    }

    public function test_supervisor_closes_a_pro_which_then_disappears_from_the_karu_search_but_stays_in_the_list(): void
    {
        $spv = $this->supervisor();
        $karu = $this->karu();
        ProductionSchedule::create(['schedule_date' => '2026-12-03', 'machine_id' => $this->haven->id, 'area_id' => $this->area->id, 'order_no' => '500000452002', 'planned_qty' => 2000]);
        $search = fn () => array_column($this->actingAs($karu)->getJson('/schedules/search?q=452002&date=2026-12-03')->json('rows'), 'status', 'order_no');

        $this->assertSame(['500000452002' => 'open'], $search());

        $this->actingAs($spv)->post('/schedules/status', ['order_no' => '500000452002', 'status' => 'cancel'])->assertSessionHasErrors(['note' => 'Alasan cancel wajib diisi.']);
        $this->actingAs($spv)->post('/schedules/status', ['order_no' => '500000452002', 'status' => 'selesai', 'note' => 'customer cukup', 'back' => json_encode(['from' => '2026-12-03'])])
            ->assertRedirect(route('schedules.index', ['from' => '2026-12-03']));

        $this->assertSame([], $search());
        // Packing / Repair tetap menawarkan PRO yang sudah selesai
        $this->assertSame(['500000452002' => 'selesai'],
            array_column($this->actingAs($karu)->getJson('/schedules/search?q=452002&date=2026-12-20&closed=1')->json('rows'), 'status', 'order_no'));
        $this->actingAs($spv)->get('/schedules?from=2026-12-03&to=2026-12-03&status=selesai')->assertOk()->assertSeeInOrder(['500000452002', 'Selesai']);
        $this->assertDatabaseHas('activity_logs', ['subject_type' => 'production_schedule', 'subject_label' => 'Status PRO 500000452002']);

        $this->actingAs($spv)->post('/schedules/status', ['order_no' => '500000452002', 'status' => 'open'])->assertSessionHasNoErrors();
        $this->assertSame(['500000452002' => 'open'], $search());
        $this->actingAs($spv)->post('/schedules/status', ['order_no' => '999', 'status' => 'selesai'])->assertSessionHasErrors('order_no');
    }

    public function test_supervisor_adds_edits_and_deletes_a_schedule_row(): void
    {
        $spv = $this->supervisor();
        $back = json_encode(['from' => '2026-12-01', 'q' => '4510']);
        $input = ['schedule_date' => '2026-12-01', 'machine_id' => $this->haven->id, 'order_no' => '500000451041', 'customer' => 'pt. rinnai indonesia',
            'diameter_mm' => '12.7', 'start_at' => '2026-12-01T07:00', 'finish_at' => '2026-12-01T10:00', 'planned_qty' => '1500', 'back' => $back];

        $this->actingAs($spv)->post('/schedules', $input)->assertRedirect(route('schedules.index', ['from' => '2026-12-01', 'q' => '4510']));
        $schedule = ProductionSchedule::firstOrFail();
        $this->assertSame(['manual', 'RINNAI INDONESIA', $this->area->id, 1500], [$schedule->source, $schedule->customer->name, $schedule->area_id, $schedule->planned_qty]);

        $this->actingAs($spv)->put("/schedules/{$schedule->id}", ['planned_qty' => '1750', 'order_no' => '500000451041'] + $input)->assertSessionHasNoErrors();
        $this->assertSame(1750, $schedule->fresh()->planned_qty);
        // D pipa kotak lewat Edit
        $this->actingAs($spv)->put("/schedules/{$schedule->id}", ['diameter_mm' => '40 x 40', 'planned_qty' => '1750'] + $input)->assertSessionHasNoErrors();
        $this->assertSame('40/40', $schedule->fresh()->diameter_mm);
        $this->actingAs($spv)->put("/schedules/{$schedule->id}", ['diameter_mm' => 'kotak'] + $input)
            ->assertSessionHasErrors(['diameter_mm' => 'D harus angka (mis. 22,2) atau ukuran pipa kotak (mis. 32/32).']);
        $this->assertDatabaseHas('activity_logs', ['subject_type' => 'production_schedule', 'subject_id' => $schedule->id, 'action' => 'update']);

        $this->actingAs($spv)->put("/schedules/{$schedule->id}", ['order_no' => '45x', 'finish_at' => '2026-12-01T06:00'] + $input)
            ->assertSessionHasErrors(['order_no' => 'No. PRO hanya boleh berisi angka.', 'finish_at' => 'Finish tidak boleh lebih awal dari Start.']);
        $this->actingAs($spv)->put("/schedules/{$schedule->id}", ['schedule_date' => '0001-12-01', 'customer' => str_repeat('X', 151), 'planned_qty' => '99999999',
            'diameter_mm' => '1000000', 'start_at' => '9999-12-01T07:00', 'finish_at' => '9999-12-01T08:00'] + $input)
            ->assertSessionHasErrors(['schedule_date' => 'Tanggal sudah lewat. Schedule hanya bisa ditambah untuk hari ini dan ke depan.', 'customer', 'planned_qty', 'diameter_mm', 'start_at' => 'Start tidak valid.', 'finish_at' => 'Finish tidak valid.']);
        $this->assertSame(1750, $schedule->fresh()->planned_qty);

        // kolom template PPIC baru: tersimpan lewat Tambah / Edit, Start lama tidak hilang walau form tidak mengirimnya lagi
        $ppic = ['planned_kg' => '1017.44', 'setup_time' => '0.5', 'work_time' => '7', 'remarks' => '<b>Prioritas</b> kirim', 'total_hours' => '7.5', 'std_per_hour' => '250', 'daily_planned_qty' => '600'];
        $this->actingAs($spv)->put("/schedules/{$schedule->id}", $ppic + array_diff_key($input, array_flip(['start_at', 'finish_at'])))->assertSessionHasNoErrors();
        $schedule->refresh();
        $this->assertSame([1017.44, 600, 0.5, 7.0, 'Prioritas kirim', 7.5, 250, '2026-12-01 07:00'],
            [$schedule->planned_kg, $schedule->daily_planned_qty, $schedule->setup_time, $schedule->work_time, $schedule->remarks, $schedule->total_hours, $schedule->std_per_hour, $schedule->start_at->format('Y-m-d H:i')]);
        $this->actingAs($spv)->put("/schedules/{$schedule->id}", ['planned_kg' => '-1', 'daily_planned_qty' => '1.5', 'setup_time' => 'abc', 'work_time' => '100000000', 'remarks' => str_repeat('R', 192), 'total_hours' => 'x'] + $input)
            ->assertSessionHasErrors(['planned_kg', 'daily_planned_qty', 'setup_time', 'work_time', 'remarks', 'total_hours']);
        $this->assertSame(1017.44, $schedule->fresh()->planned_kg);
        $this->actingAs($spv)->put("/schedules/{$schedule->id}", ['planned_kg' => '', 'remarks' => ''] + $input)->assertSessionHasNoErrors();
        $this->assertSame([null, null], [$schedule->fresh()->planned_kg, $schedule->fresh()->remarks]);

        $this->actingAs($spv)->delete("/schedules/{$schedule->id}", ['back' => $back])->assertRedirect();
        $this->assertSame(0, ProductionSchedule::count());
    }

    public function test_pro_with_daily_planning_counts_planning_pcs_once_as_the_pro_total(): void
    {
        $karu = $this->karu();
        $spv = $this->supervisor();
        // PRO besar jalan 2 hari: PLANNING PCS 1000 (total PRO) diulang tiap hari, QTY PLANNING HARI 600 + 400
        foreach (['2026-12-03' => 600, '2026-12-04' => 400] as $date => $daily) {
            ProductionSchedule::create(['schedule_date' => $date, 'machine_id' => $this->haven->id, 'area_id' => $this->area->id,
                'order_no' => '500000453001', 'planned_qty' => 1000, 'daily_planned_qty' => $daily]);
        }
        // file lama tanpa QTY PLANNING HARI: PLANNING PCS per baris tetap dijumlah
        foreach (['2026-12-03', '2026-12-04'] as $date) {
            ProductionSchedule::create(['schedule_date' => $date, 'machine_id' => $this->haven->id, 'area_id' => $this->area->id,
                'order_no' => '500000453002', 'planned_qty' => 300]);
        }
        $this->formItem($karu, '2026-12-03', '500000453001', 550);

        $rows = collect($this->actingAs($karu)->getJson('/schedules/search?q=45300&date=2026-12-04')->json('rows'));
        $this->assertSame([[1000, 450, 400], [1000, 450, 600]],
            $rows->where('order_no', '500000453001')->sortByDesc('date')->map(fn ($r) => [$r['pro_plan'], $r['remaining'], $r['fill_qty']])->values()->all());
        $this->assertSame([600], $rows->where('order_no', '500000453002')->pluck('pro_plan')->unique()->values()->all());

        // ringkasan periode memakai qty planning hari: 600 + 400 + 300 + 300
        $this->actingAs($spv)->get('/schedules?from=2026-12-03&to=2026-12-04')->assertOk()
            ->assertViewHas('summary', fn (array $summary) => $summary['plan'] === 1600);
    }

    public function test_karu_form_search_finds_pro_by_number_or_customer_on_any_date_with_running_pro_first_and_its_remaining_qty(): void
    {
        $karu = $this->karu();
        $rinnai = Customer::create(['name' => 'RINNAI INDONESIA']);
        $yamaha = Customer::create(['name' => 'YAMAHA INDONESIA MOTOR MFG']);
        $row = fn (string $date, string $pro, Customer $c, ?int $plan, ?string $start = null, ?int $daily = null) => ProductionSchedule::create([
            'schedule_date' => $date, 'machine_id' => $this->haven->id, 'area_id' => $this->area->id, 'customer_id' => $c->id, 'order_no' => $pro,
            'planned_qty' => $plan, 'daily_planned_qty' => $daily, 'start_at' => $start, 'diameter_mm' => 12.7, 'thickness_mm' => 1, 'length_mm' => 928,
        ]);
        $row('2026-12-03', '500000452001', $rinnai, 900, '2026-12-03 08:30');
        $row('2026-12-03', '500000452002', $rinnai, 100);
        $row('2026-12-03', '500000452003', $yamaha, 300);
        $row('2026-11-20', '500000452004', $rinnai, 300, null, 120); // jauh dari tanggal form: tetap ketemu bila dicari; qty planning hari diisi PPIC
        $this->formItem($karu, '2026-12-03', '500000452002', 30); // PRO ...002 sudah jalan di shift sebelumnya

        $rows = $this->actingAs($karu)->getJson('/schedules/search?q=rinnai&date=2026-12-03')->assertOk()->json('rows');

        // isian otomatis qty planning karu: QTY PLANNING HARI bila ada, selain itu sisa planning PRO / PLANNING PCS
        $this->assertSame([['500000452002', 'proses', 70], ['500000452001', 'open', 900], ['500000452004', 'open', 120]],
            array_map(fn ($r) => [$r['order_no'], $r['status'], $r['fill_qty']], $rows));
        $this->assertSame(['machine_id' => $this->haven->id, 'customer' => 'RINNAI INDONESIA', 'dimension' => 'Ø12,7 × 1 × 928', 'start' => '08:30', 'planned_qty' => 900],
            array_intersect_key($rows[1], array_flip(['machine_id', 'customer', 'dimension', 'start', 'planned_qty'])));
        // PRO yang sudah jalan pun memakai QTY PLANNING HARI bila diisi, bukan sisa planning
        ProductionSchedule::where('order_no', '500000452002')->update(['daily_planned_qty' => 40]);
        $this->assertSame(40, $this->actingAs($karu)->getJson('/schedules/search?q=2002&date=2026-12-03')->json('rows.0.fill_qty'));

        $this->assertSame(['500000452003'], array_column($this->actingAs($karu)->getJson('/schedules/search?q=2003&date=2026-12-04')->json('rows'), 'order_no'));
        $this->assertSame(['500000452003'], array_column($this->actingAs($karu)->getJson('/schedules/search?q=2003&date=2027-01-15')->json('rows'), 'order_no'));
        // tanpa kata kunci: hanya PRO sekitar tanggal form
        $this->assertSame([], $this->actingAs($karu)->getJson('/schedules/search?date=2027-01-15')->json('rows'));
        $this->actingAs($karu)->getJson('/schedules/search?q=x&date=03-12-2026')->assertStatus(422);
    }

    public function test_the_karu_forms_offer_the_schedule_search(): void
    {
        $karu = $this->karu();

        $this->actingAs($karu)->get('/forms/produksi/create?area_id='.$this->area->id)->assertOk()->assertSee('Cari No. PRO / customer')->assertSee('scheduleUrl', false);
        $this->actingAs($karu)->get('/forms/evaluasi/create?area_id='.$this->area->id)->assertOk()->assertSee('cari No. PRO / customer di schedule');
        $this->actingAs($karu)->get('/forms/packing/packing/create')->assertOk()->assertSee('termasuk PRO yang sudah selesai');
        $this->actingAs($karu)->get('/forms/repair/create')->assertOk()->assertSee('termasuk PRO yang sudah selesai');
    }

    public function test_remaining_planning_carries_over_between_shifts_days_and_different_karu_through_the_real_rekapan_form(): void
    {
        $karuA = $this->karu();
        $karuB = User::create(['name' => 'Purwadi', 'username' => 'purwadi', 'password' => 'rahasia123', 'role' => 'karu', 'area_id' => $this->area->id, 'is_active' => true]);
        $day = now()->subDay()->toDateString();
        ProductionSchedule::create(['schedule_date' => $day, 'machine_id' => $this->haven->id, 'area_id' => $this->area->id, 'order_no' => '500000470001', 'planned_qty' => 2000]);
        $submit = fn (User $karu, string $date, int $shift, int $ok, int $reject = 0, int $nc = 0) => $this->actingAs($karu)->postJson('/forms/produksi', [
            'form_date' => $date, 'shift' => $shift, 'area_id' => $this->area->id, 'operator_name' => 'Operator '.$shift,
            'items' => [['machine_type' => 'umum', 'machine_id' => $this->haven->id, 'order_no' => '500000470001', 'dimension' => 'Ø22,2 × 1,5 × 210',
                'planned_start' => '07:00', 'planned_qty' => 2000, 'working_minutes' => 420, 'cutting_minutes' => 420, 'std_output' => 300, 'act_output' => 300, 'ok_qty' => $ok,
                'second_grade_qty' => $reject, 'reject_reason' => $reject ? 'Penyok' : null, 'nc_qty' => $nc, 'nc_reason' => $nc ? 'Ukuran kurang' : null, 'note' => 'Lanjut PRO']],
        ])->assertSuccessful();
        $pick = fn (User $karu, string $date) => collect($this->actingAs($karu)->getJson("/schedules/search?q=500000470001&date=$date")->assertOk()->json('rows'))
            ->map(fn ($r) => [$r['status'], $r['pro_ok'], $r['pro_used'], $r['fill_qty']])->first();

        // sisa planning = planning − (OK + Reject + NC)
        $submit($karuA, $day, 2, 200, reject: 30, nc: 20);
        $this->assertSame(['proses', 200, 250, 1750], $pick($karuB, $day)); // shift 3 hari yang sama, karu lain

        $submit($karuB, $day, 3, 500);
        $this->assertSame(['proses', 700, 750, 1250], $pick($karuA, now()->toDateString())); // besoknya, karu pertama lagi
        $this->assertSame(['by' => 'Purwadi', 'date' => $day, 'shift' => 3, 'ok' => 500, 'source' => 'rekapan'],
            $this->actingAs($karuA)->getJson('/schedules/search?q=500000470001&date='.now()->toDateString())->json('rows.0.last'));
    }

    public function test_rekapan_ok_qty_may_exceed_the_pro_planning_but_closed_pros_cannot_be_added(): void
    {
        $karu = $this->karu();
        $day = now()->subDay()->toDateString();
        ProductionSchedule::create(['schedule_date' => $day, 'machine_id' => $this->haven->id, 'area_id' => $this->area->id, 'order_no' => '500000490001', 'planned_qty' => 1000]);
        $payload = fn (int $shift, int $ok, string $pro = '500000490001') => [
            'form_date' => $day, 'shift' => $shift, 'area_id' => $this->area->id, 'operator_name' => 'Operator '.$shift,
            'items' => [['machine_type' => 'umum', 'machine_id' => $this->haven->id, 'order_no' => $pro, 'dimension' => 'Ø22,2 × 1,5 × 210',
                'planned_start' => '07:00', 'planned_qty' => 1000, 'working_minutes' => 420, 'cutting_minutes' => 420, 'std_output' => 300, 'act_output' => 300, 'ok_qty' => $ok, 'note' => 'Lanjut PRO']],
        ];

        $this->actingAs($karu)->postJson('/forms/produksi', $payload(1, 800))->assertSuccessful();
        $first = ProductionForm::firstOrFail();

        // lebih dari sisa planning boleh (bahan dihabiskan, kelebihan masuk stok); sisa tidak pernah minus
        $this->actingAs($karu)->postJson('/forms/produksi', $payload(2, 400))->assertSuccessful();
        $row = $this->actingAs($karu)->getJson("/schedules/search?q=500000490001&date=$day")->json('rows.0');
        $this->assertSame([1200, 1000, 0], [$row['pro_ok'], $row['pro_plan'], $row['remaining']]);

        ScheduleProStatus::create(['order_no' => '500000490001', 'status' => 'selesai', 'user_id' => $this->supervisor()->id]);
        $this->actingAs($karu)->postJson('/forms/produksi', $payload(3, 10))->assertUnprocessable()
            ->assertJsonValidationErrors(['items.0.order_no' => 'PRO 500000490001 sudah Selesai']);
        $this->actingAs($karu)->putJson("/forms/produksi/{$first->id}", $payload(1, 700))->assertSuccessful(); // baris lama tetap bisa dikoreksi
    }

    public function test_imported_production_report_replaces_the_karu_rekapan_count_for_the_same_date_and_shift(): void
    {
        $karu = $this->karu();
        $spv = $this->supervisor();
        ProductionSchedule::create(['schedule_date' => '2026-12-01', 'machine_id' => $this->haven->id, 'area_id' => $this->area->id, 'order_no' => '500000480001', 'planned_qty' => 2000]);
        $this->formItem($karu, '2026-12-01', '500000480001', 300, shift: 1); // shift 1 belum diimport: angka sementara
        $this->formItem($karu, '2026-12-01', '500000480001', 200, shift: 2); // shift 2 sudah diimport: diganti angka import
        $report = fn (int $shift, string $pro, int $ok, int $reject = 0, int $nc = 0) => DB::table('production_reports')->insert([
            'production_date' => '2026-12-01', 'shift' => $shift, 'machine_id' => $this->haven->id, 'order_no' => $pro, 'ok_qty' => $ok, 'reject_qty' => $reject, 'nc_qty' => $nc,
        ]);
        $report(2, '500000480001', 250);
        $report(2, '500000489999', 10); // PRO lain di shift yang sama

        $row = $this->actingAs($karu)->getJson('/schedules/search?q=500000480001&date=2026-12-01')->json('rows.0');
        $this->assertSame(['proses', 550, 1450], [$row['status'], $row['pro_ok'], $row['fill_qty']]);

        $this->actingAs($spv)->get('/schedules?from=2026-12-01&to=2026-12-01&status=proses')->assertOk()
            ->assertSee('550')->assertSee('300 pcs masih dari Form Rekapan karu (sementara, menunggu import)');

        $report(1, '500000480001', 280, reject: 15, nc: 5); // shift 1 akhirnya diimport, reject & NC laporan ikut mengurangi sisa
        $row = $this->actingAs($karu)->getJson('/schedules/search?q=500000480001&date=2026-12-01')->json('rows.0');
        $this->assertSame([530, 550, 1450], [$row['pro_ok'], $row['pro_used'], $row['fill_qty']]);
        $this->actingAs($spv)->get('/schedules?from=2026-12-01&to=2026-12-01')->assertDontSee('masih dari Form Rekapan');
    }

    public function test_supervisor_exports_the_schedule_with_karu_actuals_in_the_template_layout(): void
    {
        $supervisor = $this->supervisor();
        $karu = $this->karu();
        $customer = Customer::create(['name' => 'RINNAI INDONESIA']);
        ProductionSchedule::create(['schedule_date' => '2026-12-01', 'machine_id' => $this->haven->id, 'area_id' => $this->area->id, 'customer_id' => $customer->id,
            'order_no' => '500000451683', 'material_code' => 'XCB11AOA0150+02100', 'diameter_mm' => '40/20', 'thickness_mm' => 1.5, 'length_mm' => 210,
            'start_at' => '2026-12-01 07:00', 'std_per_hour' => 1430, 'planned_qty' => 1000, 'daily_planned_qty' => 400]);
        ProductionSchedule::create(['schedule_date' => '2026-12-01', 'machine_id' => $this->haven->id, 'area_id' => $this->area->id, 'order_no' => '500000451684', 'planned_qty' => 500]);
        // dua shift mengisi PRO pertama (dijumlah); satu PRO di luar schedule hanya muncul di sheet INPUT KARU
        $item = function (int $shift, string $pro, array $values, array $problems = []) use ($karu) {
            $id = DB::table('production_form_items')->insertGetId([
                'production_form_id' => DB::table('production_forms')->insertGetId(['form_date' => '2026-12-01', 'shift' => $shift, 'area_id' => $this->area->id, 'user_id' => $karu->id]),
                'machine_id' => $this->haven->id, 'order_no' => $pro, ...$values,
            ]);
            foreach ($problems as [$kind, $minutes]) {
                DB::table('production_form_problems')->insert(['production_form_item_id' => $id, 'kind' => $kind, 'minutes' => $minutes]);
            }
        };
        $item(1, '500000451683', ['ok_qty' => 600, 'nc_qty' => 2, 'second_grade_qty' => 3, 'working_minutes' => 420], [['setup', 15], ['bongkar', 5], ['dt', 10]]);
        $item(2, '500000451683', ['ok_qty' => 400, 'working_minutes' => 300]);
        $item(3, '500000459999', ['ok_qty' => 50, 'working_minutes' => 60]);

        $this->actingAs($karu)->get('/schedules/export?from=2026-12-01')->assertForbidden();
        $this->actingAs($supervisor)->get('/schedules?from=2026-12-01&to=2026-12-01')->assertSee(route('schedules.export', ['from' => '2026-12-01', 'to' => '2026-12-01']));

        $response = $this->actingAs($supervisor)->get('/schedules/export?from=2026-12-01&to=2026-12-01')->assertOk()->assertDownload('schedule-actual_2026-12-01.xlsx');
        $path = tempnam(sys_get_temp_dir(), 'sch');
        file_put_contents($path, $response->streamedContent());
        $book = IOFactory::load($path);

        $data = $book->getSheetByName('DATA');
        // QTY PLANNING HARI di O, kolom sesudahnya bergeser satu dari template PPIC
        $this->assertSame(['TANGGAL', 'WORK CENTER', 'NO PRO', 'PLANNING PCS', 'QTY PLANNING HARI', 'PLANNING KG', 'PCS / JAM', 'TOTAL STD', 'OK', 'NG', 'JK', 'CT', 'SU', 'DT', 'INPUT KARU'],
            array_map(fn ($c) => $data->getCell($c.'6')->getValue(), ['B', 'F', 'G', 'N', 'O', 'P', 'V', 'W', 'AB', 'AD', 'AF', 'AG', 'AI', 'AJ', 'AK']));
        $row = fn (int $r, array $cols) => array_map(fn ($c) => $data->getCell($c.$r)->getCalculatedValue(), $cols);
        // PRO 1: OK 1000, NC 2, NG 3, JK 720, SU 20, DT 10 → CT 690; ACT/PLAN = 1005 / 1000
        $this->assertSame(['RINNAI INDONESIA', 'Haven', 'CUTP-501', '500000451683', '40/20', 1000, 400, 1000, 2, 3, 1005, 720, 690, 30, 20, 10, 'S1 Syarif, S2 Syarif'],
            $row(7, ['D', 'E', 'F', 'G', 'K', 'N', 'O', 'AB', 'AC', 'AD', 'AE', 'AF', 'AG', 'AH', 'AI', 'AJ', 'AK']));
        $this->assertEqualsWithDelta(1005 / 400, $data->getCell('Y7')->getCalculatedValue(), 0.0001, 'ACT/PLAN memakai QTY PLANNING HARI bila ada');
        $this->assertEqualsWithDelta(690 / 720, $data->getCell('AA7')->getCalculatedValue(), 0.0001);
        $this->assertEqualsWithDelta(1430 / 60 * 690, $data->getCell('W7')->getCalculatedValue(), 0.0001, 'TOTAL STD = PCS / JAM ÷ 60 × CT');
        // PRO 2 belum diisi karu: kolom actual kosong
        $this->assertSame(['500000451684', null, null, '', ''], $row(8, ['G', 'O', 'AB', 'AE', 'Y']));
        $this->assertSame([1500, 400], [(int) $data->getCell('N4')->getCalculatedValue(), (int) $data->getCell('O4')->getCalculatedValue()]);
        $this->assertSame('B6:AK8', $data->getAutoFilter()->getRange());

        $inputs = $book->getSheetByName('INPUT KARU');
        $this->assertSame([['500000451683', 'RINNAI INDONESIA', 600, 'Ya'], ['500000451683', 'RINNAI INDONESIA', 400, 'Ya'], ['500000459999', null, 50, 'Tidak']],
            array_map(fn ($r) => [$inputs->getCell("G{$r}")->getValue(), $inputs->getCell("H{$r}")->getValue(), $inputs->getCell("M{$r}")->getValue(), $inputs->getCell("V{$r}")->getValue()], [7, 8, 9]));
        $this->assertSame([420, 390, 20, 10], array_map(fn ($c) => $inputs->getCell($c.'7')->getValue(), ['Q', 'R', 'S', 'T']));

        $this->actingAs($supervisor)->from('/schedules')->get('/schedules/export?from=2026-01-01&to=2026-12-01')
            ->assertRedirect('/schedules')->assertSessionHas('error');
    }

    public function test_one_pro_can_only_be_scheduled_on_one_machine_per_day(): void
    {
        $spv = $this->supervisor();
        Machine::create(['code' => 'CUTP-502', 'type' => 'CUTP', 'area_id' => $this->area->id]);

        // file: PRO sama di 2 mesin pada tanggal yang sama ditolak seluruhnya
        $this->actingAs($spv)->post('/schedules/import', ['file' => $this->scheduleFile([
            $this->row(46357, 'CUTP-501', 500000451041, 'RINNAI', null, null, 1000),
            $this->row(46357, 'CUTP-502', 500000451041, 'RINNAI', null, null, 800),
        ])])->assertSessionHas('importErrors', ['PRO 500000451041 tanggal 01/12/2026 ada di 2 mesin: CUTP-501 (baris 4), CUTP-502 (baris 5). 1 PRO hanya boleh di 1 mesin per hari (kecuali CUTC-522 & CUTC-525, atau 2 mesin Swaging). Perbaiki di Excel, lalu import lagi.']);
        $this->assertSame(0, ProductionSchedule::count());

        // baris dobel (PRO, mesin & tanggal sama) dipakai sekali; hari berikutnya boleh lanjut di mesin lain
        $this->actingAs($spv)->post('/schedules/import', ['file' => $this->scheduleFile([
            $this->row(46357, 'CUTP-501', 500000451041, 'RINNAI', null, null, 1000),
            $this->row(46357, 'CUTP-501', 500000451042, 'RINNAI', null, null, 500),
            $this->row(46357, 'CUTP-501', 500000451041, 'RINNAI', null, null, 1000),
            $this->row(46358, 'CUTP-502', 500000451041, 'RINNAI', null, null, 300),
        ])])->assertSessionHas('success')->assertSessionHas('importWarnings', fn (array $w) => in_array(
            'Baris 6 dobel dengan baris 4 (PRO 500000451041, mesin CUTP-501, 01/12/2026): dipakai sekali saja, baris 6 diabaikan.', $w, true));
        $this->assertSame(1, ProductionSchedule::whereDate('schedule_date', '2026-12-01')->where('order_no', '500000451041')->count());
        $this->assertSame(3, ProductionSchedule::count());

        // tambah manual: mesin lain atau mesin yang sama di tanggal itu ditolak
        $other = Machine::where('code', 'CUTP-502')->value('id');
        $this->actingAs($spv)->post('/schedules', ['schedule_date' => '2026-12-01', 'machine_id' => $other, 'order_no' => '500000451041'])
            ->assertSessionHasErrors(['order_no' => 'PRO 500000451041 tanggal 01/12/2026 sudah dijadwalkan di mesin CUTP-501. 1 PRO hanya boleh di 1 mesin per hari (kecuali CUTC-522 & CUTC-525, atau 2 mesin Swaging). Bila mesinnya mau dipindah, edit baris yang sudah ada.']);
        $this->actingAs($spv)->post('/schedules', ['schedule_date' => '2026-12-01', 'machine_id' => $this->haven->id, 'order_no' => '500000451041'])
            ->assertSessionHasErrors(['order_no' => 'PRO 500000451041 di mesin CUTP-501 tanggal 01/12/2026 sudah ada di schedule. Edit baris yang sudah ada saja, jangan ditambah lagi.']);
        $this->assertSame(3, ProductionSchedule::count());

        // memindah mesin lewat Edit baris yang sudah ada tetap boleh
        $row = ProductionSchedule::whereDate('schedule_date', '2026-12-01')->where('order_no', '500000451041')->sole();
        $this->actingAs($spv)->put("/schedules/{$row->id}", ['schedule_date' => '2026-12-01', 'machine_id' => $other, 'order_no' => '500000451041'])->assertSessionHasNoErrors();
        $this->assertSame($other, $row->fresh()->machine_id);
    }

    public function test_karu_cannot_put_one_pro_on_two_machines_in_a_day(): void
    {
        $karu = $this->karu();
        $other = Machine::create(['code' => 'CUTP-502', 'type' => 'CUTP', 'area_id' => $this->area->id]);
        $day = now()->toDateString();
        ProductionSchedule::create(['schedule_date' => $day, 'machine_id' => $this->haven->id, 'area_id' => $this->area->id, 'order_no' => '500000491001', 'planned_qty' => 1000]);
        $item = fn (Machine $machine, string $pro) => ['machine_type' => 'umum', 'machine_id' => $machine->id, 'order_no' => $pro, 'dimension' => 'Ø22,2 × 1,5 × 210',
            'planned_start' => '07:00', 'planned_qty' => 1000, 'working_minutes' => 420, 'cutting_minutes' => 420, 'std_output' => 300, 'act_output' => 300, 'ok_qty' => 100, 'note' => 'Lancar'];
        $payload = fn (int $shift, array $items) => ['form_date' => $day, 'shift' => $shift, 'area_id' => $this->area->id, 'operator_name' => 'Operator', 'items' => $items];

        // beda dengan mesin di schedule hari itu
        $this->actingAs($karu)->postJson('/forms/produksi', $payload(1, [$item($other, '500000491001')]))->assertStatus(422)
            ->assertJsonValidationErrors(['items.0.machine_id' => 'Di schedule hari ini PRO 500000491001 ada di mesin CUTP-501, bukan CUTP-502. Pilih mesin sesuai schedule. Bila mesinnya memang pindah, minta admin ubah schedule dulu.']);
        // dua mesin dalam satu form
        $this->actingAs($karu)->postJson('/forms/produksi', $payload(1, [$item($this->haven, '500000491002'), $item($other, '500000491002')]))->assertStatus(422)
            ->assertJsonValidationErrors(['items.1.machine_id' => 'PRO 500000491002 sudah dipakai di mesin CUTP-501 pada form ini. 1 PRO hanya boleh di 1 mesin (kecuali CUTC-522 & CUTC-525, atau 2 mesin Swaging), pilih mesin CUTP-501 atau cek lagi No. PRO-nya.']);
        // PRO di luar schedule: shift lain hari yang sama harus di mesin yang sama
        $this->actingAs($karu)->postJson('/forms/produksi', $payload(1, [$item($this->haven, '500000491001'), $item($this->haven, '500000491002')]))->assertSuccessful();
        $this->actingAs($karu)->postJson('/forms/produksi', $payload(2, [$item($other, '500000491002')]))->assertStatus(422)
            ->assertJsonValidationErrors(['items.0.machine_id' => 'PRO 500000491002 hari ini sudah diinput di mesin CUTP-501 (shift 1, Syarif). 1 PRO hanya boleh di 1 mesin per hari (kecuali CUTC-522 & CUTC-525, atau 2 mesin Swaging), pilih mesin CUTP-501 atau cek lagi No. PRO-nya.']);
        $this->actingAs($karu)->postJson('/forms/produksi', $payload(2, [$item($this->haven, '500000491002')]))->assertSuccessful();

        // form lama yang sudah terlanjur di mesin lain tetap bisa diedit selama mesin & PRO-nya tidak diganti
        $old = ProductionForm::create(['form_date' => $day, 'shift' => 3, 'area_id' => $this->area->id, 'user_id' => $karu->id, 'created_by' => $karu->id]);
        $old->items()->create(['machine_id' => $other->id, 'machine_type' => 'umum', 'order_no' => '500000491002']);
        $this->actingAs($karu)->putJson("/forms/produksi/{$old->id}", $payload(3, [$item($other, '500000491002')]))->assertSuccessful();
    }

    public function test_cutc_522_with_525_and_two_swaging_machines_may_share_one_pro_per_day(): void
    {
        $spv = $this->supervisor();
        foreach (['CUTC-521', 'CUTC-522', 'CUTC-525'] as $code) {
            Machine::create(['code' => $code, 'type' => 'CUTC', 'area_id' => $this->area->id]);
        }
        foreach (['EXSW-501', 'EXSW-502', 'EXSW-503'] as $code) {
            Machine::create(['code' => $code, 'type' => 'EXSW', 'area_id' => $this->area->id]);
        }

        // 3 mesin Swaging atau CUTC-521 + CUTC-522 tetap ditolak
        $this->actingAs($spv)->post('/schedules/import', ['file' => $this->scheduleFile([
            $this->row(46357, 'EXSW-501', 500000452028, 'RINNAI', null, null, 100),
            $this->row(46357, 'EXSW-502', 500000452028, 'RINNAI', null, null, 100),
            $this->row(46357, 'EXSW-503', 500000452028, 'RINNAI', null, null, 100),
            $this->row(46357, 'CUTC-521', 500000454003, 'RINNAI', null, null, 2000),
            $this->row(46357, 'CUTC-522', 500000454003, 'RINNAI', null, null, 2000),
        ])])->assertSessionHas('importErrors', fn (array $errors) => count($errors) === 2
            && str_starts_with($errors[0], 'PRO 500000452028 tanggal 01/12/2026 ada di 3 mesin')
            && str_starts_with($errors[1], 'PRO 500000454003 tanggal 01/12/2026 ada di 2 mesin: CUTC-521'));
        $this->assertSame(0, ProductionSchedule::count());

        // CUTC-522 + CUTC-525 dan 2 mesin Swaging boleh; baris dobel di mesin yang sama tetap dipakai sekali
        $this->actingAs($spv)->post('/schedules/import', ['file' => $this->scheduleFile([
            $this->row(46357, 'CUTC-522', 500000454003, 'RINNAI', null, null, 2000),
            $this->row(46357, 'CUTC-525', 500000454003, 'RINNAI', null, null, 1500),
            $this->row(46357, 'CUTC-525', 500000454003, 'RINNAI', null, null, 1500),
            $this->row(46357, 'EXSW-501', 500000452028, 'RINNAI', null, null, 100),
            $this->row(46357, 'EXSW-503', 500000452028, 'RINNAI', null, null, 80),
        ])])->assertSessionHas('success')->assertSessionHas('importWarnings', fn (array $w) => in_array(
            'Baris 6 dobel dengan baris 5 (PRO 500000454003, mesin CUTC-525, 01/12/2026): dipakai sekali saja, baris 6 diabaikan.', $w, true));
        $this->assertSame([1500, 2000], ProductionSchedule::where('order_no', '500000454003')->orderBy('planned_qty')->pluck('planned_qty')->all());
        $this->assertSame(2, ProductionSchedule::where('order_no', '500000452028')->count());

        // tambah manual: mesin Swaging ketiga dan CUTC-521 ditolak
        $id = fn (string $code) => Machine::where('code', $code)->value('id');
        $this->actingAs($spv)->post('/schedules', ['schedule_date' => '2026-12-01', 'machine_id' => $id('EXSW-502'), 'order_no' => '500000452028'])
            ->assertSessionHasErrors('order_no');
        $this->actingAs($spv)->post('/schedules', ['schedule_date' => '2026-12-01', 'machine_id' => $id('CUTC-521'), 'order_no' => '500000454003'])
            ->assertSessionHasErrors('order_no');
        // PRO di CUTC-522 saja boleh ditambah di CUTC-525
        $this->actingAs($spv)->post('/schedules/import', ['file' => $this->scheduleFile([
            $this->row(46358, 'CUTC-522', 500000454391, 'RINNAI', null, null, 3990),
        ])])->assertSessionHas('success');
        $this->actingAs($spv)->post('/schedules', ['schedule_date' => '2026-12-02', 'machine_id' => $id('CUTC-525'), 'order_no' => '500000454391'])
            ->assertSessionHasNoErrors();
        $this->assertSame(2, ProductionSchedule::where('order_no', '500000454391')->count());
    }

    public function test_karu_may_put_one_pro_on_cutc_522_and_525_but_not_on_another_machine(): void
    {
        $karu = $this->karu();
        $cutc = collect(['CUTC-521', 'CUTC-522', 'CUTC-525'])->mapWithKeys(fn ($code) => [$code => Machine::create(['code' => $code, 'type' => 'CUTC', 'area_id' => $this->area->id])]);
        $day = now()->toDateString();
        ProductionSchedule::create(['schedule_date' => $day, 'machine_id' => $cutc['CUTC-522']->id, 'area_id' => $this->area->id, 'order_no' => '500000454391', 'planned_qty' => 3990]);
        $item = fn (Machine $machine, string $pro) => ['machine_type' => 'umum', 'machine_id' => $machine->id, 'order_no' => $pro, 'dimension' => 'Ø22,2 × 1,5 × 210',
            'planned_start' => '07:00', 'planned_qty' => 1000, 'working_minutes' => 420, 'cutting_minutes' => 420, 'std_output' => 300, 'act_output' => 300, 'ok_qty' => 100, 'note' => 'Lancar'];
        $payload = fn (int $shift, array $items) => ['form_date' => $day, 'shift' => $shift, 'area_id' => $this->area->id, 'operator_name' => 'Operator', 'items' => $items];

        // schedule hanya di CUTC-522: CUTC-525 boleh ikut, dalam satu form maupun di shift lain
        $this->actingAs($karu)->postJson('/forms/produksi', $payload(1, [$item($cutc['CUTC-522'], '500000454391'), $item($cutc['CUTC-525'], '500000454391')]))->assertSuccessful();
        $this->actingAs($karu)->postJson('/forms/produksi', $payload(2, [$item($cutc['CUTC-525'], '500000454391')]))->assertSuccessful();
        // mesin ketiga ditolak
        $this->actingAs($karu)->postJson('/forms/produksi', $payload(3, [$item($cutc['CUTC-521'], '500000454391')]))->assertStatus(422)
            ->assertJsonValidationErrors(['items.0.machine_id']);
    }

    public function test_pro_typed_by_karu_outside_the_schedule_is_marked_manual(): void
    {
        $karu = $this->karu();
        $day = now()->toDateString();
        ProductionSchedule::create(['schedule_date' => $day, 'machine_id' => $this->haven->id, 'area_id' => $this->area->id, 'order_no' => '500000491001', 'planned_qty' => 1000]);
        $item = fn (string $pro) => ['machine_type' => 'umum', 'machine_id' => $this->haven->id, 'order_no' => $pro, 'dimension' => 'Ø22,2 × 1,5 × 210',
            'planned_start' => '07:00', 'planned_qty' => 1000, 'working_minutes' => 420, 'cutting_minutes' => 420, 'std_output' => 300, 'act_output' => 300, 'ok_qty' => 100, 'note' => 'Lancar'];
        $payload = fn (array $items) => ['form_date' => $day, 'shift' => 1, 'area_id' => $this->area->id, 'operator_name' => 'Operator', 'items' => $items];
        $flags = fn (ProductionForm $form) => $form->items()->orderBy('sort')->pluck('pro_manual', 'order_no')->all();

        $this->actingAs($karu)->postJson('/forms/produksi', $payload([$item('500000491001'), $item('500000491003')]))->assertSuccessful();
        $form = ProductionForm::latest('id')->first();
        $this->assertSame(['500000491001' => false, '500000491003' => true], $flags($form));
        $this->actingAs($karu)->get("/forms/produksi/{$form->id}")->assertOk()->assertSee('PRO manual');

        // jadwal PRO 491003 menyusul diimport: baris lama tetap tercatat manual, PRO baru yang sudah ada di jadwal tidak
        ProductionSchedule::create(['schedule_date' => $day, 'machine_id' => $this->haven->id, 'area_id' => $this->area->id, 'order_no' => '500000491003', 'planned_qty' => 500]);
        ProductionSchedule::create(['schedule_date' => $day, 'machine_id' => $this->haven->id, 'area_id' => $this->area->id, 'order_no' => '500000491004', 'planned_qty' => 500]);
        $this->actingAs($karu)->putJson("/forms/produksi/{$form->id}", $payload([$item('500000491001'), $item('500000491003'), $item('500000491004')]))->assertSuccessful();
        $this->assertSame(['500000491001' => false, '500000491003' => true, '500000491004' => false], $flags($form));
    }

    private function formItem(User $karu, string $date, string $pro, int $ok, int $shift = 1): void
    {
        DB::table('production_form_items')->insert([
            'production_form_id' => DB::table('production_forms')->insertGetId(['form_date' => $date, 'shift' => $shift, 'area_id' => $this->area->id, 'user_id' => $karu->id]),
            'machine_id' => $this->haven->id, 'order_no' => $pro, 'ok_qty' => $ok,
        ]);
    }
}
