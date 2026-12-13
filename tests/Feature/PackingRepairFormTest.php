<?php

namespace Tests\Feature;

use App\Models\FormOption;
use App\Models\PackingCheck;
use App\Models\PackingForm;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use Tests\TestCase;

class PackingRepairFormTest extends TestCase
{
    use RefreshDatabase;

    private function user(string $username, string $role = 'karu'): User
    {
        return User::create(['name' => ucfirst($username), 'username' => $username, 'password' => 'rahasia123', 'role' => $role, 'is_active' => true]);
    }

    private function option(string $group, string $label): int
    {
        return FormOption::where('group', $group)->where('label', $label)->value('id');
    }

    /** @return array<string, mixed> */
    private function check(array $override = []): array
    {
        return $override + [
            'check_time' => '09:15', 'manpower' => ['Agus'], 'order_no' => '408894', 'customer' => 'RINNAI INDONESIA', 'dimension' => 'Ø10 × 1,3 × 862',
            'od_mm' => '10,02', 'thickness_mm' => '1,3', 'ib_height_mm' => null, 'l1' => '862,12', 'l2' => '862,1', 'l3' => 862, 'output_qty' => 500,
            'packaging_option_id' => $this->option('packaging', 'Steelbox'), 'packaging_ok' => true, 'packing_type_ids' => [$this->option('packing_type', 'Packing Inline')],
            'ik_ok' => true, 'ps_ok' => false,
            'compliance_option_ids' => [$this->option('packing_compliance', 'Penggunaan APD')], 'problem' => 'Label miring',
        ];
    }

    /** @return array<string, mixed> */
    private function repairCheck(array $override = []): array
    {
        return $this->check($override + [
            'packaging_option_id' => null, 'packaging_ok' => null, 'packing_type_ids' => [], 'ik_ok' => null, 'ps_ok' => null,
            'ncr_no' => 'NCR-031', 'defect' => 'karat luar', 'tool_ids' => [$this->option('repair_tool', 'Gerinda')],
            'department_ids' => [$this->option('repair_department', 'Tubing')],
            'compliance_option_ids' => [$this->option('repair_compliance', 'Instruksi kerja')],
        ]);
    }

    /**
     * Setiap baris otomatis diberi "Pengecekan visual pipa" (wajib) + foto baru milik karu yang sedang login,
     * kecuali barisnya kosong atau sudah menentukan pipe_attachments sendiri. Baris repair dikenali dari ncr_no.
     *
     * @return array<string, mixed>
     */
    private function payload(array $checks, array $header = []): array
    {
        $user = auth()->user();
        $checks = array_map(function ($c) use ($user) {
            if (! is_array($c) || ! $c || array_key_exists('pipe_attachments', $c)) {
                return $c;
            }
            $pipe = $this->option(array_key_exists('ncr_no', $c) ? 'repair_compliance' : 'packing_compliance', FormOption::VISUAL_PIPE);
            $c['compliance_option_ids'] = array_values(array_unique([...($c['compliance_option_ids'] ?? []), $pipe]));
            $c['pipe_attachments'] = $user ? [DB::table('attachments')->insertGetId(['user_id' => $user->id, 'path' => 'pipa.jpg', 'created_at' => now(), 'updated_at' => now()])] : [];

            return $c;
        }, $checks);

        return $header + ['form_date' => now()->toDateString(), 'batch' => '5262801-00', 'shift' => 1, 'packing_area' => 'eksisting', 'checks' => $checks];
    }

    private function sheetFrom(TestResponse $response): Worksheet
    {
        $tmp = tempnam(sys_get_temp_dir(), 'pp14').'.xlsx';
        file_put_contents($tmp, $response->streamedContent());

        return IOFactory::load($tmp)->getSheet(0);
    }

    public function test_karu_fills_packing_form_with_required_fields_and_sees_it_on_the_day_page(): void
    {
        $karu = $this->user('ka044');
        $date = now()->toDateString();

        $this->actingAs($karu)->get(route('forms.packing.create', ['packing', 'date' => $date, 'area' => 'eksisting']))->assertOk()
            ->assertSee('Jenis packaging')->assertSee('Area packing');

        $this->actingAs($karu)->postJson('/forms/packing/packing', $this->payload([[]], ['packing_area' => null]))
            ->assertStatus(422)->assertJsonValidationErrors([
                'packing_area', 'checks.0.check_time', 'checks.0.manpower', 'checks.0.order_no', 'checks.0.customer', 'checks.0.dimension',
                'checks.0.od_mm', 'checks.0.thickness_mm', 'checks.0.l1', 'checks.0.output_qty', 'checks.0.ik_ok', 'checks.0.ps_ok', 'checks.0.problem',
            ])->assertJsonMissingValidationErrors(['checks.0.ib_height_mm', 'checks.0.attachments']);

        // packing: 1 MP, jenis packaging & jenis packing wajib, Ln maks 2 angka di belakang koma
        $this->actingAs($karu)->postJson('/forms/packing/packing', $this->payload([$this->check([
            'manpower' => ['Agus', 'Budi'], 'packaging_option_id' => null, 'packing_type_ids' => [], 'l1' => '862,123',
        ])]))->assertStatus(422)->assertJsonValidationErrors(['checks.0.manpower', 'checks.0.l1']);
        $this->actingAs($karu)->postJson('/forms/packing/packing', $this->payload([$this->check(['packaging_ok' => null])]))
            ->assertStatus(422)->assertJsonValidationErrors('checks.0.packaging_ok');
        $this->actingAs($karu)->postJson('/forms/packing/packing', $this->payload([$this->check(['packaging_option_id' => null, 'packing_type_ids' => []])]))
            ->assertStatus(422)->assertJsonValidationErrors(['checks.0.packaging_option_id', 'checks.0.packing_type_ids']);

        $this->actingAs($karu)->postJson('/forms/packing/packing', $this->payload([$this->check(['packaging_ok' => false])]))->assertOk()
            ->assertJsonPath('redirect', route('forms.packing.sheet', ['packing', $date]));

        $check = PackingCheck::sole();
        $this->assertSame('packing', $check->form->kind);
        $this->assertSame('09:15', substr($check->check_time, 0, 5));
        $this->assertEquals([10.02, 862.12, 862.1, 862.0], [(float) $check->od_mm, (float) $check->l1, (float) $check->l2, (float) $check->l3]);
        $this->assertNull($check->ib_height_mm, 'Tinggi IB boleh kosong');
        $this->assertSame('Packing Inline', $check->packingTypeText());
        $this->assertSame('Penggunaan APD, Pengecekan visual pipa', $check->complianceText());
        $this->assertFalse($check->packaging_ok, 'Kondisi packaging NG');
        $this->assertTrue($check->hasNonconformity());
        $this->assertTrue($check->ik_ok);
        $this->assertFalse($check->ps_ok);

        $this->actingAs($karu)->get(route('forms.evaluation.day', $date))->assertOk()
            ->assertSee(route('forms.packing.sheet', ['packing', $date]))->assertSee('1 pengecekan')->assertDontSee('Segera hadir')
            ->assertSee('09:15 WIB');
        $this->actingAs($karu)->get(route('forms.evaluation.index'))->assertOk()->assertSee(route('forms.evaluation.day', $date));
        // lembar: semua area, bisa disaring per area packing
        $this->actingAs($karu)->get(route('forms.packing.sheet', ['packing', $date]))->assertOk()
            ->assertSee('408894')->assertSee('Kondisi NG')->assertSee('Tidak sesuai')->assertSee('Kesesuaian proses')->assertSee('Eksisting')->assertDontSee('Export Excel')
            ->assertSee('09:15 WIB');
        $this->actingAs($karu)->get(route('forms.packing.sheet', ['packing', $date, 'eksisting']))->assertOk()->assertSee('408894');
        $this->actingAs($karu)->get(route('forms.packing.sheet', ['packing', $date, 'ekspansi']))->assertOk()->assertDontSee('408894')
            ->assertDontSee('09:15 WIB');
    }

    public function test_packing_and_repair_ask_for_batch_instead_of_operator_name(): void
    {
        $karu = $this->user('ka044');
        $date = now()->toDateString();

        $this->actingAs($karu)->get(route('forms.packing.create', ['repair', 'date' => $date]))->assertOk()
            ->assertSee('Batch *')->assertDontSee('Nama operator *');
        $this->actingAs($karu)->postJson('/forms/packing/packing', $this->payload([$this->check()], ['batch' => ' ']))
            ->assertStatus(422)->assertJsonValidationErrors(['batch' => 'Batch wajib diisi.'])->assertJsonMissingValidationErrors('operator_name');
        $this->actingAs($karu)->postJson('/forms/packing/packing', $this->payload([$this->check()], ['batch' => '<b>1</b>']))
            ->assertStatus(422)->assertJsonValidationErrors('batch');

        $this->actingAs($karu)->postJson('/forms/packing/packing', $this->payload([$this->check()], ['batch' => ' 5262801-00 ']))->assertOk();
        $form = PackingCheck::sole()->form;
        $this->assertSame('5262801-00', $form->batch);
        $this->actingAs($karu)->get(route('forms.packing.sheet', ['packing', $date]))->assertOk()->assertSee('Batch: 5262801-00');
        $this->actingAs($karu)->get(route('forms.packing.edit', $form))->assertOk()->assertSee('5262801-00');

        // form lama yang terisi nama operator (sebelum ada Batch) tetap menampilkannya, dan tidak hilang saat diedit
        $form->update(['operator_name' => 'Slamet']);
        $this->actingAs($karu)->putJson(route('forms.packing.update', $form), $this->payload([$this->check()], ['batch' => '5262801-01']))->assertOk();
        $this->assertSame(['5262801-01', 'Slamet'], [$form->fresh()->batch, $form->fresh()->operator_name]);
        $this->actingAs($karu)->get(route('forms.packing.sheet', ['packing', $date]))->assertOk()
            ->assertSee('Batch: 5262801-01')->assertSee('Operator: Slamet');
    }

    public function test_repair_allows_up_to_six_manpower_without_packaging_ib_or_ik_ps(): void
    {
        $karu = $this->user('ka044');
        $seven = ['A', 'B', 'C', 'D', 'E', 'F', 'G'];
        $repair = fn (array $o = []) => $this->repairCheck($o + ['ib_height_mm' => '0,5']);

        $this->actingAs($karu)->postJson('/forms/packing/repair', $this->payload([$repair(['manpower' => $seven])], ['packing_area' => 'ekspansi']))
            ->assertStatus(422)->assertJsonValidationErrors('checks.0.manpower')
            ->assertJsonMissingValidationErrors(['checks.0.packaging_option_id', 'checks.0.packaging_ok', 'checks.0.packing_type_ids', 'checks.0.ik_ok', 'checks.0.ps_ok']);

        // repair tidak mengisi kesesuaian proses IK / PS: nilai yang terkirim diabaikan
        $this->actingAs($karu)->postJson('/forms/packing/repair', $this->payload([$repair(['manpower' => array_slice($seven, 0, 6), 'ps_ok' => false])], ['packing_area' => 'ekspansi']))
            ->assertOk();

        $check = PackingCheck::sole();
        $this->assertSame('repair', $check->form->kind);
        $this->assertSame('A, B, C, D, E, F', $check->manpowerText());
        $this->assertNull($check->ib_height_mm, 'Tinggi IB tidak diisi pada repair');
        $this->assertNull($check->packaging_option_id);
        $this->assertNull($check->ps_ok);
        $this->assertFalse($check->hasNonconformity());
    }

    public function test_repair_needs_ncr_defect_from_list_or_other_tools_and_department_but_not_pro(): void
    {
        $karu = $this->user('ka044');

        // repair: No. NCR wajib, No. PRO boleh kosong
        $this->actingAs($karu)->postJson('/forms/packing/repair', $this->payload([$this->repairCheck(['ncr_no' => null, 'order_no' => null, 'defect' => null])]))
            ->assertStatus(422)->assertJsonValidationErrors(['checks.0.defect' => 'Pilih jenis problem / defect.', 'checks.0.ncr_no' => 'No. NCR wajib diisi.'])
            ->assertJsonMissingValidationErrors('checks.0.order_no');
        // packing: No. PRO tetap wajib
        $this->actingAs($karu)->postJson('/forms/packing/packing', $this->payload([$this->check(['order_no' => null])]))
            ->assertStatus(422)->assertJsonValidationErrors('checks.0.order_no');
        $this->actingAs($karu)->postJson('/forms/packing/repair', $this->payload([$this->repairCheck(['tool_ids' => []])]))
            ->assertStatus(422)->assertJsonValidationErrors(['checks.0.tool_ids' => 'Alat bantu / bahan repair wajib dicentang minimal satu (atau isi Lain-lain).']);
        // jenis problem harus dari daftar; "Lain-lain" wajib disertai isian; alat bantu harus dari daftar alat bantu
        $this->actingAs($karu)->postJson('/forms/packing/repair', $this->payload([$this->repairCheck([
            'defect' => 'Bengkok', 'tool_ids' => [$this->option('repair_type', 'Karat luar')],
        ])]))->assertStatus(422)->assertJsonValidationErrors([
            'checks.0.defect' => 'Pilih jenis problem / defect dari daftar (atau Lain-lain).',
            'checks.0.tool_ids' => 'Pilihan tidak valid.',
        ]);
        $this->actingAs($karu)->postJson('/forms/packing/repair', $this->payload([$this->repairCheck(['defect' => FormOption::OTHER, 'defect_other' => ' '])]))
            ->assertStatus(422)->assertJsonValidationErrors(['checks.0.defect' => 'Jenis problem Lain-lain: tulis jenis problemnya.']);
        // requesting departemen wajib; kontrol kepatuhan repair punya daftar sendiri (pilihan packing ditolak)
        $this->actingAs($karu)->postJson('/forms/packing/repair', $this->payload([$this->repairCheck([
            'department_ids' => [], 'compliance_option_ids' => [$this->option('packing_compliance', 'Penggunaan APD')],
        ])]))->assertStatus(422)->assertJsonValidationErrors(['checks.0.department_ids', 'checks.0.compliance_option_ids']);

        // defect Lain-lain + isian; alat bantu lebih dari satu + Lain-lain; departemen diketik sendiri; tanpa No. PRO
        $this->actingAs($karu)->postJson('/forms/packing/repair', $this->payload([$this->repairCheck([
            'order_no' => null, 'defect' => 'lain-lain', 'defect_other' => 'Bengkok',
            'tool_ids' => [$this->option('repair_tool', 'Gerinda'), $this->option('repair_tool', 'Majun')], 'tool_other' => 'Amplas 400',
            'department_ids' => [], 'department_other' => 'QC Incoming',
            'compliance_option_ids' => [$this->option('repair_compliance', 'Penggunaan APD'), $this->option('repair_compliance', 'Instruksi kerja')],
        ])]))->assertOk();

        $check = PackingCheck::sole();
        $this->assertSame(['NCR-031', null], [$check->ncr_no, $check->order_no]);
        $this->assertNull($check->repair_option_id);
        $this->assertSame('Lain-lain: Bengkok', $check->defectText());
        $this->assertSame('Gerinda, Majun, Lain-lain: Amplas 400', $check->toolText());
        $this->assertSame('Lainnya: QC Incoming', $check->departmentText());
        $this->assertSame('Penggunaan APD, Instruksi kerja, Pengecekan visual pipa', $check->complianceText());

        // hanya alat bantu Lain-lain juga cukup; defect dari daftar disimpan sebagai pilihan (huruf besar/kecil bebas)
        $this->actingAs($karu)->putJson(route('forms.packing.update', $check->form), $this->payload([$this->repairCheck([
            'id' => $check->id, 'tool_ids' => [], 'tool_other' => 'Kikir',
        ])]))->assertOk();
        $check->refresh()->load('options', 'repairType');
        $this->assertSame('Karat luar', $check->defectText());
        $this->assertNull($check->repair_other);
        $this->assertSame('Lain-lain: Kikir', $check->toolText());
    }

    public function test_st_validation_and_periodic_check_are_plain_ticks_without_photo(): void
    {
        $karu = $this->user('ka044');
        $st = $this->option('packing_compliance', 'Validasi awal ST');
        $periodic = $this->option('packing_compliance', 'Periodikal cek');

        $this->actingAs($karu)->postJson('/forms/packing/packing', $this->payload([$this->check(['compliance_option_ids' => [$st, $periodic]])]))
            ->assertOk()->assertJsonMissingValidationErrors();

        $check = PackingCheck::sole();
        $this->assertSame('Pengecekan visual pipa, Validasi awal ST, Periodikal cek', $check->complianceText());
        $this->assertCount(0, $check->attachments, 'ST & periodikal tidak butuh foto; yang ada hanya foto visual pipa');
        $this->assertCount(1, $check->pipePhotos);
    }

    public function test_visual_pipe_must_be_ticked_with_a_direct_photo_on_packing_and_repair(): void
    {
        $karu = $this->user('ka044');
        $apd = $this->option('packing_compliance', 'Penggunaan APD');
        $pipe = $this->option('packing_compliance', FormOption::VISUAL_PIPE);

        // tidak dicentang → ditolak (packing & repair)
        $this->actingAs($karu)->postJson('/forms/packing/packing', $this->payload([$this->check(['compliance_option_ids' => [$apd], 'pipe_attachments' => []])]))
            ->assertStatus(422)->assertJsonValidationErrors(['checks.0.compliance_option_ids' => 'Pengecekan visual pipa wajib dicentang.']);
        $this->actingAs($karu)->postJson('/forms/packing/repair', $this->payload([$this->repairCheck(['pipe_attachments' => []])]))
            ->assertStatus(422)->assertJsonValidationErrors(['checks.0.compliance_option_ids' => 'Pengecekan visual pipa wajib dicentang.']);

        // dicentang tapi hanya link gambar → tetap wajib foto langsung
        $this->actingAs($karu)->postJson('/forms/packing/packing', $this->payload([$this->check(['compliance_option_ids' => [$pipe], 'pipe_attachments' => [], 'pipe_photo_url' => 'https://example.com/pipa.jpg'])]))
            ->assertStatus(422)->assertJsonValidationErrors(['checks.0.pipe_attachments' => 'Foto visual pipa wajib diambil langsung dengan kamera.']);

        $this->actingAs($karu)->postJson('/forms/packing/packing', $this->payload([$this->check(['compliance_option_ids' => [$pipe]])]))->assertOk();
        $this->assertCount(1, PackingCheck::firstOrFail()->pipePhotos);
    }

    public function test_only_owner_edits_and_only_admin_exports_in_template_layout(): void
    {
        $karu = $this->user('ka044');
        $other = $this->user('ka033');
        $date = now()->toDateString();
        $this->actingAs($karu)->postJson('/forms/packing/repair', $this->payload([
            $this->repairCheck(['manpower' => ['Agus', 'Budi'], 'department_ids' => [$this->option('repair_department', 'Tubing'), $this->option('repair_department', 'Subcont')]]),
            $this->repairCheck(['check_time' => '10:00', 'ps_ok' => true]),
        ]))->assertOk();
        $form = PackingForm::sole();
        $form->load('checks');

        $this->actingAs($other)->putJson(route('forms.packing.update', $form), $this->payload([$this->check()]))->assertForbidden();
        $this->actingAs($other)->get(route('forms.packing.show', $form))->assertForbidden();
        $this->actingAs($karu)->get(route('forms.packing.edit', $form))->assertOk();
        $this->actingAs($karu)->get(route('forms.packing.sheet-export', ['repair', $date, 'eksisting']))->assertForbidden();

        $admin = $this->user('adm', 'produksi');
        $res = $this->actingAs($admin)->get(route('forms.packing.sheet-export', ['repair', $date, 'eksisting']))->assertOk();
        $ws = $this->sheetFrom($res);
        $this->assertSame('DAILY SUPERVISORY CONTROL KEPALA REGU MARKING REPAIR', $ws->getCell('A4')->getValue());
        $this->assertSame('DEFECT & ALAT BANTU', $ws->getCell('K8')->getValue());
        $this->assertSame("Defect: Karat luar\nAlat: Gerinda", $ws->getCell('K11')->getValue());
        $this->assertSame('09:15', $ws->getCell('A11')->getFormattedValue());
        $this->assertSame("Agus\nBudi", $ws->getCell('B11')->getValue());
        $this->assertSame('Cust : RINNAI INDONESIA', $ws->getCell('C11')->getValue());
        $this->assertSame('-', $ws->getCell('F11')->getValue());
        $this->assertSame('-', $ws->getCell('L11')->getValue(), 'repair tanpa kesesuaian proses IK / PS');
        $this->assertNull($ws->getCell('L12')->getValue());
        $this->assertNull($ws->getCell('L51')->getValue(), 'baris kosong repair tanpa teks IK / PS bawaan');
        $this->assertStringContainsString('No. PRO: 408894 · No. NCR: NCR-031', $ws->getCell('O11')->getValue());
        $this->assertStringContainsString('Req. dept: Tubing, Subcont', $ws->getCell('O11')->getValue());
        $this->assertSame('10:00', $ws->getCell('A13')->getFormattedValue());

        // export semua area: area tiap pengecekan ditulis di keterangan bila lebih dari satu area
        $this->actingAs($other)->postJson('/forms/packing/repair', $this->payload([
            $this->repairCheck(['check_time' => '11:00', 'order_no' => '555']),
        ], ['packing_area' => 'ekspansi']))->assertOk();
        $ws = $this->sheetFrom($this->actingAs($admin)->get(route('forms.packing.sheet-export', ['repair', $date]))->assertOk());
        $this->assertSame(': Eksisting, Ekspansi', $ws->getCell('L6')->getValue());
        $this->assertStringContainsString('Area: Eksisting', $ws->getCell('O11')->getValue());
        $this->assertStringContainsString('Area: Ekspansi', $ws->getCell('O15')->getValue());

        // hapus satu pengecekan: kembali ke lembar yang sama
        $this->actingAs($other)->delete(route('forms.packing.check.destroy', $form->checks->first()))->assertForbidden();
        $this->actingAs($karu)->delete(route('forms.packing.check.destroy', $form->checks->first()))
            ->assertRedirect(route('forms.packing.sheet', ['repair', $date]));
        $this->assertSame(1, $form->checks()->count());
    }

    public function test_rejects_non_numeric_pro_and_zero_length_in_indonesian_and_accepts_any_time_in_shift_three(): void
    {
        $karu = $this->user('ka044');

        $this->actingAs($karu)->postJson('/forms/packing/packing', $this->payload([$this->check([
            'order_no' => "4088'94", 'l1' => '0', 'l2' => '100001', 'customer' => 'PT <b>X</b>',
        ])]))->assertStatus(422)
            ->assertJsonPath('errors', [
                'checks.0.order_no' => ['No. PRO hanya boleh berisi angka.'],
                'checks.0.customer' => ['Nama customer hanya boleh berisi huruf, angka, spasi, dan tanda & . , ( ) / -'],
                'checks.0.l1' => ['Ln1 harus lebih dari 0.'],
                'checks.0.l2' => ['Ln2 maksimal 100000.'],
            ]);

        // shift tanpa jam: Shift 3 ada, jam cek apa pun diterima; shift di luar 1–3 ditolak
        $this->actingAs($karu)->postJson('/forms/packing/packing', $this->payload([$this->check(['check_time' => '10:18'])], ['shift' => 4]))
            ->assertStatus(422)->assertJsonValidationErrors('shift');
        $this->actingAs($karu)->postJson('/forms/packing/packing', $this->payload([$this->check(['check_time' => '10:18'])], ['shift' => 3]))->assertOk();
        $this->assertSame(3, PackingForm::sole()->shift);
    }

    public function test_editing_keeps_check_ids_and_removes_only_dropped_checks(): void
    {
        $karu = $this->user('ka044');
        $this->actingAs($karu)->postJson('/forms/packing/packing', $this->payload([
            $this->check(), $this->check(['check_time' => '10:00']), $this->check(['check_time' => '11:00']),
        ]))->assertOk();
        $form = PackingForm::sole();
        [$first, $second, $third] = $form->checks->pluck('id')->all();

        $this->actingAs($karu)->putJson(route('forms.packing.update', $form), $this->payload([
            $this->check(['id' => $first, 'problem' => 'Diubah']),
            $this->check(['id' => $third, 'check_time' => '11:00']),
            $this->check(['check_time' => '12:00']),
        ]))->assertOk();

        $ids = $form->checks()->pluck('id')->all();
        $this->assertSame([$first, $third], array_slice($ids, 0, 2), 'id pengecekan lama tetap');
        $this->assertNotContains($second, $ids, 'pengecekan yang dibuang dihapus');
        $this->assertSame('Diubah', PackingCheck::find($first)->problem);
        $this->assertSame(3, PackingCheck::find($ids[2])->seq);
    }

    public function test_quotes_in_saved_text_cannot_break_delete_confirmation_or_become_excel_formulas(): void
    {
        $karu = $this->user('ka044');
        $this->actingAs($karu)->postJson('/forms/packing/packing', $this->payload([$this->check(['problem' => 'x'])]))->assertOk();
        // data lama / masuk dari jalur lain tetap aman ditampilkan
        PackingCheck::query()->update(['order_no' => "4088'94\");alert(1);//", 'problem' => '=HYPERLINK("http://evil","klik")']);
        $form = PackingForm::sole();

        $html = $this->actingAs($karu)->get(route('forms.packing.sheet', ['packing', now()->toDateString()]))->assertOk()->getContent();
        $this->assertStringContainsString('@submit="if (!confirm($el.dataset.confirm)) $event.preventDefault()"', $html);
        $this->assertStringNotContainsString("confirm('Hapus pengecekan", $html);
        $this->assertStringContainsString('PRO 4088&#039;94&quot;);alert(1);//?', $html);

        $ws = $this->sheetFrom($this->actingAs($this->user('adm', 'produksi'))->get(route('forms.packing.export', $form))->assertOk());
        $this->assertSame('s', $ws->getCell('O11')->getDataType(), 'keterangan disimpan sebagai teks, bukan rumus');
        $this->assertStringContainsString('=HYPERLINK', $ws->getCell('O11')->getValue());
    }

    public function test_packing_export_marks_ng_packaging_condition_red(): void
    {
        $karu = $this->user('ka044');
        $this->actingAs($karu)->postJson('/forms/packing/packing', $this->payload([
            $this->check(['packaging_ok' => false]),
            $this->check(['check_time' => '10:00']),
        ]))->assertOk();

        $ws = $this->sheetFrom($this->actingAs($this->user('adm', 'produksi'))->get(route('forms.packing.export', PackingForm::sole()))->assertOk());
        $this->assertSame("Steelbox\nKondisi : NG ✗\nPacking Inline", (string) $ws->getCell('K11')->getValue());
        $runs = $ws->getCell('K11')->getValue()->getRichTextElements();
        $this->assertSame('DC2626', $runs[2]->getFont()->getColor()->getRGB());
        $this->assertStringContainsString('Kondisi : OK ✓', (string) $ws->getCell('K13')->getValue());
        $this->assertSame('PS : TDK Sesuai ✗', $ws->getCell('L12')->getValue());
        $this->assertSame('DC2626', $ws->getStyle('L12')->getFont()->getColor()->getRGB());
    }
}
