<?php

namespace Tests\Feature;

use App\Models\Area;
use App\Models\Machine;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class DashboardRevisionTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        return User::create(['name' => 'Admin', 'username' => 'adm1', 'password' => 'rahasia123', 'role' => 'produksi', 'is_active' => true]);
    }

    public function test_process_filter_keeps_only_machines_of_the_chosen_processes_and_kpi_splits_set_up_and_downtime_with_frequency(): void
    {
        $user = $this->admin();
        $haven = Machine::create(['code' => 'CUTP-506', 'type' => 'CUTP']);
        $circle = Machine::create(['code' => 'CUTC-504', 'type' => 'CUTC']);
        $cuth = Machine::create(['code' => 'CUTH-512', 'type' => 'CUTH']);
        $deburing = Machine::create(['code' => 'DEB-502', 'type' => 'DEB']);
        foreach ([[$haven, 100], [$circle, 200], [$cuth, 50], [$deburing, 400]] as [$machine, $ok]) {
            DB::table('daily_machine_summaries')->insert([
                'production_date' => '2026-11-05', 'shift' => 1, 'machine_id' => $machine->id, 'ok_qty' => $ok, 'working_minutes' => 600, 'cutting_minutes' => 480,
            ]);
        }
        $setup = DB::table('downtime_categories')->insertGetId(['key' => 'setup', 'name' => 'Set Up']);
        $downtime = DB::table('downtime_categories')->insertGetId(['key' => 'downtime', 'name' => 'Downtime']);
        $awal = DB::table('downtime_reasons')->insertGetId(['downtime_category_id' => $setup, 'key' => 'seting awal', 'name' => 'Seting Awal']);
        $lt = DB::table('downtime_reasons')->insertGetId(['downtime_category_id' => $downtime, 'key' => 'verifikasi lt', 'name' => 'Verifikasi LT']);
        $summary = fn (string $date, int $shift, Machine $m, int $reason, int $cat, int $minutes) => DB::table('daily_downtime_summaries')->insert([
            'production_date' => $date, 'shift' => $shift, 'machine_id' => $m->id, 'downtime_reason_id' => $reason, 'downtime_category_id' => $cat,
            'minutes' => $minutes, 'occurrences' => 1,
        ]);
        $summary('2026-11-05', 1, $haven, $lt, $downtime, 30);
        $summary('2026-11-05', 2, $haven, $lt, $downtime, 15);
        $summary('2026-11-05', 1, $haven, $awal, $setup, 60);
        $summary('2026-11-05', 1, $circle, $lt, $downtime, 45);
        $summary('2026-11-05', 1, $deburing, $lt, $downtime, 600);
        $summary('2026-11-04', 1, $haven, $lt, $downtime, 30); // periode pembanding (4 Nov)

        $d = $this->actingAs($user)->getJson('/dashboard/data?from=2026-11-05&to=2026-11-05&period=day&processes=Haven,Circle')->assertOk()->json();

        // Circle = CUTC + CUTH + CUTS
        $this->assertSame(['CUTC-504', 'CUTH-512', 'CUTP-506'], array_column($d['machines'], 'code'));
        $this->assertSame(350, $d['kpi']['ok']);
        $this->assertEquals([1.5, 3, 1.0, 1], [$d['kpi']['downtime_hours'], $d['kpi']['downtime_freq'], $d['kpi']['setup_hours'], $d['kpi']['setup_freq']]);
        $this->assertSame(1, $d['kpi_prev']['downtime_freq']);

        // pilihan mesin tetap mengalahkan proses; nilai aneh di proses diabaikan
        $d = $this->actingAs($user)->getJson("/dashboard/data?from=2026-11-05&to=2026-11-05&period=day&processes=Haven,x';--&machine_ids={$haven->id}")->assertOk()->json();
        $this->assertSame(['CUTP-506'], array_column($d['machines'], 'code'));
        $this->assertSame(['Haven'], $d['filters']['processes']);

        // rincian downtime semua mesin terfilter: menit & id mesin untuk AVG per kejadian dan klik ke satu mesin
        $x = $this->actingAs($user)->getJson('/dashboard/downtime-detail?from=2026-11-05&to=2026-11-05&category=downtime&processes=Haven')->assertOk()->json();
        $this->assertSame([['Verifikasi LT', 45, 2]], array_map(fn ($r) => [$r['name'], $r['minutes'], $r['occurrences']], $x['reasons']));
        $this->assertSame([['id' => $haven->id, 'code' => 'CUTP-506', 'minutes' => 45, 'occurrences' => 2]],
            array_map(fn ($m) => array_intersect_key($m, array_flip(['id', 'code', 'minutes', 'occurrences'])), $x['machines']));
    }

    public function test_kpi_dept_comes_from_imported_data_and_kpi_individu_from_the_karus_own_forms(): void
    {
        $admin = $this->admin();
        $area3 = Area::create(['name' => 'Area 03']);
        $area2 = Area::create(['name' => 'Area 02']);
        $machine = Machine::create(['code' => 'CUTP-506', 'type' => 'CUTP']);
        $syarif = User::create(['name' => 'Syarif', 'username' => 'syarif', 'password' => 'rahasia123', 'role' => 'karu', 'area_id' => $area3->id, 'is_active' => true]);
        $other = User::create(['name' => 'Purwadi', 'username' => 'purwadi', 'password' => 'rahasia123', 'role' => 'karu', 'area_id' => $area3->id, 'is_active' => true]);

        $row = fn (string $date, Area $area, int $ok, int $reject, int $total, int $working, int $cutting) => DB::table('daily_machine_summaries')->insert([
            'production_date' => $date, 'shift' => 1, 'machine_id' => $machine->id, 'area_id' => $area->id, 'report_count' => 1,
            'ok_qty' => $ok, 'reject_qty' => $reject, 'total_cutting_qty' => $total, 'working_minutes' => $working, 'cutting_minutes' => $cutting,
        ]);
        $row('2026-11-05', $area3, 1000, 20, 1050, 600, 480);
        $row('2026-11-06', $area2, 9999, 999, 99999, 600, 480); // area lain
        $row('2026-10-05', $area3, 500, 10, 520, 600, 300);     // bulan lalu

        $d = $this->actingAs($admin)->getJson("/dashboard/kpi?type=dept&month=2026-11&area_id={$area3->id}")->assertOk()->json();
        // cutting time = waktu kerja − cutting (jam): 600 − 480 = 120 mnt = 2 jam; bulan lalu 600 − 300 = 5 jam
        $this->assertEquals([100.0, 2.0, 1.9], [$d['current']['productivity'], $d['current']['cutting_gap_hours'], $d['current']['defect_ratio']]);
        $this->assertEquals([50.0, 5.0, 1.92], [$d['previous']['productivity'], $d['previous']['cutting_gap_hours'], $d['previous']['defect_ratio']]);

        // grafik perbandingan: tren per bulan sampai bulan terpilih (bawaan 6 bulan); 1 bulan tetap membandingkan dengan bulan lalu
        $this->assertSame(['2026-06', '2026-07', '2026-08', '2026-09', '2026-10', '2026-11'], array_column($d['trend'], 'month'));
        $d3 = $this->actingAs($admin)->getJson("/dashboard/kpi?type=dept&month=2026-11&range=3&area_id={$area3->id}")->assertOk()->json();
        $this->assertSame(['2026-09', '2026-10', '2026-11'], array_column($d3['trend'], 'month'));
        $this->assertEquals([null, 50.0, 100.0], array_column($d3['trend'], 'productivity'));
        $this->assertSame(['2026-10', '2026-11'], array_column($this->actingAs($admin)->getJson('/dashboard/kpi?type=dept&month=2026-11&range=1')->json('trend'), 'month'));
        $this->assertCount(12, $this->actingAs($admin)->getJson('/dashboard/kpi?type=dept&month=2026-11&range=12')->json('trend'));
        $this->actingAs($admin)->getJson('/dashboard/kpi?type=dept&month=2026-11&range=5')->assertStatus(422)->assertJsonValidationErrors('range');

        $form = fn (User $karu, string $date, int $ok, int $reject, int $nc, int $working, int $cutting, bool $deleted = false) => DB::table('production_form_items')->insert([
            'production_form_id' => DB::table('production_forms')->insertGetId([
                'form_date' => $date, 'shift' => 1, 'area_id' => $area3->id, 'user_id' => $karu->id, 'deleted_at' => $deleted ? now() : null,
            ]),
            'machine_id' => $machine->id, 'ok_qty' => $ok, 'second_grade_qty' => $reject, 'nc_qty' => $nc, 'working_minutes' => $working, 'cutting_minutes' => $cutting,
        ]);
        $form($syarif, '2026-11-03', 450, 10, 40, 300, 240);
        $form($syarif, '2026-11-04', 150, 0, 0, 180, 120);
        $form($syarif, '2026-11-05', 9000, 0, 0, 60, 60, deleted: true);
        $form($other, '2026-11-03', 9000, 0, 0, 60, 60);

        $d = $this->actingAs($admin)->getJson("/dashboard/kpi?type=individu&month=2026-11&user_ids[]={$syarif->id}")->assertOk()->json();
        $this->assertSame(['output' => 600, 'ng' => 10, 'total' => 650, 'rows' => 2], array_intersect_key($d['current'], array_flip(['output', 'ng', 'total', 'rows'])));
        $this->assertEquals([75.0, 2.0, 1.54], [$d['current']['productivity'], $d['current']['cutting_gap_hours'], $d['current']['defect_ratio']]);
        $this->assertNull($d['previous']['productivity']);

        // bandingkan beberapa karu: angka per karu di `karus` (urut pilihan), angka utama = gabungan karu terpilih
        $d = $this->actingAs($admin)->getJson("/dashboard/kpi?type=individu&month=2026-11&range=3&user_ids[]={$other->id}&user_ids[]={$syarif->id}")->assertOk()->json();
        $this->assertEquals([[$other->id, 'Purwadi', 9000.0], [$syarif->id, 'Syarif', 75.0]],
            array_map(fn ($k) => [$k['id'], $k['name'], $k['current']['productivity']], $d['karus']));
        $this->assertSame(['2026-09', '2026-10', '2026-11'], array_column($d['karus'][1]['trend'], 'month'));
        $this->assertSame([9600, 3], [$d['current']['output'], $d['current']['rows']]);

        $this->actingAs($admin)->getJson('/dashboard/kpi?type=individu&month=2026-11')->assertStatus(422)->assertJsonValidationErrors('user_ids');
        $this->actingAs($admin)->getJson("/dashboard/kpi?type=individu&month=2026-11&user_ids[]={$admin->id}")->assertStatus(422);
        $this->actingAs($admin)->getJson('/dashboard/kpi?type=dept&month=11-2026')->assertStatus(422);
        $this->actingAs($syarif)->getJson('/dashboard/kpi?type=dept&month=2026-11')->assertForbidden();
    }

    public function test_only_supervisors_see_the_kpi_section_and_everyone_gets_the_process_filter(): void
    {
        Machine::create(['code' => 'CUTP-506', 'type' => 'CUTP']);
        Machine::create(['code' => 'CUTH-512', 'type' => 'CUTH']);
        $karu = User::create(['name' => 'Syarif', 'username' => 'syarif', 'password' => 'rahasia123', 'role' => 'karu', 'is_active' => true]);

        $this->actingAs($this->admin())->get('/')->assertOk()->assertSee('KPI Repro')->assertSeeInOrder(['Proses', 'Haven', 'Circle', 'CUTH']);
        $this->actingAs($karu)->get('/')->assertOk()->assertDontSee('KPI Repro')->assertSee('Haven');
    }
}
