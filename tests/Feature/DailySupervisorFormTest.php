<?php

namespace Tests\Feature;

use App\Models\Area;
use App\Models\Attachment;
use App\Models\EvaluationForm;
use App\Models\FormOption;
use App\Models\Machine;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Tests\TestCase;

class DailySupervisorFormTest extends TestCase
{
    use RefreshDatabase;

    private Machine $machine;

    private FormOption $visualPipe;

    private FormOption $apd;

    protected function setUp(): void
    {
        parent::setUp();
        $this->machine = Machine::create(['code' => 'CUTP-501', 'type' => 'CUTP']);
        $this->apd = FormOption::create(['group' => 'compliance', 'label' => 'Penggunaan APD', 'sort' => 1]);
        $this->visualPipe = FormOption::create(['group' => 'compliance', 'label' => FormOption::VISUAL_PIPE, 'sort' => 2]);
        FormOption::create(['group' => 'visual', 'label' => 'OK']);
        FormOption::create(['group' => 'jig', 'label' => 'JIG Panjang']);
    }

    private function karu(string $name): User
    {
        return User::create(['name' => $name, 'username' => strtolower(str_replace(' ', '', $name)), 'password' => 'rahasia123', 'role' => 'karu', 'is_active' => true]);
    }

    /**
     * Satu baris pengecekan lengkap, termasuk "Pengecekan visual pipa" (wajib) + foto baru milik karu yang sedang login.
     *
     * @return array<string, mixed>
     */
    private function check(array $overrides = []): array
    {
        $user = auth()->user();

        return array_merge([
            'check_time' => '10:00', 'machine_id' => $this->machine->id, 'customer' => 'RINNAI INDONESIA', 'dimension' => 'Ø10 × 1,3 × 862',
            'd1' => 10, 'd2' => 10, 'd3' => 10, 'd4' => 10, 'thickness_mm' => 1.3, 'ib_height_mm' => 0.2, 'p1' => 862, 'p2' => 862, 'p3' => 862,
            'jig_option_ids' => [FormOption::where('group', 'jig')->value('id')], 'visual_option_id' => FormOption::where('group', 'visual')->value('id'),
            'compliance_option_ids' => [$this->apd->id, $this->visualPipe->id], 'pipe_attachments' => $user ? [$this->photo($user)] : [],
            'actual_cutting' => 100, 'problem' => 'Tidak ada',
        ], $overrides);
    }

    private function photo(User $owner): int
    {
        return DB::table('attachments')->insertGetId(['user_id' => $owner->id, 'path' => 'x.jpg', 'created_at' => now(), 'updated_at' => now()]);
    }

    public function test_visual_pipe_must_be_ticked_with_a_direct_photo(): void
    {
        $karu = $this->karu('Karu Satu');
        $post = fn (array $check) => $this->actingAs($karu)->postJson('/forms/evaluasi', [
            'form_date' => now()->toDateString(), 'operator_name' => 'Budi Operator', 'shift' => 1, 'checks' => [$this->check($check)],
        ]);

        // tidak dicentang → ditolak
        $post(['compliance_option_ids' => [$this->apd->id], 'pipe_attachments' => []])->assertStatus(422)
            ->assertJsonValidationErrors(['checks.0.compliance_option_ids' => 'Pengecekan visual pipa wajib dicentang.']);

        // dicentang tanpa foto, atau hanya link gambar → wajib foto langsung
        $pipe = ['compliance_option_ids' => [$this->apd->id, $this->visualPipe->id]];
        $post($pipe + ['pipe_attachments' => []])->assertStatus(422)
            ->assertJsonValidationErrors(['checks.0.pipe_attachments' => 'Foto visual pipa wajib diambil langsung dengan kamera.']);
        $post($pipe + ['pipe_attachments' => [], 'pipe_photo_url' => 'https://contoh.test/pipa.jpg'])->assertStatus(422)
            ->assertJsonValidationErrors('checks.0.pipe_attachments');

        $photoId = $this->photo($karu);
        $post($pipe + ['pipe_attachments' => [$photoId]])->assertOk();
        $this->assertSame(Attachment::VISUAL_PIPE, Attachment::find($photoId)->purpose);
        $check = EvaluationForm::latest('id')->first()->checks->first();
        $this->assertCount(1, $check->pipePhotos);
        $this->assertCount(0, $check->attachments, 'foto visual pipa terpisah dari evidence umum');
    }

    public function test_operator_name_is_required_and_shown_on_the_sheet(): void
    {
        $karu = $this->karu('Karu Satu');
        $area = Area::create(['name' => 'Area 01']);
        $this->machine->update(['area_id' => $area->id]); // mesin harus dari area form
        $payload = fn (?string $operator) => ['form_date' => now()->toDateString(), 'operator_name' => $operator, 'shift' => 1, 'area_id' => $area->id];

        $this->actingAs($karu)->postJson('/forms/evaluasi', $payload('  ') + ['checks' => [$this->check()]])->assertStatus(422)
            ->assertJsonValidationErrors(['operator_name' => 'Nama operator wajib diisi.']);
        $this->actingAs($karu)->postJson('/forms/evaluasi', $payload('Slamet') + ['checks' => [$this->check()]])->assertOk();

        $this->assertSame('Slamet', EvaluationForm::sole()->operator_name);
        $this->actingAs($karu)->get(route('forms.evaluation.area', [now()->toDateString(), $area->id]))->assertOk()->assertSee('Operator: Slamet');
    }

    public function test_every_visual_result_other_than_ok_is_marked_red(): void
    {
        $karu = $this->karu('Karu Satu');
        $this->actingAs($karu);
        $followUp = FormOption::create(['group' => 'visual', 'label' => 'Perlu tindak lanjut']);
        $ok = FormOption::where('group', 'visual')->where('label', 'OK')->value('id');
        $this->postJson('/forms/evaluasi', ['form_date' => now()->toDateString(), 'operator_name' => 'Slamet', 'shift' => 1, 'checks' => [
            $this->check(['visual_option_id' => $ok]),
            $this->check(['visual_option_id' => $followUp->id]),
            $this->check(['visual_option_id' => null, 'visual_other' => 'Baret halus']), // Lainnya: dikirim tanpa id opsi
        ]])->assertOk();

        $this->assertSame(['ok', 'ng', 'ng'], EvaluationForm::sole()->checks->map->visualStatus()->all());
    }

    public function test_no_jig_cannot_be_combined_with_another_jig(): void
    {
        $karu = $this->karu('Karu Satu');
        $this->actingAs($karu);
        $noJig = FormOption::noJigId();
        $length = FormOption::where('group', 'jig')->where('label', 'JIG Panjang')->value('id');
        $payload = fn (array $check) => ['form_date' => now()->toDateString(), 'operator_name' => 'Slamet', 'shift' => 1, 'checks' => [$this->check($check)]];

        $this->postJson('/forms/evaluasi', $payload(['jig_option_ids' => [$noJig, $length]]))->assertStatus(422)
            ->assertJsonValidationErrors(['checks.0.jig_option_ids' => 'Tanpa JIG tidak bisa digabung dengan jig lain.']);
        $this->postJson('/forms/evaluasi', $payload(['jig_option_ids' => [$noJig], 'jig_other' => 'Jig bantu']))->assertStatus(422)
            ->assertJsonValidationErrors('checks.0.jig_option_ids');
        $this->postJson('/forms/evaluasi', $payload(['jig_option_ids' => [$noJig]]))->assertOk();

        $this->assertSame(['Tanpa JIG'], EvaluationForm::sole()->checks->first()->jigs->pluck('label')->all());
    }

    public function test_dates_then_areas_then_one_combined_sheet_from_all_karus(): void
    {
        $area = Area::create(['name' => 'Area 01']);
        $this->machine->update(['area_id' => $area->id]); // mesin harus dari area form
        Area::create(['name' => 'Area 02']);
        $karuA = $this->karu('Karu Pagi');
        $karuB = $this->karu('Karu Malam');
        $date = now()->subDay()->toDateString();
        $photo = $this->photo($karuA);

        // jam cek diisi karu (default jam sekarang di form, bisa diubah)
        $this->actingAs($karuA)->postJson('/forms/evaluasi', ['form_date' => $date, 'operator_name' => 'Budi Operator', 'shift' => 1, 'area_id' => $area->id, 'checks' => [
            $this->check(['problem' => 'Cek pagi', 'attachments' => [$photo]]),
            $this->check(['check_time' => '13:00', 'problem' => 'Cek siang']),
        ]])->assertOk()->assertJsonPath('redirect', route('forms.evaluation.area', [$date, $area->id]));
        $this->actingAs($karuB)->postJson('/forms/evaluasi', ['form_date' => $date, 'operator_name' => 'Budi Operator', 'shift' => 2, 'area_id' => $area->id, 'checks' => [
            $this->check(['check_time' => '01:30', 'problem' => 'Cek lewat tengah malam']),
        ]])->assertOk();
        $this->actingAs($karuB)->postJson('/forms/evaluasi', ['form_date' => $date, 'operator_name' => 'Budi Operator', 'shift' => 2, 'area_id' => $area->id, 'checks' => [
            $this->check(['check_time' => '19:00', 'problem' => 'Cek malam']),
        ]])->assertOk();

        $this->actingAs($karuB)->get('/forms/evaluasi')->assertOk()
            ->assertSee(route('forms.evaluation.day', $date))->assertSee('4 pengecekan');
        $this->actingAs($karuB)->get(route('forms.evaluation.day', $date))->assertOk()
            ->assertSee('Area 01')->assertSee('Area 02')->assertSee('Belum ada pengecekan')
            ->assertSee(route('forms.evaluation.area', [$date, $area->id]))
            ->assertDontSee('Karu Pagi')->assertDontSee('Segera hadir')
            ->assertSee(route('forms.packing.sheet', ['packing', $date]))->assertSee(route('forms.packing.sheet', ['repair', $date]))
            ->assertDontSee(route('forms.packing.sheet', ['packing', $date, 'eksisting']))
            ->assertSee('Running Jam')->assertSee('01:30 WIB'); // terakhir = shift 2 lewat tengah malam, bukan 19:00

        // satu lembar gabungan, urut shift lalu jam (01:30 shift 2 setelah 19:00)
        $this->actingAs($karuB)->get(route('forms.evaluation.area', [$date, $area->id]))->assertOk()
            ->assertSeeInOrder(['Cek pagi', 'Cek siang', 'Cek malam', 'Cek lewat tengah malam'])
            ->assertSee('Karu Pagi')->assertSee('Karu Malam')
            ->assertSee('01:30 WIB')->assertDontSee('19:00 WIB');
        // foto karu lain bisa dibuka dari lembar gabungan
        $this->actingAs($karuB)->get(route('attachments.show', $photo))->assertNotFound(); // file dummy tidak ada, tapi tidak 403

        // link foto memuat ?v= dari file-nya: id yang sama dengan file lain (database dikosongkan) tidak memakai foto lama di cache HP
        $attachment = Attachment::findOrFail($photo);
        $before = $attachment->url();
        $attachment->path = 'evidence/lain.jpg';
        $this->assertNotSame($before, $attachment->url());
        $this->assertStringStartsWith(route('attachments.show', $photo).'?v=', $before);

        $this->actingAs($karuB)->get(route('forms.evaluation.area-export', [$date, $area->id]))->assertForbidden(); // karu tidak bisa export
        $res = $this->actingAs(User::create(['name' => 'Admin', 'username' => 'adm', 'password' => 'rahasia123', 'role' => 'produksi', 'is_active' => true]))
            ->get(route('forms.evaluation.area-export', [$date, $area->id]))->assertOk();
        $tmp = tempnam(sys_get_temp_dir(), 'pdr').'.xlsx';
        file_put_contents($tmp, $res->streamedContent());
        $ws = IOFactory::load($tmp)->getSheet(0);
        @unlink($tmp);
        $this->assertSame('Karu Malam, Karu Pagi', $ws->getCell('N5')->getValue());
        $this->assertSame('Area 01', $ws->getCell('N6')->getValue());
        $this->assertStringContainsString('Karu: Karu Pagi · Shift 1', $ws->getCell('P11')->getValue());
        $this->assertStringContainsString('Foto: '.Attachment::findOrFail($photo)->url(), $ws->getCell('P11')->getValue());
        $this->assertStringContainsString('Cek lewat tengah malam', $ws->getCell('P17')->getValue());
        $this->assertSame('01:30 ✓', $ws->getCell('A17')->getFormattedValue(), 'visual OK: centang hijau di samping jam');
    }

    public function test_editing_keeps_check_ids_photos_and_removes_only_dropped_checks(): void
    {
        $karu = $this->karu('Karu Satu');
        $photo = $this->photo($karu);
        $payload = fn (array $checks) => ['form_date' => now()->toDateString(), 'operator_name' => 'Budi Operator', 'shift' => 1, 'checks' => $checks];
        $this->actingAs($karu)->postJson('/forms/evaluasi', $payload([
            $this->check(['problem' => 'Satu', 'attachments' => [$photo]]), $this->check(['problem' => 'Dua']), $this->check(['problem' => 'Tiga']),
        ]))->assertOk();
        $form = EvaluationForm::sole();
        [$first, $second, $third] = $form->checks->pluck('id')->all();

        $this->actingAs($karu)->putJson("/forms/evaluasi/{$form->id}", $payload([
            $this->check(['id' => $first, 'problem' => 'Satu diubah', 'attachments' => [$photo]]),
            $this->check(['id' => $third, 'problem' => 'Tiga']),
            $this->check(['problem' => 'Baru']),
        ]))->assertOk();

        $checks = $form->checks()->get();
        $this->assertSame([$first, $third], $checks->take(2)->pluck('id')->all(), 'id pengecekan lama tetap');
        $this->assertNotContains($second, $checks->pluck('id'), 'pengecekan yang dibuang dihapus');
        $this->assertSame(['Satu diubah', 'Tiga', 'Baru'], $checks->pluck('problem')->all());
        $this->assertSame($first, Attachment::find($photo)->attachable_id, 'foto tetap menempel di pengecekan yang sama');
    }

    public function test_editing_deletes_photos_the_karu_removed_or_replaced(): void
    {
        Storage::fake('local');
        $karu = $this->karu('Karu Satu');
        $this->actingAs($karu);
        $upload = function () use ($karu): int {
            $path = 'evidence/'.uniqid().'.jpg';
            Storage::disk('local')->put($path, 'foto');

            return DB::table('attachments')->insertGetId(['user_id' => $karu->id, 'path' => $path, 'created_at' => now(), 'updated_at' => now()]);
        };
        [$kept, $removed, $oldPipe, $newPipe] = [$upload(), $upload(), $upload(), $upload()];
        $payload = fn (array $check) => ['form_date' => now()->toDateString(), 'operator_name' => 'Budi Operator', 'shift' => 1, 'checks' => [$this->check($check)]];
        $this->postJson('/forms/evaluasi', $payload(['attachments' => [$kept, $removed], 'pipe_attachments' => [$oldPipe]]))->assertOk();
        $form = EvaluationForm::sole();
        $removedPaths = Attachment::whereIn('id', [$removed, $oldPipe])->pluck('path')->all();

        // edit: satu foto evidence dihapus, foto visual pipa diganti foto baru
        $this->putJson("/forms/evaluasi/{$form->id}", $payload(['id' => $form->checks->first()->id, 'attachments' => [$kept], 'pipe_attachments' => [$newPipe]]))->assertOk();

        $this->assertNull(Attachment::find($removed));
        $this->assertNull(Attachment::find($oldPipe));
        foreach ($removedPaths as $path) {
            Storage::disk('local')->assertMissing($path);
        }
        Storage::disk('local')->assertExists(Attachment::findOrFail($kept)->path);
        $this->assertSame(Attachment::VISUAL_PIPE, Attachment::findOrFail($newPipe)->purpose);
    }

    public function test_deleting_a_check_or_the_form_deletes_its_photos_from_r2(): void
    {
        Storage::fake('local');
        Storage::fake('r2');
        config(['filesystems.evidence_disk' => 'r2']);
        $karu = $this->karu('Karu Satu');
        $this->actingAs($karu);
        $upload = function () use ($karu): int {
            $path = 'evidence/'.uniqid().'.jpg';
            Storage::disk('r2')->put($path, 'foto');

            return DB::table('attachments')->insertGetId(['user_id' => $karu->id, 'path' => $path, 'created_at' => now(), 'updated_at' => now()]);
        };
        [$typoPhoto, $typoPipe, $keptPhoto] = [$upload(), $upload(), $upload()];
        $this->postJson('/forms/evaluasi', ['form_date' => now()->toDateString(), 'operator_name' => 'Budi Operator', 'shift' => 1, 'checks' => [
            $this->check(['attachments' => [$typoPhoto], 'pipe_attachments' => [$typoPipe]]),
            $this->check(['attachments' => [$keptPhoto]]),
        ]])->assertOk();
        $form = EvaluationForm::sole();
        $paths = Attachment::pluck('path', 'id');

        $this->delete(route('forms.evaluation.check.destroy', $form->checks->first()))->assertRedirect();

        $this->assertDatabaseMissing('attachments', ['id' => $typoPhoto]);
        $this->assertDatabaseMissing('attachments', ['id' => $typoPipe]);
        Storage::disk('r2')->assertMissing([$paths[$typoPhoto], $paths[$typoPipe]]);
        Storage::disk('r2')->assertExists($paths[$keptPhoto]);

        $this->delete(route('forms.evaluation.destroy', $form))->assertRedirect();

        $this->assertSoftDeleted('evaluation_forms', ['id' => $form->id]);
        $this->assertDatabaseMissing('attachments', ['id' => $keptPhoto]);
        Storage::disk('r2')->assertMissing($paths[$keptPhoto]);
    }

    public function test_karu_deletes_only_their_own_check(): void
    {
        $area = Area::create(['name' => 'Area 01']);
        $this->machine->update(['area_id' => $area->id]); // mesin harus dari area form
        $owner = $this->karu('Karu Satu');
        $other = $this->karu('Karu Dua');
        $date = now()->subDay()->toDateString();
        $this->actingAs($owner)->postJson('/forms/evaluasi', ['form_date' => $date, 'operator_name' => 'Budi Operator', 'shift' => 1, 'area_id' => $area->id, 'checks' => [
            $this->check(['problem' => 'Salah ketik']),
            $this->check(['problem' => 'Benar']),
        ]])->assertOk();
        $form = EvaluationForm::firstOrFail();
        [$typo, $kept] = $form->checks->all();

        $this->actingAs($other)->get(route('forms.evaluation.area', [$date, $area->id]))->assertOk()
            ->assertDontSee(route('forms.evaluation.check.destroy', $typo));
        $this->actingAs($other)->delete(route('forms.evaluation.check.destroy', $typo))->assertForbidden();

        $this->actingAs($owner)->delete(route('forms.evaluation.check.destroy', $typo))
            ->assertRedirect(route('forms.evaluation.area', [$date, $area->id]));
        $this->assertDatabaseMissing('evaluation_checks', ['id' => $typo->id]);
        $this->assertDatabaseHas('evaluation_checks', ['id' => $kept->id, 'seq' => 1]);
        $this->assertDatabaseHas('activity_logs', ['subject_type' => 'evaluation_form', 'subject_id' => $form->id, 'action' => 'update']);

        // pengecekan terakhir dihapus → form ikut dihapus (tetap tersimpan sebagai riwayat)
        $this->actingAs($owner)->delete(route('forms.evaluation.check.destroy', $kept))->assertRedirect();
        $this->assertSoftDeleted('evaluation_forms', ['id' => $form->id, 'deleted_by' => $owner->id]);
    }

    public function test_karu_production_form_export_lists_planning_and_photo_links(): void
    {
        $karu = $this->karu('Karu Satu');
        $other = $this->karu('Karu Dua');
        $photo = $this->photo($karu);
        $payload = fn (string $pro, array $photos) => [
            'form_date' => now()->subDay()->toDateString(), 'operator_name' => 'Budi Operator', 'shift' => 1,
            'items' => [[
                'machine_type' => 'umum', 'machine_id' => $this->machine->id, 'order_no' => $pro, 'dimension' => 'Ø10',
                'planned_start' => '07:30', 'planned_qty' => 1000, 'working_minutes' => 600, 'cutting_minutes' => 600,
                'std_output' => 100, 'act_output' => 90, 'ok_qty' => 800, 'second_grade_qty' => 3, 'reject_reason' => 'Penyok', 'note' => 'Lancar', 'attachments' => $photos,
            ]],
        ];
        $this->actingAs($karu)->postJson('/forms/produksi', $payload('408894', [$photo]))->assertOk();
        $this->actingAs($other)->postJson('/forms/produksi', $payload('999999', []))->assertOk();

        $this->actingAs($karu)->get('/forms/produksi/export')->assertForbidden(); // karu tidak bisa export
        $res = $this->actingAs(User::create(['name' => 'Admin', 'username' => 'adm', 'password' => 'rahasia123', 'role' => 'produksi', 'is_active' => true]))
            ->get('/forms/produksi/export', ['user_id' => $karu->id])->assertOk();
        $tmp = tempnam(sys_get_temp_dir(), 'rek').'.xlsx';
        file_put_contents($tmp, $res->streamedContent());
        $rows = IOFactory::load($tmp)->getSheet(0)->toArray();
        @unlink($tmp);

        $this->assertCount(3, $rows, 'admin mengekspor semua form');
        $row = array_combine($rows[0], $rows[1]);
        $this->assertSame([3, 'Penyok'], [(int) $row['Reject (pcs)'], $row['Keterangan Reject']]);
        $this->assertSame('408894', (string) $row['No. PRO']);
        $this->assertSame(['07:30', 1000, 80], [$row['Start Jam Planning'], (int) $row['Qty Planning (pcs)'], (int) $row['Productivity %']]);
        $this->assertSame("Lancar\nFoto: ".Attachment::findOrFail($photo)->url(), $row['Keterangan']);
    }
}
