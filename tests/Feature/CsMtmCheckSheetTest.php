<?php

namespace Tests\Feature;

use App\Models\Area;
use App\Models\EvaluationCheck;
use App\Models\EvaluationForm;
use App\Models\FormOption;
use App\Models\Machine;
use App\Models\User;
use App\Services\CsMtmSheet;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Tests\TestCase;
use ZipArchive;

class CsMtmCheckSheetTest extends TestCase
{
    use RefreshDatabase;

    private Machine $exsw;

    private Machine $cutp;

    private Area $area;

    private User $karu;

    protected function setUp(): void
    {
        parent::setUp();
        $this->area = Area::create(['name' => 'Area 03']);
        $this->exsw = Machine::create(['code' => 'EXSW-501', 'type' => 'EXSW', 'area_id' => $this->area->id]);
        $this->cutp = Machine::create(['code' => 'CUTP-506', 'type' => 'CUTP', 'area_id' => $this->area->id]);
        FormOption::create(['group' => 'compliance', 'label' => FormOption::VISUAL_PIPE, 'sort' => 1]);
        FormOption::create(['group' => 'visual', 'label' => 'OK']);
        FormOption::create(['group' => 'jig', 'label' => 'JIG Panjang']);
        $this->karu = User::create(['name' => 'Karu Satu', 'username' => 'karu1', 'password' => 'rahasia123', 'role' => 'karu', 'is_active' => true]);
    }

    /** Check sheet lengkap: semua titik tepat di batas bawah (atau atas) toleransi, kecuali yang di-override. */
    private function sheet(array $overrides = []): array
    {
        $dimension = [];
        foreach (CsMtmSheet::rows() as $row) {
            $dimension[$row['key']] = ['values' => [str_replace('.', ',', (string) ($row['min'] ?? $row['max']))]];
        }

        return array_replace_recursive(['dimension' => $dimension, 'appearance' => ['11' => 'OK', '12' => null]], $overrides);
    }

    private function check(Machine $machine, array $overrides = []): array
    {
        $photo = DB::table('attachments')->insertGetId(['user_id' => $this->karu->id, 'path' => 'x.jpg', 'created_at' => now(), 'updated_at' => now()]);

        return array_merge([
            'check_time' => '10:00', 'machine_id' => $machine->id, 'customer' => 'SPINDO', 'dimension' => 'Ø26,5 × 292',
            'jig_option_ids' => [FormOption::where('group', 'jig')->value('id')], 'visual_option_id' => FormOption::where('group', 'visual')->value('id'),
            'compliance_option_ids' => [FormOption::visualPipeId()], 'pipe_attachments' => [$photo],
            'actual_cutting' => 100, 'problem' => 'Tidak ada',
        ], $overrides);
    }

    private function postForm(array $checks)
    {
        return $this->actingAs($this->karu)->postJson('/forms/evaluasi', [
            'form_date' => '2026-12-13', 'operator_name' => 'Budi', 'shift' => 1, 'area_id' => $this->area->id, 'checks' => $checks,
        ]);
    }

    public function test_exsw_check_requires_one_measurement_per_point_of_items_1_to_10_instead_of_d1_to_p3(): void
    {
        $this->postForm([$this->check($this->exsw)])->assertStatus(422)
            ->assertJsonValidationErrors(['checks.0.check_sheet' => 'Check sheet CS MTM wajib diisi untuk mesin EXSW.'])
            ->assertJsonMissingValidationErrors(['checks.0.d1', 'checks.0.p1']);

        $this->postForm([$this->check($this->exsw, ['check_sheet' => $this->sheet([
            'dimension' => [
                '1ac' => ['values' => ['']],
                '7b' => ['values' => [0 => '5,4,1']],
                '10' => ['values' => ['-0,1']],
                '6a' => ['judge' => 'BAGUS'],
            ],
            'appearance' => ['13' => 'Lumayan'],
        ])])])->assertStatus(422)->assertJsonValidationErrors([
            'checks.0.check_sheet.dimension.1ac.values.0' => '1 OD Swaging a-c wajib diisi.',
            'checks.0.check_sheet.dimension.7b.values.0',
            'checks.0.check_sheet.dimension.10.values.0',
            'checks.0.check_sheet.appearance.13',
        ])->assertJsonMissingValidationErrors(['checks.0.check_sheet.dimension.6a.judge', 'checks.0.check_sheet.dimension.1bd.values.0', 'checks.0.check_sheet.dimension.1ac.values.1', 'checks.0.check_sheet.appearance.12']);

        // mesin lain tetap wajib D1–P1 dan tidak menyimpan check sheet
        $this->postForm([$this->check($this->cutp, ['check_sheet' => $this->sheet()])])->assertStatus(422)
            ->assertJsonValidationErrors(['checks.0.d1' => 'D1 wajib diisi.', 'checks.0.ib_height_mm' => 'Tinggi IB wajib diisi.', 'checks.0.p1' => 'P1 wajib diisi.']);

        $this->postForm([
            $this->check($this->exsw, ['d1' => '10', 'check_sheet' => $this->sheet(['dimension' => ['1ac' => ['values' => ['26,45']], '7a' => ['values' => ['5,39']]], 'appearance' => ['12' => 'NG']])]),
            $this->check($this->cutp, ['d1' => 10, 'd2' => 10, 'd3' => 10, 'd4' => 10, 'thickness_mm' => 1.3, 'ib_height_mm' => 0.2, 'p1' => 862, 'check_sheet' => $this->sheet()]),
        ])->assertOk();

        [$cs, $plain] = EvaluationForm::sole()->checks->all();
        $this->assertEquals([26.45], $cs->check_sheet['dimension']['1ac']['values']);
        $this->assertSame(['7 Tebal Area Swaging a', '12 Rust'], CsMtmSheet::ngPoints($cs->check_sheet));
        $this->assertNull($cs->d1, 'kolom D1–P3 tidak dipakai mesin EXSW');
        $this->assertNull($plain->check_sheet);
        // baris EXSW hanya jam, customer, size + check sheet: jig, visual, kepatuhan, actual cutting, problem & foto tidak disimpan
        $this->assertNull($cs->actual_cutting);
        $this->assertNull($cs->problem);
        $this->assertNull($cs->visual_option_id);
        $this->assertCount(0, $cs->jigs);
        $this->assertCount(0, $cs->compliances);
        $this->assertCount(0, $cs->pipePhotos);

        $this->actingAs($this->karu)->get(route('forms.evaluation.show', $cs->form))->assertOk()
            ->assertSee('Check sheet CS MTM · 2 NG')->assertSee('NG: 7 Tebal Area Swaging a, 12 Rust');
        $this->actingAs($this->karu)->get(route('forms.evaluation.edit', $cs->form))->assertOk()->assertSee('26.45');
    }

    public function test_judge_is_set_automatically_from_the_tolerance_limits_ignoring_the_submitted_judge(): void
    {
        $this->postForm([$this->check($this->exsw, ['check_sheet' => $this->sheet(['dimension' => [
            '1ac' => ['values' => ['27'], 'judge' => 'NG'],
            '1bd' => ['values' => ['27,01'], 'judge' => 'OK'],
            '2ac' => ['values' => ['31,74']],
            '6b' => ['values' => ['1000']],
            '7a' => ['values' => ['5,39']],
            '9' => ['values' => ['0']],
            '10' => ['values' => ['0,26']],
        ]])])])->assertOk();

        $dimension = EvaluationCheck::sole()->check_sheet['dimension'];
        $this->assertSame('OK', $dimension['1ac']['judge'], 'tepat di batas atas tetap OK');
        $this->assertSame('NG', $dimension['1bd']['judge'], 'melebihi batas atas');
        $this->assertSame('NG', $dimension['2ac']['judge'], 'kurang dari batas bawah');
        $this->assertSame('OK', $dimension['6b']['judge'], 'item Min tanpa batas atas');
        $this->assertSame('NG', $dimension['7a']['judge'], 'kurang dari Min');
        $this->assertSame('OK', $dimension['9']['judge'], 'item Max tanpa batas bawah');
        $this->assertSame('NG', $dimension['10']['judge'], 'melebihi Max');
        $this->assertSame('OK', $dimension['3ac']['judge']);
    }

    public function test_supervisor_exports_one_template_sheet_per_exsw_check_with_drawings_kept(): void
    {
        $this->postForm([
            $this->check($this->exsw, ['check_sheet' => $this->sheet(['dimension' => ['1ac' => ['values' => ['26,3']], '1bd' => ['values' => ['27,01']]]])]),
            $this->check($this->cutp, ['d1' => 10, 'd2' => 10, 'd3' => 10, 'd4' => 10, 'thickness_mm' => 1.3, 'ib_height_mm' => 0.2, 'p1' => 862]),
            $this->check($this->exsw, ['check_time' => '13:15', 'check_sheet' => $this->sheet()]),
        ])->assertOk();
        $form = EvaluationForm::sole();
        $url = route('forms.evaluation.area-cs-export', ['2026-12-13', $this->area->id]);

        $this->actingAs($this->karu)->get($url)->assertForbidden();
        $admin = User::create(['name' => 'Admin', 'username' => 'adm', 'password' => 'rahasia123', 'role' => 'produksi', 'is_active' => true]);
        $this->actingAs($admin)->get(route('forms.evaluation.area', ['2026-12-13', $this->area->id]))->assertOk()->assertSee($url);
        $file = $this->actingAs($admin)->get($url)->assertOk()->assertDownload('CS-MTM_2026-12-13_Area-03.xlsx')->getFile()->getPathname();

        $zip = new ZipArchive;
        $this->assertTrue($zip->open($file));
        $this->assertStringContainsString('t : 5,3 mm', $zip->getFromName('xl/drawings/drawing2.xml'), 'kotak tebal & gambar skema ikut tiap lembar');
        $this->assertNotFalse($zip->getFromName('xl/embeddings/oleObject2.bin'));
        $this->assertFalse($zip->getFromName('xl/worksheets/sheet3.xml'), 'hanya pengecekan EXSW yang menjadi lembar');
        $zip->close();

        $book = IOFactory::load($file);
        $this->assertSame(['EXSW-501 13-12 10.00', 'EXSW-501 13-12 13.15'], $book->getSheetNames());
        $this->assertSame('B1:Z47', $book->getSheet(1)->getPageSetup()->getPrintArea(), 'area cetak template ikut di tiap lembar');
        $ws = $book->getSheet(0);
        $this->assertSame('Date: 13/12/2026', (string) $ws->getCell('P4')->getValue());
        $this->assertSame('STEM, STEERING K0JA', (string) $ws->getCell('G5')->getValue());
        $this->assertEquals(26.3, $ws->getCell('P8')->getValue(), 'satu hasil ukur di kolom "1"');
        $this->assertNull($ws->getCell('Q8')->getValue(), 'kolom 2–5 kertas dibiarkan kosong');
        $this->assertSame('OK', (string) $ws->getCell('U8')->getValue());
        $this->assertSame('NG', (string) $ws->getCell('U9')->getValue());
        $this->assertSame('OK', (string) $ws->getCell('U32')->getValue(), 'item 10');
        $this->assertSame('OK', (string) $ws->getCell('U35')->getValue(), 'appearance 11');
        $this->assertNull($ws->getCell('U36')->getValue(), 'appearance kosong tetap kosong');
        $this->assertStringContainsString('EXSW-501 · jam 10:00 · Shift 1 · Karu: Karu Satu', (string) $ws->getCell('J41')->getValue());
        $this->assertSame('Panjang Expand', (string) $ws->getCell('K14')->getValue(), 'isi template tidak berubah');

        $this->actingAs($admin)->get(route('forms.evaluation.cs-export', $form))->assertOk()->assertDownload();
        EvaluationCheck::whereNotNull('check_sheet')->update(['check_sheet' => null]);
        $this->actingAs($admin)->get($url)->assertNotFound();
    }

    public function test_exsw_row_needs_no_jig_visual_compliance_cutting_or_problem(): void
    {
        $this->postForm([$this->check($this->exsw, [
            'check_sheet' => $this->sheet(), 'jig_option_ids' => [], 'visual_option_id' => null, 'compliance_option_ids' => [], 'pipe_attachments' => [],
            'actual_cutting' => null, 'problem' => null,
        ])])->assertOk();

        // mesin biasa tetap wajib
        $this->postForm([$this->check($this->cutp, ['d1' => 10, 'd2' => 10, 'd3' => 10, 'd4' => 10, 'thickness_mm' => 1.3, 'ib_height_mm' => 0.2, 'p1' => 862, 'actual_cutting' => null, 'problem' => null])])
            ->assertStatus(422)->assertJsonValidationErrors(['checks.0.actual_cutting' => 'Actual cutting wajib diisi.', 'checks.0.problem' => 'Problem / keterangan wajib diisi.']);
    }

    public function test_machine_must_belong_to_the_selected_area_except_an_unchanged_old_check(): void
    {
        $other = Machine::create(['code' => 'CUTP-503', 'type' => 'CUTP', 'area_id' => Area::create(['name' => 'Area 01'])->id]);
        $plain = fn (Machine $m, array $o = []) => $this->check($m, ['d1' => 10, 'd2' => 10, 'd3' => 10, 'd4' => 10, 'thickness_mm' => 1.3, 'ib_height_mm' => 0.2, 'p1' => 862] + $o);

        $this->postForm([$plain($other)])->assertStatus(422)
            ->assertJsonValidationErrors(['checks.0.machine_id' => 'Mesin CUTP-503 bukan mesin di area yang dipilih.']);

        // data lama (sebelum aturan area) tetap bisa diedit selama mesinnya tidak diganti
        $this->postForm([$plain($this->cutp)])->assertOk();
        $form = EvaluationForm::sole();
        $old = $form->checks->first();
        $old->update(['machine_id' => $other->id]);
        $edit = fn (Machine $m) => $this->actingAs($this->karu)->putJson(route('forms.evaluation.update', $form), [
            'form_date' => '2026-12-13', 'operator_name' => 'Budi', 'shift' => 1, 'area_id' => $this->area->id, 'checks' => [$plain($m, ['id' => $old->id])],
        ]);
        $edit($other)->assertOk();
        $this->assertSame($other->id, $old->fresh()->machine_id);
    }
}
