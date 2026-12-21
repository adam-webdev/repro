<?php

namespace Tests\Feature;

use App\Models\ActivityLog;
use App\Models\Area;
use App\Models\Attachment;
use App\Models\Employee;
use App\Models\EvaluationCheck;
use App\Models\EvaluationForm;
use App\Models\FormOption;
use App\Models\Machine;
use App\Models\ProductionForm;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Tests\TestCase;

class AccessAndFormsTest extends TestCase
{
    use RefreshDatabase;

    private function makeUser(string $role, array $attrs = []): User
    {
        $emp = Employee::create(['name' => ucfirst($role).' Test', 'code' => strtoupper(substr($role, 0, 2)).' '.random_int(100, 999), 'position' => 'Jabatan '.$role]);

        return User::create($attrs + [
            'name' => $emp->name, 'username' => $role.random_int(1000, 9999), 'password' => 'rahasia123',
            'role' => $role, 'employee_id' => $emp->id, 'is_active' => true,
        ]);
    }

    public function test_login_with_username_and_forced_password_change(): void
    {
        $u = $this->makeUser('karu', ['username' => 'KA044', 'must_change_password' => true]);

        $this->post('/login', ['login' => 'KA044', 'password' => 'rahasia123'])->assertRedirect(route('profile.edit'));
        $this->get('/forms/produksi')->assertRedirect(route('profile.edit'));

        $this->put('/profile/password', ['current_password' => 'rahasia123', 'password' => 'BaruSekali9', 'password_confirmation' => 'BaruSekali9'])
            ->assertRedirect(route('forms.production.index'));
        $this->assertFalse($u->fresh()->must_change_password);
        $this->get('/forms/produksi')->assertOk();
    }

    public function test_inactive_user_cannot_login(): void
    {
        $this->makeUser('viewer', ['username' => 'nonaktif', 'is_active' => false]);
        $this->post('/login', ['login' => 'nonaktif', 'password' => 'rahasia123'])->assertSessionHasErrors('login');
        $this->assertGuest();
    }

    public function test_menus_follow_role(): void
    {
        $viewer = $this->makeUser('viewer');
        $this->actingAs($viewer)->get('/imports')->assertForbidden();
        $this->actingAs($viewer)->get('/forms/produksi')->assertForbidden();
        $this->actingAs($viewer)->get('/employees')->assertForbidden();

        $produksi = $this->makeUser('produksi');
        $this->actingAs($produksi)->get('/forms/produksi')->assertOk();          // boleh melihat
        $this->actingAs($produksi)->get('/forms/produksi/create')->assertForbidden(); // tidak boleh mengisi
        $this->actingAs($produksi)->get('/employees')->assertForbidden();

        $karu = $this->makeUser('karu');
        $this->actingAs($karu)->get('/imports')->assertForbidden();
        // form baru hanya lewat kartu area: tanpa area diarahkan ke kartu area hari ini
        $this->actingAs($karu)->get('/forms/evaluasi/create')->assertRedirect(route('forms.evaluation.day', now()->toDateString()));
        $this->actingAs($karu)->get('/forms/evaluasi')->assertOk()
            ->assertSee(route('forms.evaluation.day', now()->toDateString()))->assertDontSee(route('forms.evaluation.create').'"', false);

        $master = $this->makeUser('master');
        $this->actingAs($master)->get('/employees')->assertOk();
        $this->actingAs($master)->get('/activity')->assertOk();

        // Monitoring Karu: halaman sendiri di menu Form karu, bukan di dashboard; karu ikut melihat
        $this->actingAs($viewer)->get('/forms/monitoring')->assertForbidden();
        $this->actingAs($karu)->get('/forms/monitoring')->assertOk();
        $this->actingAs($karu)->getJson('/forms/monitoring/data')->assertOk();
        $this->actingAs($karu)->get('/')->assertOk();
        // karu tidak bisa export data form
        $this->actingAs($karu)->get('/forms/produksi/export')->assertForbidden();
        $this->actingAs($karu)->get('/forms/produksi')->assertOk()->assertDontSee('Export Excel');
        $this->actingAs($produksi)->get('/forms/monitoring')->assertOk()->assertSee('Performance mesin')->assertSee('Presentase actual / planning')->assertDontSee('vs data admin');
        $this->actingAs($master)->getJson('/forms/monitoring/data')->assertOk()->assertJsonStructure(['kpi', 'kpi_change', 'month' => ['days', 'total_pcs'], 'machines', 'ng_top']);

        $dash = $this->actingAs($viewer)->getJson('/dashboard/data')->assertOk()->json();
        $this->assertArrayNotHasKey('karu', $dash);
        $this->assertArrayNotHasKey('scatter', $dash);
        $this->actingAs($viewer)->get('/')->assertOk()->assertDontSee('Kontrol Karu')->assertDontSee('data janggal');
    }

    public function test_karu_production_form_is_saved_edited_deleted_with_audit_trail(): void
    {
        $karu = $this->makeUser('karu');
        $laser = Machine::create(['code' => 'CUTL-501', 'type' => 'CUTL']);
        $setup = FormOption::create(['group' => 'setup', 'label' => 'Setting Awal']);
        $bongkar = FormOption::create(['group' => 'bongkar', 'label' => 'Bongkar Pasang Cekam']);
        $dtLaser = FormOption::create(['group' => 'dt', 'machine_type' => 'laser', 'label' => 'Ganti Gas']);
        $dtExs = FormOption::create(['group' => 'dt', 'machine_type' => 'exs', 'label' => 'Pembersihan Dies']);

        $payload = fn (array $item = []) => [
            'form_date' => now()->subDays(3)->toDateString(), // back date
            'operator_name' => 'Budi Operator', 'shift' => 2,
            'items' => [array_merge([
                'machine_type' => 'laser', 'machine_id' => $laser->id, 'order_no' => '408894', 'dimension' => 'Ø10 × 1,3 × 862',
                'planned_start' => '07:30', 'planned_qty' => 1200, 'working_minutes' => 430, 'cutting_minutes' => 360, 'std_output' => 200, 'act_output' => 170, 'ok_qty' => 1000, 'note' => 'Produksi lancar',
                'problems' => [
                    ['kind' => 'setup', 'option_id' => $setup->id, 'minutes' => 20],
                    ['kind' => 'bongkar', 'option_id' => $bongkar->id, 'minutes' => 10],
                    ['kind' => 'dt', 'option_id' => $dtLaser->id, 'minutes' => 25],
                    ['kind' => 'dt', 'option_id' => null, 'other_text' => 'Tunggu forklift', 'minutes' => 15],
                ],
            ], $item)],
        ];

        // opsi DT khusus EXS tidak boleh dipakai di mesin laser
        $bad = $payload(['problems' => [['kind' => 'dt', 'option_id' => $dtExs->id, 'minutes' => 5]]]);
        $this->actingAs($karu)->postJson('/forms/produksi', $bad)->assertStatus(422)->assertJsonValidationErrors('items.0.problems.0.option_id');

        // opsi Set Up tidak boleh dipakai untuk Bongkar
        $bad = $payload(['problems' => [['kind' => 'bongkar', 'option_id' => $setup->id, 'minutes' => 5]]]);
        $this->actingAs($karu)->postJson('/forms/produksi', $bad)->assertStatus(422)->assertJsonValidationErrors('items.0.problems.0.option_id');

        // shift cukup 1, 2, atau 3 (tanpa jam); selain itu / kosong ditolak
        $this->actingAs($karu)->postJson('/forms/produksi', ['shift' => 4] + $payload())->assertStatus(422)->assertJsonValidationErrors('shift');
        $this->actingAs($karu)->postJson('/forms/produksi', ['shift' => null] + $payload())->assertStatus(422)->assertJsonValidationErrors(['shift' => 'Pilih shift.']);

        // tanggal: paling lama 31 hari ke belakang (01/01/1900 ditolak), format harus Y-m-d
        $this->actingAs($karu)->postJson('/forms/produksi', ['form_date' => '1900-01-01'] + $payload())->assertStatus(422)
            ->assertJsonValidationErrors(['form_date' => 'Tanggal paling lama 31 hari ke belakang ('.now()->subDays(31)->format('d/m/Y').').']);
        $this->actingAs($karu)->postJson('/forms/produksi', ['form_date' => now()->subDays(32)->toDateString()] + $payload())->assertStatus(422)->assertJsonValidationErrors('form_date');
        $this->actingAs($karu)->postJson('/forms/produksi', ['form_date' => 'kemarin'] + $payload())->assertStatus(422)->assertJsonValidationErrors('form_date');

        $this->actingAs($karu)->postJson('/forms/produksi', $payload(['planned_qty' => -1]))->assertStatus(422)->assertJsonValidationErrors('items.0.planned_qty');
        // act output hitungan tidak wajar (10 juta pcs ÷ 360 mnt × 60) ditolak
        $this->actingAs($karu)->postJson('/forms/produksi', $payload(['ok_qty' => 10000000]))->assertStatus(422)
            ->assertJsonValidationErrors(['items.0.act_output' => 'Act output lebih dari 100.000 pcs/jam. Cek lagi Hasil OK / Reject / NC dan cutting time.']);

        // kolom wajib (*), termasuk keterangan; reject & NC boleh kosong (tidak dikirim di payload)
        $this->actingAs($karu)->postJson('/forms/produksi', $payload(['order_no' => null, 'dimension' => null, 'std_output' => null, 'ok_qty' => null, 'planned_start' => null, 'planned_qty' => null, 'note' => '']))
            ->assertStatus(422)->assertJsonValidationErrors(['items.0.order_no', 'items.0.dimension', 'items.0.std_output', 'items.0.ok_qty', 'items.0.planned_start', 'items.0.planned_qty', 'items.0.note'])
            ->assertJsonMissingValidationErrors(['items.0.second_grade_qty', 'items.0.nc_qty']);
        $noMinutes = $payload(['problems' => [['kind' => 'setup', 'option_id' => $setup->id, 'minutes' => null]]]);
        $this->actingAs($karu)->postJson('/forms/produksi', $noMinutes)->assertStatus(422)->assertJsonValidationErrors('items.0.problems.0.minutes');

        // Set Up + Bongkar + DT wajib pas dengan selisih waktu kerja − cutting time (430 − 360 = 70 mnt; payload memakai tepat 70)
        $this->actingAs($karu)->postJson('/forms/produksi', $payload(['cutting_minutes' => 361]))
            ->assertStatus(422)->assertJsonValidationErrors('items.0.problem_minutes');
        $this->actingAs($karu)->postJson('/forms/produksi', $payload(['working_minutes' => 432]))->assertStatus(422)
            ->assertJsonValidationErrors(['items.0.problem_minutes' => 'Total menit Set Up + Bongkar + Downtime baru 70 dari 72 mnt (waktu kerja − cutting time). Isi sisa 2 mnt lagi.']);

        // Reject diisi → keterangan reject wajib; Hasil NC diisi → keterangan NC wajib
        $this->actingAs($karu)->postJson('/forms/produksi', $payload(['second_grade_qty' => 5, 'nc_qty' => 2]))
            ->assertStatus(422)->assertJsonValidationErrors([
                'items.0.reject_reason' => 'Keterangan reject wajib diisi karena ada reject.',
                'items.0.nc_reason' => 'Keterangan NC wajib diisi karena ada hasil NC.',
            ]);

        // "Lainnya" tanpa teks ditolak
        $bad = $payload(['problems' => [['kind' => 'dt', 'option_id' => null, 'other_text' => '', 'minutes' => 5]]]);
        $this->actingAs($karu)->postJson('/forms/produksi', $bad)->assertStatus(422);

        $this->actingAs($karu)->postJson('/forms/produksi', $payload(['second_grade_qty' => 5, 'reject_reason' => 'Burry', 'nc_qty' => 2, 'nc_reason' => 'OD kurang']))->assertOk()->assertJsonStructure(['redirect']);
        $form = ProductionForm::firstOrFail();
        $this->assertSame(['Burry', 'OD kurang', 'Produksi lancar'], [$form->items->first()->reject_reason, $form->items->first()->nc_reason, $form->items->first()->note]);
        $this->assertSame($karu->id, $form->user_id);
        $this->assertSame($karu->employee_id, $form->employee_id);
        $this->assertSame(4, $form->items->first()->problems()->count());
        $this->assertSame('408894', $form->items->first()->order_no);
        $this->assertSame([1200, '07:30'], [$form->items->first()->planned_qty, substr($form->items->first()->planned_start, 0, 5)]);
        // act output dihitung server: (OK 1000 + reject 5 + NC 2) ÷ cutting 360 mnt × 60; isian act_output 170 diabaikan
        $this->assertSame(167.83, (float) $form->items->first()->act_output);
        $this->assertDatabaseHas('production_form_problems', ['kind' => 'bongkar', 'form_option_id' => $bongkar->id, 'minutes' => 10]);
        $this->assertDatabaseHas('activity_logs', ['subject_type' => 'production_form', 'subject_id' => $form->id, 'action' => 'create', 'user_id' => $karu->id]);

        // edit: hasil OK berubah -> tercatat sebelum & sesudah
        $this->actingAs($karu)->putJson("/forms/produksi/{$form->id}", $payload(['ok_qty' => 950, 'second_grade_qty' => 5, 'reject_reason' => 'Burry', 'nc_qty' => 2, 'nc_reason' => 'OD kurang']))->assertOk();
        $log = ActivityLog::where('subject_id', $form->id)->where('action', 'update')->firstOrFail();
        $this->assertSame(1000, $log->changes['old']['Mesin #1 OK']);
        $this->assertSame(950, $log->changes['new']['Mesin #1 OK']);
        $this->assertSame('Jabatan karu', $log->user_position);
        $this->assertContains(['Mesin #1 OK', '1000', '950'], $log->changeRows());
        $this->assertSame(159.5, (float) $form->fresh()->items->first()->act_output); // (950 + 5 + 2) ÷ 360 × 60
        // karu: tabel & detail form miliknya + tombol Edit, tanpa nama / riwayat input
        $areaPage = route('forms.production.area', [$form->form_date->toDateString(), 'semua']);
        $this->actingAs($karu)->get($areaPage)->assertOk()
            ->assertSee(route('forms.production.edit', $form))->assertSee('CUTL-501 · 408894')->assertDontSee('Terakhir diedit')
            ->assertSee('<span class="chip chip-warn">83,7%</span>', false); // cutting 360 / waktu kerja 430
        $this->actingAs($karu)->get("/forms/produksi/{$form->id}")->assertOk()->assertDontSee('Lihat 1 perubahan')->assertDontSee('Terakhir diubah')
            ->assertSee('83,7%')->assertSee('0,5%'); // NG rate = reject 5 / (OK 950 + reject 5 + NC 2)
        $this->assertSame(['good', 'warn', 'warn', 'crit'], array_map(ProductionForm::cuttingLevel(...), [100.0, 99.9, 80.0, 79.9]));

        // supervisor: melihat nama karu, siapa & kapan input / edit, tapi tidak bisa mengubah
        $admin = $this->makeUser('produksi');
        $this->actingAs($admin)->get($areaPage)->assertOk()
            ->assertSee($karu->name)->assertSee('Terakhir diedit')->assertDontSee(route('forms.production.edit', $form));
        $this->actingAs($admin)->get("/forms/produksi/{$form->id}")->assertOk()->assertSee('Terakhir diubah')->assertSee('Lihat 2 perubahan'); // OK & act output
        $this->actingAs($admin)->get("/forms/produksi/{$form->id}/edit")->assertForbidden();

        // karu lain tidak boleh melihat / mengubah / melihat di tabel
        $other = $this->makeUser('karu');
        $this->actingAs($other)->get('/forms/produksi')->assertOk()->assertDontSee('408894');
        $this->actingAs($other)->get("/forms/produksi/{$form->id}")->assertForbidden();
        $this->actingAs($other)->putJson("/forms/produksi/{$form->id}", $payload())->assertForbidden();

        // hasil OK tidak berpacu pada qty planning: planning 0 (PRO tanpa planning) tetap bisa diisi hasil OK
        $this->actingAs($karu)->putJson("/forms/produksi/{$form->id}", $payload(['planned_qty' => 0, 'ok_qty' => 5000]))->assertOk();
        $this->assertSame([0, 5000], [$form->items()->first()->planned_qty, $form->items()->first()->ok_qty]);

        // hapus = soft delete, tetap bisa ditelusuri
        $this->actingAs($karu)->delete("/forms/produksi/{$form->id}")->assertRedirect();
        $this->assertSoftDeleted('production_forms', ['id' => $form->id, 'deleted_by' => $karu->id]);
        $this->assertDatabaseHas('activity_logs', ['subject_id' => $form->id, 'action' => 'delete']);
        $this->assertDatabaseCount('production_form_items', 1);
    }

    public function test_production_list_goes_from_dates_to_area_cards_to_forms_with_colored_dt(): void
    {
        $karu = $this->makeUser('karu');
        $machine = Machine::create(['code' => 'CUTL-501', 'type' => 'CUTL']);
        [$a1, $a2] = [Area::create(['name' => 'Area 01']), Area::create(['name' => 'Area 02'])];
        $date = now()->subDay()->toDateString();
        $make = function (?Area $area, string $pro, array $problems, string $day) use ($karu, $machine) {
            $form = ProductionForm::create(['form_date' => $day, 'shift' => 3, 'area_id' => $area?->id, 'user_id' => $karu->id]);
            DB::table('production_forms')->where('id', $form->id)->update(['form_date' => $day]); // kolom DATE seperti di MySQL
            $item = $form->items()->create(['machine_id' => $machine->id, 'machine_type' => 'laser', 'order_no' => $pro, 'ok_qty' => 100, 'note' => 'Lancar', 'sort' => 0]);
            foreach ($problems as [$kind, $minutes]) {
                $item->problems()->create(['kind' => $kind, 'other_text' => 'Uji', 'minutes' => $minutes]);
            }
        };
        // DT dihitung dari problem DT saja: set up / bongkar tidak ikut warna DT
        $make($a1, '400010', [['dt', 10], ['setup', 30], ['bongkar', 15]], $date);
        $make($a1, '400015', [['dt', 15]], $date);
        $make($a2, '400020', [['dt', 20]], $date);
        $make($a2, '400099', [['dt', 5]], now()->subDays(2)->toDateString());
        $supervisor = $this->makeUser('produksi');

        // 1. daftar tanggal: ringkasan per tanggal
        $this->actingAs($supervisor)->get('/forms/produksi')->assertOk()
            ->assertSee(route('forms.production.day', $date))
            ->assertSee('3 form · 2 area · 1 karu · DT 45 mnt')->assertDontSee('Hijau 1')
            ->assertDontSee('CUTL-501 · 400010');
        $this->actingAs($supervisor)->get('/forms/produksi?dt=crit')->assertOk()
            ->assertSee(route('forms.production.day', ['date' => $date, 'dt' => 'crit']))->assertDontSee(route('forms.production.day', now()->subDays(2)->toDateString()));

        // 2. kartu area pada tanggal itu
        $this->actingAs($supervisor)->get(route('forms.production.day', $date))->assertOk()
            ->assertSeeInOrder(['Area 01', '2 form · 1 karu', 'DT 25 mnt', 'Area 02', '1 form · 1 karu', 'DT 20 mnt'])->assertDontSee('Hijau 1')
            ->assertSee(route('forms.production.area', [$date, $a1->id]));

        // 3. data form di area itu, kotak DT berwarna; filter DT ikut berlaku
        $this->actingAs($supervisor)->get(route('forms.production.area', [$date, $a1->id]))->assertOk()
            ->assertSeeInOrder(['400010', 'chip-ok', '10 mnt'])->assertSeeInOrder(['400015', 'chip-warn', '15 mnt'])
            ->assertDontSee('CUTL-501 · 400020');
        $this->actingAs($supervisor)->get(route('forms.production.area', [$date, $a1->id, 'dt' => 'warn']))->assertOk()
            ->assertSee('CUTL-501 · 400015')->assertDontSee('CUTL-501 · 400010');
        $this->actingAs($supervisor)->get(route('forms.production.area', [$date, $a2->id]))->assertOk()
            ->assertSeeInOrder(['400020', 'chip-crit', '20 mnt'])->assertDontSee('CUTL-501 · 400099');
        $this->actingAs($supervisor)->get(route('forms.production.area', [$date, 'xyz']))->assertNotFound();
        $this->assertSame('Supervisor', User::ROLES['produksi']);
    }

    public function test_area_page_counts_the_planning_qty_of_a_pro_only_once_per_day(): void
    {
        $karu = $this->makeUser('karu');
        $machine = Machine::create(['code' => 'CUTL-501', 'type' => 'CUTL']);
        $area = Area::create(['name' => 'Area 01']);
        $date = now()->subDay()->toDateString();
        $form = function (int $shift, array $items) use ($karu, $machine, $area, $date) {
            $f = ProductionForm::create(['form_date' => $date, 'shift' => $shift, 'area_id' => $area->id, 'user_id' => $karu->id]);
            foreach ($items as $i => [$pro, $plan]) {
                $f->items()->create(['machine_id' => $machine->id, 'machine_type' => 'laser', 'order_no' => $pro, 'planned_qty' => $plan, 'ok_qty' => 10, 'sort' => $i]);
            }
        };
        // PRO 400010 jalan di shift 1 & 2 (dan dua baris di shift 1): planning diambil yang pertama, 1000
        $form(1, [['400010', 1000], ['400010', 1000], ['400020', 250]]);
        $form(2, [['400010', 800]]);

        $this->actingAs($this->makeUser('produksi'))->get(route('forms.production.area', [$date, $area->id]))->assertOk()
            ->assertSee('Qty planning 1.250 pcs')
            ->assertSeeInOrder(['Shift 1', '1.250', 'Shift 2', '800']);
    }

    public function test_old_production_form_stays_editable_on_its_own_date_and_exactly_150_percent_is_accepted(): void
    {
        $karu = $this->makeUser('karu');
        $machine = Machine::create(['code' => 'CUTP-501', 'type' => 'CUTP']);
        $oldDate = now()->subDays(60)->toDateString();
        $form = ProductionForm::create(['form_date' => $oldDate, 'shift' => 1, 'user_id' => $karu->id, 'created_by' => $karu->id]);
        $payload = fn (string $date) => ['form_date' => $date, 'operator_name' => 'Budi Operator', 'shift' => 1, 'items' => [[
            'machine_id' => $machine->id, 'order_no' => '408894', 'dimension' => 'Ø10', 'planned_start' => '07:30', 'planned_qty' => 10,
            'working_minutes' => 400, 'cutting_minutes' => 400, 'std_output' => 200, 'act_output' => 170, 'ok_qty' => 15, 'note' => 'Lancar',
        ]]];

        // data lama (60 hari lalu) tetap bisa diedit selama tanggalnya tidak diganti; hasil tepat 150% planning diterima
        $this->actingAs($karu)->putJson("/forms/produksi/{$form->id}", $payload($oldDate))->assertOk();
        $this->assertSame(15, $form->items()->sole()->ok_qty);
        // dipindah ke tanggal lama lain → kena batas 31 hari
        $this->actingAs($karu)->putJson("/forms/produksi/{$form->id}", $payload(now()->subDays(59)->toDateString()))
            ->assertStatus(422)->assertJsonValidationErrors('form_date');
    }

    public function test_production_form_from_an_area_card_locks_the_area_and_its_machines(): void
    {
        $karu = $this->makeUser('karu');
        [$a1, $a2] = [Area::create(['name' => 'Area 01']), Area::create(['name' => 'Area 02'])];
        $inArea = Machine::create(['code' => 'CUTP-501', 'type' => 'CUTP', 'area_id' => $a1->id]);
        $otherArea = Machine::create(['code' => 'CUTP-502', 'type' => 'CUTP', 'area_id' => $a2->id]);
        $payload = fn (Machine $machine, string $pro = '408894') => ['form_date' => now()->toDateString(), 'operator_name' => 'Budi Operator', 'shift' => 1, 'area_id' => $a1->id, 'items' => [[
            'machine_id' => $machine->id, 'order_no' => $pro, 'dimension' => 'Ø10', 'planned_start' => '07:30', 'planned_qty' => 10,
            'working_minutes' => 400, 'cutting_minutes' => 400, 'std_output' => 200, 'act_output' => 170, 'ok_qty' => 10, 'note' => 'Lancar',
        ]]];

        // dari kartu area: tanpa dropdown area, area tampil tetap
        $this->actingAs($karu)->get(route('forms.production.create', ['date' => now()->toDateString(), 'area_id' => $a1->id]))->assertOk()
            ->assertSee('Mesin hanya dari Area 01. Untuk area lain, buka kartu area tersebut.')->assertDontSee('<option value="">Semua area</option>', false);
        // tanpa area (bukan dari kartu): diarahkan ke kartu area tanggal itu / hari ini, daftar tanggal tidak menawarkan form tanpa area
        $this->actingAs($karu)->get(route('forms.production.create', ['date' => '2026-12-01']))->assertRedirect(route('forms.production.day', '2026-12-01'));
        $this->actingAs($karu)->get(route('forms.production.create', ['area_id' => 999]))->assertRedirect(route('forms.production.day', now()->toDateString()));
        $this->actingAs($karu)->get(route('forms.production.index'))->assertOk()
            ->assertSee(route('forms.production.day', now()->toDateString()))->assertDontSee(route('forms.production.create').'"', false);

        $this->actingAs($karu)->postJson('/forms/produksi', $payload($otherArea))->assertStatus(422)
            ->assertJsonValidationErrors(['items.0.machine_id' => 'Mesin CUTP-502 bukan mesin di area yang dipilih.']);
        $this->actingAs($karu)->postJson('/forms/produksi', $payload($inArea))->assertOk();

        // form lama yang mesinnya beda area tetap bisa diedit selama mesinnya tidak diganti
        $old = ProductionForm::create(['form_date' => now()->toDateString(), 'shift' => 2, 'area_id' => $a1->id, 'user_id' => $karu->id, 'created_by' => $karu->id]);
        $old->items()->create(['machine_id' => $otherArea->id, 'machine_type' => 'umum', 'order_no' => '408895']);
        $this->actingAs($karu)->putJson("/forms/produksi/{$old->id}", ['shift' => 2] + $payload($otherArea, '408895'))->assertOk();
    }

    public function test_production_list_ignores_malformed_filters_and_rejects_bad_dates_and_areas(): void
    {
        $supervisor = $this->makeUser('produksi');

        // filter dikirim sebagai array / teks ngawur: halaman tetap tampil, tidak error 500
        $this->actingAs($supervisor)->get('/forms/produksi?from[]=x&to=bukan-tanggal&area_id[]=1&dt[]=crit&shift[]=1')->assertOk();
        $this->actingAs($supervisor)->get('/forms/produksi?from=2026-02-31&dt=ungu')->assertOk();
        $this->actingAs($supervisor)->get('/forms/produksi/export?from[]=x&area_id[]=1&dt[]=crit')->assertOk();

        // tanggal yang tidak ada / area yang tidak ada → 404
        $this->actingAs($supervisor)->get('/forms/produksi/hari/2026-02-31')->assertNotFound();
        $this->actingAs($supervisor)->get('/forms/produksi/hari/2026-13-01/semua')->assertNotFound();
        $this->actingAs($supervisor)->get('/forms/produksi/hari/2026-12-01/999')->assertNotFound();
        $this->actingAs($supervisor)->get('/forms/produksi/hari/2026-12-01/semua')->assertOk();
    }

    public function test_production_export_writes_formula_like_text_as_plain_text(): void
    {
        $karu = $this->makeUser('karu');
        $machine = Machine::create(['code' => 'CUTL-501', 'type' => 'CUTL']);
        $form = ProductionForm::create(['form_date' => now()->subDay()->toDateString(), 'shift' => 1, 'user_id' => $karu->id]);
        $form->items()->create(['machine_id' => $machine->id, 'machine_type' => 'laser', 'order_no' => '408894', 'ok_qty' => 10,
            'note' => '=HYPERLINK("http://contoh.test","klik")', 'sort' => 0]);

        $res = $this->actingAs($this->makeUser('produksi'))->get('/forms/produksi/export')->assertOk();
        $tmp = tempnam(sys_get_temp_dir(), 'rek').'.xlsx';
        file_put_contents($tmp, $res->streamedContent());
        $ws = IOFactory::load($tmp)->getSheet(0);
        @unlink($tmp);

        $headers = $ws->rangeToArray('A1:'.$ws->getHighestColumn().'1')[0];
        $cell = $ws->getCell([array_search('Keterangan', $headers, true) + 1, 2]);
        $this->assertContains($cell->getDataType(), ['s', 'inlineStr'], 'isian "=..." tidak boleh menjadi rumus');
        $this->assertSame('=HYPERLINK("http://contoh.test","klik")', (string) $cell->getValue());
    }

    public function test_production_form_rejects_bad_pro_zero_std_output_wrong_machine_type_and_double_input(): void
    {
        $karu = $this->makeUser('karu');
        $exs = Machine::create(['code' => 'EXSW-501', 'type' => 'EXSW']);
        $other = Machine::create(['code' => 'CUTP-501', 'type' => 'CUTP']);
        $dtLaser = FormOption::create(['group' => 'dt', 'machine_type' => 'laser', 'label' => 'Ganti Gas']);
        $item = fn (array $o = []) => array_merge([
            'machine_type' => 'exs', 'machine_id' => $exs->id, 'order_no' => '408894', 'dimension' => 'Ø10', 'planned_start' => '07:30', 'planned_qty' => 1000,
            'working_minutes' => 400, 'cutting_minutes' => 400, 'std_output' => 200, 'act_output' => 170, 'ok_qty' => 1000, 'note' => 'Lancar',
        ], $o);
        $payload = fn (array $items) => ['form_date' => now()->subDay()->toDateString(), 'operator_name' => 'Budi Operator', 'shift' => 1, 'items' => $items];

        $this->actingAs($karu)->postJson('/forms/produksi', $payload([$item(['order_no' => "99'01<b>", 'std_output' => 0])]))->assertStatus(422)
            ->assertJsonValidationErrors(['items.0.order_no' => 'No. PRO hanya boleh berisi angka.', 'items.0.std_output' => 'Std output harus lebih dari 0.']);

        // jenis mesin dari data mesin: isian "laser" untuk mesin EXS diabaikan, sehingga opsi DT laser ditolak
        $this->actingAs($karu)->postJson('/forms/produksi', $payload([$item(['machine_type' => 'laser', 'problems' => [['kind' => 'dt', 'option_id' => $dtLaser->id, 'minutes' => 5]]])]))
            ->assertStatus(422)->assertJsonValidationErrors('items.0.problems.0.option_id');
        $this->actingAs($karu)->postJson('/forms/produksi', $payload([$item(['machine_type' => 'laser'])]))->assertOk();
        $form = ProductionForm::sole();
        $this->assertSame('exs', $form->items->first()->machine_type);

        // input dobel: baris kembar di satu form & form lain di tanggal + shift yang sama ditolak; mesin lain / edit form sendiri boleh
        $this->actingAs($karu)->postJson('/forms/produksi', $payload([$item(['machine_id' => $other->id]), $item(['machine_id' => $other->id])]))
            ->assertStatus(422)->assertJsonValidationErrors(['items.1.order_no' => 'Mesin CUTP-501 dengan PRO 408894 sudah ada di baris #1 form ini.']);
        $this->actingAs($karu)->postJson('/forms/produksi', $payload([$item()]))
            ->assertStatus(422)->assertJsonValidationErrors(['items.0.order_no' => 'Mesin EXSW-501 PRO 408894 shift 1 tanggal ini sudah diinput oleh '.$karu->name.'. Edit form yang sudah ada, jangan input ulang.']);
        $this->actingAs($karu)->postJson('/forms/produksi', ['shift' => 2] + $payload([$item()]))->assertOk();
        $this->actingAs($karu)->putJson("/forms/produksi/{$form->id}", $payload([$item(['ok_qty' => 900])]))->assertOk();

        // data lama dengan std output 0 tidak membuat halaman detail error
        $form->items()->update(['std_output' => 0]);
        $this->actingAs($karu)->get("/forms/produksi/{$form->id}")->assertOk();
    }

    public function test_karu_deletes_several_production_forms_and_returns_to_the_area_page(): void
    {
        $karu = $this->makeUser('karu');
        $other = $this->makeUser('karu');
        $form = function (User $u, string $date): ProductionForm {
            $form = ProductionForm::create(['form_date' => $date, 'shift' => 1, 'user_id' => $u->id, 'created_by' => $u->id]);
            DB::table('production_forms')->where('id', $form->id)->update(['form_date' => $date]); // kolom DATE seperti di MySQL

            return $form;
        };
        $first = $form($karu, '2026-11-21');
        $second = $form($karu, '2026-11-21');
        $kept = $form($karu, '2026-11-22');
        $foreign = $form($other, '2026-11-21');
        $filtered = route('forms.production.area', ['2026-11-21', 'semua', 'shift' => 1]);

        $this->actingAs($karu)->get($filtered)->assertOk()->assertSee(route('forms.production.destroy-many'));

        // form milik karu lain tidak ikut terhapus
        $this->actingAs($karu)->post(route('forms.production.destroy-many'), ['ids' => [$first->id, $foreign->id]])->assertForbidden();
        $this->assertNotSoftDeleted($first);

        $this->actingAs($karu)->post(route('forms.production.destroy-many'), ['ids' => [], 'from' => '2026-11-21'])
            ->assertSessionHasErrors('ids');

        $this->actingAs($karu)->post(route('forms.production.destroy-many'), [
            'ids' => [$first->id, $second->id], 'back' => $filtered,
        ])->assertRedirect($filtered)->assertSessionHas('success', '2 form dihapus. Riwayatnya tetap tersimpan di log aktivitas.');
        $this->assertSoftDeleted($first);
        $this->assertSoftDeleted($second);
        $this->assertNotSoftDeleted($kept);
        $this->assertSame(2, ActivityLog::where('action', 'delete')->count());

        // alamat kembali di luar halaman area Form Rekapan diabaikan (cegah open redirect)
        foreach (['https://contoh.com/forms/produksi/hari/2026-11-23/semua', route('forms.production.index').'/hari/2026-11-23/semua@contoh.com',
            route('forms.production.index').'/hari/2026-11-23/semua'."\nX: y", '//contoh.com'] as $bad) {
            $this->actingAs($karu)->delete(route('forms.production.destroy', $form($karu, '2026-11-23')), ['back' => $bad])
                ->assertRedirect(route('forms.production.index'));
        }
        // hapus satu dari daftar juga kembali ke filter yang sama
        $this->actingAs($karu)->delete(route('forms.production.destroy', $kept), ['from' => '2026-11-22', 'to' => '2026-11-22'])
            ->assertRedirect(route('forms.production.index', ['from' => '2026-11-22', 'to' => '2026-11-22']));
    }

    public function test_evaluation_form_with_multiple_checks(): void
    {
        $karu = $this->makeUser('karu');
        $m = Machine::create(['code' => 'CUTP-501', 'type' => 'CUTP']);
        $visualNg = FormOption::create(['group' => 'visual', 'label' => 'NG']);
        $apd = FormOption::create(['group' => 'compliance', 'label' => 'Penggunaan APD', 'sort' => 1]);
        $fiveR = FormOption::create(['group' => 'compliance', 'label' => '5R', 'sort' => 2]);
        $jigIn = FormOption::create(['group' => 'jig', 'label' => 'JIG In', 'sort' => 1]);
        $jigLength = FormOption::create(['group' => 'jig', 'label' => 'JIG Panjang', 'sort' => 2]);
        $photo = fn () => DB::table('attachments')->insertGetId(['user_id' => $karu->id, 'path' => 'x.jpg', 'created_at' => now(), 'updated_at' => now()]);

        // Form Daily Supervisor: kolom wajib diisi, kecuali foto (opsional); planning pindah ke Form Rekapan
        $full = fn (array $c = []) => array_merge([
            'check_time' => '15:00', 'machine_id' => $m->id, 'customer' => 'PT. RINNAI INDONESIA', 'dimension' => 'Ø10 × 1,3 × 862',
            'd1' => '10,02', 'd2' => 10.01, 'd3' => 10, 'd4' => 10.02,
            'thickness_mm' => 1.3, 'ib_height_mm' => '-0,2', 'p1' => '28,12', 'p2' => '28,1', 'p3' => 28,
            'jig_option_ids' => [$jigIn->id, $jigLength->id], 'jig_sizes' => [$jigIn->id => 'Ø12'], 'visual_option_id' => $visualNg->id,
            'compliance_option_ids' => [$apd->id, $fiveR->id], 'actual_cutting' => 300, 'problem' => 'Tidak ada', 'attachments' => [$photo()],
        ], $c);
        $this->actingAs($karu)->postJson('/forms/evaluasi', [
            'form_date' => now()->toDateString(), 'operator_name' => 'Budi Operator', 'shift' => 1,
            'checks' => [['machine_id' => $m->id]],
        ])->assertStatus(422)->assertJsonValidationErrors([
            'checks.0.check_time', 'checks.0.customer', 'checks.0.dimension', 'checks.0.d1',
            'checks.0.p1', 'checks.0.actual_cutting', 'checks.0.problem',
        ])->assertJsonMissingValidationErrors(['checks.0.p2', 'checks.0.p3', 'checks.0.planned_start', 'checks.0.planned_qty', 'checks.0.attachments']);
        // maksimal 2 angka di belakang koma; JIG In wajib disertai ukuran jig
        $this->actingAs($karu)->postJson('/forms/evaluasi', [
            'form_date' => now()->toDateString(), 'operator_name' => 'Budi Operator', 'shift' => 1,
            'checks' => [$full(['p1' => '28,123'])],
        ])->assertStatus(422)->assertJsonValidationErrors('checks.0.p1');
        $this->actingAs($karu)->postJson('/forms/evaluasi', [
            'form_date' => now()->toDateString(), 'operator_name' => 'Budi Operator', 'shift' => 1,
            'checks' => [$full(['jig_sizes' => []])],
        ])->assertStatus(422)->assertJsonValidationErrors("checks.0.jig_sizes.{$jigIn->id}");
        $this->actingAs($karu)->postJson('/forms/evaluasi', [
            'form_date' => now()->toDateString(), 'operator_name' => 'Budi Operator', 'shift' => 1,
            'checks' => [$full(['jig_option_ids' => [], 'visual_option_id' => null, 'compliance_option_ids' => []])],
        ])->assertStatus(422)->assertJsonValidationErrors(['checks.0.jig_option_ids', 'checks.0.visual_option_id', 'checks.0.compliance_option_ids']);

        $this->actingAs($karu)->postJson('/forms/evaluasi', [
            'form_date' => now()->toDateString(), 'operator_name' => 'Budi Operator', 'shift' => 1,
            'checks' => [
                $full(),
                $full(['check_time' => '17:00', 'p2' => null, 'p3' => null, 'jig_option_ids' => [], 'jig_other' => 'JIG khusus', 'problem' => 'Burry', 'compliance_option_ids' => [$apd->id], 'attachments' => []]),
            ],
        ])->assertOk();

        // jam cek sesuai isian karu (boleh diubah dari jam sekarang); angka berkoma & IB minus tersimpan
        $first = EvaluationCheck::where('seq', 1)->firstOrFail();
        $this->assertSame(['15:00', '17:00'], EvaluationCheck::orderBy('seq')->pluck('check_time')->map(fn ($t) => substr($t, 0, 5))->all());
        $this->assertEquals([10.02, -0.2, 28.12, 28.1, 28.0], [(float) $first->d1, (float) $first->ib_height_mm, (float) $first->p1, (float) $first->p2, (float) $first->p3]);
        $this->assertSame('JIG In (Ø12), JIG Panjang', $first->jigText());

        $this->assertDatabaseCount('evaluation_checks', 2);
        $this->assertDatabaseHas('evaluation_checks', ['seq' => 2, 'jig_other' => 'JIG khusus', 'p2' => null, 'p3' => null]);
        $this->assertDatabaseHas('customers', ['name' => 'RINNAI INDONESIA']);
        $this->assertDatabaseCount('evaluation_check_compliances', 3); // baris 1: APD + 5R, baris 2: APD

        // opsi grup lain tidak boleh dipakai sebagai kontrol kepatuhan
        $this->actingAs($karu)->postJson('/forms/evaluasi', [
            'form_date' => now()->toDateString(), 'operator_name' => 'Budi Operator', 'shift' => 1,
            'checks' => [$full(['compliance_option_ids' => [$visualNg->id]])],
        ])->assertStatus(422)->assertJsonValidationErrors('checks.0.compliance_option_ids');

        // export ke template PDR/PP/13 yang sudah terisi
        $form = EvaluationForm::first();
        $this->actingAs($karu)->get("/forms/evaluasi/{$form->id}/export")->assertForbidden(); // karu tidak bisa export
        $res = $this->actingAs($this->makeUser('produksi'))->get("/forms/evaluasi/{$form->id}/export")->assertOk();
        $tmp = tempnam(sys_get_temp_dir(), 'pdr').'.xlsx';
        file_put_contents($tmp, $res->streamedContent());
        $ws = IOFactory::load($tmp)->getSheet(0);
        @unlink($tmp);
        $this->assertSame('CUTP-501', $ws->getCell('B11')->getValue());
        $this->assertSame('Cust : RINNAI INDONESIA', $ws->getCell('C11')->getValue());
        $this->assertSame('NG', $ws->getCell('L11')->getValue());
        $this->assertSame('15:00 ✗', $ws->getCell('A11')->getFormattedValue(), 'visual NG: silang merah di samping jam');
        $this->assertSame('DC2626', $ws->getStyle('A11')->getFont()->getColor()->getRGB());
        $this->assertStringContainsString('Penggunaan APD, 5R', $ws->getCell('N11')->getValue());
        $this->assertStringContainsString('Foto: '.Attachment::whereNotNull('attachable_id')->firstOrFail()->url(), $ws->getCell('P11')->getValue());
        $this->assertSame('In/Out : ✓ In (Ø12)', $ws->getCell('K11')->getValue());
        $this->assertSame('28,12 / 28,1 / 28', $ws->getCell('J11')->getValue());
        $this->assertStringContainsString('Jig: Lainnya: JIG khusus', $ws->getCell('P13')->getValue());
    }

    public function test_master_manages_employees_and_accounts(): void
    {
        $master = $this->makeUser('master');
        $this->actingAs($master)->post('/employees', [
            'name' => 'Budi Santoso', 'code' => 'ka 099', 'id_card' => 'ID-123', 'gender' => 'L', 'position' => 'Kepala Regu',
            'create_account' => 1, 'username' => 'KA099', 'role' => 'karu', 'password' => 'awal12345',
        ])->assertRedirect(route('employees.index'));

        $emp = Employee::where('code', 'KA 099')->firstOrFail();
        $user = $emp->user;
        $this->assertSame('karu', $user->role);
        $this->assertTrue($user->must_change_password);
        $this->assertDatabaseHas('activity_logs', ['subject_type' => 'employee', 'subject_id' => $emp->id, 'action' => 'create', 'user_id' => $master->id]);

        // nonaktifkan -> tercatat
        $this->actingAs($master)->put("/employees/{$emp->id}", [
            'name' => 'Budi Santoso', 'code' => 'KA 099', 'position' => 'Kepala Regu', 'username' => 'KA099', 'role' => 'karu', 'is_active' => 0,
        ])->assertRedirect();
        $this->assertFalse($user->fresh()->is_active);
        $this->assertDatabaseHas('activity_logs', ['subject_type' => 'user', 'subject_id' => $user->id, 'action' => 'update']);

        // kartu karyawan
        $this->actingAs($master)->getJson("/employees/{$emp->id}/card")->assertOk()
            ->assertJson(['name' => 'Budi Santoso', 'position' => 'Kepala Regu', 'role' => 'Karu (Kepala Regu)', 'active' => false]);

        // master tidak bisa menonaktifkan dirinya sendiri
        $this->actingAs($master)->put("/employees/{$master->employee_id}", [
            'name' => $master->name, 'username' => $master->username, 'role' => 'master', 'is_active' => 0,
        ])->assertSessionHas('error');
        $this->assertTrue($master->fresh()->is_active);
    }
}
